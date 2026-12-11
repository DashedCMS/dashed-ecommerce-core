<?php

namespace Dashed\DashedEcommerceCore\Controllers\Api\PointOfSale;

use Carbon\Carbon;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Classes\Orders;
use Dashed\DashedEcommerceCore\Classes\OssVat;
use Dashed\DashedEcommerceCore\Models\POSCart;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedEcommerceCore\Models\OrderLog;
use Dashed\DashedEcommerceCore\Classes\POSHelper;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedEcommerceCore\Classes\VatDisplay;
use Dashed\DashedEcommerceCore\Classes\PinTerminal;
use Dashed\DashedEcommerceCore\Classes\ShippingVat;
use Dashed\DashedEcommerceCore\Models\DiscountCode;
use Dashed\DashedEcommerceCore\Models\OrderPayment;
use Dashed\DashedEcommerceCore\Models\OrderProduct;
use Dashed\DashedEcommerceCore\Classes\ShoppingCart;
use Dashed\DashedEcommerceCore\Mail\PaymentLinkMail;
use Dashed\DashedEcommerceCore\Models\PaymentMethod;
use Dashed\DashedEcommerceCore\Classes\PosCartExtras;
use Dashed\DashedEcommerceCore\Classes\PosLineExtras;
use Dashed\DashedEcommerceCore\Models\ShippingMethod;
use Dashed\DashedEcommerceCore\Classes\CurrencyHelper;
use Dashed\DashedEcommerceCore\Classes\ManualPaymentPin;
use Dashed\DashedEcommerceCore\Classes\ProformaOrderService;
use Dashed\DashedEcommerceCore\Services\OnAccount\OnAccountOverride;
use Dashed\DashedEcommerceCore\Services\Shipping\PosShippingAdvisor;
use Dashed\DashedEcommerceCore\Services\OrderReturn\FreeShippingReversal;

class PointOfSaleApiController extends Controller
{
    public function openCashRegister(Request $request)
    {
        $response = PinTerminal::openCashRegister();

        return response()->json($response, $response['success'] ? 200 : 400);
    }

    public function initialize(Request $request)
    {
        $data = $request->all();
        $userId = $data['userId'] ?? null;

        $posCart = POSCart::where('user_id', $userId)->where('status', 'active')->first();
        $products = [];

        if ($posCart) {
            $posIdentifier = $posCart->identifier;
            $products = $posCart->products ?? [];
        } else {
            $posIdentifier = uniqid();
            $posCart = new POSCart();
            $posCart->identifier = $posIdentifier;
            $posCart->user_id = $userId;
            $posCart->status = 'active';
            $posCart->save();
        }

        $isExVatInit = (bool) ($posCart->prices_ex_vat ?? false);
        $modeInit = $isExVatInit ? 'ex' : 'incl';

        foreach ($products ?? [] as $productKey => &$product) {
            if (! isset($product['customProduct']) || $product['customProduct'] == false) {
                $dbProduct = Product::find($product['id'] ?? 0);
                if (! $dbProduct) {
                    unset($products[$productKey]);

                    continue;
                }

                $product['image'] = $dbProduct->firstImage
                    ? (mediaHelper()->getSingleMedia($dbProduct->firstImage)->url ?? '')
                    : '';
                $product['name'] = $dbProduct->getTranslation('name', app()->getLocale());
                $product['singlePrice'] = (float) ($product['singlePrice'] ?? $dbProduct->currentPrice);
                $product['price'] = (float) ($product['price'] ?? ($product['singlePrice'] * (int) ($product['quantity'] ?? 1)));
                $product['priceFormatted'] = CurrencyHelper::formatPrice($product['price']);
                $product['vat_rate'] = $product['vat_rate'] ?? (float) ($dbProduct->vat_rate ?? $dbProduct->tax_rate ?? 21);
            }

            $lineDisplayInit = VatDisplay::formatLinePrice(
                (float) ($product['price'] ?? 0),
                $product['vat_rate'] ?? 21,
                $modeInit,
            );
            $product['priceFormattedPrimary'] = $lineDisplayInit['primary'];
            $product['priceFormattedSecondary'] = $lineDisplayInit['secondary'];
        }
        unset($product);

        $initTotals = $this->calculatePosCartTotals($posCart);
        $products = $this->applyEffectiveLinePrices($products, $initTotals['lines'] ?? [], $modeInit);

        $shippingMethods = PosShippingAdvisor::advise($posCart, (float) ($initTotals['subtotal'] ?? 0));

        $chosenShippingMethod = $posCart->shipping_method_id ? ShippingMethod::find($posCart->shipping_method_id) : null;

        return response()->json([
            'posIdentifier' => $posIdentifier ?? null,
            'isExVat' => $isExVatInit,
            'products' => array_reverse(array_values($products ?? [])),
            'shippingMethods' => $shippingMethods,
            'shippingMethodId' => $chosenShippingMethod->id ?? null,
            'shippingCosts' => $chosenShippingMethod
                ? CurrencyHelper::formatPrice(PosShippingAdvisor::costsFor($posCart, $chosenShippingMethod))
                : null,

            'customerUserId' => $posCart->customer_user_id,
            'firstName' => $posCart->first_name,
            'lastName' => $posCart->last_name,
            'phoneNumber' => $posCart->phone_number,
            'email' => $posCart->email,
            'street' => $posCart->street,
            'houseNr' => $posCart->house_nr,
            'zipCode' => $posCart->zip_code,
            'city' => $posCart->city,
            'country' => $posCart->country,
            'company' => $posCart->company,
            'btwId' => $posCart->btw_id,
            'invoiceStreet' => $posCart->invoice_street,
            'invoiceHouseNr' => $posCart->invoice_house_nr,
            'invoiceZipCode' => $posCart->invoice_zip_code,
            'invoiceCity' => $posCart->invoice_city,
            'invoiceCountry' => $posCart->invoice_country,
            'note' => $posCart->note,
            'discountCode' => $posCart->discount_code,
            'customFields' => $posCart->custom_fields,
            'lastOrder' => Order::thisSite()->where('order_origin', 'pos')->latest()->first(),
            'success' => true,
        ]);
    }

    public function retrieveCart(Request $request): JsonResponse
    {
        $data = $request->all();

        $cartInstance = $data['cartInstance'] ?? '';
        $posIdentifier = $data['posIdentifier'] ?? '';
        $discountCode = $data['discountCode'] ?? '';

        return response()->json(
            $this->updateCart($cartInstance, $posIdentifier, $discountCode)
        );
    }

    public function updateCart(string $cartInstance, string $posIdentifier, ?string $discountCode = null): array
    {
        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        if (! $posCart) {
            return [
                'success' => false,
                'message' => 'POS cart niet gevonden',
            ];
        }

        // Een nieuw aangeboden kortingscode (vanuit de query-string of de
        // search-as-code-flow) wordt via applyDiscountCode toegevoegd aan de
        // applied_discount_codes lijst. Cumulatieregel (max 1 procentueel +
        // meerdere vast) en duplicaat-check zit daarin. Mislukt het, dan val
        // we terug op alleen de bestaande applied codes.
        if ($discountCode !== null && trim((string) $discountCode) !== '') {
            $posCart->applyDiscountCode((string) $discountCode);
            $posCart->refresh();
        }

        $discountCodeRecords = $posCart->appliedDiscountCodeRecords();
        $discountCodeString = (string) ($posCart->discount_code ?? ($discountCodeRecords->first()->code ?? ''));

        $totals = $this->calculatePosCartTotals($posCart, $discountCodeRecords);

        $chosenShippingMethod = $posCart->shipping_method_id ? ShippingMethod::find($posCart->shipping_method_id) : null;
        $shippingCosts = $chosenShippingMethod
            ? PosShippingAdvisor::costsFor($posCart, $chosenShippingMethod)
            : 0.0;

        $giftCardsTotal = (float) ($totals['giftCardsTotal'] ?? 0);
        $totalUnformatted = round(max(0, (float) $totals['subtotal'] + (float) $shippingCosts - $giftCardsTotal), 2);

        $isExVat = (bool) ($posCart->prices_ex_vat ?? false);
        $mode = $isExVat ? 'ex' : 'incl';

        $giftCardsVat = (float) ($totals['giftCardsVat'] ?? 0);

        $vatPercentages = $this->applyGiftCardVat((array) ($totals['vatPercentages'] ?? []), $giftCardsVat);
        foreach ($vatPercentages as $key => $value) {
            $vatPercentages[$key] = CurrencyHelper::formatPrice((float) $value);
        }

        $subtotalIncl = (float) ($totals['subtotal'] ?? 0);
        $vatTotal = (float) ($totals['vat'] ?? 0);
        $subtotalEx = $subtotalIncl - $vatTotal;
        $vatTotal = round($vatTotal - $giftCardsVat, 2);

        $products = $posCart->products ?? [];
        $lineExtras = new PosLineExtras();
        foreach ($products as &$product) {
            $product = array_merge($product, $lineExtras->linePayload($product, $mode));
            $lineDisplay = VatDisplay::formatLinePrice(
                (float) ($product['price'] ?? 0),
                $product['vat_rate'] ?? 21,
                $mode,
            );
            $product['priceFormattedPrimary'] = $lineDisplay['primary'];
            $product['priceFormattedSecondary'] = $lineDisplay['secondary'];
        }
        unset($product);

        $products = $this->applyEffectiveLinePrices($products, $totals['lines'] ?? [], $mode);

        $paymentMethods = ShoppingCart::getPaymentMethods('pos');
        foreach ($paymentMethods as &$paymentMethod) {
            $paymentMethod['fullName'] = $paymentMethod->getTranslation('name', app()->getLocale());
            $paymentMethod['image'] = $paymentMethod['image']
                ? (mediaHelper()->getSingleMedia($paymentMethod['image'], ['widen' => 300])->url ?? '')
                : '';
        }

        $shippingMethods = PosShippingAdvisor::advise($posCart, (float) ($totals['subtotal'] ?? 0));

        return [
            'products' => array_reverse(array_values($products)),
            'discountCode' => $discountCodeString ?: null,
            'activeDiscountCode' => $discountCodeString ?: null,

            'discount' => CurrencyHelper::formatPrice((float) ($totals['discount'] ?? 0)),
            'vat' => CurrencyHelper::formatPrice($vatTotal),
            'vatPercentages' => $vatPercentages,

            'isExVat' => $isExVat,
            'subTotal' => $isExVat
                ? CurrencyHelper::formatPrice($subtotalEx)
                : CurrencyHelper::formatPrice($subtotalIncl),
            'subTotalIncl' => CurrencyHelper::formatPrice($subtotalIncl),
            'subTotalEx' => CurrencyHelper::formatPrice($subtotalEx),
            'total' => CurrencyHelper::formatPrice($totalUnformatted),
            'totalUnformatted' => $totalUnformatted,

            'paymentMethods' => $paymentMethods,
            'shippingMethods' => $shippingMethods,
            'shippingMethodId' => $chosenShippingMethod->id ?? null,
            'shippingCosts' => CurrencyHelper::formatPrice($shippingCosts),
            'shippingCostsUnformatted' => $shippingCosts,

            'discountCodes' => array_map(function ($line) {
                $type = (string) ($line['type'] ?? 'amount');
                $value = $type === 'percentage'
                    ? rtrim(rtrim(number_format((float) ($line['discount_percentage'] ?? 0), 2, ',', '.'), '0'), ',').'%'
                    : '€'.number_format((float) ($line['discount_amount'] ?? 0), 2, ',', '.');

                return [
                    'code' => $line['code'] ?? '',
                    'discount_code_id' => $line['discount_code_id'] ?? 0,
                    'type' => $type,
                    'discount_percentage' => $line['discount_percentage'] ?? 0,
                    'discount_amount' => $line['discount_amount'] ?? 0,
                    'applied_amount' => $line['applied_amount'] ?? 0,
                    'appliedAmountFormatted' => CurrencyHelper::formatPrice((float) ($line['applied_amount'] ?? 0)),
                    'valueLabel' => $value,
                ];
            }, $totals['discountCodes'] ?? []),

            'giftCards' => array_map(function ($line) {
                return [
                    'code' => $line['code'] ?? '',
                    'discount_code_id' => $line['discount_code_id'] ?? 0,
                    'balance' => $line['balance'] ?? 0,
                    'balanceFormatted' => CurrencyHelper::formatPrice((float) ($line['balance'] ?? 0)),
                    'redeemed' => $line['redeemed'] ?? 0,
                    'redeemedFormatted' => CurrencyHelper::formatPrice((float) ($line['redeemed'] ?? 0)),
                ];
            }, $totals['giftCards'] ?? []),
            'giftCardsTotal' => CurrencyHelper::formatPrice((float) ($totals['giftCardsTotal'] ?? 0)),
            'giftCardsTotalUnformatted' => (float) ($totals['giftCardsTotal'] ?? 0),

            // Klant-/adresgegevens zodat de app het klantformulier kan voorvullen.
            'customerUserId' => $posCart->customer_user_id,
            'firstName' => $posCart->first_name,
            'lastName' => $posCart->last_name,
            'phoneNumber' => $posCart->phone_number,
            'email' => $posCart->email,
            'street' => $posCart->street,
            'houseNr' => $posCart->house_nr,
            'zipCode' => $posCart->zip_code,
            'city' => $posCart->city,
            'country' => $posCart->country,
            'company' => $posCart->company,
            'btwId' => $posCart->btw_id,
            'invoiceStreet' => $posCart->invoice_street,
            'invoiceHouseNr' => $posCart->invoice_house_nr,
            'invoiceZipCode' => $posCart->invoice_zip_code,
            'invoiceCity' => $posCart->invoice_city,
            'invoiceCountry' => $posCart->invoice_country,
            'note' => $posCart->note,

            'success' => true,
        ];
    }

