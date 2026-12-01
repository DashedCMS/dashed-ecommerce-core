<?php

namespace Dashed\DashedEcommerceCore\Services\GoogleAds;

use Throwable;
use Illuminate\Http\Request;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Classes\PhoneNormalizer;
use Dashed\DashedEcommerceCore\Services\Meta\MarketingConsent;

/**
 * De Google Ads-aankoopconversie van de bedankpagina, per site. Zonder
 * conversie-ID of label staat hij uit, zodat een site die niets invult niets
 * merkt. De payload gaat mee in het Livewire-event orderPaid, en dat event
 * vuurt maar één keer per order (purchase_tracked_at in ViewOrder), dus
 * herladen telt niet nog een keer. Het transactie-ID is hetzelfde order-ID als
 * de GA4-purchase, zodat Google Ads een tweede melding van dezelfde aankoop
 * (bijvoorbeeld uit een eigen tag in GTM) ook ontdubbelt.
 *
 * Toestemming is dezelfde gate als de Meta-pixel: MarketingConsent, die de
 * cookiebanner volgt en zonder banner toestaat zoals voorheen. Zonder
 * toestemming komt er geen payload, dus ook geen gtag-aanroep.
 *
 * Enhanced conversions sturen de gegevens van de bestelling vooraf
 * genormaliseerd en met SHA-256 gehasht, zodat er geen leesbare
 * persoonsgegevens extra in de pagina komen.
 */
class GoogleAdsConversion
{
    public const SETTING_CONVERSION_ID = 'google_ads_conversion_id';

    public const SETTING_PURCHASE_LABEL = 'google_ads_purchase_conversion_label';

    public const SETTING_ENHANCED = 'google_ads_enhanced_conversions';

    public const CONVERSION_ID_PATTERN = '/^AW-\d{6,15}$/';

    /** Voor het formulier: hoofdletters en spaties eromheen worden bij opslaan rechtgezet. */
    public const CONVERSION_ID_INPUT_PATTERN = '/^\s*AW-\d{6,15}\s*$/i';

    public const LABEL_PATTERN = '/^[A-Za-z0-9_\-]{4,64}$/';

    public static function conversionId(?string $siteId = null): ?string
    {
        $id = strtoupper(trim((string) Customsetting::get(self::SETTING_CONVERSION_ID, $siteId)));

        return preg_match(self::CONVERSION_ID_PATTERN, $id) ? $id : null;
    }

    public static function purchaseLabel(?string $siteId = null): ?string
    {
        $label = trim((string) Customsetting::get(self::SETTING_PURCHASE_LABEL, $siteId));

        return preg_match(self::LABEL_PATTERN, $label) ? $label : null;
    }

    public static function enhancedConversions(?string $siteId = null): bool
    {
        return (bool) Customsetting::get(self::SETTING_ENHANCED, $siteId, false);
    }

    /**
     * Staat de aankoopconversie aan voor deze site? Bepaalt ook of de
     * conversiecode in de pagina komt.
     */
    public static function enabled(?string $siteId = null): bool
    {
        try {
            return static::conversionId($siteId) !== null && static::purchaseLabel($siteId) !== null;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * De payload voor de browser, of null als er niets gemeten mag worden.
     * Een fout levert null op: tracking mag de bedankpagina niet breken.
     *
     * @return array{conversionId: string, sendTo: string, value: float, currency: string, transactionId: string, userData?: array<string, mixed>}|null
     */
    public static function forOrder(Order $order, ?Request $request = null): ?array
    {
        try {
            $siteId = $order->site_id ?: null;

            if (! static::enabled($siteId)) {
                return null;
            }

            if (! MarketingConsent::granted($request ?? request(), $siteId)) {
                return null;
            }

            $conversionId = static::conversionId($siteId);

            $payload = [
                'conversionId' => $conversionId,
                'sendTo' => $conversionId . '/' . static::purchaseLabel($siteId),
                'value' => round((float) $order->total, 2),
                'currency' => 'EUR',
                'transactionId' => (string) $order->id,
            ];

            if (static::enhancedConversions($siteId)) {
                $userData = static::userData($order);

                if ($userData !== []) {
                    $payload['userData'] = $userData;
                }
            }

            return $payload;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * user_data voor gtag('set', 'user_data', ...) in de gehashte vorm.
     * Lege velden blijven weg, zoals Google vraagt.
     *
     * @return array<string, mixed>
     */
    public static function userData(Order $order): array
    {
        $countryCode = strtoupper((string) $order->countryCode);

        $data = array_filter([
            'sha256_email_address' => static::hash(static::normalizeEmail($order->email)),
            'sha256_phone_number' => static::hash(PhoneNormalizer::toE164($order->phone_number, $countryCode ?: null)),
        ]);

        $address = array_filter([
            'sha256_first_name' => static::hash(static::normalizeText($order->first_name)),
            'sha256_last_name' => static::hash(static::normalizeText($order->last_name)),
            'sha256_street' => static::hash(static::normalizeText(trim(($order->street ?? '') . ' ' . ($order->house_nr ?? '')))),
            'city' => static::normalizeText($order->city),
            'postal_code' => str_replace(' ', '', static::normalizeText($order->zip_code)),
            'country' => $countryCode,
        ]);

        // Een adres zonder naam of postcode helpt de match niet.
        if (isset($address['sha256_first_name'], $address['sha256_last_name'], $address['postal_code'], $address['country'])) {
            $data['address'] = $address;
        }

        return $data;
    }

    /**
     * Kleine letters en zonder spaties eromheen; bij gmail.com en
     * googlemail.com ook zonder punten en zonder +-achtervoegsel in de naam.
     */
    public static function normalizeEmail(?string $email): string
    {
        $email = strtolower(trim((string) $email));

        if (! str_contains($email, '@')) {
            return '';
        }

        [$local, $domain] = explode('@', $email, 2);

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', explode('+', $local, 2)[0]);
        }

        return $local === '' ? '' : $local . '@' . $domain;
    }

    public static function normalizeText(?string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $value))));
    }

    public static function hash(string $value): string
    {
        return $value === '' ? '' : hash('sha256', $value);
    }
}
