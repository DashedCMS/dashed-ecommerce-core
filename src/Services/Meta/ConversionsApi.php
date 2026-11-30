<?php

namespace Dashed\DashedEcommerceCore\Services\Meta;

use Throwable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Dashed\DashedEcommerceCore\Models\Order;
use Illuminate\Http\Client\ConnectionException;

/**
 * Bouwt events voor Meta's Conversions API en verstuurt ze. Het toegangstoken
 * gaat in de body van het verzoek en komt nooit in het resultaat, zodat het
 * niet in logs of in de opgeslagen response belandt.
 */
class ConversionsApi
{
    /**
     * Meta weigert events ouder dan zeven dagen; een dag marge. Dezelfde grens
     * geldt voor de job (ouder = overslaan) en voor "Opnieuw versturen".
     */
    public const MAX_EVENT_AGE_DAYS = 6;

    public static function eventId(Order $order): string
    {
        return static::eventIdForOrderId($order->id);
    }

    public static function eventIdForOrderId(int|string $orderId): string
    {
        return 'purchase_' . $orderId;
    }

    /**
     * Het betaalmoment: het laatste moment waarop een betaling op betaald kwam.
     * Er is geen paid_at-kolom; OrderPayment::changeStatus('paid') slaat de rij
     * op, dus updated_at is dat moment. created_at is wanneer de betaling
     * gestart werd, en dat kan bij een overboeking dagen eerder zijn. Null als
     * de order geen betaalde betaling heeft.
     */
    public static function paidAt(Order $order): ?Carbon
    {
        $paidAt = $order->orderPayments
            ->where('status', 'paid')
            ->map(fn ($payment) => $payment->updated_at ?? $payment->created_at)
            ->filter()
            ->max();

        return $paidAt ? Carbon::instance($paidAt) : null;
    }

    /** Te oud om nog als aankoop van dat moment te melden; Meta kan hem dan niet ontdubbelen. */
    public static function paymentTooOld(Order $order): bool
    {
        $paidAt = static::paidAt($order);

        return $paidAt !== null && $paidAt->lt(Carbon::now()->subDays(self::MAX_EVENT_AGE_DAYS));
    }

    /** @return array<string,mixed> */
    public function purchaseEvent(Order $order): array
    {
        $settings = MetaCapiSettings::for($order->site_id);

        return array_filter([
            'event_name' => 'Purchase',
            'event_time' => $this->eventTime($order),
            'event_id' => static::eventId($order),
            'action_source' => 'website',
            'event_source_url' => $order->tracking?->event_source_url,
            'user_data' => $this->buildUserData($order),
            'custom_data' => $this->buildCustomData($order, $settings->valueMode()),
        ], fn ($value) => $value !== null && $value !== []);
    }

    /** @return array<string,mixed> */
    public function buildUserData(Order $order): array
    {
        $tracking = $order->tracking;
        // Onbekend land = null: nooit stilzwijgend als NL versturen.
        $countryCode = $order->countryIsoCode ?: null;

        $hashed = array_filter([
            'em' => MetaHasher::email($order->email),
            'ph' => MetaHasher::phone($order->phone_number, $countryCode),
            'fn' => MetaHasher::name($order->first_name),
            'ln' => MetaHasher::name($order->last_name),
            'ct' => MetaHasher::city($order->city),
            'zp' => MetaHasher::zip($order->zip_code),
            'country' => MetaHasher::country($countryCode),
            'external_id' => $order->user_id
                ? MetaHasher::externalId($order->user_id)
                : MetaHasher::email($order->email),
        ]);

        $plain = array_filter([
            'client_ip_address' => $this->validIp($order->ip),
            'client_user_agent' => $tracking?->client_user_agent,
            'fbp' => $tracking?->meta_fbp,
            'fbc' => $tracking?->meta_fbc,
        ], fn ($value) => is_string($value) && trim($value) !== '');

        return array_map(fn (string $hash) => [$hash], $hashed) + $plain;
    }

