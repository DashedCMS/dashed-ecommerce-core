<?php

namespace Dashed\DashedEcommerceCore\Classes;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Storage;
use Filament\Notifications\Notification;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedEcommerceCore\Models\DiscountCode;
use Dashed\DashedEcommerceCore\Models\PaymentMethod;
use Dashed\DashedEcommerceCore\Models\ShippingMethod;
use Dashed\DashedEcommerceCore\Models\Cart as CartModel;
use Dashed\DashedEcommerceCore\Models\EcommerceActionLog;
use Dashed\DashedEcommerceCore\Services\CartActivityLogger;
use Dashed\DashedEcommerceCore\Models\CartItem as CartItemModel;
use Dashed\DashedEcommerceCore\Services\Giftcards\CartGiftcards;
use Dashed\DashedEcommerceCore\Models\ProductGroupVolumeDiscount;

class CartHelper
{
    public static float $total = 0.0;

    public static float $totalWithoutDiscount = 0.0;

    public static float $subtotal = 0.0;

    public static float $discount = 0.0;

    public static float $tax = 0.0;

    public static float $taxWithoutDiscount = 0.0;

    public static float $shippingCosts = 0.0;

    public static float $paymentCosts = 0.0;

    public static float $depositAmount = 0.0;

    public static bool $isPostPayMethod = false;

    public static ?array $totalAmountForVats = [];

    public static ?array $totalVatPerPercentage = [];

    public static ?array $vatPercentageOfTotals = [];

    /** Productbedrag (na procentuele korting) zoals in de btw-basis meegeteld. */
    public static float $productsTotalForVat = 0.0;

    /** Omzet per btw-tarief (incl. 0%) waarnaar de verzendkosten-btw verdeeld wordt. */
    public static array $amountPerRateForShipping = [];

    /** De btw die een vast kortingsbedrag of promobon van de btw afhaalt. */
    public static float $amountDiscountVat = 0.0;

    public static float $vatRates = 0;

    public static array $taxPercentages = [];

    public static int $vatRatesCount = 0;

    public static ?DiscountCode $discountCode = null;

    public static ?string $discountCodeString = null;

    public static bool $calculateInclusiveTax = false;

    public static ?int $shippingMethod = null;

    public static null|array|Collection $allPaymentMethods = [];

    public static ?int $paymentMethod = null;

    public static ?int $shippingZone = null;

    public static null|array|\Illuminate\Database\Eloquent\Collection $depositPaymentMethods = null;

    public static ?int $depositPaymentMethod = null;

    public static bool $vatReverseCharge = false;

    public static bool $vatReverseChargeInitialized = false;

    public static ?string $vatCountry = null;

    public static bool $vatCountryInitialized = false;

    /** @var array<int, bool> verzendmethode-id → wordt er verzonden (geen ophalen) */
    protected static array $shippedByShippingMethod = [];

    public static ?string $cartType = 'default';

    public static null|array|Collection $cartItems = [];

    public static array $cartProductsById = [];

    public static bool $initialized = false;

    public static ?CartModel $cart = null;

    // Flags om te weten wat al berekend is
    public static bool $cartItemsInitialized = false;

    public static bool $discountCodeInitialized = false;

    public static bool $vatBaseInitialized = false;

    public static bool $taxInitialized = false;

    public static bool $subtotalInitialized = false;

    public static bool $totalInitialized = false;

    public static bool $totalWithoutDiscountInitialized = false;

    public static bool $discountInitialized = false;

    public static bool $shippingCostsInitialized = false;

    public static bool $paymentCostsInitialized = false;

    public static bool $depositPaymentMethodsInitialized = false;

    public static bool $depositAmountInitialized = false;

    public static bool $taxPercentagesInitialized = false;

    public static bool $allPaymentMethodsInitialized = false;

    /** @var array<int, array{code: string, discount_code_id: int, redeemed: float}> */
    public static array $giftcardRedemptions = [];

    public static float $giftcardsTotal = 0.0;

    public static float $amountToPay = 0.0;

    public static bool $giftcardsInitialized = false;

    /**
     * Reset alle computed flags zodat we weer vers kunnen rekenen.
     */
    protected function resetComputedFlags(): void
    {
        static::$cartItemsInitialized = false;
        static::$discountCodeInitialized = false;
        static::$vatBaseInitialized = false;
        static::$taxInitialized = false;
        static::$subtotalInitialized = false;
        static::$totalInitialized = false;
        static::$totalWithoutDiscountInitialized = false;
        static::$discountInitialized = false;
        static::$shippingCostsInitialized = false;
        static::$paymentCostsInitialized = false;
        static::$depositPaymentMethodsInitialized = false;
        static::$depositAmountInitialized = false;
        static::$taxPercentagesInitialized = false;
        static::$giftcardsInitialized = false;
        static::$vatReverseChargeInitialized = false;
        static::$vatCountryInitialized = false;
        static::$shippedByShippingMethod = [];
    }

    public function __construct()
    {
        static::$calculateInclusiveTax = Customsetting::get('taxes_prices_include_taxes') ? true : false;
    }

    /**
     * Initialiseert de cart helper voor de huidige request.
     * updateData() wordt ALTIJD uitgevoerd.
     */
    public function initialize(mixed $cartType = null): void
    {
        $this->setCartType($cartType);

        if (static::isInitialized()) {
            return;
        }

        static::$initialized = true;

        $this->updateData();
    }

