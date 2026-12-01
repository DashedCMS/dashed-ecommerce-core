<?php

declare(strict_types=1);

use Livewire\Livewire;
use Illuminate\Support\Str;
use Dashed\DashedCore\Classes\Sites;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Dashed\DashedEcommerceCore\Models\OrderPayment;
use Dashed\DashedEcommerceCore\Services\Meta\MarketingConsent;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Orders\ViewOrder;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\DefaultEcommerceSettingsPage;
use Dashed\DashedEcommerceCore\Services\GoogleAds\GoogleAdsConversion;

uses(RefreshDatabase::class);

afterEach(fn () => MarketingConsent::resolveUsing(null));

function googleAdsBestelling(): array
{
    $order = Order::withoutEvents(fn () => Order::create([
        'site_id' => Sites::getActive(),
        'email' => 'Jan.Jansen+ads@Gmail.com',
        'first_name' => 'Jan',
        'last_name' => 'Jansen',
        'street' => 'Dorpsstraat',
        'house_nr' => '1',
        'zip_code' => '1234 AB',
        'city' => 'Utrecht',
        'country' => 'Nederland',
        'phone_number' => '0612345678',
        'invoice_id' => 'GA-' . uniqid(),
        'hash' => Str::random(32),
        'status' => 'paid',
        'fulfillment_status' => 'unhandled',
        'total' => 123.45,
        'locale' => 'nl',
        'ip' => '127.0.0.1',
    ]));

    $payment = OrderPayment::withoutEvents(fn () => $order->orderPayments()->create([
        'psp' => 'own',
        'psp_id' => 'own_' . uniqid(),
        'hash' => Str::random(32),
        'payment_method' => 'Overboeking',
        'amount' => 123.45,
        'status' => 'paid',
    ]));

    return [$order, $payment];
}

function googleAdsAan(bool $enhanced = true): void
{
    $site = Sites::getActive();
    Customsetting::set(GoogleAdsConversion::SETTING_CONVERSION_ID, 'AW-123456789', $site);
    Customsetting::set(GoogleAdsConversion::SETTING_PURCHASE_LABEL, 'AbC-D_efG', $site);
    Customsetting::set(GoogleAdsConversion::SETTING_ENHANCED, $enhanced, $site);
}

function bedankpaginaScripts(): string
{
    return view('dashed-ecommerce-core::components.frontend.body-extend', ['trackingSettings' => []])->render();
}

function orderPaidPayload($component): ?array
{
    $payload = null;
    foreach ($component->effects['dispatches'] ?? [] as $dispatch) {
        if ($dispatch['name'] === 'orderPaid') {
            $payload = $dispatch['params'][0];
        }
    }

    return $payload;
}

it('zet zonder instellingen geen conversiecode in de pagina en niets in de payload', function () {
    [$order, $payment] = googleAdsBestelling();

    $html = bedankpaginaScripts();
    expect($html)->not->toContain("'conversion'")
        ->and($html)->not->toContain('gtag/js')
        ->and($html)->not->toContain('sendGoogleAdsConversion');

    $payload = orderPaidPayload(Livewire::withQueryParams(['paymentId' => $payment->hash])->test(ViewOrder::class));

    expect($payload)->not->toBeNull()
        ->and($payload)->not->toHaveKey('googleAds');
});

it('meet met toestemming de aankoop met send_to, waarde en transactie-ID', function () {
    googleAdsAan();
    MarketingConsent::resolveUsing(fn () => true);
    [$order, $payment] = googleAdsBestelling();

    $html = bedankpaginaScripts();
    expect($html)->toContain("window.gtag('event', 'conversion'")
        ->and($html)->toContain("window.gtag('set', 'user_data'")
        ->and($html)->toContain('sendGoogleAdsConversion(payload && payload.googleAds)');

    $ads = orderPaidPayload(Livewire::withQueryParams(['paymentId' => $payment->hash])->test(ViewOrder::class))['googleAds'];

    expect($ads['sendTo'])->toBe('AW-123456789/AbC-D_efG')
        ->and($ads['conversionId'])->toBe('AW-123456789')
        ->and($ads['value'])->toBe(123.45)
        ->and($ads['currency'])->toBe('EUR')
        ->and($ads['transactionId'])->toBe((string) $order->id)
        ->and($ads['userData']['sha256_email_address'])->toBe(hash('sha256', 'janjansen@gmail.com'))
        ->and($ads['userData']['sha256_phone_number'])->toBe(hash('sha256', '+31612345678'))
        ->and($ads['userData']['address']['sha256_first_name'])->toBe(hash('sha256', 'jan'))
        ->and($ads['userData']['address']['postal_code'])->toBe('1234ab')
        ->and(json_encode($ads))->not->toContain('Jansen');
});

it('stuurt zonder enhanced conversions geen klantgegevens mee', function () {
    googleAdsAan(enhanced: false);
    MarketingConsent::resolveUsing(fn () => true);
    [, $payment] = googleAdsBestelling();

    $ads = orderPaidPayload(Livewire::withQueryParams(['paymentId' => $payment->hash])->test(ViewOrder::class))['googleAds'];

    expect($ads)->not->toHaveKey('userData');
});

it('meet niets zonder marketingtoestemming', function () {
    googleAdsAan();
    MarketingConsent::resolveUsing(fn () => false);
    [, $payment] = googleAdsBestelling();

    $payload = orderPaidPayload(Livewire::withQueryParams(['paymentId' => $payment->hash])->test(ViewOrder::class));

    expect($payload)->not->toBeNull()
        ->and($payload)->not->toHaveKey('googleAds');
});

it('meet een aankoop maar één keer, ook na herladen van de bedankpagina', function () {
    googleAdsAan();
    MarketingConsent::resolveUsing(fn () => true);
    [, $payment] = googleAdsBestelling();

    expect(orderPaidPayload(Livewire::withQueryParams(['paymentId' => $payment->hash])->test(ViewOrder::class)))->toHaveKey('googleAds')
        ->and(orderPaidPayload(Livewire::withQueryParams(['paymentId' => $payment->hash])->test(ViewOrder::class)))->toBeNull();
});

it('negeert een ongeldig conversie-ID', function () {
    Customsetting::set(GoogleAdsConversion::SETTING_CONVERSION_ID, '123456789', Sites::getActive());
    Customsetting::set(GoogleAdsConversion::SETTING_PURCHASE_LABEL, 'AbC-D_efG', Sites::getActive());

    expect(GoogleAdsConversion::enabled())->toBeFalse();
});

it('slaat de Google Ads-instellingen op en weigert een fout ID', function () {
    alsBeheerder();
    $s = Sites::getActive();
    Livewire::test(DefaultEcommerceSettingsPage::class)
        ->set("data.google_ads_conversion_id_{$s}", '12345')
        ->call('submit')->assertHasErrors();
    Livewire::test(DefaultEcommerceSettingsPage::class)
        ->assertOk()
        ->set("data.google_ads_conversion_id_{$s}", ' aw-123456789 ')
        ->set("data.google_ads_purchase_conversion_label_{$s}", 'AbC-D_efG')
        ->set("data.google_ads_enhanced_conversions_{$s}", true)
        ->call('submit')->assertHasNoErrors();
    expect(Customsetting::get(GoogleAdsConversion::SETTING_CONVERSION_ID, $s))->toBe('AW-123456789')
        ->and((bool) Customsetting::get(GoogleAdsConversion::SETTING_ENHANCED, $s))->toBeTrue();
});
