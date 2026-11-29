<?php

use Illuminate\Support\Facades\DB;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Order;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function proformaOrder(): Order
{
    return Order::create(['email' => 'a@b.nl', 'status' => 'paid', 'invoice_id' => 'PROFORMA']);
}

it('reads the counter fresh instead of from a stale worker cache', function () {
    Customsetting::set('current_invoice_number', 5000);
    expect((int) Customsetting::get('current_invoice_number'))->toBe(5000);

    // Another queue worker raised the counter; this process still has 5000 cached.
    DB::table('dashed__custom_settings')->where('name', 'current_invoice_number')->update(['value' => 5007]);

    $order = proformaOrder();
    $order->generateInvoiceId();

    expect($order->fresh()->invoice_id)->toBe('5008')
        ->and((int) Customsetting::get('current_invoice_number', disableCache: true))->toBe(5008);
});

it('skips an invoice number that is already used by another order', function () {
    Customsetting::set('current_invoice_number', 6000);
    Order::create(['email' => 'x@b.nl', 'status' => 'paid', 'invoice_id' => '6001']);
    Order::create(['email' => 'y@b.nl', 'status' => 'paid', 'invoice_id' => '6002']);

    $order = proformaOrder();
    $order->generateInvoiceId();

    expect($order->fresh()->invoice_id)->toBe('6003')
        ->and((int) Customsetting::get('current_invoice_number', disableCache: true))->toBe(6003);
});

it('keeps the number when another process already numbered the same order', function () {
    Customsetting::set('current_invoice_number', 7000);
    $order = proformaOrder();
    DB::table('dashed__orders')->where('id', $order->id)->update(['invoice_id' => '6999']);

    $order->generateInvoiceId();

    expect($order->invoice_id)->toBe('6999')
        ->and($order->fresh()->invoice_id)->toBe('6999')
        ->and((int) Customsetting::get('current_invoice_number', disableCache: true))->toBe(7000);
});

it('gives two orders in a row consecutive numbers', function () {
    Customsetting::set('current_invoice_number', 8000);
    $a = proformaOrder();
    $b = proformaOrder();
    $a->generateInvoiceId();
    $b->generateInvoiceId();

    expect([$a->fresh()->invoice_id, $b->fresh()->invoice_id])->toBe(['8001', '8002']);
});