    /**
     * Volledige herberekening van alle bedragen.
     * Deze functie OVERRIDET ALLES (force = true).
     */
    public function updateData(): void
    {
        $this->setCartType();

        // Eerst alle flags resetten
        $this->resetComputedFlags();

        // Zorg dat we cart loaded hebben
        $this->getOrCreateCart();

        // Sync runtime vars uit DB cart
        static::$shippingMethod = static::$cart?->shipping_method_id;
        static::$shippingZone = static::$cart?->shipping_zone_id;
        static::$paymentMethod = static::$cart?->payment_method_id;
        static::$depositPaymentMethod = static::$cart?->deposit_payment_method_id;
        static::$vatReverseCharge = (bool) data_get(static::$cart?->meta, 'vat_reverse_charge', false);
        static::$vatReverseChargeInitialized = true;
        static::$vatCountry = data_get(static::$cart?->meta, 'vat_country');
        static::$vatCountryInitialized = true;

        // Alles opnieuw berekenen, geforceerd
        $this->setCartItems(true);
        $this->setDiscountCode(false, true);
        $this->setVatBaseInfoForCalculation(true);
        $this->setTax(true);
        $this->setShippingCosts(true);
        $this->setPaymentMethodCosts(true);
        $this->setTotal(true);
        $this->setTotalWithoutDiscount(true);
        $this->setDiscount(true);
        $this->setSubtotal(true);
        $this->setTaxPercentages(true);
        $this->setGiftcards(true);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function getCartItemVatRate(object $cartItem): float
    {
        $product = $cartItem->model ?? $this->getProductForCartItem($cartItem);

        if ($product) {
            return $this->vatRateFor((float) ($product->options['vat_rate'] ?? $product->vat_rate ?? 0));
        }

        return $this->vatRateFor((float) ($cartItem->options['vat_rate'] ?? 0));
    }

    protected function convertGrossToNet(float $price, float $vatRate): float
    {
        if (! static::$calculateInclusiveTax || $vatRate <= 0) {
            return $price;
        }

        return $price / (100 + $vatRate) * 100;
    }

    /**
     * Btw over de verzendkosten. Zonder tarief: het totaal; met tarief: alleen
     * het deel dat onder dat tarief valt. De verdeling over de tarieven volgt
     * de omzet per tarief (zie ShippingVat).
     */
    protected function getRawShippingVat(?float $vatRate = null): float
    {
        $perRate = $this->getRawShippingVatPerRate();

        if ($vatRate === null) {
            return round(array_sum($perRate), 2);
        }

        return (float) ($perRate[OssVat::rateKey($vatRate)] ?? 0.0);
    }

    /**
     * @return array<string, float> verzendkosten-btw per tarief
     */
    protected function getRawShippingVatPerRate(): array
    {
        if (! static::$shippingMethod) {
            return [];
        }

        $shippingMethod = ShippingMethod::find(static::$shippingMethod);
        if (! $shippingMethod) {
            return [];
        }

        $baseCosts = (float) $shippingMethod->costsForCart(static::$shippingZone);
        if ($baseCosts <= 0) {
            return [];
        }

        $this->setVatBaseInfoForCalculation();

        return ShippingVat::split(
            $baseCosts,
            static::$amountPerRateForShipping,
            static::$calculateInclusiveTax,
            $this->vatRateFor((float) ShippingVat::FALLBACK_RATE)
        );
    }

    protected function getRawPaymentVat(): float
    {
        $tax = 0.0;

        if (static::$paymentMethod) {
            foreach ($this->getAllPaymentMethods() as $paymentMethod) {
                if ($paymentMethod['id'] == static::$paymentMethod && ($paymentMethod['extra_costs'] ?? 0) > 0) {
                    $paymentVatRate = $this->vatRateFor(21.0);
                    if (static::$calculateInclusiveTax) {
                        $tax += ($paymentMethod['extra_costs'] / (100 + $paymentVatRate) * $paymentVatRate);
                    } else {
                        $tax += ($paymentMethod['extra_costs'] / 100 * $paymentVatRate);
                    }
                }
            }
        }

        return round($tax, 2);
    }

    protected function getNetDiscountAmountForReverseCharge(): float
    {
        if (! static::$discountCode || ! static::$calculateInclusiveTax || ! $this->getVatReverseCharge()) {
            return 0.0;
        }

        $totalDiscount = 0.0;

        if (static::$discountCode->type == 'percentage') {
            $this->setCartItems();
            $this->preloadCartProducts();

            foreach (static::$cartItems as $item) {
                $product = $this->getProductForCartItem($item);

                if ($product) {
                    $item->model = $product;

                    $grossOriginal = Product::getShoppingCartItemPrice($item);
                    $grossDiscounted = Product::getShoppingCartItemPrice($item, static::$discountCode);
                    $vatRate = $this->getCartItemVatRate($item);

                    $netOriginal = $this->convertGrossToNet((float) $grossOriginal, $vatRate);
                    $netDiscounted = $this->convertGrossToNet((float) $grossDiscounted, $vatRate);

                    $totalDiscount += ($netOriginal - $netDiscounted);
                } else {
                    $grossOriginal = ((float) $item->price) * ((int) $item->qty);
                    $grossDiscounted = $grossOriginal;

                    $vatRate = $this->getCartItemVatRate($item);

                    $netOriginal = $this->convertGrossToNet($grossOriginal, $vatRate);
                    $netDiscounted = $this->convertGrossToNet($grossDiscounted, $vatRate);

                    $totalDiscount += ($netOriginal - $netDiscounted);
                }
            }
        } elseif (static::$discountCode->type == 'amount') {
            // Een vast bedrag is incl. 21% btw (zie DiscountCode::amountDiscountVat()).
            $grossDiscount = $this->getAmountDiscount();
            $totalDiscount = $grossDiscount - DiscountCode::amountDiscountVat($grossDiscount);
        }

        return (float) number_format(max($totalDiscount, 0), 2, '.', '');
    }

    // -------------------------------------------------------------------------
    // Cart fetch / create (DB)
    // -------------------------------------------------------------------------

    protected function getCookieName(): string
    {
        return config('dashed-ecommerce.cart_cookie', 'cart_token');
    }

    protected function getOrCreateToken(): string
    {
        $cookieName = $this->getCookieName();

        // Check restored cart token from session (abandoned cart recovery)
        $restoredToken = session('restored_cart_token');
        if ($restoredToken && Str::isUuid($restoredToken)) {
            session()->forget('restored_cart_token');
            Cookie::queue($cookieName, $restoredToken, 60 * 24 * 90);

            // Reset static cart so we load the restored one
            static::$cart = null;
            static::$initialized = false;

            return $restoredToken;
        }

        $token = request()->cookie($cookieName);
        if ($token && Str::isUuid($token)) {
            return $token;
        }

        $token = (string) Str::uuid();

        // 90 dagen is prima
        Cookie::queue($cookieName, $token, 60 * 24 * 90);

        // Het nieuwe token ook op het huidige verzoek zetten: de cookie zelf
        // komt pas bij het volgende verzoek mee. Zonder dit maakt elke
        // volgende aanroep in ditzelfde verzoek (een tweede addToCart, of
        // getCart() gevolgd door addToCart met lockForUpdate) wéér een nieuw
        // token en dus een nieuwe, lege winkelwagen aan; de bezoeker houdt
        // dan alleen het laatst toegevoegde product over.
        request()->cookies->set($cookieName, $token);

        return $token;
    }

    public function getCart(): CartModel
    {
        if (! static::$cart) {
            $this->setCartType();
            $this->getOrCreateCart();
        }

        if (static::$cart && auth()->check() && auth()->user()->show_prices_ex_vat && ! static::$cart->prices_ex_vat) {
            static::$cart->prices_ex_vat = true;
            static::$cart->save();
        }

        return static::$cart;
    }

    protected function getOrCreateCart(bool $lockForUpdate = false): CartModel
    {
        if (static::$cart && ! $lockForUpdate) {
            return static::$cart;
        }

        $token = $this->getOrCreateToken();
        // auth()->id() geeft het id uit de sessie terug als de gebruiker zelf niet meer bestaat;
        // dat breekt op de foreign key van dashed__carts.user_id.
        $userId = auth()->user()?->getAuthIdentifier();
        $cartType = static::$cartType ?? 'default';

        $query = CartModel::query()->where('type', $cartType);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        // Check if this is a restored cart (abandoned cart recovery)
        $restoredCart = (clone $query)->where('token', $token)->first();
        if ($restoredCart && $restoredCart->items()->count() > 0) {
            // Claim for logged-in user and remove conflicting empty carts
            if ($userId && $restoredCart->user_id !== $userId) {
                CartModel::where('user_id', $userId)
                    ->where('type', $cartType)
                    ->where('id', '!=', $restoredCart->id)
                    ->whereDoesntHave('items')
                    ->delete();

                $restoredCart->user_id = $userId;
                $restoredCart->save();
            }

            static::$cart = $restoredCart;

            return $restoredCart;
        }

        // Eerst user-cart (als ingelogd)
        $cart = null;
        if ($userId) {
            $cart = (clone $query)->where('user_id', $userId)->first();
        }

        // Anders token-cart (guest)
        if (! $cart) {
            $cart = (clone $query)->where('token', $token)->first();
        }

        if (! $cart) {
            // createOrFirst en niet create: de kassa vuurt meerdere
            // cart-verzoeken tegelijk af met hetzelfde cookie-token. Zonder dit
            // zien twee gelijktijdige verzoeken allebei geen winkelwagen en
            // botsen ze op de unieke index dashed__carts_token_unique. Laravel
            // vangt de unique-violation af en geeft de rij terug die de andere
            // aanvraag net heeft aangemaakt.
            $cart = CartModel::createOrFirst(['token' => $token], [
                'user_id' => $userId,
                'type' => static::$cartType ?? 'default',
                'locale' => app()->getLocale(),
                'currency' => config('app.currency', 'EUR'),
            ]);
        } else {
            // claim cart bij login
            if ($userId && ! $cart->user_id) {
                $cart->user_id = $userId;
                $cart->save();
            }
        }

        static::$cart = $cart;

        return $cart;
    }

    // -------------------------------------------------------------------------
    // Cart items (DB -> "cart item object" shape)
    // -------------------------------------------------------------------------

    /**
     * We bouwen een lightweight object dat lijkt op Gloudemans cart item:
     * - rowId
     * - id (product_id)
     * - qty
     * - price (unit price)
     * - options (array)
     * - model (Product|null)
     *
     * Zo blijven Product::getShoppingCartItemPrice(s) calls werken zonder grote refactor.
     */
    protected function mapDbCartItemToRuntime(CartItemModel $item): object
    {
        $o = new \stdClass();

        $o->rowId = (string) $item->id;
        $o->id = $item->product_id; // gloudemans: id = product_id
        $o->name = $item->name;
        $o->qty = (int) $item->quantity;
        $o->price = (float) ($item->unit_price ?? 0.0);

        $options = $item->options ?? [];
        if (! is_array($options)) {
            $options = (array) $options;
        }

        // Zorg dat opties altijd array zijn
        $o->options = $options;

        // model vullen later via preload
        $o->model = null;

        // Voor compat: sommige code checkt associatedModel
        $o->associatedModel = null;

        return $o;
    }

    private function setCartItems(bool $force = false): void
    {
        if (static::$cartItemsInitialized && ! $force) {
            return;
        }

        $cart = $this->getOrCreateCart();

        // Items ophalen
        $items = CartItemModel::query()
            ->where('cart_id', $cart->id)
            ->orderByDesc('id')
            ->get();

        // Map naar runtime objects
        static::$cartItems = $items->map(fn (CartItemModel $i) => $this->mapDbCartItemToRuntime($i));
        static::$cartItemsInitialized = true;

        static::$cartProductsById = [];
        $this->preloadCartProducts();
    }

    public static function preloadProductsForCartItems($cartItems, array $relations = []): Collection
    {
        $ids = collect($cartItems)
            ->pluck('id') // product_id
            ->filter()
            ->unique();

        if ($ids->isEmpty()) {
            return collect();
        }

        $query = Product::query();

        if (! empty($relations)) {
            $query->with($relations);
        }

        return $query->whereIn('id', $ids)->get()->keyBy('id');
    }

    public function preloadCartProducts(array $relations = []): void
    {
        if (! empty(static::$cartProductsById)) {
            return;
        }

        $this->setCartItems(); // zorgt dat static::$cartItems gevuld is

        $ids = collect(static::$cartItems)
            ->pluck('id') // id = product_id
            ->filter()
            ->unique();

        if ($ids->isEmpty()) {
            static::$cartProductsById = [];

            return;
        }

        $query = Product::query();

        if (! empty($relations)) {
            $query->with($relations);
        }

        $products = $query
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        static::$cartProductsById = $products->all();

        // runtime items model koppelen
        static::$cartItems = collect(static::$cartItems)->map(function ($cartItem) {
            $product = static::$cartProductsById[$cartItem->id] ?? null;
            if ($product) {
                $cartItem->model = $product;
                $cartItem->associatedModel = $product;
            }

            return $cartItem;
        });
    }

    /**
     * Het bedrag dat een code met een vast bedrag van de wagen afhaalt: nooit
     * meer dan wat de producten waar de code voor geldt samen kosten, zodat
     * een product dat van korting is uitgesloten niet alsnog gratis wordt.
     * Een cadeaubon is betaalmiddel en mag over de hele wagen.
     */
    public function getAmountDiscount(): float
    {
        $discountCode = static::$discountCode;

        if (! $discountCode || $discountCode->type !== 'amount') {
            return 0.0;
        }

        $amount = (float) $discountCode->discount_amount;

        if ($discountCode->is_giftcard) {
            return $amount;
        }

        $this->setCartItems();
        $this->preloadCartProducts();

        $eligible = 0.0;

        foreach (static::$cartItems as $item) {
            $product = $this->getProductForCartItem($item);

            if ($product) {
                $item->model = $product;
            }

            if ($product ? $discountCode->appliesToProduct($product) : ! in_array($discountCode->valid_for, ['categories', 'products'], true)) {
                $eligible += Product::getShoppingCartItemPrice($item);
            }
        }

        return min($amount, round($eligible, 2));
    }

    protected function isAmountDiscount(): bool
    {
        return static::$discountCode && static::$discountCode->type == 'amount';
    }

    public function getProductForCartItem($cartItem): ?Product
    {
        $id = $cartItem->id; // product_id

        return static::$cartProductsById[$id] ?? null;
    }

    // -------------------------------------------------------------------------
    // Payment methods + Discount code (DB)
    // -------------------------------------------------------------------------

    private function setAllPaymentMethods(bool $force = false): void
    {
        if (static::$allPaymentMethodsInitialized && ! $force) {
            return;
        }

        static::$allPaymentMethods = ShoppingCart::getPaymentMethods(skipTotalCheck: true);
        static::$allPaymentMethodsInitialized = true;
    }

    private function setDiscountCode(bool $forceString = false, bool $force = false): void
    {
        if (static::$discountCodeInitialized && ! $force) {
            return;
        }

        $cart = $this->getOrCreateCart();

        // code komt uit DB (cart->discount_code_id), maar we supporten nog forceString voor apply flow
        $code = $forceString ? static::$discountCodeString : null;

        if (! $code && $cart->discount_code_id) {
            $discount = DiscountCode::find($cart->discount_code_id);
            // Een verkochte cadeaubon is nooit de kortingscode van de wagen.
            if ($discount && ! $discount->isSoldGiftcard()) {
                static::$discountCode = $discount;
                static::$discountCodeString = $discount->code ?? null;
                static::$discountCodeInitialized = true;

                return;
            }
        }

        if (! $code) {
            static::$discountCode = null;
            static::$discountCodeString = null;

            // ensure db cleared
            if ($cart->discount_code_id) {
                $cart->discount_code_id = null;
                $cart->save();
            }

            static::$discountCodeInitialized = true;

            return;
        }

        // Een verkochte cadeaubon wordt nooit de kortingscode van de wagen:
        // die loopt via CartGiftcards als betaalmiddel.
        $discountCode = DiscountCode::usable()
            ->isNotGlobalDiscount()
            ->where('code', $code)
            ->where(fn ($query) => $query->where('is_giftcard', 0)
                ->orWhereNull('giftcard_type')
                ->orWhere('giftcard_type', '!=', 'verkocht'))
            ->first();

        if (! $discountCode || ! $discountCode->isValidForCart(cartType: static::$cartType)) {
            static::$discountCode = null;
            static::$discountCodeString = null;

            $cart->discount_code_id = null;
            $cart->save();
        } else {
            static::$discountCode = $discountCode;
            static::$discountCodeString = $discountCode->code ?? null;

            $cart->discount_code_id = $discountCode->id;
            $cart->save();
        }

        static::$discountCodeInitialized = true;
    }

    // -------------------------------------------------------------------------
    // VAT / TAX / totals (jouw bestaande logic blijft mostly intact)
    // -------------------------------------------------------------------------

    private function setVatBaseInfoForCalculation(bool $force = false): void
    {
        if (static::$vatBaseInitialized && ! $force) {
            return;
        }

        $this->setCartItems(); // zeker zijn dat cartItems gezet is
        $this->preloadCartProducts(['bundleProducts']);

        $tax = 0;
        $taxWithoutDiscount = 0;
        $vatRates = 0;
        $vatRatesCount = 0;
        $totalAmountForVats = [];
        $amountPerRateForShipping = [];
        $totalPriceForProducts = 0;

        foreach (static::$cartItems as $cartItem) {
            $product = $this->getProductForCartItem($cartItem);

            if ($product || ($cartItem->options['customProduct'] ?? false)) {
                $cartProducts = [$product ?? $cartItem];

                if ($product && $product->is_bundle && $product->use_bundle_product_price) {
                    $cartProducts = $product->bundleProducts;
                }

                foreach ($cartProducts as $cartProduct) {
                    $originalModel = $cartItem->model;
                    $cartItem->model = $cartProduct;
                    $prices = Product::getShoppingCartItemPrices($cartItem, static::$discountCode);
                    $cartItem->model = $originalModel;

                    $price = $prices['with_discount'];
                    $priceWithoutDiscount = $prices['without_discount'];

                    $totalPriceForProducts += $price;

                    $vatRate = $this->vatRateFor((float) ($cartProduct->options['vat_rate'] ?? $cartProduct->vat_rate ?? 0));

                    $shippingKey = OssVat::rateKey($vatRate);
                    $amountPerRateForShipping[$shippingKey] = ($amountPerRateForShipping[$shippingKey] ?? 0) + $price;

                    if (static::$calculateInclusiveTax) {
                        $price = $price / (100 + $vatRate) * $vatRate;
                        $priceWithoutDiscount = $priceWithoutDiscount / (100 + $vatRate) * $vatRate;
                    } else {
                        $price = $price / 100 * $vatRate;
                        $priceWithoutDiscount = $priceWithoutDiscount / 100 * $vatRate;
                    }

                    $tax += $price;
                    $taxWithoutDiscount += $priceWithoutDiscount;

                    if ($vatRate > 0) {
                        $index = OssVat::rateKey($vatRate);

                        if (! isset($totalAmountForVats[$index])) {
                            $totalAmountForVats[$index] = 0;
                        }

                        if (static::$discountCode && static::$discountCode->type == 'percentage') {
                            $totalCartItemAmount = Product::getShoppingCartItemPrice($cartItem, static::$discountCode);
                            if (! static::$calculateInclusiveTax) {
                                $totalCartItemAmount = $totalCartItemAmount / 100 * (100 + $vatRate);
                            }

                            $totalAmountForVats[$index] += $totalCartItemAmount;
                        } else {
                            $totalCartItemAmount = Product::getShoppingCartItemPrice($cartItem);
                            if (! static::$calculateInclusiveTax) {
                                $totalCartItemAmount = $totalCartItemAmount / 100 * (100 + $vatRate);
                            }

                            $totalAmountForVats[$index] += $totalCartItemAmount;
                        }

                        $vatRates += $vatRate * $cartItem->qty;
                        $vatRatesCount += $cartItem->qty;
                    }
                }
            }
        }

        $vatPercentageOfTotals = [];
        $totalVatPerPercentage = [];

        foreach ($totalAmountForVats as $percentage => $totalAmountForVat) {
            $percentageKey = OssVat::rateKey((float) $percentage);

            if (! isset($vatPercentageOfTotals[$percentageKey])) {
                $vatPercentageOfTotals[$percentageKey] = 0;
            }
            if (! isset($totalVatPerPercentage[$percentageKey])) {
                $totalVatPerPercentage[$percentageKey] = 0;
            }

            $vatPercentageOfTotals[$percentageKey] += $totalAmountForVat > 0.00 && $totalPriceForProducts > 0.00
                ? ($totalAmountForVat / $totalPriceForProducts) * 100
                : 0;

            $totalVatPerPercentage[$percentageKey] += $totalAmountForVat > 0.00
                ? ($totalAmountForVat / (100 + $percentage) * $percentage)
                : 0;
        }

        static::$productsTotalForVat = (float) $totalPriceForProducts;
        static::$amountPerRateForShipping = $amountPerRateForShipping;
        static::$totalAmountForVats = $totalAmountForVats;
        static::$totalVatPerPercentage = $totalVatPerPercentage;
        static::$vatPercentageOfTotals = $vatPercentageOfTotals;
        static::$vatRates = $vatRates;
        static::$vatRatesCount = $vatRatesCount;
        static::$tax = $tax;
        static::$taxWithoutDiscount = $taxWithoutDiscount;

        static::$vatBaseInitialized = true;
    }

    /**
     * Het gemiddelde tarief voor de verzendregel op de order. Alleen ter
     * informatie: de btw zelf wordt per tarief verdeeld (zie ShippingVat), en
     * OrderTotalsCalculator verdeelt de verzendregel bij herberekenen opnieuw.
     */
    public function getVatRateForShippingMethod(): float
    {
        if ($this->getVatReverseCharge() || ! static::$shippingMethod) {
            return 0.0;
        }

        $shippingMethod = ShippingMethod::find(static::$shippingMethod);
        $costs = $shippingMethod ? (float) $shippingMethod->costsForCart(static::$shippingZone) : 0.0;

        return ShippingVat::effectiveRate($costs, $this->getRawShippingVatPerRate(), static::$calculateInclusiveTax);
    }

    /**
     * Het gewogen gemiddelde btw-tarief van de producten, voor de verzendkosten.
     * Zonder OSS afgekapt op een heel getal zoals altijd; bij OSS op twee
     * decimalen, zodat bijvoorbeeld Finland (25,5%) niet naar 25% zakt.
     */
    protected function averageVatRate(): float
    {
        if (! static::$vatRatesCount) {
            return 0.0;
        }

        $rate = round(static::$vatRates / static::$vatRatesCount, 2);

        return $this->ossCountryCode() ? $rate : (float) (int) $rate;
    }

    public function getVatForShippingMethod(?float $vatRate = null): float
    {
        if ($this->getVatReverseCharge()) {
            return 0.0;
        }

        return $this->getRawShippingVat($vatRate);
    }

    public function getVatForPaymentMethod(): float
    {
        if ($this->getVatReverseCharge()) {
            return 0.0;
        }

        return $this->getRawPaymentVat();
    }

    private function setTax(bool $force = false): void
    {
        if (static::$taxInitialized && ! $force) {
            return;
        }

        $this->setVatBaseInfoForCalculation();

        if ($this->getVatReverseCharge()) {
            static::$tax = 0.0;
            static::$taxWithoutDiscount = 0.0;
            static::$taxInitialized = true;

            return;
        }

        $tax = static::$tax;
        $taxWithoutDiscount = static::$taxWithoutDiscount;
        static::$amountDiscountVat = 0.0;

        $shippingVat = $this->getVatForShippingMethod();
        $paymentVat = $this->getVatForPaymentMethod();

        if ($this->isAmountDiscount()) {
            // Een vast kortingsbedrag (of promobon) is één bedrag op de order:
            // de btw van de producten blijft staan en er gaat 21% btw over het
            // werkelijk gebruikte bedrag af, ongeacht de tarieven van de
            // producten. Verkochte cadeaubonnen lopen hier niet langs: dat zijn
            // betalingen (CartGiftcards) zonder invloed op de btw.
            $this->setShippingCosts();
            $this->setPaymentMethodCosts();

            $grossTotal = static::$productsTotalForVat
                + (static::$shippingMethod ? static::$shippingCosts : 0)
                + (static::$paymentMethod ? static::$paymentCosts : 0);

            if (! static::$calculateInclusiveTax) {
                $grossTotal += $tax + $shippingVat + $paymentVat;
            }

            // Zelfde aftopping als setDiscount(): nooit meer dan het totaal min een cent.
            $amount = $this->getAmountDiscount();
            $applied = $amount > $grossTotal ? max($grossTotal - 0.01, 0) : $amount;

            static::$amountDiscountVat = DiscountCode::amountDiscountVat($applied, $this->vatRateFor((float) DiscountCode::AMOUNT_DISCOUNT_VAT_RATE));

            $tax -= static::$amountDiscountVat;
        }

        $tax += $shippingVat + $paymentVat;
        $taxWithoutDiscount += $shippingVat + $paymentVat;

        // Een negatief btw-bedrag wordt bewust niet naar 0 geklemd: bij een
        // korting op alleen 9%-producten kan de 21%-correctie groter zijn dan
        // de productbtw, en dat moet zo in de boekhouding terechtkomen.
        if ($taxWithoutDiscount < 0) {
            $taxWithoutDiscount = 0;
        }

        static::$tax = (float) number_format($tax, 2, '.', '');
        static::$taxWithoutDiscount = (float) number_format($taxWithoutDiscount, 2, '.', '');

        static::$taxInitialized = true;
    }

    private function setSubtotal(bool $force = false): void
    {
        if (static::$subtotalInitialized && ! $force) {
            return;
        }

        $total = static::$totalWithoutDiscount;

        if (! static::$calculateInclusiveTax) {
            $total -= static::$taxWithoutDiscount;

            if (static::$shippingMethod) {
                $total -= static::$shippingCosts;
            }

            if (static::$paymentMethod) {
                $total -= static::$paymentCosts;
            }
        }

        if ($total < 0) {
            $total = 0.01;
        }

        static::$subtotal = (float) number_format($total, 2, '.', '');
        static::$subtotalInitialized = true;
    }

    private function setTotalWithoutDiscount(bool $force = false): void
    {
        if (static::$totalWithoutDiscountInitialized && ! $force) {
            return;
        }

        static::$totalWithoutDiscount = static::$total;
        static::$totalWithoutDiscountInitialized = true;
    }

    private function setShippingCosts(bool $force = false): void
    {
        if (static::$shippingCostsInitialized && ! $force) {
            return;
        }

        $shippingCosts = 0.0;

        if (static::$shippingMethod) {
            $shippingMethod = ShippingMethod::find(static::$shippingMethod);
            $shippingCosts = $shippingMethod ? $shippingMethod->costsForCart(static::$shippingZone) : 0.0;

            if ($this->getVatReverseCharge() && static::$calculateInclusiveTax && $shippingCosts > 0) {
                $shippingCosts -= $this->getRawShippingVat();
            }
        }

        static::$shippingCosts = (float) number_format(max($shippingCosts, 0), 2, '.', '');
        static::$shippingCostsInitialized = true;
    }

    private function setPaymentMethodCosts(bool $force = false): void
    {
        if (static::$paymentCostsInitialized && ! $force) {
            return;
        }

        $paymentCosts = 0.0;
        $isPostPayMethod = false;

        if (static::$paymentMethod) {
            foreach ($this->getAllPaymentMethods() as $paymentMethod) {
                if ($paymentMethod['id'] == static::$paymentMethod) {
                    $paymentCosts = (float) ($paymentMethod['extra_costs'] ?? 0);
                    $isPostPayMethod = ($paymentMethod['postpay'] ?? false) && ($paymentMethod['psp'] ?? null) != 'own';

                    if ($this->getVatReverseCharge() && static::$calculateInclusiveTax && $paymentCosts > 0) {
                        $paymentCosts -= $this->getRawPaymentVat();
                    }
                }
            }
        }

        static::$paymentCosts = (float) number_format(max($paymentCosts, 0), 2, '.', '');
        static::$isPostPayMethod = $isPostPayMethod;
        static::$paymentCostsInitialized = true;
    }

    public function getIsPostpayPaymentMethod(): bool
    {
        return static::$isPostPayMethod;
    }

    public function setTotal(bool $force = false): void
    {
        if (static::$totalInitialized && ! $force) {
            return;
        }

        $this->setCartItems();
        $this->preloadCartProducts();

        $total = 0.0;

        foreach (static::$cartItems as $cartItem) {
            $product = $this->getProductForCartItem($cartItem);

            if ($product) {
                $cartItem->model = $product;
                $itemTotal = (float) Product::getShoppingCartItemPrice($cartItem);

                if ($this->getVatReverseCharge() && static::$calculateInclusiveTax) {
                    $itemTotal = $this->convertGrossToNet($itemTotal, $this->getCartItemVatRate($cartItem));
                }

                $total += $itemTotal;
            } else {
                $itemTotal = ((float) $cartItem->price) * ((int) $cartItem->qty);

                if ($this->getVatReverseCharge() && static::$calculateInclusiveTax) {
                    $itemTotal = $this->convertGrossToNet($itemTotal, $this->getCartItemVatRate($cartItem));
                }

                $total += $itemTotal;
            }
        }

        if (! static::$calculateInclusiveTax) {
            $this->setTax();
            // Het vaste kortingsbedrag gaat in setDiscount() als bedrag incl. btw
            // van het totaal af. De btw die het van de btw afhaalt hoort hier dus
            // nog in het totaal vóór korting, anders gaat die btw er twee keer af.
            $total += static::$tax + static::$amountDiscountVat;
        }

        if (static::$shippingMethod) {
            $total += static::$shippingCosts;
        }

        if (static::$paymentMethod) {
            $total += static::$paymentCosts;
        }

        if ($total < 0) {
            $total = 0.01;
        }

        static::$total = (float) number_format($total, 2, '.', '');
        static::$totalInitialized = true;
    }

    private function setDiscount(bool $force = false): void
    {
        if (static::$discountInitialized && ! $force) {
            return;
        }

        $totalDiscount = 0.0;

        if (static::$discountCode) {
            if ($this->getVatReverseCharge() && static::$calculateInclusiveTax) {
                $totalDiscount = $this->getNetDiscountAmountForReverseCharge();
            } elseif (static::$discountCode->type == 'percentage') {
                $this->setCartItems();
                $itemsInCart = static::$cartItems;

                foreach ($itemsInCart as $item) {
                    $totalDiscount += Product::getShoppingCartItemPrice($item)
                        - Product::getShoppingCartItemPrice($item, static::$discountCode);
                }
            } elseif (static::$discountCode->type == 'amount') {
                $totalDiscount = $this->getAmountDiscount();
            }
        }

        $total = static::$total;

        if ($totalDiscount > $total) {
            $totalDiscount = $total - 0.01;
        }

        static::$discount = (float) number_format($totalDiscount, 2, '.', '');
        static::$total = (float) number_format(static::$totalWithoutDiscount - $totalDiscount, 2, '.', '');

        static::$discountInitialized = true;
    }

    public function setShippingMethod(?int $shippingMethod = null): void
    {
        static::$shippingMethod = $shippingMethod;

        $cart = $this->getOrCreateCart();
        $changed = $cart->shipping_method_id !== $shippingMethod;
        $cart->shipping_method_id = $shippingMethod;
        $cart->save();

        if ($changed) {
            $methodName = $shippingMethod ? optional(ShippingMethod::find($shippingMethod))->name : null;
            CartActivityLogger::shippingMethodChanged($cart, $shippingMethod, $methodName);
        }

        // Ophalen of verzenden bepaalt of het landtarief (OSS) geldt.
        static::$vatBaseInitialized = false;
        static::$shippingCostsInitialized = false;
        static::$taxInitialized = false;
        static::$taxPercentagesInitialized = false;
        static::$totalInitialized = false;
        static::$subtotalInitialized = false;
        static::$totalWithoutDiscountInitialized = false;
    }

    public function setShippingZone(?int $shippingZone = null): void
    {
        static::$shippingZone = $shippingZone;

        $cart = $this->getOrCreateCart();
        $cart->shipping_zone_id = $shippingZone;
        $cart->save();

        static::$shippingCostsInitialized = false;
        static::$taxInitialized = false;
        static::$taxPercentagesInitialized = false;
        static::$totalInitialized = false;
        static::$subtotalInitialized = false;
        static::$totalWithoutDiscountInitialized = false;
    }

    public function setPaymentMethod(?int $paymentMethod = null): void
    {
        static::$paymentMethod = $paymentMethod;

        $cart = $this->getOrCreateCart();
        $changed = $cart->payment_method_id !== $paymentMethod;
        $cart->payment_method_id = $paymentMethod;
        $cart->save();

        if ($changed) {
            $methodName = $paymentMethod ? optional(PaymentMethod::find($paymentMethod))->name : null;
            CartActivityLogger::paymentMethodChanged($cart, $paymentMethod, $methodName);
        }

        static::$paymentCostsInitialized = false;
        static::$isPostPayMethod = false;
        static::$depositPaymentMethodsInitialized = false;
        static::$depositAmountInitialized = false;
        static::$taxInitialized = false;
        static::$taxPercentagesInitialized = false;
        static::$totalInitialized = false;
        static::$subtotalInitialized = false;
        static::$totalWithoutDiscountInitialized = false;

        $this->setDepositPaymentMethods(true);
    }

    public function setDepositPaymentMethod(?int $depositPaymentMethod = null): void
    {
        static::$depositPaymentMethod = $depositPaymentMethod;

        $cart = $this->getOrCreateCart();
        $cart->deposit_payment_method_id = $depositPaymentMethod;
        $cart->save();

        static::$depositAmountInitialized = false;
    }

    public function setDepositPaymentMethods(bool $force = false): void
    {
        if (static::$depositPaymentMethodsInitialized && ! $force) {
            return;
        }

        $paymentMethod = PaymentMethod::find(static::$paymentMethod);
        $depositPaymentMethods = [];

        if ($paymentMethod && $paymentMethod->deposit_calculation_payment_method_ids) {
            $depositPaymentMethods = PaymentMethod::find($paymentMethod->deposit_calculation_payment_method_ids)->toArray();

            foreach ($depositPaymentMethods as &$depositPaymentMethod) {
                $depositPaymentMethod['full_image_path'] = $depositPaymentMethod['image']
                    ? Storage::disk('dashed')->url($depositPaymentMethod['image'])
                    : '';
                $depositPaymentMethod['name'] = $depositPaymentMethod['name'][app()->getLocale()] ?? '';
                $depositPaymentMethod['additional_info'] = $depositPaymentMethod['additional_info'][app()->getLocale()] ?? '';
                $depositPaymentMethod['payment_instructions'] = $depositPaymentMethod['payment_instructions'][app()->getLocale()] ?? '';
            }
        }

        static::$depositPaymentMethods = $depositPaymentMethods;
        static::$depositPaymentMethodsInitialized = true;

        $this->setDepositAmount(true);
    }

    public function setDepositAmount(bool $force = false): void
    {
        if (static::$depositAmountInitialized && ! $force) {
            return;
        }

        $depositAmount = 0.0;

        if (static::$paymentMethod) {
            foreach ($this->getAllPaymentMethods() as $paymentMethod) {
                if ($paymentMethod['id'] == static::$paymentMethod) {
                    if ($paymentMethod['deposit_calculation']) {
                        $formula = str_replace('{ORDER_TOTAL_MINUS_PAYMENT_COSTS}', static::$total, $paymentMethod['deposit_calculation']);
                        $formula = str_replace('{ORDER_TOTAL}', static::$total, $formula);
                        // Alleen een rekenkundige expressie toestaan (cijfers, operatoren, haakjes,
                        // punt, spaties), zodat een admin-bewerkbaar veld geen PHP-code kan injecteren.
                        if (preg_match('/^[0-9+\-*\/().\s]+$/', $formula)) {
                            $depositAmount = eval('return '.$formula.';');
                        }
                    }
                }
            }
        }

        static::$depositAmount = (float) number_format($depositAmount, 2);
        static::$depositAmountInitialized = true;
    }

    private function setTaxPercentages(bool $force = false): void
    {
        if (static::$taxPercentagesInitialized && ! $force) {
            return;
        }

        if ($this->getVatReverseCharge()) {
            static::$taxPercentages = [];
            static::$taxPercentagesInitialized = true;

            return;
        }

        $totalVatPerPercentage = static::$totalVatPerPercentage;

        // Verzendkosten-btw naar verhouding van de omzet per tarief. Voorheen
        // kreeg elk tarief hier de volle verzendkosten, waardoor de uitsplitsing
        // bij gemengde tarieven hoger uitkwam dan het btw-totaal.
        foreach ($this->getRawShippingVatPerRate() as $percentage => $shippingVat) {
            $totalVatPerPercentage[$percentage] = ($totalVatPerPercentage[$percentage] ?? 0) + $shippingVat;
        }

        if (static::$paymentMethod) {
            $paymentVat = $this->getVatForPaymentMethod();
            $paymentRateKey = OssVat::rateKey($this->vatRateFor(21.0));
            $totalVatPerPercentage[$paymentRateKey] = ($totalVatPerPercentage[$paymentRateKey] ?? 0) + $paymentVat;
        }

        foreach ($totalVatPerPercentage as $percentage => $value) {
            $totalVatPerPercentage[$percentage] = round($value, 2);
        }

        // Vast kortingsbedrag / promobon: hetzelfde bedrag dat setTax() eraf
        // haalt, volledig op het 21%-tarief (of het OSS-standaardtarief). Een
        // negatieve uitkomst blijft staan (zie setTax()).
        if ($this->isAmountDiscount()) {
            $this->setTax();

            $rate = OssVat::rateKey($this->vatRateFor((float) DiscountCode::AMOUNT_DISCOUNT_VAT_RATE));
            $totalVatPerPercentage[$rate] = round(($totalVatPerPercentage[$rate] ?? 0) - static::$amountDiscountVat, 2);
        }

        // Bij prijzen incl. btw hangt het totaal niet van de btw af. Dan maken we
        // het btw-totaal gelijk aan de som van de afgeronde bedragen per tarief,
        // zodat factuur en boekhouding nooit een cent verschillen.
        if (static::$calculateInclusiveTax) {
            $this->setTax();
            static::$tax = round(array_sum($totalVatPerPercentage), 2);
        }

        static::$taxPercentages = $totalVatPerPercentage;
        static::$taxPercentagesInitialized = true;
    }

    // -------------------------------------------------------------------------
    // Getters
    // -------------------------------------------------------------------------

    public function getAllPaymentMethods(): null|array|Collection
    {
        if (! static::$allPaymentMethodsInitialized) {
            $this->setAllPaymentMethods();
        }

        return static::$allPaymentMethods;
    }

    public function getTotal(): float
    {
        if (! static::$totalInitialized) {
            $this->setTotal();
        }

        return static::$total;
    }

    public function getTaxPercentages(): array
    {
        if (! static::$taxPercentagesInitialized) {
            $this->setTaxPercentages();
        }

        return static::$taxPercentages;
    }

    public function getDiscount(): float
    {
        if (! static::$discountInitialized) {
            $this->setDiscount();
        }

        return static::$discount;
    }

    public function getTax(): float
    {
        if (! static::$taxInitialized) {
            $this->setTax();
        }

        return static::$tax;
    }

    public function getTotalWithoutDiscount(): float
    {
        if (! static::$totalWithoutDiscountInitialized) {
            $this->setTotalWithoutDiscount();
        }

        return static::$totalWithoutDiscount;
    }

    public function getSubtotal(): float
    {
        if (! static::$subtotalInitialized) {
            $this->setSubtotal();
        }

        return static::$subtotal;
    }

    public function getShippingCosts(): float
    {
        if (! static::$shippingCostsInitialized) {
            $this->setShippingCosts();
        }

        return static::$shippingCosts;
    }

    public function getPaymentCosts(): float
    {
        if (! static::$paymentCostsInitialized) {
            $this->setPaymentMethodCosts();
        }

        return static::$paymentCosts;
    }

    public function getDepositAmount(): float
    {
        if (! static::$depositAmountInitialized) {
            $this->setDepositAmount();
        }

        return static::$depositAmount;
    }

    public function getDepositPaymentMethods(): null|array|\Illuminate\Database\Eloquent\Collection
    {
        if (! static::$depositPaymentMethodsInitialized) {
            $this->setDepositPaymentMethods();
        }

        return static::$depositPaymentMethods;
    }

    public function getDepositPaymentMethod(): ?PaymentMethod
    {
        if (! static::$depositPaymentMethod) {
            return null;
        }

        return PaymentMethod::find(static::$depositPaymentMethod);
    }

    public function getDiscountCode(): ?DiscountCode
    {
        if (! static::$discountCodeInitialized) {
            $this->setDiscountCode();
        }

        return static::$discountCode;
    }

    public function getDiscountCodeString(): ?string
    {
        if (! static::$discountCodeInitialized) {
            $this->setDiscountCode();
        }

        return static::$discountCodeString;
    }

    public function getCartItems(): Collection|null|array
    {
        if (! static::$cartItemsInitialized) {
            $this->setCartItems();
        }

        return static::$cartItems;
    }

    public function setVatReverseCharge(bool $vatReverseCharge = false): void
    {
        static::$vatReverseCharge = $vatReverseCharge;
        static::$vatReverseChargeInitialized = true;

        $cart = $this->getOrCreateCart();
        $meta = $cart->meta ?? [];

        if (! is_array($meta)) {
            $meta = (array) $meta;
        }

        $meta['vat_reverse_charge'] = $vatReverseCharge;
        $cart->meta = $meta;
        $cart->save();

        // Verlegde btw schakelt het landtarief (OSS) uit.
        static::$vatBaseInitialized = false;
        static::$taxInitialized = false;
        static::$taxPercentagesInitialized = false;
        static::$shippingCostsInitialized = false;
        static::$paymentCostsInitialized = false;
        static::$totalInitialized = false;
        static::$subtotalInitialized = false;
        static::$totalWithoutDiscountInitialized = false;
        static::$discountInitialized = false;
    }

    public function getVatReverseCharge(): bool
    {
        if (! static::$vatReverseChargeInitialized) {
            $cart = $this->getOrCreateCart();
            static::$vatReverseCharge = (bool) data_get($cart->meta, 'vat_reverse_charge', false);
            static::$vatReverseChargeInitialized = true;
        }

        return static::$vatReverseCharge;
    }

    /**
     * Het afleverland van de wagen. Bepaalt of de btw van het bestemmingsland
     * geldt (OSS); zonder land rekent de wagen met het eigen tarief.
     */
    public function setVatCountry(?string $country): void
    {
        $country = filled($country) ? (string) $country : null;

        if ($this->getVatCountry() === $country) {
            return;
        }

        static::$vatCountry = $country;
        static::$vatCountryInitialized = true;

        $cart = $this->getOrCreateCart();
        $meta = $cart->meta ?? [];

        if (! is_array($meta)) {
            $meta = (array) $meta;
        }

        $meta['vat_country'] = $country;
        $cart->meta = $meta;
        $cart->save();

        static::$vatBaseInitialized = false;
        static::$taxInitialized = false;
        static::$taxPercentagesInitialized = false;
        static::$shippingCostsInitialized = false;
        static::$paymentCostsInitialized = false;
        static::$totalInitialized = false;
        static::$subtotalInitialized = false;
        static::$totalWithoutDiscountInitialized = false;
        static::$discountInitialized = false;
    }

    public function getVatCountry(): ?string
    {
        if (! static::$vatCountryInitialized) {
            $cart = $this->getOrCreateCart();
            static::$vatCountry = data_get($cart->meta, 'vat_country');
            static::$vatCountryInitialized = true;
        }

        return static::$vatCountry;
    }

    /**
     * De ISO-code van het OSS-land van deze wagen, of null als de wagen met
     * het eigen tarief rekent (eigen land, buiten de EU, verlegd, ophalen).
     */
    public function ossCountryCode(): ?string
    {
        // Zonder OSS niets uit de wagen lezen: dan blijft alles zoals het was.
        if (! OssVat::enabled()) {
            return null;
        }

        return OssVat::destination($this->getVatCountry(), $this->getVatReverseCharge(), $this->isShipped());
    }

    public function vatRateFor(float $rate): float
    {
        $countryCode = $this->ossCountryCode();

        return $countryCode ? OssVat::rateFor($countryCode, $rate) : $rate;
    }

    /**
     * Ophalen is geen verzending. Per verzendmethode-id onthouden: deze vraag
     * komt per wagenregel langs. De sleutel is het id, dus een andere methode
     * kiezen geeft nooit een oud antwoord; updateData() leegt de lijst.
     */
    protected function isShipped(): bool
    {
        $shippingMethodId = static::$shippingMethod;

        if (! $shippingMethodId) {
            return true;
        }

        if (! array_key_exists($shippingMethodId, static::$shippedByShippingMethod)) {
            static::$shippedByShippingMethod[$shippingMethodId] = ShippingMethod::find($shippingMethodId)?->sort !== 'take_away';
        }

        return static::$shippedByShippingMethod[$shippingMethodId];
    }

    // -------------------------------------------------------------------------
    // Mutators (DB)
    // -------------------------------------------------------------------------

    /**
     * Add item (merge by product_id + options hash)
     */
    /**
     * Upper bound for one cart line. Stops absurd client-sent quantities (billions) from overflowing
     * the integer add_to_cart_count / quantity columns.
     */
    public const MAX_QUANTITY = 10000;

    public function addToCart(string|int $productId, int $quantity = 1, array $options = []): array
    {
        $quantity = min(self::MAX_QUANTITY, max(1, (int) $quantity));
        $loggedCart = null;
        $loggedProduct = null;
        $loggedOptions = [];

        DB::transaction(function () use ($productId, $quantity, $options, &$loggedCart, &$loggedProduct, &$loggedOptions) {
            $cart = $this->getOrCreateCart(lockForUpdate: true);
            $loggedCart = $cart;

            $options = $this->normalizeOptions($options);
            $loggedOptions = $options;
            $hash = $this->optionsHash($options);

            $existing = CartItemModel::query()
                ->where('cart_id', $cart->id)
                ->where('product_id', $productId)
                ->where('options_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $existing->quantity += $quantity;
                $existing->save();
                $loggedProduct = $existing;
            } else {
                $product = Product::find($productId);
                $loggedProduct = $product;

                CartItemModel::create([
                    'cart_id' => $cart->id,
                    'product_id' => $productId,
                    'name' => $product?->name,
                    'unit_price' => $product ? (float) $product->price : 0.0,
                    'quantity' => $quantity,
                    'options' => $options,
                    'options_hash' => $hash,
                ]);
            }
        });

        CartActivityLogger::productAdded($loggedCart, $loggedProduct, $quantity, $loggedOptions);

        $this->updateData();

        return [
            'status' => 'success',
            'message' => Translation::get('product-added-to-cart', static::$cartType, 'The product has been added to your cart'),
        ];
    }

    /**
     * Voeg een vrij product toe, zonder Product-model: een handmatige orderregel
     * uit het CMS bijvoorbeeld. product_id blijft leeg; prijs en btw staan in de
     * opties, precies waar Product::getShoppingCartItemPrice() ze leest.
     */
    public function addCustomProduct(string $name, int $quantity, float $unitPrice, array $options = []): array
    {
        $quantity = max(1, $quantity);
        $options = $this->normalizeOptions(array_merge($options, [
            'customProduct' => true,
            'singlePrice' => $unitPrice,
        ]));

        $cart = $this->getOrCreateCart();

        CartItemModel::create([
            'cart_id' => $cart->id,
            'product_id' => null,
            'name' => $name,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'options' => $options,
            'options_hash' => $this->optionsHash($options),
        ]);

        $this->updateData();

        return [
            'status' => 'success',
            'message' => Translation::get('product-added-to-cart', static::$cartType, 'The product has been added to your cart'),
        ];
    }

    /**
     * Update qty by cart_item_id (voorheen rowId)
     */
    public function changeQuantity(string $rowId, int $quantity): array
    {
        $dispatch = [];
        $quantity = max(0, min($quantity, self::MAX_QUANTITY));

        $cart = $this->getOrCreateCart();
        $itemId = (int) $rowId;

        $cartItem = CartItemModel::query()
            ->where('cart_id', $cart->id)
            ->where('id', $itemId)
            ->first();

        if (! $cartItem) {
            $this->updateData();

            return [
                'status' => 'success',
                'message' => Translation::get('product-updated-to-cart', static::$cartType, 'The product has been updated to your cart'),
                'dispatch' => $dispatch,
            ];
        }

        if ($quantity <= 0) {
            $product = $cartItem->product_id ? Product::find($cartItem->product_id) : null;

            EcommerceActionLog::createLog('remove_from_cart', $cartItem->quantity, productId: $product?->id);

            CartActivityLogger::productRemoved($cart, (string) $cartItem->id, $product?->name ?? $cartItem->name);

            $cartItem->delete();

            // Delete cart if it has no more items
            if ($cart->items()->count() === 0) {
                $this->emptyCart();

                return [
                    'status' => 'success',
                    'message' => Translation::get('product-removed-from-cart', static::$cartType, 'The product has been removed from your cart'),
                    'dispatch' => [
                        'event' => 'productRemovedFromCart',
                        'data' => [
                            'product' => $product,
                            'productName' => $product?->name,
                            'quantity' => $quantity,
                            'price' => $product ? number_format((float) $product->price, 2, '.', '') : '0.00',
                            'cartTotal' => '0.00',
                            'category' => $product?->productCategories?->first()?->name ?? null,
                            'tiktokItems' => [],
                        ],
                    ],
                ];
            }

            $this->updateData();

            $cartTotal = static::$total;

            $dispatch = [
                'event' => 'productRemovedFromCart',
                'data' => [
                    'product' => $product,
                    'productName' => $product?->name,
                    'quantity' => $quantity,
                    'price' => $product ? number_format((float) $product->price, 2, '.', '') : '0.00',
                    'cartTotal' => number_format($cartTotal, 2, '.', ''),
                    'category' => $product?->productCategories?->first()?->name ?? null,
                    'tiktokItems' => TikTokHelper::getShoppingCartItems($cartTotal) ?? [],
                ],
            ];

            return [
                'status' => 'success',
                'message' => Translation::get('product-removed-from-cart', static::$cartType, 'The product has been removed from your cart'),
                'dispatch' => $dispatch,
            ];
        }

        // logging add/remove delta
        $product = $cartItem->product_id ? Product::find($cartItem->product_id) : null;
        $oldQuantity = (int) $cartItem->quantity;

        // Aankooplimiet: ophogen mag niet boven de limiet uitkomen, ook niet
        // samen met de andere regels of varianten van de groep.
        $purchaseLimitMessage = null;
        if ($product && $quantity > $oldQuantity) {
            $roomInCart = CustomerPurchaseLimit::roomInCart($product, $this->getCartItems(), $cartItem->id);
            if ($roomInCart !== null && $quantity > $roomInCart) {
                $quantity = max($oldQuantity, $roomInCart);
                $purchaseLimitMessage = CustomerPurchaseLimit::cartLimitMessage($product, static::$cartType);
            }
        }

        if ($cartItem->quantity > $quantity) {
            EcommerceActionLog::createLog('remove_from_cart', ($cartItem->quantity - $quantity), productId: $product?->id);
        } else {
            EcommerceActionLog::createLog('add_to_cart', ($quantity - $cartItem->quantity), productId: $product?->id);
        }

        $cartItem->quantity = (int) $quantity;
        $cartItem->save();

        CartActivityLogger::quantityChanged(
            $cart,
            (string) $cartItem->id,
            $oldQuantity,
            (int) $quantity,
            $product?->name ?? $cartItem->name,
        );

        $this->updateData();

        if ($purchaseLimitMessage) {
            return [
                'status' => 'danger',
                'message' => $purchaseLimitMessage,
                'dispatch' => $dispatch,
            ];
        }

        return [
            'status' => 'success',
            'message' => Translation::get('product-updated-to-cart', static::$cartType, 'The product has been updated to your cart'),
            'dispatch' => $dispatch,
        ];
    }

    public function removeItem(string $rowId): void
    {
        $this->changeQuantity($rowId, 0);
    }

    public function emptyCart(): void
    {
        $cart = $this->getOrCreateCart();

        DB::transaction(function () use ($cart) {
            CartItemModel::query()->where('cart_id', $cart->id)->delete();
            $cart->delete();
        });

        $this->resetComputedFlags();
        static::$cartItems = [];
        static::$total = 0.0;
        static::$totalWithoutDiscount = 0.0;
        static::$subtotal = 0.0;
        static::$discount = 0.0;
        static::$tax = 0.0;
        static::$taxWithoutDiscount = 0.0;
        static::$shippingCosts = 0.0;
        static::$paymentCosts = 0.0;
        static::$depositAmount = 0.0;
        static::$discountCode = null;
        static::$discountCodeString = null;
        static::$discountCodeInitialized = false;
        static::$shippingMethod = null;
        static::$paymentMethod = null;
        static::$depositPaymentMethod = null;
        static::$vatReverseCharge = false;
        static::$vatReverseChargeInitialized = false;
        static::$vatCountry = null;
        static::$vatCountryInitialized = false;

        // Refresh cart pointer
        static::$cart = null;
    }

    public function applyDiscountCode(?string $code = null): array
    {
        $cart = $this->getOrCreateCart();

        if (! $code) {
            static::$discountCodeString = null;
            static::$discountCode = null;

            $cart->discount_code_id = null;
            $cart->save();

            $this->updateData();

            return [
                'status' => 'danger',
                'message' => Translation::get('discount-code-not-valid', static::$cartType, 'The discount code is not valid'),
            ];
        }

        // Een verkochte cadeaubon is betaalmiddel, geen korting: hij komt
        // naast een eventuele kortingscode in de wagen en raakt btw en
        // totaal niet.
        if ($this->isSoldGiftcardCode($code)) {
            $result = CartGiftcards::apply($cart, $code);
            $this->updateData();

            CartActivityLogger::discountApplied($cart, $code, $result['success'] ? 'success' : 'danger');

            return [
                'status' => $result['success'] ? 'success' : 'danger',
                'message' => $result['message'],
            ];
        }

        static::$discountCodeString = $code;
        $this->setDiscountCode(true, true);
        $this->updateData();

        if (! static::$discountCode) {
            CartActivityLogger::discountApplied($cart, $code, 'danger');

            return [
                'status' => 'danger',
                'message' => Translation::get('discount-code-not-valid', static::$cartType, 'The discount code is not valid'),
            ];
        }

        CartActivityLogger::discountApplied($cart, $code, 'success');

        return [
            'status' => 'success',
            'message' => Translation::get('discount-code-applied', static::$cartType, 'The discount code has been applied and discount has been calculated'),
        ];
    }

    public function removeGiftcard(string $code): void
    {
        CartGiftcards::remove($this->getOrCreateCart(), $code);
        $this->updateData();
    }

    protected function isSoldGiftcardCode(string $code): bool
    {
        return DiscountCode::query()
            ->thisSite()
            ->soldGiftcard()
            ->where('code', trim($code))
            ->exists();
    }

    // -------------------------------------------------------------------------
    // Verkochte cadeaubonnen (betaalmiddel)
    // -------------------------------------------------------------------------

    private function setGiftcards(bool $force = false): void
    {
        if (static::$giftcardsInitialized && ! $force) {
            return;
        }

        $total = $this->getTotal();
        $cart = static::$cart ?? $this->getOrCreateCart();

        $redemptions = CartGiftcards::applied($cart)
            ? CartGiftcards::redemptions($cart, $this->getGiftcardPayableAmount())
            : [];

        $giftcardsTotal = round(array_sum(array_column($redemptions, 'redeemed')), 2);

        static::$giftcardRedemptions = $redemptions;
        static::$giftcardsTotal = $giftcardsTotal;
        static::$amountToPay = (float) number_format(max(0.0, $total - $giftcardsTotal), 2, '.', '');
        static::$giftcardsInitialized = true;
    }

    /**
     * Het deel van het totaal dat met een cadeaubon betaald mag worden: alles
     * behalve de regels van bonproducten (een bon betaalt nooit een bon).
     */
    public function getGiftcardPayableAmount(): float
    {
        return max(0.0, round($this->getTotal() - $this->getGiftcardProductsTotal(), 2));
    }

    /**
     * Wat de regels van bonproducten (te kopen cadeaubonnen) in het totaal
     * wegen: na een procentuele kortingscode, net als in het totaal zelf.
     * Een bon is geen betaalmiddel-saldo en geen product dat verzonden wordt
     * op orderwaarde, dus deze regels tellen voor bonbetalingen en voor de
     * keuze van verzendmethodes niet mee.
     */
    public function getGiftcardProductsTotal(): float
    {
        $this->setCartItems();
        $this->preloadCartProducts();

        $discountCode = static::$discountCode?->type === 'percentage' ? static::$discountCode : null;
        $giftcardLines = 0.0;

        foreach (static::$cartItems as $cartItem) {
            $product = $this->getProductForCartItem($cartItem);

            if (! $product || ! $product->isGiftcardProduct()) {
                continue;
            }

            $cartItem->model = $product;
            $line = (float) Product::getShoppingCartItemPrice($cartItem, $discountCode);

            if ($this->getVatReverseCharge() && static::$calculateInclusiveTax) {
                $line = $this->convertGrossToNet($line, $this->getCartItemVatRate($cartItem));
            }

            $giftcardLines += $line;
        }

        return round($giftcardLines, 2);
    }

    /**
     * Moet deze wagen verzonden worden? Alleen niet als elke regel een
     * digitaal product is (bijv. een digitale cadeaubon). Een lege wagen of
     * een regel zonder product (maatwerkregel) wordt wel verzonden.
     */
    public function requiresShipping(): bool
    {
        $this->setCartItems();
        $this->preloadCartProducts(['productGroup']);

        $cartItems = collect(static::$cartItems);

        if ($cartItems->isEmpty()) {
            return true;
        }

        return $cartItems->contains(function ($cartItem) {
            $product = $this->getProductForCartItem($cartItem);

            return ! $product || ! $product->isDigital();
        });
    }

    /**
     * @return array<int, array{code: string, discount_code_id: int, redeemed: float}>
     */
    public function getGiftcardRedemptions(): array
    {
        if (! static::$giftcardsInitialized) {
            $this->setGiftcards();
        }

        return static::$giftcardRedemptions;
    }

    public function getGiftcardsTotal(): float
    {
        if (! static::$giftcardsInitialized) {
            $this->setGiftcards();
        }

        return static::$giftcardsTotal;
    }

    /**
     * Wat de klant na verrekening van verkochte cadeaubonnen nog moet betalen.
     */
    public function getAmountToPay(): float
    {
        if (! static::$giftcardsInitialized) {
            $this->setGiftcards();
        }

        return static::$amountToPay;
    }

    /**
     * Levertijd-label voor een backorder-product: voorkeur voor een geldige
     * absolute datum, daarna een relatief aantal dagen, anders generiek.
     *
     * We halen de template zonder variabelen op en vullen zelf in met
     * str_replace, zodat de interpolatie ook werkt als de translations-tabel
     * (test-omgeving) ontbreekt — Translation::get geeft dan de kale default terug.
     */
    public function backorderDeliveryLabel(Product $model): string
    {
        if ($model->expectedInStockDateValid()) {
            $template = Translation::get('backorder-delivery-date', 'cart', 'verwacht op :date:');

            return str_replace(':date:', (string) $model->expectedInStockDate(), $template);
        }

        if ($model->expectedDeliveryInDays() > 0) {
            $template = Translation::get('backorder-delivery-days', 'cart', 'verwacht over :days: dagen');

            return str_replace(':days:', (string) $model->expectedDeliveryInDays(), $template);
        }

        return Translation::get('backorder-delivery-generic', 'cart', 'wordt nabesteld');
    }

    /**
     * Eén meldingregel voor een product dat deels/volledig nabesteld wordt,
     * of null wanneer er niets nabesteld hoeft te worden.
     */
    public function backorderNoticeLine(Product $model, int $quantity): ?string
    {
        $backordered = $model->backorderedQuantity($quantity);
        if ($backordered < 1) {
            return null;
        }

        $available = max(0, (int) $model->directSellableStock());

        // Alleen melden bij een PARTIËLE backorder: er moet in eerste instantie
        // voorraad zijn geweest. Zonder enige voorraad is het een volledige
        // backorder en tonen we deze "niet alle producten op voorraad"-melding niet.
        if ($available < 1) {
            return null;
        }

        $template = Translation::get(
            'product-partially-backordered',
            'cart',
            ':product:: :available: van :quantity: direct leverbaar, :backordered: wordt nabesteld (:delivery:)',
        );

        return str_replace(
            [':product:', ':available:', ':quantity:', ':backordered:', ':delivery:'],
            [$model->name, $available, $quantity, $backordered, $this->backorderDeliveryLabel($model)],
            $template,
        );
    }

    /**
     * Alle backorder-meldingregels voor de huidige winkelwagen (één per
     * betrokken product, lege array als alles op voorraad is).
     *
     * @return array<int, string>
     */
    public function getBackorderNotices(): array
    {
        $notices = [];

        foreach ($this->getCartItems() ?: [] as $cartItem) {
            if (! $cartItem->model) {
                continue;
            }

            $line = $this->backorderNoticeLine($cartItem->model, (int) $cartItem->qty);
            if ($line !== null) {
                $notices[] = $line;
            }
        }

        return $notices;
    }

    /**
     * Dit blijft inhoudelijk hetzelfde, maar nu DB removals/updates.
     */
    public function removeInvalidItems($checkStock = true): bool
    {
        $cartChanged = false;

        $this->setCartItems(true);
        $this->preloadCartProducts(['productGroup', 'volumeDiscounts', 'productCategories']);

        $cart = $this->getOrCreateCart();
        $cartItems = collect(static::$cartItems);
        $parentItemsToCheck = collect();

        foreach ($cartItems as $runtimeItem) {
            $itemId = (int) $runtimeItem->rowId;

            /** @var CartItemModel|null $dbItem */
            $dbItem = CartItemModel::query()
                ->where('cart_id', $cart->id)
                ->where('id', $itemId)
                ->first();

            if (! $dbItem) {
                continue;
            }

            $model = $this->getProductForCartItem($runtimeItem);

            if (! $model && ! ($runtimeItem->options['customProduct'] ?? false)) {
                $dbItem->delete();
                $cartChanged = true;

                continue;
            }

            // Product verwijderd of niet meer toonbaar
            if ($model && ($model->trashed() || ! $model->publicShowable())) {
                $dbItem->delete();
                EcommerceActionLog::createLog('remove_from_cart', $runtimeItem->qty, productId: $model->id);

                Notification::make()
                    ->body(Translation::get('product-removed', 'cart', ':product: is uit je winkelwagen gehaald omdat het product niet meer beschikbaar is.', 'text', [
                        'product' => $model->name,
                    ]))
                    ->danger()
                    ->send();

                $cartChanged = true;

                continue;
            }

            // Stock checks
            if ($checkStock && $model && $model->stock() < $runtimeItem->qty) {
                $newStock = $model->stock();
                if ($newStock > 0) {
                    $dbItem->quantity = $newStock;
                    $dbItem->save();

                    EcommerceActionLog::createLog('remove_from_cart', $runtimeItem->qty - $newStock, productId: $model->id);

                    Notification::make()
                        ->body(Translation::get('product-less-stock', 'cart', ':product: is verlaagd in je winkelwagen omdat er maar :stock: voorraad is.', 'text', [
                            'product' => $model->name,
                            'stock' => $newStock,
                        ]))
                        ->danger()
                        ->send();

                    $cartChanged = true;
                } else {
                    EcommerceActionLog::createLog('remove_from_cart', $runtimeItem->qty, productId: $model->id);
                    $dbItem->delete();

                    Notification::make()
                        ->body(Translation::get('product-out-of-stock', 'cart', ':product: is uit je winkelwagen gehaald omdat er geen voorraad meer is.', 'text', [
                            'product' => $model->name,
                        ]))
                        ->danger()
                        ->send();

                    $cartChanged = true;
                }
            }

            // Aankooplimieten per klant
            if ($model && $model->limit_purchases_per_customer && $runtimeItem->qty > $model->limit_purchases_per_customer_limit) {
                EcommerceActionLog::createLog('remove_from_cart', $runtimeItem->qty - $model->limit_purchases_per_customer_limit, productId: $model->id);

                $dbItem->quantity = $model->limit_purchases_per_customer_limit;
                $dbItem->save();

                $cartChanged = true;
            }

            // Parent product group stock
            if ($model && $model->productGroup && ($model->productGroup->use_parent_stock ?? false)) {
                $parentItemsToCheck->push($model->productGroup->id);
            }
        }

        // Parent product (groep) stock check
        $parentItemsToCheck->unique()->each(function ($parentId) use (&$cartChanged, $cart) {
            $parentProduct = Product::find($parentId);
            if (! $parentProduct) {
                return;
            }

            $dbItems = CartItemModel::query()
                ->where('cart_id', $cart->id)
                ->whereNotNull('product_id')
                ->get();

            // runtime needed: check children belong to parent group
            $products = Product::query()->with('parent')->whereIn('id', $dbItems->pluck('product_id')->filter()->unique())->get()->keyBy('id');

            $itemsForParent = $dbItems->filter(function (CartItemModel $item) use ($products, $parentId) {
                $p = $products[$item->product_id] ?? null;

                return $p && $p->parent && $p->parent->id === $parentId;
            });

            $maxStock = $parentProduct->stock();
            $maxLimit = $parentProduct->limit_purchases_per_customer_limit;
            $currentAmount = (int) $itemsForParent->sum('quantity');

            if ($currentAmount > $maxStock || $currentAmount > $maxLimit) {
                Notification::make()
                    ->danger()
                    ->title(Translation::get('parent-product-limit-reached', 'cart', 'You cannot have more than the allowed amount of this product in your cart'))
                    ->send();

                EcommerceActionLog::createLog('remove_from_cart', $currentAmount, productId: $parentProduct->id);

                $itemsForParent->each(function (CartItemModel $item) {
                    $item->delete();
                });

                $cartChanged = true;
            }
        });

        if ($this->syncVolumeDiscounts($cart)) {
            $cartChanged = true;
        }

        if ($cartChanged) {
            $this->updateData();
        }

        return $cartChanged;
    }

    /**
     * Volumekorting & prijs sync (unit_price snapshot).
     *
     * Het aantal voor de staffel telt standaard over alle regels uit dezelfde
     * productgroep: 1x maat M + 1x maat L, of dezelfde maat met andere extra
     * opties, is samen 2 stuks. Dat totaal komt als volumeDiscountQuantity in
     * de opties, zodat Product::getShoppingCartItemPrice() ermee rekent zonder
     * de hele wagen te kennen. Een korting met count_variants_separately telt
     * alleen de eigen regel.
     */
    protected function syncVolumeDiscounts(CartModel $cart): bool
    {
        $cartChanged = false;

        $dbItems = CartItemModel::query()
            ->where('cart_id', $cart->id)
            ->whereNotNull('product_id')
            ->get();

        if ($dbItems->isEmpty()) {
            return false;
        }

        $models = [];
        foreach ($dbItems as $dbItem) {
            $model = static::$cartProductsById[$dbItem->product_id] ?? null;
            if (! $model || ! $model->relationLoaded('volumeDiscounts')) {
                $model = Product::with(['volumeDiscounts', 'productCategories'])->find($dbItem->product_id);
            }
            $models[$dbItem->id] = $model;
        }

        $groupKey = fn (Product $model) => $model->product_group_id ? 'group-' . $model->product_group_id : 'product-' . $model->id;

        $groupQuantities = [];
        foreach ($dbItems as $dbItem) {
            $model = $models[$dbItem->id] ?? null;
            if (! $model || (($dbItem->options ?? [])['customProduct'] ?? false)) {
                continue;
            }
            $key = $groupKey($model);
            $groupQuantities[$key] = ($groupQuantities[$key] ?? 0) + max(0, (int) $dbItem->quantity);
        }

        foreach ($dbItems as $dbItem) {
            $model = $models[$dbItem->id] ?? null;
            if (! $model) {
                continue;
            }

            $opts = $dbItem->options ?? [];
            if (! is_array($opts)) {
                $opts = (array) $opts;
            }

            $qty = max(1, (int) $dbItem->quantity);
            $groupQty = (int) ($groupQuantities[$groupKey($model)] ?? $qty);
            $price = $opts['originalPrice'] ?? null;
            $optionsChanged = false;

            $volumeDiscount = null;
            if ($model->volumeDiscounts && $model->volumeDiscounts->isNotEmpty() && ! $model->isExcludedFromDiscounts() && ! $model->hasCustomPriceForUser()) {
                $volumeDiscount = ProductGroupVolumeDiscount::bestFor($model->volumeDiscounts, $qty, $groupQty);
            }

            if ($volumeDiscount) {
                if (! ($opts['originalPrice'] ?? false)) {
                    $opts['originalPrice'] = $dbItem->unit_price ?? (float) $model->price;
                    $optionsChanged = true;
                }

                if ((int) ($opts['volumeDiscountQuantity'] ?? 0) !== $groupQty) {
                    $opts['volumeDiscountQuantity'] = $groupQty;
                    $optionsChanged = true;
                }

                $base = (float) ($opts['originalPrice'] ?? $dbItem->unit_price ?? $model->price);
                $price = round($volumeDiscount->getLinePrice($base * $qty, $qty, $groupQty) / $qty, 2);
            } elseif (array_key_exists('volumeDiscountQuantity', $opts)) {
                unset($opts['volumeDiscountQuantity']);
                $optionsChanged = true;
            }

            if ($optionsChanged) {
                $dbItem->options = $opts;
            }

            if ($price !== null && (float) $dbItem->unit_price !== (float) $price) {
                $dbItem->unit_price = (float) $price;
                $optionsChanged = true;
            }

            if ($optionsChanged) {
                $dbItem->save();
                $cartChanged = true;
            }
        }

        return $cartChanged;
    }

    // -------------------------------------------------------------------------
    // Cart type
    // -------------------------------------------------------------------------

    public function setCartType(mixed $cartType = null): void
    {
        // Livewire components expose `$cartType` as an untyped public
        // property (trait conflict), so untrusted clients can submit
        // any shape (arrays, ints, etc.). Coerce to a usable string or
        // null instead of letting a strict type hint throw.
        $cartType = is_string($cartType) && $cartType !== '' ? $cartType : null;

        if ($cartType) {
            static::$cartType = $cartType;
        } elseif (! static::$cartType) {
            static::$cartType = 'default';
        }

        // re-load cart pointer for this type
        static::$cart = null;

        // Het land hoort bij de wagen: bij het herladen opnieuw uit de meta lezen.
        static::$vatCountryInitialized = false;
    }

    public function getCartType(): string
    {
        return static::$cartType ?? 'default';
    }

    public function isInitialized(): bool
    {
        return static::$initialized;
    }

    // -------------------------------------------------------------------------
    // Helpers: options hashing (merge items)
    // -------------------------------------------------------------------------

    protected function normalizeOptions(array $options): array
    {
        $options = Arr::dot($options);
        ksort($options);

        return Arr::undot($options);
    }

    protected function optionsHash(array $options): string
    {
        return hash('sha256', json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
