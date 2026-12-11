<?php

use Dashed\DashedCore\Models\User;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Models\OrderProduct;

/** Openstaande, betaalde order met een product met de gegeven naam. */
function makeOpenOrderProduct(string $productName): OrderProduct
{
    $order = Order::create([
        'site_id' => 'site',
        'email' => 'klant@example.com',
        'invoice_id' => 'INV-' . strtoupper(uniqid()),
        'status' => 'paid',
        'fulfillment_status' => 'unhandled',
    ]);

    return OrderProduct::create([
        'order_id' => $order->id,
        'name' => $productName,
        'sku' => 'SKU' . strtoupper(uniqid()),
        'quantity' => 1,
        'price' => 10.00,
    ]);
}

it('open-order-products: smart multi-term search matches non-adjacent words', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');

    $hit = makeOpenOrderProduct('Familie beeldjes - 15CM - Papa & mama met 4 kinderen - Bruin');
    makeOpenOrderProduct('Losse vaas - 20CM - Blauw');

    // Woorden staan niet aaneengesloten en in andere volgorde in de naam.
    $res = $this->getJson('/api/v1/open-order-products?search=15cm kinderen', ['X-Site-Id' => 'site']);
    $res->assertOk();
    $ids = collect($res->json('data'))->pluck('id')->all();
    expect($ids)->toContain($hit->id)->toHaveCount(1);

    // Eén niet-matchend woord → geen resultaat (AND).
    $none = $this->getJson('/api/v1/open-order-products?search=15cm blauw', ['X-Site-Id' => 'site']);
    expect($none->json('data'))->toHaveCount(0);
});

it('open-order-products: single-term search still works', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');
    $hit = makeOpenOrderProduct('Familie beeldjes - 15CM - 4 kinderen');

    $res = $this->getJson('/api/v1/open-order-products?search=kinderen', ['X-Site-Id' => 'site']);
    expect(collect($res->json('data'))->pluck('id')->all())->toContain($hit->id);
});

/** Openstaande, betaalde order met klantgegevens en een product. */
function makeOpenOrderForCustomer(array $customer, string $productName = 'Losse vaas - 20CM - Blauw', ?string $invoiceId = null): OrderProduct
{
    $order = Order::create(array_merge([
        'site_id' => 'site',
        'email' => 'klant@example.com',
        'invoice_id' => $invoiceId ?? 'INV-' . strtoupper(uniqid()),
        'status' => 'paid',
        'fulfillment_status' => 'unhandled',
    ], $customer));

    return OrderProduct::create([
        'order_id' => $order->id,
        'name' => $productName,
        'sku' => 'SKU' . strtoupper(uniqid()),
        'quantity' => 1,
        'price' => 10.00,
    ]);
}

function openOrderSearchIds(object $test, string $search, string $path = '/api/v1/open-order-products'): array
{
    $res = $test->getJson($path . '?search=' . urlencode($search), ['X-Site-Id' => 'site']);
    $res->assertOk();

    return collect($res->json('data'))->pluck('id')->all();
}

it('open-order-products: search finds a line by customer last name, first name and both together', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');

    $hit = makeOpenOrderForCustomer(['first_name' => 'Jan', 'last_name' => 'Jansen', 'city' => 'Wijchen']);
    $other = makeOpenOrderForCustomer(['first_name' => 'Jan', 'last_name' => 'Pieters', 'city' => 'Delft']);

    expect(openOrderSearchIds($this, 'Jansen'))->toContain($hit->id)->not->toContain($other->id);
    expect(openOrderSearchIds($this, 'jan jansen'))->toContain($hit->id)->not->toContain($other->id);
    expect(openOrderSearchIds($this, 'Jansen Jan'))->toContain($hit->id)->not->toContain($other->id);
    // Alleen de voornaam: beide klanten.
    expect(openOrderSearchIds($this, 'Jan'))->toContain($hit->id, $other->id);
});

