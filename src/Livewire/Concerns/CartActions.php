<?php

namespace Dashed\DashedEcommerceCore\Livewire\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Dashed\DashedCore\Classes\Sites;
use Filament\Notifications\Notification;
use Dashed\DashedCore\Classes\RateLimits;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedEcommerceCore\Classes\ShoppingCart;
use Dashed\DashedEcommerceCore\Classes\ProductExtraFile;
use Dashed\DashedEcommerceCore\Models\EcommerceActionLog;
use Dashed\DashedEcommerceCore\Classes\CustomerPurchaseLimit;
use Dashed\DashedEcommerceCore\Services\Meta\AddToCartPayload;

trait CartActions
{
    public $suggestedProducts = [];

    public $suggestedProductGroups = [];
    public $crossSellProducts = [];
    public \Illuminate\Database\Eloquent\Collection|Collection|array $shippingMethods = [];
    public ?array $extras = [];
    public ?array $hiddenOptions = [];
    public string|int $quantity = 1;
    public array $files = [];
    public $cartType = 'default';

    public function checkCart(?string $status = null, ?string $message = null)
    {
        if ($status) {
            if ($status == 'error') {
                $status = 'danger';
            }

            Notification::make()
                ->$status()
                ->title($message)
                ->send();
        }

        $cartChanged = cartHelper()->removeInvalidItems();

        if ($cartChanged) { //If cartPopup info dissapears, removeInvalidItems has changed the cart, known bug
            $this->dispatch('refreshCart');
        }
    }

    /**
     * Toon één waarschuwing met per product een regel wanneer er meer in de
     * winkelwagen ligt dan direct leverbaar is. Wordt bewust alleen aangeroepen
     * bij een echte mutatie (toevoegen/aantal wijzigen) en NIET in checkCart(),
     * zodat de melding niet bij elke page load opnieuw verschijnt.
     */
    public function notifyBackorders(): void
    {
        $backorderNotices = cartHelper()->getBackorderNotices();

        if ($backorderNotices) {
            Notification::make()
                ->warning()
                ->title(Translation::get('cart-backorder-title', 'cart', 'Niet alle producten zijn volledig op voorraad'))
                ->body(new HtmlString(implode('<br>', array_map('e', $backorderNotices))))
                ->send();
        }
    }

    /**
     * Verzoeklimiet voor Livewire-acties, waar geen routemiddleware tussen
     * zit. Geeft true als de actie door mag; meldt anders de wachttijd.
     */
    protected function passesCartRateLimit(string $limiter, string $action): bool
    {
        $seconds = RateLimits::hit($limiter, $action.'|'.(request()->ip() ?: 'unknown'));

        if ($seconds === null) {
            return true;
        }

        $this->checkCart('danger', Translation::get('too-many-attempts', 'cart', 'Te veel pogingen, probeer het over :seconds: seconden opnieuw.', 'text', [
            'seconds' => $seconds,
        ]));

        return false;
    }

    public function changeQuantity(string $rowId = '', int $quantity = 0)
    {
        // A Livewire call without arguments used to fail with a BindingResolutionException (500).
        if ($rowId === '') {
            return;
        }

        if (! $this->passesCartRateLimit('dashed-cart', 'change-quantity')) {
            return;
        }

        $response = cartHelper()->changeQuantity($rowId, $quantity);

        if (($response['dispatch'] ?? false)) {
            $this->dispatch($response['dispatch']['event'], $response['dispatch']['data']);
        }

        $this->checkCart($response['status'], $response['message']);
        $this->notifyBackorders();
        $this->fillPrices();
        $this->dispatch('refreshCart');
    }

    public function applyDiscountCode()
    {
        // Kortingscodes en cadeaubonnen zijn te raden; zonder limiet is dit
        // een brute-force-ingang.
        if (! $this->passesCartRateLimit('dashed-discount-code', 'apply')) {
            return;
        }

        $response = cartHelper()->applyDiscountCode($this->discountCode);
        $this->checkCart($response['status'], $response['message']);
        $this->fillPrices();
    }

