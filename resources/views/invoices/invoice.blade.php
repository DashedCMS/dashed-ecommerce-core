@php
    $isConcept = $order->isConcept();
    $isExVat = (bool) ($order->prices_ex_vat ?? false) && ! ($order->vat_reverse_charge ?? false);
    // Voor verkoopkanalen die niets naar de eigen winkel willen zien (bol):
    // geen bankrekening, betaal-QR of website. En optioneel de leverdatum.
    $hideShopDetails = (bool) ($hideShopDetails ?? false);
    $deliveryDate = $deliveryDate ?? null;
    $pdfTitle = $isConcept
        ? Translation::get('order-confirmation-for', 'invoice', 'Orderbevestiging voor :siteName:', 'text', [
            'siteName' => Customsetting::get('site_name'),
        ])
        : Translation::get('invoice-for', 'invoice', 'Factuur voor :siteName:', 'text', [
            'siteName' => Customsetting::get('site_name'),
        ]);
@endphp

<x-dashed-ecommerce-core::invoices.master :title="$pdfTitle">
    @php
        $remainderQr = ($isConcept || $hideShopDetails) ? null : \Dashed\DashedEcommerceCore\Classes\InvoiceQrCodeGenerator::for($order);
        $remainderOutstanding = $isConcept ? 0 : $order->outstandingAmount();
    @endphp

    @if ($hideShopDetails)
        <style>
            .table-details { margin-top: 0.75rem; margin-bottom: 0.75rem; }
            .table-details p { margin-top: 0.2rem; }
            .receiver { padding-top: 0.25rem; }
            .table-dates { margin-top: 0.75rem; }
            .order { margin-top: 0.5rem; padding-top: 0.5rem; }
            .order table { margin-top: 0.5rem; }
            .order table td { padding: 0.3rem 0; }
            .total { margin: 0.35rem 0; }
            .sender { padding: 0.4rem 1rem; }
            .table-sender { page-break-inside: avoid; }
        </style>
    @endif

    @if ($isConcept)
        <h1>{{ Translation::get('order-confirmation', 'invoice', 'Orderbevestiging') }}</h1>
    @elseif ($order->status == 'return')
        <h1>{{ Translation::get('credit-invoice', 'invoice', 'Creditfactuur') }}</h1>
    @else
        <h1>{{ Translation::get('invoice', 'invoice', 'Factuur') }}</h1>
    @endif

    <table class="table-details">
        <tr>
            <td class="receiver">
                <h2>{{ Translation::get('customer-information', 'invoice', 'Uw gegevens') }}</h2>

                @if ($order->company_name)
                    <p>
                        <b>{{ $order->company_name }}</b>
                    </p>
                @endif

                @if($order->btw_id)
                    <p>{{ Translation::get('tax-id', 'invoice', 'BTW') }} {{ $order->btw_id }}</p>
                @endif

                @if ($order->name)
                    <p>
                        <b>{{ $order->name }}</b>
                    </p>
                @endif

                @if($order->invoice_street)
                    <p>{{ $order->invoice_street }} {{ $order->invoice_house_nr }}</p>

                    <p>{{ $order->invoice_zip_code . ' ' . $order->invoice_city }}</p>
                    <p>{{ $order->invoice_country }}</p>
                @else
                    <p>{{ $order->street }} {{ $order->house_nr }}</p>

                    <p>{{ $order->zip_code . ' ' . $order->city }}</p>
                    <p>{{ $order->country }}</p>
                @endif

                @if($order->email)
                    <p>{{ $order->email }}</p>
                @endif

                @if($order->phone_number)
                    <p>{{ $order->phone_number }}</p>
                @endif
            </td>

            <td></td>

            <td>
                @php($logo = Translation::get('invoice-logo', 'invoice', '', 'image'))
                @if(!$logo)
                    @php($logo = Customsetting::get('site_logo', Sites::getActive(), ''))
                @endif
                @if($logo)
                    <img
                        src="{{ mediaHelper()->getSingleMedia($logo, 'original')->url ?? '' }}"
                        class="logo"
                        alt=""
                    >
                @endif
            </td>
        </tr>
    </table>

    <hr class="divider">

    <table class="table-dates">
        <tr>
            <th>
                @if ($isConcept)
                    {{ Translation::get('order-number', 'invoice', 'Ordernummer') }}
                @else
                    {{ Translation::get('invoice-number', 'invoice', 'Factuur nummer') }}
                @endif
            </th>
            <th>
                @if ($isConcept)
                    {{ Translation::get('order-date', 'invoice', 'Orderdatum') }}
                @else
                    {{ Translation::get('invoice-date', 'invoice', 'Factuur datum') }}
                @endif
            </th>
            @if($deliveryDate)
                <th>{{ Translation::get('delivery-date', 'invoice', 'Leverdatum') }}</th>
            @endif
            <th>{{ Translation::get('payment-method', 'invoice', 'Betaal methode') }}</th>
            @unless($hideShopDetails)
                <th>{{ Translation::get('shipping-method', 'invoice', 'Verzend methode') }}</th>
            @endunless
            @if($order->payment_due_at)
                <th>{{ Translation::get('payment-due-date', 'invoice', 'Te betalen voor') }}</th>
            @endif
        </tr>

        <tr>
            <td>{{ $order->invoice_id ?: ($isConcept ? ('#' . $order->id) : '') }}</td>
            <td>{{ $order->created_at->format('d-m-Y') }}</td>
            @if($deliveryDate)
                <td>{{ $deliveryDate->format('d-m-Y') }}</td>
            @endif
            <td>{{ $order->paymentMethod ?: Translation::get('payment-method-not-chosen', 'invoice', 'niet gekozen') }}</td>
            @unless($hideShopDetails)
                <td>{{ $order->shippingMethod->name ?? Translation::get('shipping-method-not-chosen', 'invoice', 'niet gekozen') }}</td>
            @endunless
            @if($order->payment_due_at)
                <td>{{ $order->payment_due_at->format('d-m-Y') }}</td>
            @endif
        </tr>
    </table>

    @if(count($order->customOrderFields(true)))
        <table class="table-dates">
            <tr>
                @foreach ($order->customOrderFields(true) as $label => $value)
                    <th>{{ $label }}</th>
                @endforeach
            </tr>

            <tr>
                @foreach ($order->customOrderFields(true) as $label => $value)
                    <td>{{ $value }}</td>
                @endforeach
            </tr>
        </table>
    @endif

    @if($order->status == 'partially_paid')
        <table class="table-dates">
            <tr>
                <th>{{ Translation::get('amount-paid', 'invoice', 'Al betaald') }}</th>
                <th>{{ Translation::get('amount-to-pay', 'invoice', 'Nog te betalen') }}</th>
            </tr>

            <tr>
                <td>{{ CurrencyHelper::formatPriceForPDF($order->paidAmount) }}</td>
                <td>{{ CurrencyHelper::formatPriceForPDF($order->openAmount) }}</td>
            </tr>
        </table>
    @endif

    <div class="order">
        <h3>{{ Translation::get('order', 'invoice', 'Bestelling') }}</h3>

        <table>
            <tr>
                <th colspan="2">{{ Translation::get('product-name', 'invoice', 'Omschrijving') }}</th>
                <th class="numeric">{{ Translation::get('quantity', 'invoice', 'Aantal') }}</th>
                <th class="numeric">{{ Translation::get('total', 'invoice', 'Totaal') }}</th>
            </tr>

            @foreach ($order->orderProducts as $orderProduct)
                <tr>
                    <td colspan="2">
                        {{ $orderProduct->name }}
                        @if($orderProduct->product_extras)
                            @foreach($orderProduct->product_extras as $option)
                                <br>
                                <small>{{ $option['name'] }}: {{ $option['value'] }}</small>
                            @endforeach
                        @endif
                        @if($orderProduct->hidden_options && is_array($orderProduct->hidden_options))
                            @foreach($orderProduct->hidden_options as $key => $value)
                                @if(! str($value)->contains('base64'))
                                <br>
                                <small>{{ $key }}: {{ $value }}</small>
                                @endif
                            @endforeach
                        @endif
                    </td>

                    <td class="numeric">
                        {{ $orderProduct->quantity }}x
                    </td>

                    <td class="numeric">
                        @if ($isExVat)
                            {{ CurrencyHelper::formatPriceForPDF(\Dashed\DashedEcommerceCore\Classes\VatDisplay::exFromIncl((float) $orderProduct->price, $orderProduct->vat_rate ?? 21), 'EUR', true) }}
                        @else
                            {{ CurrencyHelper::formatPriceForPDF($orderProduct->price, 'EUR', true) }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    </div>

    <div class="order">
        <h2>{{ Translation::get('totals', 'invoice', 'Totalen') }}</h2>

        @if($hideShopDetails && ! $isExVat)
            <p class="total">{{ Translation::get('total-ex-vat-marketplace', 'invoice', 'Totaal excl. btw') . ': ' . CurrencyHelper::formatPriceForPDF($order->total - $order->btw, 'EUR', true) }}</p>
        @endif

        @if($order->vat_reverse_charge)
            <p class="total">
                {{ Translation::get('vat-shifted', 'invoice', 'BTW verlegd') . ': ' . CurrencyHelper::formatPriceForPDF(0, 'EUR', true) }}
            </p>

{{--            <p class="total">--}}
{{--                {{ Translation::get(--}}
{{--                    'vat-reverse-charge-note',--}}
{{--                    'invoice',--}}
{{--                    'BTW verlegd naar afnemer (artikel 44 en 196 EU btw-richtlijn)'--}}
{{--                ) }}--}}
{{--            </p>--}}
        @elseif((!$order->shippingMethod || !$order->shippingMethod->shippingZone->hide_vat_on_invoice))
            @if(count($order->vat_percentages ?? []) > 1)
                <table>
                    <tr>
                        <th colspan="2"></th>
                        <th class="numeric">{{ Translation::get('vat', 'invoice', 'BTW') }}</th>
                        <th class="numeric">{{ Translation::get('subtotal', 'invoice', 'Subtotaal') }}</th>
                    </tr>

                    @foreach($order->vat_percentages as $vatPercentage => $vatAmount)
                        <tr>
                            <td colspan="2"></td>
                            <td class="numeric">
                                {{ Translation::get('btw-percentage', 'invoice', 'BTW :percentage:%', 'text', [
                                    'percentage' => number_format($vatPercentage, 0),
                                ]) }}
                            </td>
                            <td class="numeric">{{ CurrencyHelper::formatPriceForPDF($vatAmount, 'EUR', true) }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            <p class="total">
                {{ Translation::get('vat', 'invoice', 'BTW') . (count($order->vat_percentages ?? []) == 1 ? ' ' . array_key_first($order->vat_percentages) . '%' : '') . ': ' . CurrencyHelper::formatPriceForPDF($order->btw, 'EUR', true) }}
            </p>
        @endif

        @if ($isExVat)
            <p class="total">{{ Translation::get('subtotal-ex-vat', 'invoice', 'Subtotaal ex BTW') . ': ' . CurrencyHelper::formatPriceForPDF($order->subtotal - $order->btw, 'EUR', true) }}</p>
        @elseif(! $hideShopDetails || $order->discount != 0.00)
            <p class="total">{{ ($hideShopDetails ? Translation::get('subtotal-marketplace', 'invoice', 'Subtotaal') : Translation::get('subtotal', 'invoice', 'Subtotal')) . ': ' . CurrencyHelper::formatPriceForPDF($order->subtotal, 'EUR', true) }}</p>
        @endif

        @if($order->discount != 0.00)
            <p class="total">{{ Translation::get('discount', 'invoice', 'Korting') . ': ' . CurrencyHelper::formatPriceForPDF($order->discount, 'EUR', true) }}</p>
        @endif

        @if ($isExVat)
            <p class="total"><b>{{ Translation::get('total-incl-vat', 'invoice', 'Totaal incl. BTW') . ': ' . CurrencyHelper::formatPriceForPDF($order->total, 'EUR', true) }}</b></p>
        @else
            <p class="total">{{ Translation::get('total', 'invoice', 'Totaal') . ': ' . CurrencyHelper::formatPriceForPDF($order->total, 'EUR', true) }}</p>
        @endif
    </div>

    @if ($order->note || $order->vat_reverse_charge)
        <table class="table-note">
            <tr>
                <th>{{ Translation::get('note', 'invoice', 'Opmerking') }}</th>
            </tr>

            <tr>
                <td>
                    @if($order->note)
                        {{ $order->note }}
                    @endif

                    @if($order->note && $order->vat_reverse_charge)
                        <br><br>
                    @endif

                    @if($order->vat_reverse_charge)
                        {{ Translation::get(
                            'vat-reverse-charge-note',
                            'invoice',
                            'BTW verlegd naar afnemer (artikel 44 en 196 EU btw-richtlijn)'
                        ) }}
                    @endif
                </td>
            </tr>
        </table>
    @endif

    <table class="table-details{{ $hideShopDetails ? ' table-sender' : '' }}">
        <tr>
            <td class="sender" colspan="3">
                <h2>{{ Translation::get('our-information', 'invoice', 'Onze gegevens') }}</h2>
            </td>
        </tr>

        <tr>
            <td class="sender">
                <p>
                    <b>{{ Customsetting::get('site_name') }}</b>
                </p>

                <p>{{ Customsetting::get('company_street') . ' ' . Customsetting::get('company_street_number') }}</p>
                <p>{{ Customsetting::get('company_postal_code') . ' ' . Customsetting::get('company_city') }}</p>

                <p>{{ Customsetting::get('company_country') }}</p>
            </td>

            <td class="sender">
                <p>
                    <b>{{ Translation::get('company-info', 'invoice', 'Bedrijfsgegevens') }}</b>
                </p>

                @if(Customsetting::get('company_kvk'))
                    <p>{{ Translation::get('kvk', 'invoice', 'KVK') }} {{ Customsetting::get('company_kvk') }}</p>
                @endif
                @if(Customsetting::get('company_btw'))
                    <p>{{ Translation::get('btw', 'invoice', 'BTW') }} {{ Customsetting::get('company_btw') }}</p>
                @endif
                @if(! $hideShopDetails && Customsetting::get('company_bank_number'))
                    <p>{{ Translation::get('bank-number', 'invoice', 'Bank') }} {{ Customsetting::get('company_bank_number') }}</p>
                @endif
            </td>

            <td class="sender">
                <p>
                    <b>{{ Translation::get('company-contact', 'invoice', 'Contact') }}</b>
                </p>

                <p>{{ Customsetting::get('site_to_email') }}</p>

                <p>{{ Customsetting::get('company_phone_number') }}</p>

                @if(! $hideShopDetails)
                    <p>{{ url('/') }}</p>
                @endif
            </td>
        </tr>
    </table>

    @if ($remainderQr && $remainderOutstanding > 0)
        <div style="margin-top: 20px; text-align: center;">
            <img src="{{ $remainderQr }}" alt="QR" style="width: 140px; height: 140px;" />
            <p style="font-size: 11px;">
                {{ Translation::get('invoice-qr-remainder-hint', 'invoice', 'Openstaand bij verzending: € :amount: - scan de QR-code om het actuele openstaande bedrag te betalen.', 'text', ['amount' => number_format($remainderOutstanding, 2, ',', '.')]) }}
            </p>
        </div>
    @endif
</x-dashed-ecommerce-core::invoices.master>