    /** @return array<string,mixed> */
    public function buildCustomData(Order $order, string $valueMode): array
    {
        $contents = MetaPurchaseValue::contents($order);

        return [
            'currency' => 'EUR',
            'value' => MetaPurchaseValue::for($order, $valueMode),
            'content_type' => 'product',
            'content_ids' => array_column($contents, 'id'),
            'contents' => $contents,
            'num_items' => array_sum(array_column($contents, 'quantity')),
            'order_id' => (string) $order->id,
        ];
    }

    /**
     * @param  array<string,mixed>  $event
     * @param  MetaCapiSettings|null  $settings  al gelezen instellingen; standaard een verse lezing
     *   zonder cache. Jobs die vaak draaien geven MetaCapiSettings::fresh() mee, zodat niet elk
     *   event de instellingencache van de site wist.
     * @return array{ok: bool, status: int, body: array<string,mixed>}
     */
    public function sendEvent(string $siteId, array $event, ?MetaCapiSettings $settings = null): array
    {
        $settings ??= MetaCapiSettings::for($siteId);
        $pixelId = $settings->pixelId();
        $token = $settings->accessToken();

        if ($pixelId === null || $token === null) {
            return ['ok' => false, 'status' => 0, 'body' => ['error' => 'Pixel-ID of toegangstoken ontbreekt']];
        }

        $body = ['data' => [$event], 'access_token' => $token];
        if ($testEventCode = $settings->testEventCode()) {
            $body['test_event_code'] = $testEventCode;
            static::logTestEvent($event);
        }

        try {
            // Alleen opnieuw proberen bij een storing of een verbindingsfout:
            // een 4xx (ongeldig token, afgekeurd event) wordt niet beter.
            $response = Http::retry(3, 500, function (Throwable $e) {
                return $e instanceof ConnectionException
                    || ($e instanceof \Illuminate\Http\Client\RequestException && $e->response->serverError());
            }, throw: false)
                ->timeout(10)
                ->asJson()
                ->acceptJson()
                ->post("https://graph.facebook.com/{$settings->graphVersion()}/{$pixelId}/events", $body);
        } catch (Throwable $e) {
            return ['ok' => false, 'status' => 0, 'body' => ['error' => static::clean(str_replace($token, '***', $e->getMessage()))]];
        }

        $decoded = $response->json();
        $body = is_array($decoded) ? $decoded : ['raw' => static::clean((string) $response->body(), 500)];

        // Het resultaat gaat in een JSON-kolom: ongeldige UTF-8 uit Meta mag dat niet breken.
        if (json_encode($body) === false) {
            $body = ['raw' => static::clean((string) $response->body(), 500)];
        }

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'body' => $body,
        ];
    }

    /** Maakt tekst geldig UTF-8 en knipt op tekengrenzen af, zodat hij in een JSON-kolom past. */
    /**
     * Met een test event code aan: welke parameters er naar Meta gaan, in het
     * Laravel-log. Alleen hashes en de namen van de overige velden: nooit IP,
     * user agent of klik-ID's.
     *
     * @param  array<string, mixed>  $event
     */
    public static function logTestEvent(array $event): void
    {
        $userData = (array) ($event['user_data'] ?? []);
        $plain = ['client_ip_address', 'client_user_agent', 'fbp', 'fbc'];

        Log::info('Meta CAPI test event', [
            'event_name' => $event['event_name'] ?? null,
            'event_id' => $event['event_id'] ?? null,
            'user_data_keys' => array_keys($userData),
            'user_data_hashed' => array_diff_key($userData, array_flip($plain)),
            'custom_data' => $event['custom_data'] ?? [],
        ]);
    }

    public static function clean(string $text, int $maxBytes = 500): string
    {
        return mb_strcut(mb_scrub($text, 'UTF-8'), 0, $maxBytes, 'UTF-8');
    }

    protected function eventTime(Order $order): int
    {
        $paidAt = static::paidAt($order);

        // De job slaat een te oude betaling al over; dit blijft het vangnet.
        $now = Carbon::now();
        if (! $paidAt || $paidAt->gt($now) || $paidAt->lt($now->copy()->subDays(self::MAX_EVENT_AGE_DAYS))) {
            return $now->timestamp;
        }

        return $paidAt->timestamp;
    }

    protected function validIp(?string $ip): ?string
    {
        $ip = trim((string) $ip);

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }
}