    public function removeGiftcard(string $code)
    {
        cartHelper()->removeGiftcard($code);
        $this->checkCart('success', Translation::get('giftcard-removed', 'cart', 'Cadeaubon verwijderd.'));
        $this->fillPrices();
    }

    public function getSuggestedProducts()
    {
        $this->suggestedProducts = ShoppingCart::getCrossSellAndSuggestedProducts();
        $this->suggestedProductGroups = ShoppingCart::getCrossSellAndSuggestedProductGroups();
        $this->crossSellProducts = ShoppingCart::getCrossSellProducts();
    }

    public function addToCart(?int $productId = null)
    {
        $product = $productId ? Product::find($productId) : ($this->product ?? null);

        cartHelper()->setCartType($this->cartType);

        // Als jij in je component shipping method/zone instelt, zorg dan dat je dit ook doet:
        // cartHelper()->setShippingMethod($this->shippingMethod?->id);
        // cartHelper()->setShippingZone($this->shippingMethod?->shipping_zone_id);

        if (! $product) {
            return $this->checkCart('danger', Translation::get('choose-a-product', $this->cartType, 'Please select a product'));
        }

        $cartUpdated = false;
        // Cart-math gebruikt altijd incl-prijzen; niet de accessor (die levert ex
        // op voor users met `show_prices_ex_vat`).
        $productPrice = (float) $product->priceForUser();
        $discountedProductPrice = $product->getRawOriginal('discount_price') > 0
            ? (float) $product->getRawOriginal('discount_price')
            : 0;
        $options = [];

        foreach ($product->allProductExtras() as $extraKey => $productExtra) {
            $productExtraPrice = 0;

            $productExtraParentPrice = (float) $productExtra->priceForUser();
            if ((($this->extras[$extraKey]['value'] ?? false) || ($this->files[$productExtra->id] ?? false)) && $productExtraParentPrice) {
                $productPrice += $productExtraParentPrice;
                $productExtraPrice += $productExtraParentPrice;
                $discountedProductPrice += $productExtraParentPrice;
            }

            if ($productExtra->type == 'single' || $productExtra->type == 'imagePicker') {
                $productValue = $this->extras[$extraKey]['value'] ?? null;

                if ($productExtra->required && ! $productValue) {
                    return $this->checkCart('danger', Translation::get('select-option-for-product-extra', 'products', 'Select an option for :optionName:', 'text', [
                        'optionName' => $productExtra->name,
                    ]));
                }

                if ($productValue) {
                    if ($productValue === true) {
                        $productValue = $this->extras[$extraKey]['id'];
                    }

                    // Alleen een optie van deze extra; een onbekend id komt uit
                    // een gemanipuleerde staat en zou anders zonder meerprijs
                    // als gekozen tellen.
                    $productExtraOption = $productExtra->productExtraOptions->firstWhere('id', $productValue);

                    if (! $productExtraOption) {
                        return $this->checkCart('danger', Translation::get('select-option-for-product-extra', 'products', 'Select an option for :optionName:', 'text', [
                            'optionName' => $productExtra->name,
                        ]));
                    }

                    if ($productExtraOption) {
                        if ($productExtraOption->calculate_only_1_quantity) {
                            $productPrice += ($productExtraOption->priceForUser() / $this->quantity);
                            $productExtraPrice += ($productExtraOption->priceForUser() / $this->quantity);
                            $discountedProductPrice += ($productExtraOption->priceForUser() / $this->quantity);
                        } else {
                            $productPrice += $productExtraOption->priceForUser();
                            $productExtraPrice += $productExtraOption->priceForUser();
                            $discountedProductPrice += $productExtraOption->priceForUser();
                        }

                        $options[$productExtraOption->id] = [
                            'name' => $productExtra->name,
                            'value' => $productExtraOption->value,
                            'price' => $productExtraPrice,
                        ];
                    }
                }
            } elseif ($productExtra->type == 'checkbox') {
                $productValue = $this->extras[$extraKey]['value'] ?? null;

                if ($productExtra->required && ! $productValue) {
                    return $this->checkCart('danger', Translation::get('select-checkbox-for-product-extra', 'products', 'Select the checkbox for :optionName:', 'text', [
                        'optionName' => $productExtra->name,
                    ]));
                }

                if ($productValue) {
                    $optionId = $this->extras[$extraKey]['product_extra_options'][0]['id'] ?? null;
                    $productExtraOption = $optionId ? $productExtra->productExtraOptions->firstWhere('id', $optionId) : null;

                    if ($optionId && ! $productExtraOption) {
                        return $this->checkCart('danger', Translation::get('select-checkbox-for-product-extra', 'products', 'Select the checkbox for :optionName:', 'text', [
                            'optionName' => $productExtra->name,
                        ]));
                    }

                    if ($productExtraOption) {
                        if ($productExtraOption->calculate_only_1_quantity) {
                            $productPrice += ($productExtraOption->priceForUser() / $this->quantity);
                            $productExtraPrice += ($productExtraOption->priceForUser() / $this->quantity);
                            $discountedProductPrice += ($productExtraOption->priceForUser() / $this->quantity);
                        } else {
                            $productPrice += $productExtraOption->priceForUser();
                            $productExtraPrice += $productExtraOption->priceForUser();
                            $discountedProductPrice += $productExtraOption->priceForUser();
                        }

                        $options[$productExtraOption->id] = [
                            'name' => $productExtra->name,
                            'value' => $productExtraOption->value,
                            'price' => $productExtraPrice,
                        ];
                    }
                }
            } elseif ($productExtra->type == 'multiple') {
                $productValues = $this->extras[$extraKey]['value'] ?? null;

                if ($productExtra->required && ! $productValues) {
                    return $this->checkCart('danger', Translation::get('select-multiple-for-product-extra', 'products', 'Select at least 1 option for :optionName:', 'text', [
                        'optionName' => $productExtra->name,
                    ]));
                }

                if ($productValues) {
                    $customValues = [];

                    foreach ((array) $productValues as $productValue) {
                        $productExtraOption = $productExtra->productExtraOptions->firstWhere('id', $productValue);

                        // Een numerieke waarde is een optie-id; een onbekend id
                        // is geen eigen tekstwaarde maar een gemanipuleerde
                        // keuze die anders gratis mee zou gaan.
                        if (! $productExtraOption && (is_numeric($productValue) || ! is_string($productValue))) {
                            return $this->checkCart('danger', Translation::get('select-multiple-for-product-extra', 'products', 'Select at least 1 option for :optionName:', 'text', [
                                'optionName' => $productExtra->name,
                            ]));
                        }

                        if ($productExtraOption) {
                            if ($productExtraOption->calculate_only_1_quantity) {
                                $productPrice += ($productExtraOption->priceForUser() / $this->quantity);
                                $productExtraPrice += ($productExtraOption->priceForUser() / $this->quantity);
                                $discountedProductPrice += ($productExtraOption->priceForUser() / $this->quantity);
                            } else {
                                $productPrice += $productExtraOption->priceForUser();
                                $productExtraPrice += $productExtraOption->priceForUser();
                                $discountedProductPrice += $productExtraOption->priceForUser();
                            }

                            $options[$productExtraOption->id] = [
                                'name' => $productExtra->name,
                                'value' => $productExtraOption->value,
                                'price' => $productExtraPrice,
                            ];
                        } else {
                            $customValues[] = $productValue;
                        }
                    }

                    if ($customValues) {
                        $options['custom-value-' . rand(0, 1000000)] = [
                            'name' => $productExtra->name,
                            'value' => $customValues,
                            'price' => $productExtraPrice,
                        ];
                    }
                }
            } elseif ($productExtra->type == 'input') {
                $productValue = $this->extras[$extraKey]['value'] ?? null;

                if ($productExtra->required && ! $productValue) {
                    return $this->checkCart('danger', Translation::get('fill-option-for-product-extra', 'products', 'Fill the input field for :optionName:', 'text', [
                        'optionName' => $productExtra->name,
                    ]));
                }

                if ($productValue) {
                    if ($productValue === true) {
                        $productValue = $this->extras[$extraKey]['id'];
                    }

                    $options['product-extra-input-' . $productExtra->id] = [
                        'name' => $productExtra->name,
                        'value' => $productValue,
                        'price' => $productExtraPrice,
                    ];
                }
            } elseif ($productExtra->type == 'file') {
                $productValue = $this->files[$productExtra->id] ?? null;

                if (! $productValue) {
                    $productValue = $this->extras[$extraKey]['value'] ?? null;
                }

                if ($productExtra->required && ! ($productValue['value'] ?? null)) {
                    return $this->checkCart('danger', Translation::get('file-upload-option-for-product-extra', 'products', 'Upload an file for option :optionName:', 'text', [
                        'optionName' => $productExtra->name,
                    ]));
                }

                if ($productValue['value'] ?? false) {
                    $resolvedFile = ProductExtraFile::resolve($productValue['value']);

                    if (! $resolvedFile) {
                        return $this->checkCart('danger', Translation::get('invalid-file-for-product-extra', 'products', 'The file for option :optionName: is not allowed. Allowed: :allowed:', 'text', [
                            'optionName' => $productExtra->name,
                            'allowed' => implode(', ', ProductExtraFile::ALLOWED_EXTENSIONS),
                        ]));
                    }

                    $value = $resolvedFile['value'];
                    $path = $resolvedFile['path'];
                }

                if (($value ?? false) && ($path ?? false)) {
                    $options['product-extra-file-' . $productExtra->id] = [
                        'name' => $productExtra->name,
                        'value' => $value,
                        'path' => $path,
                        'price' => $productExtraPrice,
                    ];
                }
            } else {
                foreach ($productExtra->productExtraOptions as $option) {
                    $productOptionValue = $option['value'] ?? null;

                    if ($productExtra->required && ! $productOptionValue) {
                        return $this->checkCart('danger', Translation::get('select-multiple-options-for-product-extra', 'products', 'Select one or more options for :optionName:', 'text', [
                            'optionName' => $productExtra->name,
                        ]));
                    }

                    if ($productOptionValue) {
                        if ($option->calculate_only_1_quantity) {
                            $productPrice = $productPrice + ($option->price / $this->quantity);
                            $productExtraPrice = $productPrice + ($option->price / $this->quantity);
                            $discountedProductPrice = $productPrice + ($option->price / $this->quantity);
                        } else {
                            $productPrice = $productPrice + $option->price;
                            $productExtraPrice = $productPrice + $option->price;
                            $discountedProductPrice = $productPrice + $option->price;
                        }

                        $options[$option->id] = [
                            'name' => $productExtra->name,
                            'value' => $option->value,
                            'price' => $productExtraPrice,
                        ];
                    }
                }
            }
        }

        $attributes['discountPrice'] = $discountedProductPrice;
        $attributes['originalPrice'] = $productPrice;
        $attributes['options'] = $options;
        $attributes['hiddenOptions'] = $this->hiddenOptions;

        if (! $productPrice) {
            Notification::make()
                ->danger()
                ->title(Translation::get('product-price-zero', $this->cartType, 'De prijs mag niet op 0 staan, neem contact met ons op om de bestelling af te ronden'))
                ->send();

            return;
        }

        // Aankooplimiet over alle regels van het product (en met
        // limit_purchases_whole_group over alle varianten samen): niet meer
        // toevoegen dan er nog past, anders kon maat M + maat L wel.
        $purchaseLimitReached = false;
        $roomInCart = CustomerPurchaseLimit::roomInCart($product, cartHelper()->getCartItems());
        if ($roomInCart !== null && (int) $this->quantity > $roomInCart) {
            if ($roomInCart <= 0) {
                return $this->checkCart('danger', CustomerPurchaseLimit::cartLimitMessage($product, $this->cartType));
            }

            $this->quantity = $roomInCart;
            $purchaseLimitReached = true;
        }

        // MERGE: zelfde product + zelfde options + zelfde hidden options
        $cartItems = cartHelper()->getCartItems();
        foreach ($cartItems as $cartItem) {
            if (
                $cartItem->model
                && $cartItem->model->id == $product->id
                && ($attributes['options'] ?? []) == ($cartItem->options['options'] ?? [])
                && ($attributes['hiddenOptions'] ?? []) == ($cartItem->options['hiddenOptions'] ?? [])
            ) {
                $newQuantity = (int) $cartItem->qty + (int) $this->quantity;

                if ($product->limit_purchases_per_customer && $newQuantity > $product->limit_purchases_per_customer_limit) {
                    cartHelper()->changeQuantity($cartItem->rowId, (int) $product->limit_purchases_per_customer_limit);
                    EcommerceActionLog::createLog('add_to_cart', $product->limit_purchases_per_customer_limit - $cartItem->qty, productId: $product->id);

                    return $this->checkCart('danger', Translation::get('product-only-x-purchase-per-customer', $this->cartType, 'You can only purchase :quantity: of this product', 'text', [
                        'quantity' => $product->limit_purchases_per_customer_limit,
                    ]));
                }

                cartHelper()->changeQuantity($cartItem->rowId, $newQuantity);
                EcommerceActionLog::createLog('add_to_cart', $newQuantity - $cartItem->qty, productId: $product->id);

                $cartUpdated = true;
            }
        }

        // NIEUW item
        if (! $cartUpdated) {
            if ($product->limit_purchases_per_customer && $this->quantity > $product->limit_purchases_per_customer_limit) {
                cartHelper()->addToCart(
                    productId: $product->id,
                    quantity: (int) $product->limit_purchases_per_customer_limit,
                    options: $attributes
                );

                EcommerceActionLog::createLog('add_to_cart', $product->limit_purchases_per_customer_limit, productId: $product->id);

                return $this->checkCart('danger', Translation::get('product-only-x-purchase-per-customer', $this->cartType, 'You can only purchase :quantity: of this product', 'text', [
                    'quantity' => $product->limit_purchases_per_customer_limit,
                ]));
            }

            cartHelper()->addToCart(
                productId: $product->id,
                quantity: (int) $this->quantity,
                options: $attributes
            );

            EcommerceActionLog::createLog('add_to_cart', (int) $this->quantity, productId: $product->id);
        }

        if ($purchaseLimitReached) {
            $this->quantity = 1;
            $this->fillPrices();

            return $this->checkCart('danger', CustomerPurchaseLimit::cartLimitMessage($product, $this->cartType));
        }

        $quantity = (int) $this->quantity;
        $this->quantity = 1;
        $this->hiddenOptions = [];

        $redirectChoice = Customsetting::get('add_to_cart_redirect_to', Sites::getActive(), 'same');

        // Eén payload voor pixel, GTM en TikTok, met het event-ID van het server-event (Conversions API).
        $this->dispatch('productAddedToCart', AddToCartPayload::for($product, $quantity, (float) $productPrice, $options));

        session(['lastAddedProductInCart' => $product]);
        $this->fillPrices();
        $this->notifyBackorders();

        if ($redirectChoice == 'same') {
            return $this->checkCart('success', Translation::get('product-added-to-cart', $this->cartType, 'The product has been added to your cart'));
        } elseif ($redirectChoice == 'cart') {
            $this->checkCart();

            Notification::make()
                ->success()
                ->title(Translation::get('product-added-to-cart', $this->cartType, 'The product has been added to your cart'))
                ->send();

            return redirect(ShoppingCart::getCartUrl());
        } elseif ($redirectChoice == 'checkout') {
            $this->checkCart();

            Notification::make()
                ->success()
                ->title(Translation::get('product-added-to-cart', $this->cartType, 'The product has been added to your cart'))
                ->send();

            return redirect(ShoppingCart::getCheckoutUrl());
        }
    }
}