    public function printReceipt(Request $request)
    {
        $data = $request->all();

        $orderId = $data['orderId'] ?? null;
        $isCopy = $data['isCopy'] ?? false;

        $order = Order::thisSite()->find($orderId);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Bestelling niet gevonden',
            ], 404);
        }

        $order->printReceipt($isCopy);

        return response()->json(['success' => true]);
    }

    public function sendInvoice(Request $request)
    {
        $data = $request->all();
        $orderId = $data['orderId'] ?? null;

        $order = Order::thisSite()->find($orderId);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Bestelling niet gevonden',
            ], 404);
        } elseif (! $order->email) {
            return response()->json([
                'success' => false,
                'message' => 'Geen e-mailadres gekoppeld aan de bestelling',
            ], 404);
        }

        Orders::sendNotification($order, $order->email, auth()->user());

        return response()->json(['success' => true]);
    }

    public function sendPaymentLink(Request $request)
    {
        $data = $request->all();
        $orderId = $data['orderId'] ?? null;

        $order = Order::thisSite()->find($orderId);

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Bestelling niet gevonden',
            ], 404);
        }

        if (! $order->email) {
            return response()->json([
                'success' => false,
                'message' => 'Geen e-mailadres gekoppeld aan de bestelling',
            ], 404);
        }

        $outstanding = $order->outstandingAmount();

        if ($outstanding <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Er staat geen bedrag meer open voor deze bestelling',
            ], 422);
        }

        $paymentUrl = url('/pay/order/' . $order->hash . '/remainder');

        Mail::to($order->email)->send(new PaymentLinkMail($order, (float) $outstanding, $paymentUrl));

        return response()->json(['success' => true]);
    }

    public function searchProducts(Request $request)
    {
        $data = $request->all();
        $search = str($data['search'] ?? null)->trim()->toString();

        // Bewust geen eigen select: de prijs komt uit priceForUser(), en die
        // leest current_price. Met een smalle kolomlijst gaf dit endpoint een
        // prijs van nul terug.
        $products = Product::handOrderShowable()
            ->search($search)
            ->limit(25)
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->getTranslation('name', app()->getLocale()),
                    'image' => $product->firstImage ? (mediaHelper()->getSingleMedia($product->firstImage)->url ?? '') : '',
                    'currentPrice' => $product->currentPrice,
                    'currentPriceFormatted' => CurrencyHelper::formatPrice($product->currentPrice),
                ];
            })
            ->toArray();

        return response()->json([
            'products' => $products ?? [],
            'success' => true,
        ]);
    }

    public function insertOrderInPOSCart(Request $request)
    {
        $data = $request->all();

        $order = $data['order'] ?? null;
        $posIdentifier = $data['posIdentifier'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        $posCart->products = [
            [
                'id' => null,
                'name' => 'Bestelling '.$order['invoiceId'],
                'price' => $order['total'],
                'quantity' => 1,
                'singlePrice' => $order['total'],
                'priceFormatted' => CurrencyHelper::formatPrice($order['total']),
                'customProduct' => true,
                'vatPercentage' => 0,
                'product' => null,
                'identifier' => Str::random(),
                'customId' => 'custom-'.rand(1, 10000000),
                'extra' => [],
            ],
        ];
        $posCart->save();

        return response()->json(['success' => true]);
    }

    public function addCustomProduct(Request $request)
    {
        $data = $request->all();

        $posIdentifier = $data['posIdentifier'] ?? null;
        $name = trim($data['name'] ?? '');
        $quantity = max(1, (int) ($data['quantity'] ?? 1));
        $price = (float) ($data['price'] ?? 0);
        $vatRate = (float) ($data['vat_rate'] ?? 21);

        if (! $name) {
            return response()->json(['success' => false, 'message' => 'Productnaam is verplicht'], 422);
        }

        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Winkelwagen niet gevonden'], 404);
        }

        // Cart rows always hold incl-VAT. If the cashier entered ex-VAT, convert up.
        $singlePriceIncl = $posCart->prices_ex_vat
            ? $price * (1 + max(0.0, $vatRate) / 100)
            : $price;

        $product = [
            'id' => null,
            'product' => null,
            'name' => $name,
            'quantity' => $quantity,
            'singlePrice' => $singlePriceIncl,
            'price' => $singlePriceIncl * $quantity,
            'priceFormatted' => CurrencyHelper::formatPrice($singlePriceIncl * $quantity),
            'vat_rate' => $vatRate,
            'customProduct' => true,
            'isCustomPrice' => true,
            'extra' => [],
            'identifier' => Str::random(),
            'customId' => 'custom-'.rand(1, 10000000),
        ];

        $products = $posCart->products ?? [];
        $products[] = $product;
        $posCart->products = array_values($products);
        $posCart->save();

        return response()->json([
            'success' => true,
            'product' => $product,
            'products' => array_reverse($posCart->products),
        ]);
    }

    public function addProduct(Request $request)
    {
        $data = $request->all();

        $productId = $data['productId'] ?? null;
        $posIdentifier = $data['posIdentifier'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        $selectedProduct = Product::handOrderShowable()->find($productId);

        if ($selectedProduct) {
            $products = $this->addProductToCart($posCart, $selectedProduct);

            return response()->json([
                'products' => array_reverse($products ?? []),
                ...$this->addedLineInfo($products),
                'success' => true,
            ]);
        }

        return response()->json([
            'products' => array_reverse($posCart?->products ?? []),
            'message' => 'Product niet gevonden',
            'success' => false,
        ], 404);
    }

    public function addProductToCart(POSCart $POSCart, Product $selectedProduct): array
    {
        $productAlreadyInCart = false;
        $customerUser = $POSCart->customer_user_id ? User::find($POSCart->customer_user_id) : null;
        $unitPrice = (float) $selectedProduct->priceForUser($customerUser);

        $products = $POSCart->products ?? [];
        foreach ($products as &$product) {
            // Een regel met gekozen extra's is een eigen samenstelling: een
            // nieuw exemplaar komt op een eigen regel.
            if (! $productAlreadyInCart && ($product['id'] ?? null) == $selectedProduct->id && ! self::lineHasExtras($product)) {
                $productAlreadyInCart = true;
                $this->lastAddedIdentifier = $product['identifier'] ?? null;

                $product['quantity'] = (int) ($product['quantity'] ?? 0) + 1;

                $single = (float) ($product['singlePrice'] ?? $unitPrice);
                $product['singlePrice'] = $single;
                $product['price'] = $single * (int) $product['quantity'];
                $product['priceFormatted'] = CurrencyHelper::formatPrice($product['price']);
            }
        }

        unset($product);

        if (! $productAlreadyInCart) {
            $this->lastAddedIdentifier = Str::random();
            $products[] = [
                'id' => $selectedProduct->id,
                'identifier' => $this->lastAddedIdentifier,
                'name' => $selectedProduct->getTranslation('name', app()->getLocale()),
                'image' => mediaHelper()->getSingleMedia($selectedProduct->firstImage, ['widen' => 300])->url ?? '',
                'quantity' => 1,
                'singlePrice' => $unitPrice,
                'price' => $unitPrice,
                'priceFormatted' => CurrencyHelper::formatPrice($unitPrice),
                'vat_rate' => (float) ($selectedProduct->vat_rate ?? $selectedProduct->tax_rate ?? 21),
                'extra' => [],
            ];
        }

        $POSCart->products = array_values($products);
        $POSCart->save();

        return $products;
    }

    public function selectProduct(Request $request)
    {
        $data = $request->all();

        $productSearchQuery = $data['productSearchQuery'] ?? null;
        $posIdentifier = $data['posIdentifier'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        $selectedProduct = Product::handOrderShowable()
            ->where('name', $productSearchQuery)
            ->orWhere('sku', $productSearchQuery)
            ->orWhere('ean', $productSearchQuery)
            ->first();

        if (! $selectedProduct) {
            $discountCode = DiscountCode::usable()->where('code', $productSearchQuery)->first();

            if ($discountCode) {
                $result = $posCart->applyDiscountCode($discountCode->code);

                return response()->json([
                    'products' => array_reverse($posCart->products ?? []),
                    'message' => $result['message'] ?? ($result['success'] ? 'Korting toegepast' : 'Korting niet toegepast'),
                    'discountCode' => $result['success'] ? $discountCode->code : null,
                    'success' => (bool) ($result['success'] ?? false),
                ]);
            }

            if (str($productSearchQuery)->startsWith('order-')) {
                $orderId = str($productSearchQuery)->replace('order-', '');
                $order = Order::thisSite()->find($orderId);
                if ($order) {
                    return response()->json([
                        'products' => array_reverse($posCart->products ?? []),
                        'success' => true,
                        'message' => 'Bestelling gevonden',
                        'order' => self::orderResponse($order),
                    ]);
                }
            }

            return response()->json([
                'products' => array_reverse($posCart->products ?? []),
                'message' => 'Product niet gevonden',
                'success' => false,
            ], 404);
        }

        $products = $this->addProductToCart($posCart, $selectedProduct);

        return response()->json([
            'products' => array_reverse($products ?? []),
            ...$this->addedLineInfo($products),
            'success' => true,
        ]);
    }

    public function changeQuantity(Request $request)
    {
        $data = $request->all();

        $productIdentifier = $data['productIdentifier'] ?? null;
        $quantity = (int) ($data['quantity'] ?? 0);
        $posIdentifier = $data['posIdentifier'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();
        $products = $posCart->products ?? [];

        if ($quantity < 1) {
            $products = collect($products)
                ->reject(fn ($product) => ($product['identifier'] ?? null) === $productIdentifier)
                ->values()
                ->toArray();
        } else {
            foreach ($products as &$product) {
                if (($product['identifier'] ?? null) == $productIdentifier) {
                    $product['quantity'] = $quantity;

                    $single = (float) ($product['singlePrice'] ?? 0);
                    $product['price'] = $single * $quantity;
                    $product['priceFormatted'] = CurrencyHelper::formatPrice($product['price']);
                }
            }
        }

        $posCart->products = array_values($products);
        $posCart->save();

        return response()->json([
            'products' => array_reverse($products ?? []),
            'success' => true,
        ]);
    }

    /**
     * Prijs van één winkelwagenregel aanpassen ("Prijs aanpassen", zoals de
     * CMS-kassa). De cart bewaart altijd incl-BTW eenheidsprijzen; is de kassa
     * in ex-BTW-modus, dan wordt de ingevoerde ex-prijs omgerekend naar incl.
     * Zet `isCustomPrice` zodat klant-/prijsgroep-overrides deze regel niet meer
     * overschrijven. Spiegelt POSPage::submitChangeProductForm().
     */
    public function changeProductPrice(Request $request)
    {
        $data = $request->validate([
            'posIdentifier' => ['required', 'string'],
            'productIdentifier' => ['required', 'string'],
            'singlePrice' => ['required', 'numeric'],
        ]);

        $posCart = POSCart::where('identifier', $data['posIdentifier'])->first();
        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Winkelwagen niet gevonden'], 404);
        }

        $found = false;
        $products = $posCart->products ?? [];
        foreach ($products as &$product) {
            if (($product['identifier'] ?? null) === $data['productIdentifier']) {
                $found = true;
                $qty = max(1, (int) ($product['quantity'] ?? 1));
                $enteredSingle = (float) $data['singlePrice'];
                $vatRate = (float) ($product['vat_rate'] ?? 21);

                $singleIncl = $posCart->prices_ex_vat
                    ? $enteredSingle * (1 + max(0.0, $vatRate) / 100)
                    : $enteredSingle;

                $product['singlePrice'] = $singleIncl;
                $product['price'] = $singleIncl * $qty;
                $product['priceFormatted'] = CurrencyHelper::formatPrice($product['price']);
                $product['isCustomPrice'] = true;
            }
        }
        unset($product);

        if (! $found) {
            return response()->json(['success' => false, 'message' => 'Regel niet gevonden'], 404);
        }

        $posCart->products = array_values($products);
        $posCart->save();

        return response()->json([
            'products' => array_reverse($posCart->products),
            'success' => true,
        ]);
    }

    /** Regel die addProductToCart() als laatste aanvulde of toevoegde. */
    protected ?string $lastAddedIdentifier = null;

    protected static function lineHasExtras(array $product): bool
    {
        return PosCartExtras::selections((array) ($product['extra'] ?? [])) !== []
            || PosCartExtras::textInputs($product) !== [];
    }

    /**
     * Welke regel er net bij kwam en of de kassa meteen de opties moet
     * vragen (het product heeft verplichte extra's die nog open staan).
     */
    protected function addedLineInfo(array $products): array
    {
        $line = collect($products)->first(fn ($p) => ($p['identifier'] ?? null) === $this->lastAddedIdentifier);
        $payload = $line ? (new PosLineExtras())->linePayload($line) : null;

        return [
            'addedIdentifier' => $this->lastAddedIdentifier,
            'hasExtrasAvailable' => (bool) ($payload['has_extras_available'] ?? false),
            'needsExtras' => (bool) ($payload['has_required_extras_missing'] ?? false),
        ];
    }

    /**
     * De product-extra's die de kassa voor een product kan kiezen.
     * Soorten en prijzen: zie PosLineExtras. Prijzen zijn incl. btw.
     *
     * Request: { productId }
     * Response: { success, extras: [{ id, name, type, kind: select|multi|text,
     *            required, price (alleen bij text), options: [{ id, name, price }] }] }
     */
    public function getProductExtras(Request $request): JsonResponse
    {
        $product = is_numeric($request->input('productId'))
            ? Product::find((int) $request->input('productId'))
            : null;

        if (! $product) {
            return response()->json(['success' => false, 'message' => 'Product niet gevonden'], 404);
        }

        return response()->json([
            'success' => true,
            'extras' => (new PosLineExtras())->describe($product),
        ]);
    }

    /**
     * Extra's van één kassaregel zetten (vervangt de hele keuze).
     *
     * Request: { posIdentifier, productIdentifier,
     *            extras: { extraId: optionId | [optionId, ...] },
     *            inputs: { extraId: tekst },
     *            prices: { optionId | "input-{extraId}": prijs incl. btw per stuk | null } }
     * Een ontbrekende of lege prijs = de prijs uit de database; prijzen zijn
     * altijd incl. btw, ook als de kassa ex btw toont.
     */
    public function updateProductExtras(Request $request): JsonResponse
    {
        $data = $request->validate([
            'posIdentifier' => ['required', 'string'],
            'productIdentifier' => ['required', 'string'],
            'extras' => ['nullable', 'array'],
            'inputs' => ['nullable', 'array'],
            'prices' => ['nullable', 'array'],
        ]);

        $posCart = POSCart::where('identifier', $data['posIdentifier'])->first();
        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Winkelwagen niet gevonden'], 404);
        }

        $products = $posCart->products ?? [];
        $index = collect($products)->search(fn ($p) => ($p['identifier'] ?? null) === $data['productIdentifier']);
        if ($index === false) {
            return response()->json(['success' => false, 'message' => 'Regel niet gevonden'], 404);
        }

        $line = $products[$index];
        $lineExtras = new PosLineExtras();
        $available = ! empty($line['customProduct']) ? collect() : $lineExtras->available($lineExtras->product($line['id'] ?? null));

        if ($available->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Dit product heeft geen opties'], 422);
        }

        $fail = fn (string $message) => response()->json(['success' => false, 'message' => $message], 422);

        $extra = [];
        $inputs = [];
        $priceKeys = [];

        foreach ((array) ($data['extras'] ?? []) as $extraId => $value) {
            $productExtra = $available->get((int) $extraId);
            $kind = $productExtra ? PosLineExtras::kindFor($productExtra->type) : null;
            if (! $productExtra || $kind === 'text') {
                return $fail('Onbekende optie voor dit product');
            }

            $optionIds = collect(is_array($value) ? $value : [$value])
                ->filter(fn ($id) => $id !== null && $id !== '' && $id !== false)
                ->values();

            if ($optionIds->contains(fn ($id) => ! is_numeric($id) || ! $productExtra->productExtraOptions->contains('id', (int) $id))) {
                return $fail('Kies een geldige optie voor ' . $productExtra->name);
            }

            $optionIds = $optionIds->map(fn ($id) => (int) $id)->unique()->values()->all();
            if ($kind === 'select' && count($optionIds) > 1) {
                return $fail('Kies één optie voor ' . $productExtra->name);
            }

            if ($optionIds) {
                $extra[(int) $extraId] = count($optionIds) === 1 ? $optionIds[0] : $optionIds;
                foreach ($optionIds as $optionId) {
                    $priceKeys[] = (string) $optionId;
                }
            }
        }

        foreach ((array) ($data['inputs'] ?? []) as $extraId => $value) {
            $productExtra = $available->get((int) $extraId);
            if (! $productExtra || PosLineExtras::kindFor($productExtra->type) !== 'text') {
                return $fail('Onbekend invulveld voor dit product');
            }

            $value = is_scalar($value) ? trim((string) $value) : '';
            $error = $productExtra->textValueError($value);
            if ($error === 'min') {
                return $fail($productExtra->name . ' moet minimaal ' . $productExtra->min_length . ' tekens hebben');
            }
            if ($error === 'max') {
                return $fail($productExtra->name . ' mag maximaal ' . $productExtra->max_length . ' tekens hebben');
            }

            if ($value !== '') {
                $inputs[(int) $extraId] = $value;
                $priceKeys[] = 'input-' . (int) $extraId;
            }
        }

        foreach ($available as $productExtra) {
            if (! $productExtra->required) {
                continue;
            }

            $filled = PosLineExtras::kindFor($productExtra->type) === 'text'
                ? isset($inputs[$productExtra->id])
                : isset($extra[$productExtra->id]);

            if (! $filled) {
                return $fail(PosLineExtras::kindFor($productExtra->type) === 'text'
                    ? 'Vul ' . $productExtra->name . ' in'
                    : 'Kies een optie voor ' . $productExtra->name);
            }
        }

        $prices = [];
        foreach ((array) ($data['prices'] ?? []) as $key => $price) {
            $key = (string) $key;
            if ($price === null || $price === '' || ! in_array($key, $priceKeys, true)) {
                continue;
            }
            if (! is_numeric($price) || (float) $price < 0) {
                return $fail('Ongeldige prijs voor een optie');
            }

            $prices[$key] = round((float) $price, 2);
        }

        $line['extra'] = $extra;
        $line['extra_inputs'] = $inputs;
        $line['extra_prices'] = $prices;

        // Teksten van een oudere "wagen naar kassa" stonden in options.options;
        // vanaf nu alleen nog in extra_inputs.
        if (isset($line['options']['options']) && is_array($line['options']['options'])) {
            foreach (array_keys($line['options']['options']) as $key) {
                if (str_starts_with((string) $key, 'product-extra-input-')) {
                    unset($line['options']['options'][$key]);
                }
            }
        }

        $products[$index] = $line;
        $posCart->products = array_values($products);
        $posCart->save();

        $mode = $posCart->prices_ex_vat ? 'ex' : 'incl';

        return response()->json([
            'products' => array_reverse(array_map(
                fn (array $p) => array_merge($p, $lineExtras->linePayload($p, $mode)),
                $posCart->products,
            )),
            'success' => true,
        ]);
    }

    public function clearProducts(Request $request)
    {
        $data = $request->all();
        $posIdentifier = $data['posIdentifier'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();
        $posCart->products = [];
        $posCart->save();

        return response()->json([
            'products' => [],
            'success' => true,
        ]);
    }

    public function removeDiscount(Request $request)
    {
        $data = $request->all();
        $posIdentifier = $data['posIdentifier'] ?? null;
        $code = $data['code'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Kassabon niet gevonden.'], 422);
        }

        if ($code) {
            if (! $posCart->removeDiscountCode((string) $code)) {
                return response()->json(['success' => false, 'message' => 'Kortingscode staat niet (meer) op deze bon.'], 422);
            }
        } else {
            $posCart->discount_code = '';
            $posCart->applied_discount_codes = null;
            $posCart->save();
        }

        return response()->json(['success' => true]);
    }

    /**
     * Cadeaubon toepassen (zoals de CMS-kassa). Cadeaubonnen lopen bewust NIET
     * via de kortingscode-route (die weigert giftcards), maar via
     * POSCart::applyGiftcard — dezelfde methode als Filament gebruikt.
     */
    public function applyGiftCard(Request $request)
    {
        $data = $request->validate([
            'posIdentifier' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        $posCart = POSCart::where('identifier', $data['posIdentifier'])->first();
        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Winkelwagen niet gevonden'], 404);
        }

        $result = $posCart->applyGiftcard((string) $data['code']);

        return response()->json([
            'success' => (bool) ($result['success'] ?? false),
            'message' => $result['message'] ?? null,
            'amount' => $result['amount'] ?? 0,
        ], ($result['success'] ?? false) ? 200 : 422);
    }

    /**
     * Toegepaste cadeaubon verwijderen (spiegelt POSPage::removeGiftCardCode /
     * POSCart::removeGiftcard).
     */
    public function removeGiftCard(Request $request)
    {
        $data = $request->validate([
            'posIdentifier' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        $posCart = POSCart::where('identifier', $data['posIdentifier'])->first();
        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Winkelwagen niet gevonden'], 404);
        }

        $removed = $posCart->removeGiftcard((string) $data['code']);

        return response()->json(['success' => $removed]);
    }

    /**
     * Proforma opslaan & mailen (zoals de CMS-kassa, achter de instelling
     * `pos_allow_proforma`). De klant krijgt een link om de bestelling zelf af
     * te ronden. Spiegelt POSPage::sendProformaAction() → ProformaOrderService.
     */
    public function sendProforma(Request $request)
    {
        if (! (bool) Customsetting::get('pos_allow_proforma', null, false)) {
            return response()->json(['success' => false, 'message' => 'Proforma staat niet aan voor deze winkel.'], 422);
        }

        $data = $request->validate([
            'posIdentifier' => ['required', 'string'],
            'email' => ['required', 'email'],
            'allowShipping' => ['sometimes', 'boolean'],
        ]);

        $posCart = POSCart::where('identifier', $data['posIdentifier'])->first();
        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Winkelwagen niet gevonden'], 404);
        }

        if (empty($posCart->products ?? [])) {
            return response()->json(['success' => false, 'message' => 'Geen producten in de winkelwagen'], 422);
        }

        $posCart->email = $data['email'];
        $posCart->save();

        ProformaOrderService::createAndSend(
            $posCart,
            auth()->user(),
            (bool) ($data['allowShipping'] ?? false),
        );

        $posCart->refresh();
        $posCart->loaded_concept_order_id = null;
        $posCart->save();

        return response()->json([
            'success' => true,
            'message' => 'Proforma opgeslagen en gemaild naar '.$data['email'],
        ]);
    }

    /**
     * Korting toepassen met type-keuze (zoals de CMS-kassa): percentage, vast
     * bedrag of een bestaande kortingscode. Bij percentage/bedrag wordt — net als
     * in Filament — een tijdelijke kortingscode (30 min) aangemaakt en toegepast.
     */
    public function applyCustomDiscount(Request $request)
    {
        $data = $request->validate([
            'posIdentifier' => ['required', 'string'],
            'type' => ['required', \Illuminate\Validation\Rule::in(['percentage', 'amount', 'discountCode'])],
            'value' => ['nullable', 'numeric', 'min:0'],
            'code' => ['nullable', 'string'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $posCart = POSCart::where('identifier', $data['posIdentifier'])->where('status', 'active')->first();
        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Geen actieve kassa gevonden.'], 422);
        }
        if (! ($posCart->products ?? [])) {
            return response()->json(['success' => false, 'message' => 'Geen producten in winkelmand.'], 422);
        }

        if ($data['type'] === 'discountCode') {
            $code = $data['code'] ?? null;
            $discountCode = $code
                ? DiscountCode::where('code', $code)->orWhere('id', is_numeric($code) ? (int) $code : 0)->first()
                : null;
            if (! $discountCode) {
                return response()->json(['success' => false, 'message' => 'Kortingscode niet gevonden.'], 422);
            }
        } else {
            if (! isset($data['value'])) {
                return response()->json(['success' => false, 'message' => 'Vul een waarde in.'], 422);
            }
            if ($data['type'] === 'percentage' && $data['value'] > 100) {
                return response()->json(['success' => false, 'message' => 'Percentage mag niet boven 100 liggen.'], 422);
            }

            $discountCode = new DiscountCode();
            $discountCode->site_ids = [\Dashed\DashedCore\Classes\Sites::getActive()];
            $discountCode->name = 'Point of Sale discount';
            $discountCode->note = $data['note'] ?? '';
            $discountCode->code = strtoupper(Str::random(5) . '-' . Str::random(5) . '-' . Str::random(5) . '-' . Str::random(5));
            $discountCode->type = $data['type'];
            $discountCode->{'discount_' . $data['type']} = $data['value'];
            $discountCode->start_date = Carbon::now();
            $discountCode->end_date = Carbon::now()->addMinutes(30);
            $discountCode->limit_use_per_customer = 1;
            $discountCode->use_stock = 1;
            $discountCode->stock = 1;
            $discountCode->save();
        }

        $result = $posCart->applyDiscountCode($discountCode->code);

        if (! ($result['success'] ?? false)) {
            return response()->json(['success' => false, 'message' => $result['message'] ?? 'Korting niet toegepast.'], 422);
        }

        return response()->json(['success' => true, 'message' => $result['message'] ?? 'Korting toegepast.']);
    }

    public function selectPaymentMethod(Request $request)
    {
        $data = $request->all();

        $posIdentifier = $data['posIdentifier'] ?? null;
        $order = $data['order'] ?? null;
        if ($order) {
            $order = Order::thisSite()->find($order['id']);
        }

        $cartInstance = $data['cartInstance'] ?? null;
        $orderOrigin = $data['orderOrigin'] ?? null;
        $paymentMethodId = $data['paymentMethodId'] ?? null;
        $userId = $data['userId'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        if (! $order) {
            $response = $this->createOrder($cartInstance, $posCart, $paymentMethodId, $orderOrigin, $userId);
        }

        if ($order || ($response['success'] ?? false)) {
            $paymentMethod = PaymentMethod::find($paymentMethodId);

            if (! $order) {
                $order = $response['order'];
            }

            $suggestedCashPaymentAmounts = $this->getPaymentOptions($order->total);

            $isPinTerminalPayment = (bool) ($paymentMethod?->pinTerminal);
            $postPay = (bool) ($paymentMethod?->postpay);

            // Cadeaubon-only / zero-total: createOrder heeft de bestelling al
            // op 'paid' gezet via POSHelper::finishPaidOrder. We sturen
            // dezelfde response-shape terug, zonder paymentMethod-block,
            // zodat de frontend gelijk de bevestiging-popup kan tonen.
            $alreadyPaid = $order->status === 'paid';

            if ($postPay && ! $alreadyPaid) {
                POSHelper::finishPaidOrder($order, $posCart, 'waiting_for_confirmation', 'unhandled');
            }

            return response()->json([
                'success' => true,
                'order' => $order,
                'suggestedCashPaymentAmounts' => $suggestedCashPaymentAmounts,
                'paymentMethod' => $paymentMethod ? [
                    'id' => $paymentMethod->id,
                    'name' => $paymentMethod->getTranslation('name', app()->getLocale()),
                    'image' => $paymentMethod->image ? (mediaHelper()->getSingleMedia($paymentMethod->image, ['widen' => 300])->url ?? '') : '',
                    'isCashPayment' => $paymentMethod->is_cash_payment,
                ] : null,
                'isPinTerminalPayment' => $isPinTerminalPayment,
                'postPay' => $postPay,
                'alreadyPaid' => $alreadyPaid,
                'orderUrl' => route('filament.dashed.resources.orders.view', ['record' => $order->id]),
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $response['message'] ?? 'Er ging iets mis bij het aanmaken van de bestelling',
        ], 500);
    }

    public function selectShippingMethod(Request $request)
    {
        $data = $request->all();

        $posIdentifier = $data['posIdentifier'] ?? null;
        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        $shippingMethod = ShippingMethod::find($data['shippingMethodId']);

        if (! $shippingMethod) {
            return response()->json([
                'success' => false,
                'message' => 'Verzendmethode niet gevonden',
            ], 500);
        }

        $posCart->shipping_method_id = $shippingMethod->id;
        $posCart->save();

        return response()->json([
            'success' => true,
            'shippingMethodId' => $shippingMethod->id,
            'shippingCosts' => CurrencyHelper::formatPrice(PosShippingAdvisor::costsFor($posCart, $shippingMethod)),
        ]);
    }

    public function removeShippingMethod(Request $request)
    {
        $data = $request->all();
        $posIdentifier = $data['posIdentifier'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();
        $posCart->shipping_method_id = null;
        $posCart->save();

        return response()->json(['success' => true]);
    }

    public function updateCustomerData(Request $request)
    {
        $data = $request->all();
        $posIdentifier = $data['posIdentifier'] ?? null;

        $posCart = POSCart::where('identifier', $posIdentifier)->first();
        if (! $posCart) {
            return response()->json(['success' => false, 'message' => 'Winkelwagen niet gevonden'], 404);
        }

        // Klant-/adresvelden op de cart zetten — exact dezelfde velden als de
        // CMS-kassa (klant + verzend- én factuuradres + bedrijf/btw + notitie).
        $fields = [
            'first_name', 'last_name', 'phone_number', 'email',
            'street', 'house_nr', 'zip_code', 'city', 'country',
            'company', 'btw_id',
            'invoice_street', 'invoice_house_nr', 'invoice_zip_code', 'invoice_city', 'invoice_country',
            'note',
        ];
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $value = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
                $posCart->{$field} = ($value === '' || $value === null) ? null : $value;
            }
        }

        // Een bestaand klantaccount koppelen (customer_user_id) — zoals de
        // CMS-kassa. Bij een gekoppelde klant met `show_prices_ex_vat` schakelt
        // de kassa automatisch naar ex-BTW (spiegelt submitCustomerDataForm).
        if (array_key_exists('customer_user_id', $data)) {
            $customerUserId = $data['customer_user_id'] ?: null;
            $posCart->customer_user_id = $customerUserId;

            if ($customerUserId) {
                $customer = \Dashed\DashedCore\Models\User::find($customerUserId);
                $shouldShowEx = (bool) ($customer->show_prices_ex_vat ?? false);
                if ($shouldShowEx !== (bool) $posCart->prices_ex_vat) {
                    $posCart->prices_ex_vat = $shouldShowEx;
                }
            }
        }

        $posCart->save();

        return response()->json(['success' => true]);
    }

    public function createOrder($cartInstance, $posCart, $paymentMethodId, $orderOrigin, $userId): array
    {
        $posCart = POSCart::where('identifier', $posCart->identifier)->first();

        $products = $posCart->products ?? [];
        if (! count($products)) {
            return [
                'success' => false,
                'message' => Translation::get('no-items-in-cart', 'cart', 'Je hebt geen producten in je winkelwagen'),
            ];
        }

        $lineExtras = new PosLineExtras();
        foreach ($products as $posItem) {
            $missing = $lineExtras->missingRequired($posItem);
            if ($missing) {
                return [
                    'success' => false,
                    'message' => 'Kies eerst de verplichte opties voor ' . ($posItem['name'] ?? 'een product') . ': ' . implode(', ', $missing),
                ];
            }
        }

        $shippingMethod = ShippingMethod::find($posCart->shipping_method_id);

        $discountCodeRecords = $posCart->appliedDiscountCodeRecords();
        $discountCodeModel = $discountCodeRecords->first();

        $totals = $this->calculatePosCartTotals($posCart, $discountCodeRecords);

        $shippingCosts = $shippingMethod ? PosShippingAdvisor::costsFor($posCart, $shippingMethod) : 0.0;

        $total = (float) ($totals['subtotal'] ?? 0) + $shippingCosts;

        // Trek toegepaste cadeaubonnen af van het totaal. We rekenen 'm tegen
        // het ná-discount subtotaal + verzendkosten zodat de gift card
        // werkelijk het uit-te-betalen bedrag verlaagt. Per cadeaubon gebruiken
        // we min(saldo, resterend totaal) zodat eerstvolgorde-eerst-uitgeput.
        $appliedGiftCards = is_array($posCart->applied_gift_cards) ? $posCart->applied_gift_cards : [];

        // Bij meerdere cadeaubonnen: vóór het afrekenen al het saldo
        // verschuiven naar de éérste cadeaubon, en alleen die ene aan de
        // bestelling koppelen. Op die manier draagt één fysieke kaart het
        // restsaldo, en hoef je later niet meerdere bonnen los na te lopen.
        // Per overgeplaatste bon: log van/naar zodat de audit-trail klopt.
        if ($orderOrigin === 'pos' && count($appliedGiftCards) > 1) {
            $primaryEntry = $appliedGiftCards[0];
            $primaryCard = DiscountCode::find((int) ($primaryEntry['discount_code_id'] ?? 0));
            if ($primaryCard && $primaryCard->is_giftcard) {
                $primaryOldBalance = round((float) ($primaryCard->discount_amount ?? 0), 2);
                $consolidatedBalance = $primaryOldBalance;
                // Een verkochte bon (meervoudige voucher, betaalmiddel) en een
                // promobon (korting, 21% btw eraf) mogen niet in elkaar opgaan:
                // dan verandert de btw-behandeling van het saldo. Een bon van de
                // andere soort blijft los op de bestelling staan.
                $keptSeparately = [];

                foreach (array_slice($appliedGiftCards, 1) as $entry) {
                    $secondary = DiscountCode::find((int) ($entry['discount_code_id'] ?? 0));
                    if (! $secondary || ! $secondary->is_giftcard) {
                        continue;
                    }
                    if ($secondary->isSoldGiftcard() !== $primaryCard->isSoldGiftcard()) {
                        $keptSeparately[] = $entry;

                        continue;
                    }
                    $secondaryOld = round((float) ($secondary->discount_amount ?? 0), 2);
                    if ($secondaryOld <= 0) {
                        continue;
                    }
                    // Saldo overzetten: secondary → 0, primary += secondary.
                    $secondary->discount_amount = 0.0;
                    $secondary->save();
                    if (method_exists($secondary, 'createLog')) {
                        $secondary->createLog(
                            tag: 'giftcard.merged_to_primary',
                            userId: auth()->id(),
                            oldAmount: $secondaryOld,
                            newAmount: 0.0,
                        );
                    }
                    $consolidatedBalance = round($consolidatedBalance + $secondaryOld, 2);
                }

                $primaryCard->discount_amount = $consolidatedBalance;
                $primaryCard->save();
                if (method_exists($primaryCard, 'createLog') && $consolidatedBalance !== $primaryOldBalance) {
                    $primaryCard->createLog(
                        tag: 'giftcard.merged_from_secondary',
                        userId: auth()->id(),
                        oldAmount: $primaryOldBalance,
                        newAmount: $consolidatedBalance,
                    );
                }

                // Cart aanpassen: de primary kaart met gebundeld saldo, plus de
                // bonnen van de andere soort die los blijven.
                $appliedGiftCards = array_merge([[
                    'code' => $primaryCard->code,
                    'discount_code_id' => $primaryCard->id,
                    'balance' => $consolidatedBalance,
                ]], $keptSeparately);
                $posCart->applied_gift_cards = $appliedGiftCards;
                $posCart->save();
            }
        }

        $giftCardRedemptions = [];
        $remainingForGiftCards = round($total, 2);
        $giftCardsTotalRedeemed = 0.0;
        foreach ($appliedGiftCards as $entry) {
            $balance = round((float) ($entry['balance'] ?? 0), 2);
            if ($balance <= 0 || $remainingForGiftCards <= 0) {
                continue;
            }
            $redeem = round(min($balance, $remainingForGiftCards), 2);
            $remainingForGiftCards = round($remainingForGiftCards - $redeem, 2);
            $giftCardsTotalRedeemed = round($giftCardsTotalRedeemed + $redeem, 2);
            $giftCardRedemptions[] = [
                'code' => (string) ($entry['code'] ?? ''),
                'discount_code_id' => (int) ($entry['discount_code_id'] ?? 0),
                'redeemed' => $redeem,
            ];
        }
        $total = round(max(0, $total - $giftCardsTotalRedeemed), 2);

        $loadedConceptId = $posCart->loaded_concept_order_id ?? null;
        $order = null;
        if ($orderOrigin === 'pos' && $loadedConceptId) {
            $order = Order::concept()->find($loadedConceptId);
            if ($order) {
                // Hard-delete the concept's order products (including soft-deleted ghosts). The
                // orderProducts() relation uses withTrashed(), so a regular ->delete() would leave
                // soft-deleted rows visible alongside the new ones and duplicate every line on the
                // finalised order/invoice.
                $order->orderProducts()->withTrashed()->forceDelete();
                // Finalising a concept means the order is being placed now - reset the
                // created_at so reports and the invoice show the real order moment.
                $order->created_at = now();
                $posCart->loaded_concept_order_id = null;
                $posCart->save();
            }
        }
        if (! $order) {
            $order = new Order();
        }
        $order->order_origin = $orderOrigin;

        $order->first_name = $posCart->first_name;
        $order->last_name = $posCart->last_name;
        $order->email = $posCart->email;
        $order->user_id = $posCart->customer_user_id;

        $order->phone_number = $posCart->phone_number;
        $order->street = $posCart->street;
        $order->house_nr = $posCart->house_nr;
        $order->zip_code = $posCart->zip_code;
        $order->city = $posCart->city;
        $order->country = $posCart->country;

        $order->company_name = $posCart->company;
        $order->btw_id = $posCart->btw_id;
        $order->note = $posCart->note;

        $order->invoice_street = $posCart->invoice_street;
        $order->invoice_house_nr = $posCart->invoice_house_nr;
        $order->invoice_zip_code = $posCart->invoice_zip_code;
        $order->invoice_city = $posCart->invoice_city;
        $order->invoice_country = $posCart->invoice_country;

        $order->invoice_id = 'PROFORMA';

        // Verzend-BTW hoort ook in de header-btw. calculatePosCartTotals()
        // berekent 'vat'/'vatPercentages' uitsluitend over de productregels,
        // terwijl $total de verzendkosten wél bevat (regel: subtotal + shipping).
        // De verzendkosten-btw volgt de omzet per tarief (zie ShippingVat).
        $shippingVatPerRate = $shippingCosts > 0
            ? ShippingVat::split((float) $shippingCosts, $this->amountPerRateFromPosLines($totals['lines'] ?? []), true)
            : [];
        $shippingVat = round(array_sum($shippingVatPerRate), 2);

        // Verzilverde promobonnen halen 21% btw over het gebruikte bedrag eraf;
        // verkochte bonnen zijn betaalmiddel. Het bedrag komt uit de
        // verzilvering hierboven, die ook de verzendkosten meetelt.
        $giftCardsVat = round($this->promoGiftCardVat($giftCardRedemptions), 2);

        $order->subtotal = (float) ($totals['subtotal'] ?? 0);
        $order->discount = (float) ($totals['discount'] ?? 0);

        $vatPercentages = (array) ($totals['vatPercentages'] ?? []);
        foreach ($shippingVatPerRate as $rate => $vat) {
            $vatPercentages[$rate] = round((float) ($vatPercentages[$rate] ?? 0) + $vat, 2);
        }
        $order->vat_percentages = $this->applyGiftCardVat($vatPercentages, $giftCardsVat);
        // Btw-totaal = som van de afgeronde bedragen per tarief.
        $order->btw = round(array_sum($order->vat_percentages), 2);
        $order->total = $total;

        $order->status = 'pending';
        $order->ga_user_id = null;

        $hasDiscountCode = $discountCodeModel !== null;
        $hasGiftCards = ! empty($giftCardRedemptions);
        $giftCardOnlyDiscount = $hasGiftCards && ! $hasDiscountCode;

        if ($hasDiscountCode) {
            $order->discount_code_id = $discountCodeModel->id;
        } elseif ($giftCardOnlyDiscount) {
            // Cadeaubon koppelen via legacy discount_code_id-FK zodat
            // Order::created en Order::deductDiscount het saldo afboeken,
            // reserved/used_amount bijhouden en de juiste 'started' /
            // 'transaction.completed' log-events schrijven. Dat gedrag is
            // hetzelfde als bij de oude single-giftcard flow.
            $primaryRedemption = $giftCardRedemptions[0];
            $order->discount_code_id = (int) ($primaryRedemption['discount_code_id'] ?? 0);
            // discount-veld vertegenwoordigt het verzilverde cadeaubon-bedrag,
            // zodat het Order::created event exact dit van het saldo aftrekt.
            $order->discount = round((float) ($primaryRedemption['redeemed'] ?? 0), 2);
        }

        $order->applied_discount_codes = ($totals['discountCodes'] ?? []) ?: null;
        $order->applied_gift_cards = $giftCardRedemptions ?: null;

        $order->shipping_method_id = $shippingMethod->id ?? null;
        $order->prices_ex_vat = (bool) ($posCart->prices_ex_vat ?? false);
        // Clear concept-only snapshot data now that the order is being finalised.
        $order->concept_cart_snapshot = null;
        $order->concept_discount_code = null;
        $order->save();

        // Kortingscodes loggen + POSCart-kolommen leegmaken zodat een volgende
        // bestelling met dezelfde cart-identifier de codes niet opnieuw
        // toepast. Dit gebeurt alleen op definitieve POS-bestellingen.
        if ($orderOrigin === 'pos' && ! empty($totals['discountCodes'] ?? [])) {
            foreach ($totals['discountCodes'] as $applied) {
                $code = DiscountCode::find($applied['discount_code_id'] ?? 0);
                if (! $code) {
                    continue;
                }
                if (method_exists($code, 'createLog')) {
                    $code->createLog(
                        tag: 'discountcode.applied',
                        userId: auth()->id(),
                        oldAmount: (float) ($applied['applied_amount'] ?? 0),
                        newAmount: (float) ($applied['applied_amount'] ?? 0),
                    );
                }
            }

            $posCart->applied_discount_codes = null;
            $posCart->discount_code = null;
            $posCart->save();
        }

        // Cadeaubonnen-afboeking. Twee paden:
        //   1) giftCardOnlyDiscount: cadeaubon is via discount_code_id
        //      gekoppeld. Order::created event heeft het saldo al afgeboekt en
        //      'giftcard.order.transaction.started' gelogd. Niets te doen.
        //   2) Combo (discount-code + cadeaubon): discount_code_id wijst naar
        //      de kortingscode, dus moeten we de cadeaubonnen handmatig
        //      afboeken (saldo + log). Geen OrderPayment per cadeaubon: de
        //      cadeaubon vermindert al order->total, dus paid-amount-check
        //      werkt zonder extra payment-regel.
        //   Bij alleen cadeaubonnen kan er naast de gekoppelde bon nog een bon
        //   van de andere soort (verkocht / promo) staan; die boeken we hier
        //   af, de gekoppelde niet nog een keer.
        if ($orderOrigin === 'pos' && $hasGiftCards) {
            foreach ($giftCardRedemptions as $redemption) {
                if ($giftCardOnlyDiscount && (int) ($redemption['discount_code_id'] ?? 0) === (int) $order->discount_code_id) {
                    continue;
                }

                $card = DiscountCode::find($redemption['discount_code_id'] ?? 0);
                if (! $card || ! $card->is_giftcard) {
                    continue;
                }
                $oldAmount = (float) ($card->discount_amount ?? 0);
                $card->discount_amount = max(0, round($oldAmount - (float) $redemption['redeemed'], 2));
                $card->save();
                if (method_exists($card, 'createLog')) {
                    $card->createLog(
                        tag: 'giftcard.redeemed',
                        userId: auth()->id(),
                        oldAmount: $oldAmount,
                        newAmount: (float) $card->discount_amount,
                        orderId: $order->id,
                    );
                }
            }
        }

        if ($orderOrigin === 'pos' && $hasGiftCards) {
            // Cadeaubonnen geconsumeerd; cart legen zodat een volgende
            // bestelling met dezelfde cart-identifier ze niet opnieuw toepast.
            $posCart->applied_gift_cards = null;
            $posCart->save();
        }

        // Zero-total kort-circuit: als de cadeaubonnen het hele bedrag dekken,
        // geen betaalmethode-keuze meer nodig — direct als betaald markeren.
        if ($orderOrigin === 'pos' && round((float) $order->total, 2) <= 0 && $hasGiftCards) {
            POSHelper::finishPaidOrder($order, $posCart);
        }

        foreach (($totals['lines'] ?? []) as $line) {
            $orderProduct = new OrderProduct();
            $orderProduct->quantity = (int) $line['quantity'];
            $orderProduct->product_id = $line['product_id'] ? (int) $line['product_id'] : null;
            $orderProduct->order_id = $order->id;
            $orderProduct->name = $line['name'];
            $orderProduct->sku = null;
            $orderProduct->vat_rate = $line['vat_rate'] ?? 21;
            $orderProduct->price = (float) $line['line_total'];
            $orderProduct->discount = (float) $line['discount'];

            $originalPosItem = collect($posCart->products ?? [])
                ->first(fn ($p) => ($p['identifier'] ?? null) === ($line['source_identifier'] ?? null));

            // Opties en ingevulde teksten in het formaat van de webshop, met
            // de prijs die de klant werkelijk betaalt (aangepast of uit de
            // database).
            $productExtras = $originalPosItem ? $lineExtras->orderRows($originalPosItem) : [];

            $orderProduct->product_extras = $productExtras;
            $orderProduct->save();
        }

        if ($shippingCosts > 0) {
            $shippingLine = new OrderProduct();
            $shippingLine->quantity = 1;
            $shippingLine->product_id = null;
            $shippingLine->order_id = $order->id;
            $shippingLine->name = $shippingMethod?->name ?? 'Verzendkosten';
            $shippingLine->price = $shippingCosts;
            $shippingLine->btw = $shippingVat;
            $shippingLine->vat_rate = ShippingVat::effectiveRate((float) $shippingCosts, $shippingVatPerRate, true);
            $shippingLine->discount = 0;
            $shippingLine->product_extras = [];
            $shippingLine->sku = 'shipping_costs';
            $shippingLine->save();
        }

        // De kassa rekent de order-btw vooraf met het eigen tarief uit; bij een
        // verzending naar een ander EU-land volgen de regels het landtarief.
        OssVat::recalculateOrderVat($order);

        $orderLog = new OrderLog();
        $orderLog->order_id = $order->id;
        $orderLog->user_id = $userId;
        $orderLog->tag = 'order.created.by.admin';
        $orderLog->save();

        return [
            'success' => true,
            'order' => $order,
        ];
    }

    public function getPaymentOptions($amount): array
    {
        $options = [];

        $options[] = round($amount, 2);

        $roundedUp5 = ceil($amount / 5) * 5;
        if ($roundedUp5 != $amount) {
            $options[] = $roundedUp5;
        }

        $roundedUp10 = ceil($amount / 10) * 10;
        if ($roundedUp10 != $amount && $roundedUp10 != $roundedUp5) {
            $options[] = $roundedUp10;
        }

        $roundedUp50 = ceil($amount / 50) * 50;
        if ($roundedUp50 != $amount && $roundedUp50 != $roundedUp5 && $roundedUp50 != $roundedUp10) {
            $options[] = $roundedUp50;
        }

        $roundedUp100 = ceil($amount / 100) * 100;
        if ($roundedUp100 != $amount && $roundedUp100 != $roundedUp5 && $roundedUp100 != $roundedUp10 && $roundedUp100 != $roundedUp50) {
            $options[] = $roundedUp100;
        }

        $amounts = [];
        foreach ($options as $option) {
            $amounts[] = [
                'amount' => $option,
                'formattedAmount' => CurrencyHelper::formatPrice($option),
            ];
        }

        return array_slice($amounts, 0, 5);
    }

    public function startPinTerminalPayment(Request $request): JsonResponse
    {
        $data = $request->all();

        $posIdentifier = $data['posIdentifier'] ?? null;
        $hasMultiplePayments = $data['hasMultiplePayments'] ?? false;

        $order = $data['order'] ?? null;
        $order = Order::thisSite()->find($order['id']);

        $paymentMethod = $data['paymentMethod'] ?? null;
        $paymentMethod = PaymentMethod::find($paymentMethod['id']);

        if ($hasMultiplePayments) {
            $paymentMethod = PaymentMethod::where('type', 'pos')->whereNotNull('pin_terminal_id')->first();
        }

        $posCart = POSCart::where('identifier', $posIdentifier)->first();
        $pinTerminalResponse = PinTerminal::startPayment($order, $paymentMethod, $posCart);

        return response()->json($pinTerminalResponse, $pinTerminalResponse['success'] ? 200 : 400);
    }

    public function markAsPaid(Request $request): JsonResponse
    {
        $data = $request->all();

        $posIdentifier = $data['posIdentifier'] ?? null;
        $hasMultiplePayments = $data['hasMultiplePayments'] ?? false;
        $cashPaymentAmount = $data['cashPaymentAmount'] ?? false;

        $orderInput = $data['order'] ?? null;
        $orderId = is_array($orderInput) ? ($orderInput['id'] ?? null) : null;
        $order = $orderId ? Order::thisSite()->find($orderId) : null;

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Bestelling niet gevonden',
            ], 400);
        }

        $paymentMethodInput = $data['paymentMethod'] ?? null;
        $paymentMethodId = is_array($paymentMethodInput) ? ($paymentMethodInput['id'] ?? null) : null;
        $paymentMethod = $paymentMethodId ? PaymentMethod::find($paymentMethodId) : null;

        // Voor €0 orders is een betaalmethode optioneel; voor alles > €0 is
        // hij verplicht om te kunnen bepalen of het cash/pin/eigen is.
        if (! $paymentMethod && $order->total > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Geen geldige betaalmethode geselecteerd',
            ], 400);
        }

        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        if ($order->status === 'paid') {
            $order->totalFormatted = CurrencyHelper::formatPrice($order->total);
            $order->paidAmountFormatted = CurrencyHelper::formatPrice($order->paidAmount);
            $order->changeMoney = CurrencyHelper::formatPrice(0);
            $order->shouldChangeMoney = false;

            $orderPayments = $order->orderPayments;
            foreach ($orderPayments as $op) {
                $op->amountFormatted = CurrencyHelper::formatPrice($op->amount);
                $op->paymentMethodName = $op->paymentMethod->name ?? '';
            }

            return response()->json([
                'success' => true,
                'order' => $order,
                'orderPayments' => $orderPayments,
                'startPinTerminalPayment' => false,
                'firstPaymentMethod' => $this->resolveFirstPaymentMethodPayload($paymentMethod),
            ]);
        }

        if ($paymentMethod?->on_account) {
            if (! $posCart) {
                return response()->json(['success' => false, 'message' => __('Kassa niet gevonden')], 400);
            }

            // Idempotent: een herhaalde aanroep (bijvoorbeeld na een
            // netwerkhapering op het kassa-scherm) mag geen tweede betaling
            // en geen tweede orderlog aanmaken. payment_due_at staat er pas
            // op zodra placeByAdmin() al eerder is geslaagd.
            if (! $order->payment_due_at) {
                $customer = $order->user_id ? User::find($order->user_id) : null;

                if (! $customer) {
                    return response()->json(['success' => false, 'message' => __('Kies eerst een klant om op rekening af te rekenen')], 400);
                }

                $check = OnAccountOverride::placeByAdmin($order, $customer, (bool) ($data['override_on_account'] ?? false));

                if (! $check->allowed) {
                    return response()->json([
                        'success' => false,
                        'message' => $check->message() ?? __('Voor deze klant staat geen betaalmethode op rekening aan.'),
                        'onAccountRefused' => $check->reason,
                    ], 422);
                }
            }

            // finishPaidOrder() zet de order normaal op 'paid'; hier geven we
            // 'waiting_for_confirmation' expliciet mee (placeByAdmin() heeft
            // de order daar al op gezet, dit is dus een no-op op de status)
            // zodat een order op rekening niet alsnog op paid komt te staan.
            // De fulfilmentstatus volgt de instelling "Bestellingen na
            // betaling automatisch afhandelen", net als bij een gewone
            // kassabetaling. finishPaidOrder() bewaakt zelf al
            // pos_order_handled, dus een herhaalde aanroep hier doet de
            // printjob en kassalade niet nog een keer.
            POSHelper::finishPaidOrder($order->fresh(), $posCart, 'waiting_for_confirmation');

            return response()->json([
                'success' => true,
                'order' => $order->fresh(),
                'orderPayments' => $order->fresh()->orderPayments,
                'startPinTerminalPayment' => false,
                'firstPaymentMethod' => $this->resolveFirstPaymentMethodPayload($paymentMethod),
            ]);
        }

        // Een kassaverkoop (order_origin pos, aangemaakt door createOrder)
        // rekent de kassa gewoon af. Elke andere bestelling via dit endpoint
        // op betaald zetten is een handmatige betaling, en vraagt dus dezelfde
        // pincode als de knoppen in het CMS en de app (MANUAL_PAID_PIN).
        if ($order->order_origin !== 'pos'
            && ($error = ManualPaymentPin::attempt(isset($data['pin']) ? (string) $data['pin'] : null, $order))) {
            return response()->json([
                'success' => false,
                'message' => $error,
                'pinRequired' => true,
            ], 422);
        }

        // Cash-validaties zijn alleen zinvol voor orders > €0. Bij gratis
        // orders (volledige korting, cadeaubon dekt totaal, gratis product)
        // is geen kasbedrag nodig - de POS-medewerker mag direct afronden.
        if ($paymentMethod?->is_cash_payment && $order->total > 0) {
            if (! $cashPaymentAmount) {
                return response()->json(['success' => false, 'message' => 'Geen bedrag ingevoerd'], 400);
            } elseif (! $hasMultiplePayments && $cashPaymentAmount < $order->total) {
                return response()->json(['success' => false, 'message' => 'Bedrag is te laag'], 400);
            }
        }

        $orderPayment = new OrderPayment();
        $orderPayment->amount = $cashPaymentAmount ?: $order->total;
        $orderPayment->order_id = $order->id;
        $orderPayment->payment_method_id = $paymentMethod?->id;
        $orderPayment->payment_method = $paymentMethod?->name ?? 'Gratis';
        $orderPayment->psp = 'own';
        $orderPayment->save();
        $orderPayment->changeStatus('paid');

        if ($orderPayment->amount > $order->total) {
            $difference = $order->total - $orderPayment->amount;

            $refundOrderPayment = new OrderPayment();
            $refundOrderPayment->amount = $difference;
            $refundOrderPayment->order_id = $order->id;
            $refundOrderPayment->payment_method_id = $paymentMethod?->id;
            $refundOrderPayment->payment_method = $paymentMethod?->name ?? 'Gratis';
            $refundOrderPayment->psp = 'own';
            $refundOrderPayment->save();
            $refundOrderPayment->changeStatus('paid');
        }

        $order->refresh();

        if ($paymentMethod?->is_cash_payment && $cashPaymentAmount < $order->total && $hasMultiplePayments) {
            $paymentMethod = PaymentMethod::where('type', 'pos')->whereNotNull('pin_terminal_id')->first();
            if (! $paymentMethod) {
                return response()->json([
                    'success' => false,
                    'message' => 'Geen pin terminal gevonden, bestelling incorrect afgehandeld',
                ], 400);
            }

            return response()->json([
                'success' => true,
                'order' => $order,
                'startPinTerminalPayment' => true,
                'paymentMethod' => [
                    'id' => $paymentMethod->id,
                    'name' => $paymentMethod->name,
                    'image' => mediaHelper()->getSingleMedia($paymentMethod->image, ['widen' => 300])->url ?? '',
                ],
            ]);
        }

        POSHelper::finishPaidOrder($order, $posCart);

        $order->totalFormatted = CurrencyHelper::formatPrice($order->total);
        $order->paidAmount = $order->paidAmount;
        $order->paidAmountFormatted = CurrencyHelper::formatPrice($order->paidAmount);
        $order->changeMoney = CurrencyHelper::formatPrice($orderPayment->amount - $order->total);
        $order->shouldChangeMoney = $orderPayment->amount > $order->total;

        $orderPayments = $order->orderPayments;
        foreach ($orderPayments as $op) {
            $op->amountFormatted = CurrencyHelper::formatPrice($op->amount);
            $op->paymentMethodName = $op->paymentMethod?->name ?? '';
        }

        return response()->json([
            'success' => true,
            'order' => $order,
            'orderPayments' => $orderPayments,
            'startPinTerminalPayment' => false,
            'firstPaymentMethod' => $this->resolveFirstPaymentMethodPayload($paymentMethod),
        ]);
    }

    /**
     * Bouwt de payload die de POS-frontend gebruikt voor de orderbevestigings-
     * popup. De template hangt af van `firstPaymentMethod.name` /
     * `is_cash_payment`, dus we geven bij een gratis order (€0 zonder gekozen
     * betaalmethode) een placeholder terug zodat de popup niet blanco blijft.
     *
     * @return array<string, mixed>
     */
    private function resolveFirstPaymentMethodPayload(?PaymentMethod $paymentMethod): array
    {
        if (! $paymentMethod) {
            return [
                'id' => null,
                'is_cash_payment' => false,
                'name' => 'Gratis',
                'image' => '',
            ];
        }

        return [
            'id' => $paymentMethod->id,
            'is_cash_payment' => $paymentMethod->is_cash_payment,
            'name' => $paymentMethod->name,
            'image' => $paymentMethod->image
                ? (mediaHelper()->getSingleMedia($paymentMethod->image, ['widen' => 300])->url ?? '')
                : '',
        ];
    }

    public function checkPinTerminalPayment(Request $request): JsonResponse
    {
        $data = $request->all();

        $posIdentifier = $data['posIdentifier'] ?? null;
        $orderInput = $data['order'] ?? null;
        $orderId = is_array($orderInput) ? ($orderInput['id'] ?? null) : null;
        $order = $orderId ? Order::thisSite()->find($orderId) : null;

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Bestelling niet gevonden',
            ], 400);
        }

        if ($order->isPaidFor()) {
            if (! $order->pos_order_handled) {
                $posCart = POSCart::where('identifier', $posIdentifier)->first();

                POSHelper::finishPaidOrder($order, $posCart);
            }

            $orderPayment = $order->orderPayments()->where('status', 'paid')->first();
            $paymentMethod = $orderPayment->paymentMethod;

            $order->totalFormatted = CurrencyHelper::formatPrice($order->total);
            $order->paidAmount = $order->paidAmount;
            $order->paidAmountFormatted = CurrencyHelper::formatPrice($order->paidAmount);
            $order->changeMoney = CurrencyHelper::formatPrice($orderPayment->amount - $order->total);
            $order->shouldChangeMoney = $orderPayment->amount > $order->total;

            $orderPayments = $order->orderPayments;
            foreach ($orderPayments as $op) {
                $op->amountFormatted = CurrencyHelper::formatPrice($op->amount);
                $op->paymentMethodName = $op->paymentMethod?->name ?? '';
            }

            return response()->json([
                'success' => true,
                'pinTerminalStatus' => 'paid',
                'pinTerminalError' => false,
                'pinTerminalErrorMessage' => null,
                'order' => $order,
                'orderPayments' => $orderPayments,
                'startPinTerminalPayment' => false,
                'firstPaymentMethod' => $this->resolveFirstPaymentMethodPayload($paymentMethod),
            ]);
        }

        if ($order->status == 'cancelled') {
            return response()->json([
                'success' => true,
                'pinTerminalStatus' => 'cancelled_by_customer',
                'pinTerminalError' => true,
                'pinTerminalErrorMessage' => 'Betaling geannuleerd door klant',
            ]);
        }

        return response()->json([
            'success' => true,
            'pinTerminalStatus' => 'pending',
            'pinTerminalError' => false,
            'pinTerminalErrorMessage' => null,
        ]);
    }

    public function closePayment(Request $request): JsonResponse
    {
        $data = $request->all();

        $posIdentifier = $data['posIdentifier'] ?? null;
        $order = $data['order'] ?? null;

        if (! $order || ! isset($order['id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Geen bestelling gevonden',
            ], 400);
        }

        $order = Order::thisSite()->find($order['id']);
        $posCart = POSCart::where('identifier', $posIdentifier)->first();

        if ($order->isPaidFor()) {
            return response()->json([
                'success' => false,
                'message' => 'Bestelling is al betaald',
            ]);
        }

        $order->changeStatus('cancelled');

        return response()->json([
            'success' => true,
            'message' => 'De bestelling is geannuleerd',
        ]);
    }

    public function getAllProducts(Request $request): JsonResponse
    {
        // Prijsweergave excl./incl. BTW (zoals de cart-modus prices_ex_vat).
        $exVat = (bool) $request->boolean('prices_ex_vat');

        $products = Product::handOrderShowable()
            ->select(['id', 'product_group_id', 'name', 'images', 'price', 'ean', 'sku', 'current_price', 'discount_price', 'use_stock', 'stock', 'reserved_stock', 'stock_status', 'vat_rate'])
            ->get();

        // Alleen een product zonder eigen afbeelding valt terug op zijn groep.
        $products
            ->filter(fn (Product $product) => ! (is_array($product->images) && count($product->images)))
            ->load('productGroup:id,images');

        $products = $products
            ->map(function ($product) use ($exVat) {
                $name = $product->getTranslation('name', app()->getLocale());
                $currentPrice = (float) $product->currentPrice;
                $displayPrice = $exVat
                    ? \Dashed\DashedEcommerceCore\Classes\VatDisplay::exFromIncl($currentPrice, (int) ($product->vat_rate ?? 21))
                    : $currentPrice;

                return [
                    'id' => $product->id,
                    'name' => $name,
                    'stock' => $product->directSellableStock(),
                    'actual_stock' => $product->stock,
                    'currentPrice' => $displayPrice,
                    'currentPriceFormatted' => CurrencyHelper::formatPrice($displayPrice),
                    'image' => $product->firstImage ? (mediaHelper()->getSingleMedia($product->firstImage)->url ?? '') : '',
                    'search' => $name.' '.$product->sku.' '.$product->ean,
                ];
            })
            ->toArray();

        return response()->json([
            'success' => true,
            'products' => $products,
        ]);
    }

    public function updateProductInfo(Request $request): JsonResponse
    {
        $data = $request->all();

        // De kassa stuurt alleen ids en voegt het antwoord zelf samen. De
        // mobiele app stuurt products en houdt de volledige vorm hieronder.
        if (is_array($data['ids'] ?? null)) {
            return response()->json([
                'success' => true,
                'products' => $this->stockInfoForIds($data['ids']),
            ]);
        }

        $products = $data['products'] ?? null;

        foreach ($products as &$product) {
            $thisProduct = Product::find($product['id']);
            $product['stock'] = $thisProduct->directSellableStock();
            $product['actual_stock'] = $thisProduct->stock;
            $product['image'] = $thisProduct->firstImage ? (mediaHelper()->getSingleMedia($thisProduct->firstImage)->url ?? '') : '';
        }

        return response()->json([
            'success' => true,
            'products' => $products,
        ]);
    }

    /**
     * Actuele voorraad per product in één query. Onbekende ids vallen weg.
     *
     * @return array<int, array{id: int, stock: mixed, actual_stock: mixed}>
     */
    private function stockInfoForIds(array $ids): array
    {
        $ids = collect($ids)
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->take(500)
            ->values();

        return Product::query()
            ->whereIn('id', $ids)
            ->get(['id', 'stock', 'use_stock', 'stock_status', 'reserved_stock'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'stock' => $product->directSellableStock(),
                'actual_stock' => $product->stock,
                // Waar de voorraadpopup tegen opslaat; actual_stock wordt daar bewerkt.
                'expected_stock' => $product->stock,
            ])
            ->values()
            ->all();
    }

    public function updateProduct(Request $request): JsonResponse
    {
        $data = $request->all();
        $product = $data['product'] ?? null;

        $expectedStock = $data['expected_stock'] ?? null;

        // Een open popup mag een verkoop van intussen niet wegschrijven. De
        // mobiele app stuurt expected_stock niet en schrijft dus altijd.
        $currentStock = DB::transaction(function () use ($product, $expectedStock) {
            $thisProduct = Product::lockForUpdate()->findOrFail($product['id']);

            if (filled($expectedStock) && (int) $expectedStock !== (int) $thisProduct->stock) {
                return (int) $thisProduct->stock;
            }

            $thisProduct->stock = $product['actual_stock'];
            $thisProduct->save();

            return null;
        });

        if ($currentStock !== null) {
            return response()->json([
                'success' => false,
                'message' => 'De voorraad is intussen gewijzigd naar '.$currentStock.'. Controleer het aantal en sla opnieuw op.',
                'current_stock' => $currentStock,
            ], 409);
        }

        return response()->json(['success' => true]);
    }

    public function updateSearchQueryInputmode(Request $request): JsonResponse
    {
        $data = $request->all();

        $searchQueryInputmode = $data['searchQueryInputmode'] ?? null;
        Customsetting::set('pos_search_query_inputmode', $searchQueryInputmode);

        return response()->json(['success' => true]);
    }

    public function cancelOrder(Request $request): JsonResponse
    {
        $data = $request->all();

        $order = $data['order'] ?? null;
        $cancelData = $order['cancelData'] ?? null;

        $order = Order::thisSite()->find($order['id']);

        if (in_array($order->order_origin, ['own', 'pos']) && $order->invoice_id != 'PROFORMA') {
            $sendCustomerEmail = $cancelData['sendCustomerEmail'];
            $productsMustBeReturned = $cancelData['productsMustBeReturned'];
            $restock = $cancelData['restock'];
            $refundDiscountCosts = $cancelData['refundDiscountCosts'];

            $cancelledProductsQuantity = 0;
            $orderProducts = $cancelData['orderProducts'];
            foreach ($orderProducts as $orderProduct) {
                $cancelledProductsQuantity += $orderProduct['refundQuantity'];
            }

            $extraOrderLine = $cancelData['extraOrderLine'];
            $extraOrderLineName = $cancelData['extraOrderLineName'] ?? '';
            $extraOrderLinePrice = $cancelData['extraOrderLinePrice'] ?? '';

            if (! $extraOrderLine && $cancelledProductsQuantity == 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Geen producten geretourneerd',
                ]);
            }

            // Server rekent het voorstel zelf; de kassa kan het alleen uitzetten.
            $quantities = [];
            foreach ($orderProducts as $orderProduct) {
                $quantities[(int) $orderProduct['id']] = (int) ($orderProduct['refundQuantity'] ?? 0);
            }
            $chargeShipping = filter_var(
                $cancelData['chargeShipping'] ?? $cancelData['charge_shipping'] ?? $data['charge_shipping'] ?? true,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            ) ?? true;
            $reversal = $chargeShipping
                ? app(FreeShippingReversal::class)->propose($order, $quantities)?->amount
                : null;

            $order->markAsCancelledWithCredit(
                $sendCustomerEmail,
                $productsMustBeReturned,
                $restock,
                $refundDiscountCosts,
                $extraOrderLineName,
                $extraOrderLinePrice,
                collect($orderProducts),
                $cancelData['fulfillmentStatus'],
                $cancelData['paymentMethodId'],
                freeShippingReversalAmount: $reversal
            );

            if (Customsetting::get('pos_auto_print_receipt', $order->site_id, true)) {
                try {
                    $order->printReceipt();
                } catch (\Exception $e) {
                }
            }

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => true]);
    }

    public function retrieveOrders(Request $request): JsonResponse
    {
        $data = $request->all();

        $skip = $data['skip'] ?? null;
        $searchOrderQuery = $data['searchOrderQuery'] ?? null;

        if ($searchOrderQuery && str($searchOrderQuery)->startsWith('order-')) {
            $orderId = str($searchOrderQuery)->replace('order-', '');
            $order = Order::thisSite()->find($orderId);
            if ($order) {
                return response()->json([
                    'success' => true,
                    'order' => self::orderResponse($order),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Bestelling niet gevonden',
            ]);
        }

        $endDate = now()->subQuarter()->startOfDay();

        $orders = Order::thisSite()->orderBy('created_at', 'desc');

        if (! $searchOrderQuery) {
            $orders->where('created_at', '>=', $endDate);
        } else {
            $orders->quickSearch($searchOrderQuery);
        }

        $orders = $orders
            ->skip($skip)
            ->limit(50)
            ->get()
            ->groupBy(fn ($order) => $order->created_at->format('Y-m-d'))
            ->map(function ($orders, $date) {
                return [
                    'date' => Carbon::parse($date)->isToday()
                        ? 'Vandaag'
                        : (Carbon::parse($date)->isYesterday() ? 'Gisteren' : Carbon::parse($date)->format('d M')),
                    'orders' => $orders->map(fn ($order) => self::orderResponse($order)),
                ];
            })
            ->values()
            ->toArray();

        $firstOrder = null;
        foreach ($orders as $date) {
            foreach ($date['orders'] as $order) {
                $firstOrder ??= $order;
            }
        }

        return response()->json([
            'success' => true,
            'orders' => $orders,
            'firstOrder' => $firstOrder,
        ]);
    }

    public function orderResponse(Order $order): array
    {
        $fulfillmentStatusOptions = Orders::getFulfillmentStatusses();
        $paymentMethods = PaymentMethod::whereIn('type', ['pos', 'online'])->where('psp', 'own')->pluck('name', 'id')->toArray();
        $paymentMethodId = PaymentMethod::whereIn('type', ['pos', 'online'])->where('psp', 'own')->where('is_cash_payment', 1)->first()->id ?? null;

        $vatPercentages = $order->vat_percentages ?? [];
        foreach ($vatPercentages as $percentage => &$value) {
            $value = CurrencyHelper::formatPrice($value);
        }

        $orderProducts = $order->orderProducts->map(function ($orderProduct) {
            return [
                'id' => $orderProduct->id,
                'name' => $orderProduct->name,
                'sku' => $orderProduct->sku,
                'product_id' => $orderProduct->product_id,
                'quantity' => $orderProduct->quantity,
                'discount' => $orderProduct->discount,
                'product_extras' => $orderProduct->product_extras,
                'vat_rate' => $orderProduct->vat_rate,
                'refundQuantity' => 0,
                'price' => $orderProduct->price,
                'priceFormatted' => CurrencyHelper::formatPrice($orderProduct->price),
                'image' => $orderProduct->product ? (mediaHelper()->getSingleMedia($orderProduct->product->firstImage, ['widen' => 300])->url ?? '') : '',
            ];
        });

        return [
            'id' => $order->id,
            'invoiceId' => $order->invoice_id,
            'createdAt' => $order->created_at->format('d-m-Y H:i'),
            'hasOpenAmount' => $order->openAmount > 0.00,
            'openAmount' => $order->openAmount,
            'openAmountFormatted' => CurrencyHelper::formatPrice($order->openAmount),
            'total' => $order->total,
            'totalFormatted' => CurrencyHelper::formatPrice($order->total),
            'taxFormatted' => CurrencyHelper::formatPrice($order->btw),
            'discountFormatted' => $order->discount > 0 ? CurrencyHelper::formatPrice($order->discount) : '',
            'vatPercentages' => $vatPercentages,
            'totalProducts' => $order->orderProducts()->sum('quantity'),
            'status' => $order->status,
            'orderOrigin' => $order->order_origin,
            'fulfillmenStatus' => Orders::getFulfillmentStatusses()[$order->fulfillment_status] ?? Orders::getReturnStatusses()[$order->fulfillment_status] ?? $order->fulfillment_status,
            'time' => $order->created_at->format('H:i'),
            'shippingMethod' => $order->shippingMethod ? $order->shippingMethod->name : 'niet gekozen',
            'email' => $order->email,
            'cancelData' => [
                'extraOrderLine' => false,
                'extraOrderLineName' => '',
                'extraOrderLinePrice' => '',
                'fulfillmentStatus' => $order->fulfillment_status,
                'fulfillmentStatusOptions' => $fulfillmentStatusOptions,
                'paymentMethods' => $paymentMethods,
                'paymentMethodId' => $paymentMethodId,
                'sendCustomerEmail' => false,
                'productsMustBeReturned' => false,
                'restock' => false,
                'refundDiscountCosts' => false,
                'orderProducts' => $orderProducts,
            ],
            'orderProducts' => $orderProducts,
            'orderPayments' => $order->orderPayments->map(function ($orderPayment) {
                return [
                    'amount' => $orderPayment->amount,
                    'amountFormatted' => CurrencyHelper::formatPrice($orderPayment->amount),
                    'paymentMethod' => $orderPayment->paymentMethod ? $orderPayment->paymentMethod->name : $orderPayment->payment_method,
                    'status' => $orderPayment->status,
                    'createdAt' => $orderPayment->created_at->format('d-m-Y H:i'),
                ];
            }),
        ];
    }

    /**
     * Zet de prijsweergave op excl./incl. BTW voor deze POS-cart en geef de
     * herberekende cart terug (zoals de web-POS doet via prices_ex_vat).
     */
    public function setPricesExVat(Request $request): JsonResponse
    {
        $data = $request->all();
        $cartInstance = $data['cartInstance'] ?? '';
        $posIdentifier = $data['posIdentifier'] ?? '';
        $exVat = (bool) ($data['prices_ex_vat'] ?? false);

        $posCart = POSCart::where('identifier', $posIdentifier)->first();
        if ($posCart) {
            $posCart->prices_ex_vat = $exVat;
            $posCart->save();
        }

        return response()->json($this->updateCart($cartInstance, $posIdentifier));
    }

    public function retrieveCartForCustomer(Request $request): JsonResponse
    {
        $data = $request->all();
        $userId = $data['userId'] ?? null;

        $posCart = POSCart::where('user_id', $userId)->where('status', 'active')->first();
        if ($posCart) {
            $cartInstance = 'customer-pos';
            $posIdentifier = $posCart['identifier'];
            $discountCode = $posCart['discount_code'];

            return response()->json(
                $this->updateCart($cartInstance, $posIdentifier, $discountCode)
            );
        }

        return response()->json([
            'success' => false,
            'message' => 'Geen actieve winkelwagen gevonden voor deze klant',
        ], 404);
    }

    /**
     * Wat het klantenscherm toont, en niets meer. Dit endpoint wordt continu
     * opgevraagd: geen betaalmethodes of verzendadvies, en een uitlezing past
     * nooit een kortingscode toe. De mobiele app houdt retrieveCartForCustomer.
     */
    public function retrieveCustomerDisplay(Request $request): JsonResponse
    {
        $posCart = POSCart::where('user_id', $request->input('userId'))->where('status', 'active')->first();

        if (! $posCart) {
            return response()->json([
                'success' => false,
                'message' => 'Geen actieve winkelwagen gevonden voor deze klant',
            ], 404);
        }

        $discountCodes = $posCart->appliedDiscountCodeRecords();
        $totals = $this->calculatePosCartTotals($posCart, $discountCodes);

        $shippingMethod = $posCart->shipping_method_id ? ShippingMethod::find($posCart->shipping_method_id) : null;
        $shippingCosts = $shippingMethod ? PosShippingAdvisor::costsFor($posCart, $shippingMethod) : 0.0;

        $subtotalIncl = (float) ($totals['subtotal'] ?? 0);
        $giftCardsVat = (float) ($totals['giftCardsVat'] ?? 0);
        $vatTotal = round((float) ($totals['vat'] ?? 0) - $giftCardsVat, 2);
        $giftCardsTotal = (float) ($totals['giftCardsTotal'] ?? 0);
        $vatPercentages = array_map(
            fn ($value) => CurrencyHelper::formatPrice((float) $value),
            $this->applyGiftCardVat((array) ($totals['vatPercentages'] ?? []), $giftCardsVat),
        );

        return response()->json([
            'products' => array_reverse(array_values($posCart->products ?? [])),
            'activeDiscountCode' => (string) ($posCart->discount_code ?? ($discountCodes->first()->code ?? '')) ?: null,
            'discount' => CurrencyHelper::formatPrice((float) ($totals['discount'] ?? 0)),
            'vat' => CurrencyHelper::formatPrice($vatTotal),
            'vatPercentages' => $vatPercentages,
            'subTotal' => CurrencyHelper::formatPrice($posCart->prices_ex_vat ? $subtotalIncl - (float) ($totals['vat'] ?? 0) : $subtotalIncl),
            'total' => CurrencyHelper::formatPrice(round(max(0, $subtotalIncl + (float) $shippingCosts - $giftCardsTotal), 2)),
        ]);
    }

    private function normalizePosCartItem(array $chosenProduct): object
    {
        $options = $chosenProduct['options'] ?? [];
        $options['options'] = $options['options'] ?? [];

        foreach (PosCartExtras::selections($chosenProduct['extra'] ?? []) as $productExtraOptionIds) {
            foreach ($productExtraOptionIds as $productExtraOptionId) {
                $options['options'][(string) $productExtraOptionId] = [
                    'quantity' => (int) ($chosenProduct['quantity'] ?? 1),
                ];
            }
        }

        // Ingevulde teksten tellen mee onder dezelfde sleutel als in de
        // webshopwagen; getShoppingCartItemPrice() rekent dan de meerprijs
        // van de extra per stuk.
        foreach (PosCartExtras::textInputs($chosenProduct) as $productExtraId => $value) {
            $options['options']['product-extra-input-' . $productExtraId] = [
                'quantity' => (int) ($chosenProduct['quantity'] ?? 1),
                'value' => $value,
            ];
        }

        if (! empty($chosenProduct['customProduct'])) {
            $options['customProduct'] = true;
        }
        if (! empty($chosenProduct['isCustomPrice'])) {
            $options['isCustomPrice'] = true;
        }

        if (isset($chosenProduct['singlePrice'])) {
            $options['singlePrice'] = (float) $chosenProduct['singlePrice'];
        }

        if (isset($chosenProduct['vat_rate'])) {
            $options['vat_rate'] = $chosenProduct['vat_rate'];
        } elseif (isset($chosenProduct['vatPercentage'])) {
            $options['vat_rate'] = $chosenProduct['vatPercentage'];
        }

        return (object) [
            'qty' => max(1, (int) ($chosenProduct['quantity'] ?? 1)),
            'quantity' => max(1, (int) ($chosenProduct['quantity'] ?? 1)),
            'product_id' => $chosenProduct['id'] ?? null,
            'name' => $chosenProduct['name'] ?? null,
            'price' => $chosenProduct['price'] ?? null,
            'options' => $options,
            'model' => null,
        ];
    }

    /**
     * Omzet per btw-tarief uit de regels van calculatePosCartTotals(), als
     * basis voor de verdeling van de verzendkosten-btw.
     *
     * @return array<string, float>
     */
    private function amountPerRateFromPosLines(array $lines): array
    {
        $amounts = [];

        foreach ($lines as $line) {
            $key = OssVat::rateKey((float) ($line['vat_rate'] ?? 0));
            $amounts[$key] = ($amounts[$key] ?? 0.0) + (float) ($line['line_total'] ?? 0);
        }

        return $amounts;
    }

    /**
     * De btw die verzilverde promobonnen van de btw afhalen: 21% over het
     * gebruikte bedrag. Een verkochte bon (DiscountCode::isSoldGiftcard()) is
     * een meervoudige voucher en dus betaalmiddel zonder btw-effect.
     *
     * @param  array<int, array{discount_code_id?: int, redeemed?: float}>  $redemptions
     */
    private function promoGiftCardVat(array $redemptions): float
    {
        $vat = 0.0;

        foreach ($redemptions as $redemption) {
            $redeemed = (float) ($redemption['redeemed'] ?? 0);

            if ($redeemed <= 0) {
                continue;
            }

            $card = DiscountCode::find((int) ($redemption['discount_code_id'] ?? 0));

            if ($card && $card->isSoldGiftcard()) {
                continue;
            }

            $vat += DiscountCode::amountDiscountVat($redeemed);
        }

        return $vat;
    }

    /**
     * Trekt de promobon-btw af van het 21%-tarief in een btw-uitsplitsing.
     */
    private function applyGiftCardVat(array $vatPercentages, float $giftCardsVat): array
    {
        if ($giftCardsVat <= 0) {
            return $vatPercentages;
        }

        $rate = OssVat::rateKey((float) DiscountCode::AMOUNT_DISCOUNT_VAT_RATE);
        $vatPercentages[$rate] = round((float) ($vatPercentages[$rate] ?? 0) - $giftCardsVat, 2);

        return $vatPercentages;
    }

    private function calculateVatFromGross(float $gross, float $vatRate): float
    {
        if ($vatRate <= 0) {
            return 0.0;
        }

        $divider = 1 + ($vatRate / 100);
        if ($divider <= 0) {
            return 0.0;
        }

        return $gross - ($gross / $divider);
    }

    /**
     * Toon per regel wat er echt gerekend wordt vóór kortingscodes. De
     * opgeslagen regelprijs is de catalogusprijs; staffelkorting (en een
     * klantprijs) zit alleen in calculatePosCartTotals. Zonder dit telden de
     * regels op de kassabon op tot meer dan het subtotaal, zonder te zien waarom.
     */
    public function applyEffectiveLinePrices(array $products, array $lines, string $mode): array
    {
        $effective = [];
        foreach ($lines as $line) {
            $key = (string) ($line['source_identifier'] ?? '');
            if ($key !== '') {
                $effective[$key] = (float) ($line['line_total_without_discount'] ?? 0);
            }
        }

        foreach ($products as &$product) {
            $product['priceFormattedOriginal'] = null;
            $key = (string) ($product['identifier'] ?? '');
            if ($key === '' || ! array_key_exists($key, $effective)) {
                continue;
            }

            $stored = round((float) ($product['price'] ?? 0), 2);
            $actual = round($effective[$key], 2);
            if (abs($stored - $actual) < 0.01) {
                continue;
            }

            $vatRate = $product['vat_rate'] ?? 21;
            $actualDisplay = VatDisplay::formatLinePrice($actual, $vatRate, $mode);
            $product['priceFormattedPrimary'] = $actualDisplay['primary'];
            $product['priceFormattedSecondary'] = $actualDisplay['secondary'];

            if ($actual < $stored) {
                $product['priceFormattedOriginal'] = VatDisplay::formatLinePrice($stored, $vatRate, $mode)['primary'];
            }
        }
        unset($product);

        return $products;
    }

    public function calculatePosCartTotals(POSCart $posCart, $discountCodes = null): array
    {
        // Normaliseer naar Collection<DiscountCode>. Backwards-compat: een
        // enkele `DiscountCode` blijft werken; bij `null` worden de codes uit
        // POSCart->appliedDiscountCodeRecords() gebruikt (incl. legacy single).
        if ($discountCodes instanceof DiscountCode) {
            $discountCodes = collect([$discountCodes]);
        } elseif (is_array($discountCodes)) {
            $discountCodes = collect($discountCodes);
        } elseif (! ($discountCodes instanceof Collection)) {
            $discountCodes = $posCart->appliedDiscountCodeRecords();
        }

        $percentageDiscount = $discountCodes->first(fn ($d) => ($d->type ?? null) === 'percentage');
        $amountDiscounts = $discountCodes->filter(fn ($d) => ($d->type ?? null) === 'amount')->values();

        $products = $posCart->products ?? [];
        $customerUser = $posCart->customer_user_id ? User::find($posCart->customer_user_id) : null;

        $lines = [];
        $subtotal = 0.0;
        $subtotalWithoutDiscount = 0.0;
        $vatTotal = 0.0;
        $vatPercentages = [];

        // Volumekorting telt standaard alle varianten uit een productgroep samen,
        // net als in de webshop-winkelwagen (CartHelper::syncVolumeDiscounts()).
        $posProductIds = collect($products)
            ->filter(fn ($p) => (int) ($p['quantity'] ?? 0) > 0 && ! ($p['customProduct'] ?? false))
            ->pluck('id')
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique();
        $posGroupKeys = Product::query()
            ->whereIn('id', $posProductIds)
            ->get(['id', 'product_group_id'])
            ->mapWithKeys(fn (Product $p) => [$p->id => $p->product_group_id ? 'group-' . $p->product_group_id : 'product-' . $p->id]);
        $posGroupQuantities = [];
        foreach ($products as $p) {
            $key = $posGroupKeys[(int) ($p['id'] ?? 0)] ?? null;
            if ($key && ! ($p['customProduct'] ?? false)) {
                $posGroupQuantities[$key] = ($posGroupQuantities[$key] ?? 0) + max(0, (int) ($p['quantity'] ?? 0));
            }
        }

        // Alle regels in één query, ook losse regels met een numeriek id: die
        // werden per regel opgehaald en krijgen hetzelfde model als voorheen.
        $lineProductIds = collect($products)
            ->filter(fn ($p) => (int) ($p['quantity'] ?? 0) >= 1 && ! empty($p['id']) && is_numeric($p['id']))
            ->map(fn ($p) => (int) $p['id'])
            ->unique()
            ->values();
        $lineModels = $lineProductIds->isEmpty()
            ? collect()
            : Product::with(['volumeDiscounts', 'productCategories'])->whereIn('id', $lineProductIds)->get()->keyBy('id');

        $lineExtras = new PosLineExtras();

        foreach ($products as $chosenProduct) {
            $qty = (int) ($chosenProduct['quantity'] ?? 0);
            if ($qty < 1) {
                continue;
            }

            $item = $this->normalizePosCartItem($chosenProduct);

            $model = null;
            if (! empty($item->product_id) && is_numeric($item->product_id)) {
                $model = $lineModels->get((int) $item->product_id);
            }
            $item->model = $model;

            $posGroupKey = $model ? ($posGroupKeys[$model->id] ?? null) : null;
            if ($posGroupKey && isset($posGroupQuantities[$posGroupKey])) {
                $options = (array) ($item->options ?? []);
                $options['volumeDiscountQuantity'] = $posGroupQuantities[$posGroupKey];
                $item->options = $options;
            }

            // Een klant- of prijsgroepprijs mag een prijs die een mens zelf
            // heeft ingetypt niet overschrijven. isCustomPrice en customProduct
            // staan alleen op een regel waar dat gebeurd is: de kassamedewerker
            // die de regelprijs aanpast (POSPage::submitChangeProductForm) of
            // een los ingevoerd product. Een regel die gewoon uit de catalogus
            // in de kassabon komt draagt ze niet, dus die krijgt de klantprijs
            // nog steeds.
            //
            // Zonder deze uitzondering viel de handmatige prijs terug op de
            // catalogusprijs zodra er een klant aan de kassabon hing, wat
            // gebeurt zodra je een bestelling met klantgegevens naar de kassa
            // kopieert. Dat raakte niet alleen het scherm: het afrekenen loopt
            // langs dezelfde berekening, dus de klant werd ook echt het oude
            // bedrag in rekening gebracht.
            $hasManualPrice = (bool) ($chosenProduct['isCustomPrice'] ?? false)
                || (bool) ($chosenProduct['customProduct'] ?? false);

            if ($customerUser && $model && ! $hasManualPrice) {
                $options = (array) ($item->options ?? []);
                $options['singlePrice'] = (float) $model->priceForUser($customerUser);
                $options['isCustomPrice'] = true;
                // Staffelkorting hangt af van de klant op de bon, niet van de
                // ingelogde kassamedewerker: op een klant- of prijsgroepprijs
                // komt geen staffel, net als in de webshop.
                $options['priceUserId'] = $customerUser->id;
                $item->options = $options;
            }

            $lineWithoutDiscount = (float) Product::getShoppingCartItemPrice($item, null);
            $lineWithDiscount = $lineWithoutDiscount;

            if ($percentageDiscount) {
                $lineWithDiscount = (float) Product::getShoppingCartItemPrice($item, $percentageDiscount);
            }

            // Een met de hand aangepaste prijs van een extra: het verschil met
            // de databaseprijs (die getShoppingCartItemPrice al meerekende)
            // komt erbij. Een procentuele code geldt er naar verhouding ook op.
            if ($model && ! empty($chosenProduct['extra_prices'])) {
                $extrasDelta = $lineExtras->overrideDelta($chosenProduct);
                if ($extrasDelta != 0.0) {
                    $ratio = $lineWithoutDiscount > 0 ? $lineWithDiscount / $lineWithoutDiscount : 1.0;
                    $lineWithoutDiscount = max(0.0, $lineWithoutDiscount + $extrasDelta);
                    $lineWithDiscount = max(0.0, $lineWithDiscount + $extrasDelta * $ratio);
                }
            }

            $subtotal += $lineWithDiscount;
            $subtotalWithoutDiscount += $lineWithoutDiscount;

            $vatRate = (float) ($item->options['vat_rate'] ?? ($model->vat_rate ?? $model->tax_rate ?? 21));
            $lineVat = $this->calculateVatFromGross($lineWithDiscount, $vatRate);

            $vatTotal += $lineVat;
            $vatPercentages[(string) $vatRate] = ($vatPercentages[(string) $vatRate] ?? 0) + $lineVat;

            $lines[] = [
                'source_identifier' => $chosenProduct['identifier'] ?? Str::random(),
                'product_id' => $item->product_id,
                'name' => $chosenProduct['name'] ?? ($model?->getTranslation('name', app()->getLocale()) ?? $item->name),
                'quantity' => $qty,
                'vat_rate' => $vatRate,
                'line_total' => round($lineWithDiscount, 2),
                'line_total_without_discount' => round($lineWithoutDiscount, 2),
                'discount' => round(max(0, $lineWithoutDiscount - $lineWithDiscount), 2),
                'is_custom' => (bool) ($chosenProduct['customProduct'] ?? false) || (bool) ($chosenProduct['isCustomPrice'] ?? false) || ! $model,
            ];
        }

        $discount = max(0, $subtotalWithoutDiscount - $subtotal);
        $discountCodeBreakdown = [];

        if ($percentageDiscount) {
            $discountCodeBreakdown[] = [
                'code' => (string) $percentageDiscount->code,
                'discount_code_id' => (int) $percentageDiscount->id,
                'type' => 'percentage',
                'discount_percentage' => (float) ($percentageDiscount->discount_percentage ?? 0),
                'discount_amount' => 0.0,
                'applied_amount' => round($discount, 2),
            ];
        }

        $fixedDiscountVat = 0.0;

        foreach ($amountDiscounts as $amountDiscount) {
            $fixedDiscount = min($subtotal, (float) ($amountDiscount->discount_amount ?? 0));

            $discountCodeBreakdown[] = [
                'code' => (string) $amountDiscount->code,
                'discount_code_id' => (int) $amountDiscount->id,
                'type' => 'amount',
                'discount_percentage' => 0.0,
                'discount_amount' => (float) ($amountDiscount->discount_amount ?? 0),
                'applied_amount' => round($fixedDiscount, 2),
            ];

            // Eén kortingsbedrag op de bon, niet verdeeld over de regels. De btw
            // van de regels blijft staan; de korting haalt 21% btw over het
            // gebruikte bedrag eraf (DiscountCode::AMOUNT_DISCOUNT_VAT_RATE).
            if ($fixedDiscount > 0) {
                $subtotal = round($subtotal - $fixedDiscount, 2);
                $discount = round($discount + $fixedDiscount, 2);
                $fixedDiscountVat += DiscountCode::amountDiscountVat($fixedDiscount);
            }
        }

        if ($fixedDiscountVat > 0) {
            $rate = OssVat::rateKey((float) DiscountCode::AMOUNT_DISCOUNT_VAT_RATE);
            $vatTotal -= $fixedDiscountVat;
            $vatPercentages[$rate] = ($vatPercentages[$rate] ?? 0) - $fixedDiscountVat;
        }

        $vatPercentages = collect($vatPercentages)
            ->map(fn ($value) => round((float) $value, 2))
            ->toArray();

        // Cadeaubonnen worden NA discount-code-toepassing afgetrokken van het
        // totaal en als losse 'gift_card_redemption' regel teruggegeven. Per
        // cadeaubon gebruiken we min(saldo, resterend totaal) zodat de
        // volgorde-eerst-toegevoegd-eerst-uitgeput logica werkt.
        $appliedGiftCards = is_array($posCart->applied_gift_cards) ? $posCart->applied_gift_cards : [];
        $giftCardLines = [];
        $giftCardRedemptionTotal = 0.0;
        $remaining = round((float) $subtotal, 2);

        foreach ($appliedGiftCards as $entry) {
            $balance = round((float) ($entry['balance'] ?? 0), 2);
            if ($balance <= 0 || $remaining <= 0) {
                $giftCardLines[] = [
                    'code' => (string) ($entry['code'] ?? ''),
                    'discount_code_id' => (int) ($entry['discount_code_id'] ?? 0),
                    'balance' => $balance,
                    'redeemed' => 0.0,
                ];

                continue;
            }
            $redeem = round(min($balance, $remaining), 2);
            $remaining = round($remaining - $redeem, 2);
            $giftCardRedemptionTotal = round($giftCardRedemptionTotal + $redeem, 2);

            $giftCardLines[] = [
                'code' => (string) ($entry['code'] ?? ''),
                'discount_code_id' => (int) ($entry['discount_code_id'] ?? 0),
                'balance' => $balance,
                'redeemed' => $redeem,
            ];
        }

        return [
            'lines' => $lines,
            'subtotal' => round(max(0, $subtotal), 2),
            'subtotalWithoutDiscount' => round(max(0, $subtotalWithoutDiscount), 2),
            'discount' => round(max(0, $discount), 2),
            'discountCodes' => $discountCodeBreakdown,
            // Kan negatief zijn (korting op alleen 9%-producten); bewust niet
            // geklemd, zodat het zo in de boekhouding komt.
            'vat' => round($vatTotal, 2),
            'vatPercentages' => $vatPercentages,
            'giftCards' => $giftCardLines,
            'giftCardsTotal' => $giftCardRedemptionTotal,
            // De btw die verzilverde promobonnen eraf halen (21%). Zit bewust
            // NIET in 'vat'/'vatPercentages' (een concept bewaart die zonder
            // bonnen); afreken- en weergavecode trekken dit er zelf vanaf.
            // Verkochte bonnen zijn betaalmiddel en tellen hier niet mee.
            'giftCardsVat' => round($this->promoGiftCardVat($giftCardLines), 2),
            'totalAfterGiftCards' => round(max(0, $subtotal - $giftCardRedemptionTotal), 2),
        ];
    }
}
