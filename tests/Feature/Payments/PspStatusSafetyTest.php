<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Models\OrderLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Dashed\DashedEcommerceCore\Models\OrderPayment;
use Dashed\DashedEcommerceCore\Services\Payments\PspStatusResolver;

uses(RefreshDatabase::class);

/**
 * Nep-PSP die teruggeeft wat de test in de statische eigenschap zet. Wordt
 * onder de sleutel 'pssfake' in de PSP-builder gehangen, naast de echte.
 */
class PssFakePsp
{
    public static string $status = 'paid';

    public static int $calls = 0;

    public static function getOrderStatus(OrderPayment $payment): string
    {
        self::$calls++;

        return self::$status;
    }
}

function pssRegisterFakePsp(string $status): void
{
    PssFakePsp::$status = $status;
    PssFakePsp::$calls = 0;
    ecommerce()->builder('paymentServiceProviders', array_merge(
        ecommerce()->builder('paymentServiceProviders') ?: [],
        ['pssfake' => ['name' => 'Fake', 'class' => PssFakePsp::class]],
    ));
}

function pssOrderWithPayment(string $orderStatus, string $paymentStatus): array
{
    $order = Order::withoutEvents(fn () => Order::create([
        'site_id' => \Dashed\DashedCore\Classes\Sites::getActive(),
        'email' => 'klant@example.com',
        'invoice_id' => 'PSS-' . uniqid(),
        'hash' => Str::random(32),
        'status' => $orderStatus,
        'fulfillment_status' => 'unhandled',
        'total' => 50.0,
        'locale' => 'nl',
        'ip' => '127.0.0.1',
    ]));
    $payment = OrderPayment::withoutEvents(fn () => $order->orderPayments()->create([
        'psp' => 'pssfake',
        'psp_id' => 'TX-' . uniqid(),
        'hash' => Str::random(32),
        'payment_method' => 'iDEAL',
        'amount' => 50.0,
        'status' => $paymentStatus,
    ]));

    return [$order, $payment];
}

it('zet een betaalde betaling niet terug naar pending als de PSP (even) pending meldt', function () {
    // Pay.nl geeft 'pending' terug zodra de statusopvraag mislukt (time-out,
    // 5xx); een betaalde betaling mag daar niet door terugvallen.
    pssRegisterFakePsp('pending');
    [$order, $payment] = pssOrderWithPayment('paid', 'paid');

    $this->post(route('dashed.frontend.checkout.exchange.post'), ['orderId' => $payment->psp_id])->assertOk();

    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->fresh()->status)->toBe('paid')
        ->and(OrderLog::where('order_id', $order->id)->where('tag', PspStatusResolver::TAG_STATUS_REGRESSION_IGNORED)->exists())->toBeTrue();
});

it('zet een betaalde betaling niet op geannuleerd bij een chargeback, maar laat een spoor achter', function () {
    // Pay. meldt een chargeback (-71) als statuscode onder nul; dat werd
    // 'cancelled' en haalde de betaling stil uit de betaalde som.
    pssRegisterFakePsp('cancelled');
    [$order, $payment] = pssOrderWithPayment('paid', 'paid');

    $this->post(route('dashed.frontend.checkout.exchange.post'), ['orderId' => $payment->psp_id])->assertOk();

    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->fresh()->status)->toBe('paid')
        ->and(OrderLog::where('order_id', $order->id)->where('tag', PspStatusResolver::TAG_STATUS_REGRESSION_IGNORED)->count())->toBe(1);
});

it('meldt een chargeback een keer aan de beheerders', function () {
    \Illuminate\Support\Facades\Mail::fake();
    $beheerder = \Dashed\DashedCore\Models\User::factory()->superadmin()->create();
    pssRegisterFakePsp('cancelled');
    [$order, $payment] = pssOrderWithPayment('paid', 'paid');

    $this->post(route('dashed.frontend.checkout.exchange.post'), ['orderId' => $payment->psp_id])->assertOk();
    $this->post(route('dashed.frontend.checkout.exchange.post'), ['orderId' => $payment->psp_id.'?nogmaals'])->assertOk();
    PspStatusResolver::apply($payment->fresh(), $order->fresh(), true);

    expect($beheerder->notifications()->count())->toBe(1)
        ->and($beheerder->notifications()->first()->data['title'])->toContain('chargeback');
});

it('verwerkt een gewone overgang van pending naar paid nog steeds', function () {
    pssRegisterFakePsp('paid');
    [$order, $payment] = pssOrderWithPayment('pending', 'pending');

    $this->post(route('dashed.frontend.checkout.exchange.post'), ['orderId' => $payment->psp_id])->assertOk();

    expect($payment->fresh()->status)->toBe('paid')
        ->and($order->fresh()->status)->toBe('paid');
});

it('bevestigt de exchange niet met TRUE als de betaling niet verwerkt kon worden door een lock', function () {
    // De klantpagina houdt de lock vast op het moment dat de exchange met
    // "betaald" binnenkomt. Voorheen antwoordde de exchange dan "TRUE|
    // Pending" zonder iets te doen; de idempotentie-middleware zette de
    // aanroep op geslaagd en Pay. probeerde hem nooit opnieuw.
    pssRegisterFakePsp('paid');
    [$order, $payment] = pssOrderWithPayment('pending', 'pending');

    $held = Cache::lock('order.check-payment.' . $order->id, 10);
    expect($held->get())->toBeTrue();

    $response = $this->post(route('dashed.frontend.checkout.exchange.post'), ['orderId' => $payment->psp_id]);

    expect($response->getStatusCode())->toBeGreaterThanOrEqual(500)
        ->and((string) $response->getContent())->not->toStartWith('TRUE')
        ->and(Cache::lock('order.check-payment.' . $order->id, 10)->get())->toBeFalse('de lock van een ander mag niet vrijgegeven zijn');

    $held->release();
});

it('verwerkt de exchange alsnog zodra de lock vrijkomt binnen de wachttijd', function () {
    pssRegisterFakePsp('paid');
    [$order, $payment] = pssOrderWithPayment('pending', 'pending');

    $this->post(route('dashed.frontend.checkout.exchange.post'), ['orderId' => $payment->psp_id])
        ->assertOk();

    expect($order->fresh()->status)->toBe('paid')
        ->and(PssFakePsp::$calls)->toBe(1);
});
