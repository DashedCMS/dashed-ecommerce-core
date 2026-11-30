<?php

use Illuminate\Support\Facades\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Dashed\DashedEcommerceCore\DashedEcommerceCoreServiceProvider;

function a11yViews(): string
{
    return dirname((new ReflectionClass(DashedEcommerceCoreServiceProvider::class))->getFileName(), 2).'/resources/views';
}

function a11yBron(string $pad): string
{
    return file_get_contents(a11yViews().'/'.$pad);
}

beforeEach(function () {
    View::prependNamespace('dashed-ecommerce-core', a11yViews());
});

it('geeft de paginering een naam per pagina, aria-current en verborgen decoratie', function () {
    $paginator = new LengthAwarePaginator(range(1, 10), 200, 10, 5, ['path' => 'https://shop.test/producten']);

    $html = (string) $paginator->links('dashed-ecommerce-core::frontend.pagination');

    expect($html)
        ->toContain('<nav')
        ->toContain('aria-label="Paginering"')
        ->toContain('aria-current="page"')
        ->toMatch('/gotoPage\(4\)"[^>]*aria-label="Pagina /')
        ->toContain('aria-hidden="true" focusable="false"')
        ->not->toContain('aria-disabled');
});

it('rendert sterren als afbeelding met het cijfer als naam', function () {
    $html = View::make('dashed-ecommerce-core::livewire.frontend.product-reviews.stars', ['rating' => 4])->render();

    expect($html)->toContain('role="img" aria-label="4,0 / 5"')
        ->and(substr_count($html, 'aria-hidden="true"'))->toBe(5);
});

it('geeft de proforma-checkout autocomplete en radiogroepen met een naam', function () {
    $bron = a11yBron('livewire/frontend/checkout/proforma-checkout.blade.php');

    foreach (['autocomplete="email"', 'autocomplete="shipping given-name"', 'autocomplete="shipping family-name"',
        'autocomplete="shipping postal-code"', 'autocomplete="shipping address-line1"', 'autocomplete="shipping address-level2"',
        'autocomplete="tel"', 'autocomplete="billing postal-code"', 'autocomplete="organization"'] as $attr) {
        expect($bron)->toContain($attr);
    }

    expect($bron)
        ->toContain('role="radiogroup" aria-labelledby="proforma-shipping-heading"')
        ->toContain('role="radiogroup" aria-labelledby="proforma-payment-heading"')
        ->toContain('aria-describedby="proforma-payment-error"')
        ->toContain('has-[:focus-visible]:outline');
});

it('koppelt in het herroepingsformulier elk label aan zijn veld', function () {
    $bron = a11yBron('livewire/frontend/order-withdrawal.blade.php');

    preg_match_all('/<label(?![^>]*\bfor=)[^>]*>/', $bron, $zonderFor);
    // Alleen de checkbox-label die zijn invoer omsluit mag zonder for.
    expect($zonderFor[0])->toHaveCount(1)
        ->and($zonderFor[0][0])->toContain('flex items-center');

    expect($bron)->toContain('aria-describedby="withdrawal-email-error"')
        ->toContain('autocomplete="email"');
});

it('geeft het e-mailveld van de voorraadmelding een naam en gekoppelde fout', function () {
    $bron = a11yBron('livewire/frontend/stock-notification.blade.php');

    expect($bron)->toContain('aria-label="{{ Translation::get(\'back-in-stock-email-placeholder\'')
        ->toContain('aria-describedby="stock-notification-email-{{ $this->getId() }}-error"')
        ->toContain('aria-live="polite"');
});

it('koppelt de reviewvelden aan hun foutmelding', function () {
    $bron = a11yBron('livewire/frontend/product-reviews/write-review.blade.php');

    expect($bron)->toContain('role="radiogroup" aria-labelledby="dpr-r-rating-label"')
        ->toContain('aria-describedby="dpr-r-body-error"')
        ->toContain('id="dpr-r-body-error"');
});