it('open-order-products: search finds a line by email, city, zip code, phone and company', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');

    $hit = makeOpenOrderForCustomer([
        'first_name' => 'Anna', 'last_name' => 'Bakker', 'email' => 'anna.bakker@voorbeeld.nl',
        'city' => 'Wijchen', 'zip_code' => '6601AB', 'phone_number' => '0612345678', 'company_name' => 'Bakker Beton',
    ]);
    $other = makeOpenOrderForCustomer(['first_name' => 'Bram', 'last_name' => 'Smit', 'email' => 'bram@elders.nl', 'city' => 'Assen', 'zip_code' => '9401XY']);

    foreach (['anna.bakker@voorbeeld', 'Wijchen', '6601', '0612345678', 'Beton'] as $term) {
        $ids = openOrderSearchIds($this, $term);
        expect($ids)->toContain($hit->id)->not->toContain($other->id);
    }
});

it('open-order-products: search also covers the invoice address', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');

    $hit = makeOpenOrderForCustomer(['invoice_first_name' => 'Petra', 'invoice_last_name' => 'Factuur', 'invoice_city' => 'Groningen', 'invoice_zip_code' => '9711LM']);
    $other = makeOpenOrderForCustomer(['first_name' => 'Kees']);

    expect(openOrderSearchIds($this, 'Groningen'))->toContain($hit->id)->not->toContain($other->id);
    expect(openOrderSearchIds($this, 'petra factuur'))->toContain($hit->id)->not->toContain($other->id);
    expect(openOrderSearchIds($this, '9711LM'))->toContain($hit->id)->not->toContain($other->id);
});

it('open-order-products: product name and invoice number search keep working', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');

    $byProduct = makeOpenOrderForCustomer(['first_name' => 'Anna'], 'Familie beeldjes - 15CM - Bruin');
    $byInvoice = makeOpenOrderForCustomer(['first_name' => 'Bram'], 'Losse vaas - 20CM - Blauw', 'F-2026-777');

    expect(openOrderSearchIds($this, 'beeldjes'))->toContain($byProduct->id)->not->toContain($byInvoice->id);
    expect(openOrderSearchIds($this, 'F-2026-777'))->toContain($byInvoice->id)->not->toContain($byProduct->id);
    // Product en klant samen: elk woord mag in een andere kolom matchen.
    expect(openOrderSearchIds($this, 'anna beeldjes'))->toContain($byProduct->id)->not->toContain($byInvoice->id);
});

it('open-order-products: an unknown name gives no result and does not leak other orders', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');

    makeOpenOrderForCustomer(['first_name' => 'Jan', 'last_name' => 'Jansen']);
    makeOpenOrderForCustomer(['first_name' => 'Anna', 'last_name' => 'Bakker']);

    expect(openOrderSearchIds($this, 'Onbekendsen'))->toBe([]);
    // Voornaam van de ene, achternaam van de andere order: AND per woord, maar de woorden
    // matchen alleen binnen dezelfde rij, dus geen resultaat.
    expect(openOrderSearchIds($this, 'Jan Bakker'))->toBe([]);
});

it('open-order-products: customer search does not widen the base selection and applies to grouped modes', function () {
    $this->actingAs(User::factory()->create(['is_superadmin' => true]), 'sanctum');

    $open = makeOpenOrderForCustomer(['first_name' => 'Jan', 'last_name' => 'Jansen']);
    // Afgehandelde order en onbetaalde order van dezelfde klant horen er niet bij.
    makeOpenOrderForCustomer(['first_name' => 'Jan', 'last_name' => 'Jansen', 'fulfillment_status' => 'handled']);
    makeOpenOrderForCustomer(['first_name' => 'Jan', 'last_name' => 'Jansen', 'status' => 'pending']);

    expect(openOrderSearchIds($this, 'Jansen'))->toBe([$open->id]);

    $grouped = $this->getJson('/api/v1/open-order-products?group_by=product&search=' . urlencode('jan jansen'), ['X-Site-Id' => 'site']);
    $grouped->assertOk();
    expect($grouped->json('data'))->toHaveCount(1);

    $none = $this->getJson('/api/v1/open-order-products?group_by=product&search=Onbekendsen', ['X-Site-Id' => 'site']);
    expect($none->json('data'))->toHaveCount(0);
});
