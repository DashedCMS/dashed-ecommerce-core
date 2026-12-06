<?php

namespace Dashed\DashedEcommerceCore\Livewire\Frontend\Checkout;

use Exception;
use Carbon\Carbon;
use Livewire\Component;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Dashed\DashedCore\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedCore\Classes\AccountHelper;
use Dashed\DashedEcommerceCore\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Dashed\DashedEcommerceCore\Models\CartLog;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedEcommerceCore\Models\OrderLog;
use Dashed\DashedEcommerceCore\Classes\Countries;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedEcommerceCore\Classes\CartHelper;
use Dashed\DashedEcommerceCore\Models\OrderPayment;
use Dashed\DashedEcommerceCore\Models\OrderProduct;
use Dashed\DashedEcommerceCore\Classes\ShoppingCart;
use Dashed\DashedEcommerceCore\Classes\TikTokHelper;
use Dashed\DashedEcommerceCore\Models\PaymentMethod;
use Dashed\DashedCore\Classes\Caching\IdentifiedVisitor;
use Dashed\DashedEcommerceCore\Models\AbandonedCartEmail;
use Dashed\DashedEcommerceCore\Models\ProductExtraOption;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\Linker;
use Dashed\DashedEcommerceCore\Models\CheckoutAbandonment;
use Dashed\DashedEcommerceCore\Services\CartActivityLogger;
use Dashed\DashedEcommerceCore\Services\OnAccount\OnAccount;
use Dashed\DashedEcommerceCore\Classes\CustomerPurchaseLimit;
use Dashed\DashedEcommerceCore\Livewire\Concerns\CartActions;
use Dashed\DashedEcommerceCore\Events\Orders\OrderCreatedEvent;
use Dashed\DashedEcommerceCore\Services\Meta\MetaBrowserEvents;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\CheckoutMode;
use Dashed\DashedEcommerceCore\Classes\CheckoutValidationFailure;
use Dashed\DashedEcommerceCore\Services\Giftcards\GiftcardLedger;
use Dashed\DashedEcommerceCore\Services\OnAccount\OnAccountRefused;
use Dashed\DashedEcommerceCore\Services\Attribution\AttributionTracker;
use Dashed\DashedEcommerceCore\Services\OnAccount\OnAccountOrderPlacer;
use Dashed\DashedEcommerceCore\Services\Payments\PaymentTransactionStarter;
use Dashed\DashedEcommerceCore\Jobs\AbandonedCart\ScheduleAbandonedCartEmailsForCartJob;

class Checkout extends Component
{
    use CartActions;

    public $shippingMethod;

    public $paymentMethod;

    public $depositPaymentMethod;

    public string $discountCode = '';

    public bool $invoiceAddress = false;

    public bool $isCompany = false;

    public string $note = '';

    public bool $marketing = false;

    public bool $generalCondition = false;

    public string $gender = '';

    public string $dateOfBirth = '';

    public string $email = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public string $phoneNumber = '';

    public string $firstName = '';

    public string $lastName = '';

    public string $street = '';

    public string $houseNr = '';

    public string $zipCode = '';

    public string $city = '';

    public string $country = '';

    public array $countryList = [];

    public string $invoiceStreet = '';

    public string $invoiceHouseNr = '';

    public string $invoiceZipCode = '';

    public string $invoiceCity = '';

    public string $invoiceCountry = '';

    /** Alleen digitale producten in de wagen: geen adres en geen verzendmethode. */
    public bool $requiresShipping = true;

    public string $company = '';

    public string $taxId = '';

    #[Locked]
    public array $customFields = [];

    #[Locked]
    public array $customFieldRules = [];

    public array $customFieldValues = [];

    public int $accountRequired;

    public int $firstAndLastnameRequired;

    public int $companyRequired;

    public int $phoneNumberRequired;

    public int $useDeliveryAddressAsInvoiceAddress;

    public $subtotal;

    public $discount;

    public $tax;

    public $total;

    /** @var array<int, array{code: string, discount_code_id: int, redeemed: float}> */
    public array $giftcards = [];

    public $amountToPay;

    /** Kost de wagen niets (zonder betaalkosten en zonder cadeaubonnen)? Dan is er geen betaalmethode nodig. */
    public bool $isFreeOrder = false;

    public $paymentCosts;

    public $shippingCosts;

    public $depositAmount;

    public bool $postpayPaymentMethod = false;

    public Collection|array $paymentMethods = [];

    public ?string $onAccountNotice = null;

    public Collection|array $depositPaymentMethods = [];

    public $cartType = 'default';

    public ?bool $taxIdValidated = null;

    public ?string $taxIdValidationMessage = null;

    protected ?string $lastZipLookedUp = null;

    protected ?string $lastHouseNrLookedUp = null;

    protected ?string $lastValidatedTaxId = null;

    protected ?string $lastValidatedTaxCountry = null;

    public function mount(Product $product)
    {
        cartHelper()->initialize($this->cartType);
        cartHelper()->setCartType($this->cartType);

        $user = auth()->user();

        if ($user && $user->invoice_street) {
            $this->invoiceAddress = true;
        } else {
            $this->invoiceAddress = Customsetting::get('checkout_delivery_address_standard_invoice_address')
                ? false
                : true;
        }

        if ($user && $user->company_name) {
            $this->isCompany = true;
        } else {
            $this->isCompany = Customsetting::get('checkout_form_company_name') == 'required';
        }

        $this->country = $this->prefillCountry($user?->country, 'Nederland');
        $this->dateOfBirth = $user?->date_of_birth ?? '';
        $this->gender = $user?->gender ?? '';
        $this->email = $user?->email ?? cartHelper()->getCart()->abandoned_email ?? '';
        $this->firstName = $user?->first_name ?? '';
        $this->lastName = $user?->last_name ?? '';
        $this->street = $user?->street ?? '';
        $this->houseNr = $user?->house_nr ?? '';
        $this->zipCode = $user?->zip_code ?? '';
        $this->city = $user?->city ?? '';
        $this->company = $user?->company_name ?? '';
        $this->taxId = $user?->btw_id ?? '';
        $this->phoneNumber = $user?->phone_number ?? '';
        $this->invoiceStreet = $user?->invoice_street ?? '';
        $this->invoiceHouseNr = $user?->invoice_house_nr ?? '';
        $this->invoiceZipCode = $user?->invoice_zip_code ?? '';
        $this->invoiceCity = $user?->invoice_city ?? '';
        $this->invoiceCountry = $this->prefillCountry(
            $user?->invoice_country,
            filled($user?->invoice_street) ? $this->country : '',
        );

        $this->countryList = Countries::getAllSelectedCountries();

        $this->accountRequired = Customsetting::get('checkout_account', default: 2);
        $this->firstAndLastnameRequired = Customsetting::get('checkout_form_name', default: 0);
        $this->companyRequired = Customsetting::get('checkout_form_company_name', default: 2);
        $this->phoneNumberRequired = Customsetting::get('checkout_form_phone_number_delivery_address', default: 0);
        $this->useDeliveryAddressAsInvoiceAddress = Customsetting::get('checkout_delivery_address_standard_invoice_address', default: 1) ?: 0;

        $this->customFields = $this->checkoutCustomFields();
        $this->customFieldRules = $this->checkoutCustomFieldRules();

        if ($this->accountRequired == 1 && auth()->guest()) {
            Notification::make()
                ->danger()
                ->title(Translation::get('account-required', 'checkout', 'You need to create an account to checkout'))
                ->send();

            return $this->redirect(AccountHelper::getAccountUrl());
        }

        if ($this->companyRequired == 1) {
            $this->isCompany = true;
        }

        $sessionDiscount = session()->pull('discountCode');
        if ($sessionDiscount) {
            $this->discountCode = $sessionDiscount;
            cartHelper()->applyDiscountCode($sessionDiscount);
        }

        // Bijbestelling: adres en klantgegevens van de eerdere order, alleen gratis verzending.
        $this->applyOrderAddOnFields();

        $this->checkCart();
        $this->fillPrices();

        $itemLoop = 0;
        $items = [];

        foreach ($this->cartItems as $cartItem) {
            $model = $cartItem->model ?? null;
            if (! $model) {
                continue;
            }

            $items[] = [
                'item_id' => $model->id,
                'item_name' => $model->name,
                'index' => $itemLoop,
                'discount' => ($model->discount_price ?? 0) > 0
                    ? number_format((($model->discount_price ?? 0) - ($model->current_price ?? 0)), 2, '.', '')
                    : 0,
                'item_category' => $model->productCategories->first()?->name ?? null,
                'price' => number_format((float) ($cartItem->price ?? 0), 2, '.', ''),
                'quantity' => (int) ($cartItem->qty ?? 0),
            ];

            $itemLoop++;
        }

        $cartTotal = cartHelper()->getTotal();

        // mount() draait één keer per bezoek aan de checkout, niet bij een Livewire-update.
        // Het event-ID gaat naar de pixel en hetzelfde event gaat via de wachtrij naar Meta.
        $this->dispatch('checkoutInitiated', array_merge([
            'cartTotal' => number_format($cartTotal, 2, '.', ''),
            'items' => $items,
            'tiktokItems' => TikTokHelper::getShoppingCartItems($cartTotal),
        ], app(MetaBrowserEvents::class)->initiateCheckout(
            $items,
            (float) $cartTotal,
            rescue(fn () => cartHelper()->getCart(), null, false),
            (float) rescue(fn () => cartHelper()->getTax(), 0, false),
            (float) rescue(fn () => cartHelper()->getShippingCosts(), 0, false),
        )));
    }

    public function getCartItemsProperty()
    {
        cartHelper()->initialize($this->cartType);
        cartHelper()->setCartType($this->cartType);

        return cartHelper()->getCartItems();
    }

    public function retrievePaymentMethods(): void
    {
        $this->paymentMethods = $this->country ? ShoppingCart::getAvailablePaymentMethods($this->country, null, $this->paymentMethodsTotal()) : [];
        $this->onAccountNotice = OnAccount::unavailableNotice(auth()->user(), (float) ($this->paymentMethodsTotal() ?? cartHelper()->getTotal()));

        if (
            Customsetting::get('first_payment_method_selected', null, true)
            && ! $this->giftcardsCoverCart()
            && ! $this->cartIsFree()
            && (
                ! $this->paymentMethod
                || ! in_array($this->paymentMethod, collect($this->paymentMethods)->pluck('id')->toArray())
            )
            && count($this->paymentMethods)
        ) {
            $this->paymentMethod = $this->paymentMethods[0]['id'] ?? '';
        }
    }

    public function retrieveShippingMethods(): void
    {
        if (! $this->requiresShipping) {
            $this->shippingMethods = [];
            $this->shippingMethod = null;

            return;
        }

        $shippingAddress = "$this->street $this->houseNr, $this->zipCode $this->city, $this->country";

        $this->shippingMethods = $this->country
            ? ShoppingCart::getAvailableShippingMethods($this->country, $shippingAddress, $this->paymentMethod)
            : [];

        if (
            Customsetting::get('first_shipping_method_selected', null, true)
            && (
                ! $this->shippingMethod
                || ! in_array($this->shippingMethod, collect($this->shippingMethods)->pluck('id')->toArray())
            )
            && count($this->shippingMethods)
        ) {
            $this->shippingMethod = $this->shippingMethods->first()['id'] ?? '';
        }

        $this->onlyFreeShippingForOrderAddOn();
    }

    /**
     * Bijbestel-modus: alleen de gratis verzendmethode (geen ophalen). Is er in deze zone geen gratis
     * methode, dan blijft alles staan en wordt de order bij het afrekenen niet gekoppeld.
     */
    protected function onlyFreeShippingForOrderAddOn(): void
    {
        if (! CheckoutMode::active()) {
            return;
        }

        $methods = collect($this->shippingMethods);
        $free = $methods->filter(fn ($method) => CheckoutMode::isFreeShippingMethod($method))->values();

        if ($free->isEmpty()) {
            return;
        }

        if (! $free->contains(fn ($method) => (string) ($method['id'] ?? '') === (string) $this->shippingMethod)) {
            $this->shippingMethod = $free->first()['id'] ?? $this->shippingMethod;
        }

        $this->shippingMethods = $this->shippingMethods instanceof \Illuminate\Support\Collection ? $free : $free->all();
    }

    /**
     * Bijbestel-modus: de gegevens van de eerdere order staan vast (zelfde doos, zelfde adres).
     * Geeft true als de velden gezet zijn.
     */
    protected function applyOrderAddOnFields(): bool
    {
        $values = CheckoutMode::fixedValues();

        foreach ($values as $property => $value) {
            $this->{$property} = $value;
        }

        if ($values !== [] && filled($values['company'] ?? null)) {
            $this->isCompany = true;
        }

        return $values !== [];
    }

    /**
     * De order waaraan een nieuwe order als bijbestelling gekoppeld wordt: alleen in een actieve modus én
     * bij een gratis verzendmethode (anders is het een gewone bestelling). Subklassen mogen dit aanpassen.
     */
    protected function orderAddOnParentFor(mixed $shippingMethod): ?Order
    {
        if (! CheckoutMode::active() || ! CheckoutMode::isFreeShippingMethod($shippingMethod)) {
            return null;
        }

        return CheckoutMode::parent();
    }

    /** Koppelt de net aangemaakte order aan de eerdere order (hook voor subklassen). */
    protected function linkOrderAddOn(Order $order, mixed $shippingMethod): void
    {
        rescue(function () use ($order, $shippingMethod) {
            if ($parent = $this->orderAddOnParentFor($shippingMethod)) {
                Linker::link($order, $parent);
            }
        }, null, true);
    }

    /**
     * De bezoeker kwam via de bijbestel-link, maar het aanbod is intussen dicht (ingepakt, te laat): de modus
     * gaat uit en de checkout meldt het, zonder order. Daarna bestelt de klant gewoon met normale verzending.
     */
    protected function refuseClosedOrderAddOn(): bool
    {
        CheckoutMode::reset();

        if (! CheckoutMode::closed()) {
            return false;
        }

        CheckoutMode::stop();
        $this->fillPrices();

        $message = Translation::get('modus-gesloten', 'bijbestellen', 'Je eerdere bestelling is al ingepakt of de tijd is voorbij: er kan niets meer bij in die doos. Je kunt gewoon bestellen, we versturen dit dan apart.');

        Notification::make()
            ->warning()
            ->title($message)
            ->send();

        $this->dispatch('showAlert', 'error', $message);

        return true;
    }

    public function updatedEmail(string $value): void
    {
        if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        // Captura voor cross-page reuse (popups, forms, andere checkouts).
        \Dashed\DashedCore\Classes\EmailCapture::capture($value, 'checkout');

        $cart = cartHelper()->getCart();

        if (! $cart) {
            return;
        }

        if ($cart->abandoned_email === $value) {
            return;
        }

        $cart->abandoned_email = $value;
        $cart->saveQuietly();

        ScheduleAbandonedCartEmailsForCartJob::dispatch($cart->id);
    }

    public function updated($name, $value)
    {
        // Bijbestelling: de gegevens van de eerdere order staan vast.
        if (array_key_exists($name, CheckoutMode::FIXED_FIELDS) && $this->applyOrderAddOnFields()) {
            $value = $this->{$name};
        }

        // Geen land geselecteerd? Altijd terugvallen op Nederland.
        if ($name === 'country' && blank($value)) {
            $this->country = 'Nederland';
            $value = 'Nederland';
        }

        if ($name === 'invoiceZipCode') {
            $this->invoiceZipCode = $this->normalizePostcode($this->invoiceZipCode, $this->invoiceCountry);
        }

        if ($name === 'zipCode') {
            $this->zipCode = $this->normalizePostcode($this->zipCode, $this->country);
        }

        if (in_array($name, ['invoiceHouseNr', 'invoiceZipCode'], true)) {
            $this->updateInvoiceAddressByApi();

            return;
        }

        if (in_array($name, ['houseNr', 'zipCode'], true)) {
            $this->updateAddressByApi();
        }

        if (in_array($name, ['country', 'taxId', 'company'], true)) {
            $this->taxIdValidated = null;
            $this->taxIdValidationMessage = null;
            $this->lastValidatedTaxId = null;
            $this->lastValidatedTaxCountry = null;

            $this->resetErrorBag('taxId');
        }

        $fieldsAffectingCart = [
            'country',
            'company',
            'taxId',
            'shippingMethod',
            'paymentMethod',
            'depositPaymentMethod',
            // Het bezorgadres bepaalt mede de beschikbare verzendmethodes
            // (o.a. afstand-gebaseerde methodes). Zonder deze velden werden de
            // methodes pas herberekend bij een landwissel, niet bij het invullen
            // van het adres.
            'street',
            'houseNr',
            'zipCode',
            'city',
        ];

        if (in_array($name, $fieldsAffectingCart, true)) {
            $this->fillPrices();
        }
    }

    public function updateAddressByApi(): void
    {
        if ($this->fillBelgianCity('zipCode', 'city', $this->country)) {
            return;
        }

        $zip = preg_replace('/\s+/', '', (string) $this->zipCode);
        $houseNr = (string) $this->houseNr;

        if (strlen($zip) < 6 || $houseNr === '') {
            return;
        }

        $response = $this->getAddressInfoByApi($zip, $houseNr);

        if (! empty($response)) {
            $this->city = $response['city'] ?? $this->city;
            $this->street = $response['street'] ?? $this->street;
        }
    }

    public function updateInvoiceAddressByApi(): void
    {
        if ($this->fillBelgianCity('invoiceZipCode', 'invoiceCity', $this->invoiceCountry ?: $this->country)) {
            return;
        }

        $zip = preg_replace('/\s+/', '', (string) $this->invoiceZipCode);
        $houseNr = (string) $this->invoiceHouseNr;

        if (strlen($zip) < 6 || $houseNr === '') {
            return;
        }

        $response = $this->getAddressInfoByApi($zip, $houseNr);

        if (! empty($response)) {
            $this->invoiceCity = $response['city'] ?? $this->invoiceCity;
            $this->invoiceStreet = $response['street'] ?? $this->invoiceStreet;
        }
    }

    /**
     * België: de gemeente bij de postcode (Services\Address\BelgianAddresses), nooit
     * over een plaats die de klant al typte (een postcode dekt soms meerdere dorpen).
     * Geeft true terug als het land België is, zodat de NL-lookup overgeslagen wordt.
     */
    protected function fillBelgianCity(string $zipField, string $cityField, ?string $country): bool
    {
        if (! \Dashed\DashedEcommerceCore\Services\Address\BelgianAddresses::isBelgium($country)) {
            return false;
        }

        if (blank($this->{$cityField}) && \Dashed\DashedEcommerceCore\Services\Address\BelgianAddresses::active()) {
            $municipality = app(\Dashed\DashedEcommerceCore\Services\Address\BelgianAddresses::class)->municipality($this->{$zipField});
            if ($municipality) {
                $this->{$cityField} = $municipality;
                $this->resetErrorBag($cityField);
            }
        }

        return true;
    }

    public function getAddressInfoByApi(?string $zipCode = null, ?string $houseNr = null): array
    {
        $zipCode = trim((string) $zipCode);
        $houseNr = trim((string) $houseNr);

        if ($zipCode === '' || $houseNr === '') {
            return [];
        }

        if ($zipCode === $this->lastZipLookedUp && $houseNr === $this->lastHouseNrLookedUp) {
            return [];
        }

        $this->lastZipLookedUp = $zipCode;
        $this->lastHouseNrLookedUp = $houseNr;

        $postNLApikey = Customsetting::get('checkout_postnl_api_key');
        if ($postNLApikey) {
            try {
                $response = Http::withHeaders([
                    'Content-Type' => 'Application/json',
                    'apikey' => $postNLApikey,
                ])
                    ->retry(1, 500)
                    ->post('https://api.postnl.nl/address/national/v1/validate', [
                        'PostalCode' => $zipCode,
                        'HouseNumber' => $houseNr,
                    ])
                    ->json()[0] ?? [];

                if ($response) {
                    return [
                        'city' => $response['City'] ?? null,
                        'street' => $response['Street'] ?? null,
                    ];
                }
            } catch (Exception $exception) {
                // negeren, we vallen terug op postcode.tech
            }
        }

        $postcodeApi = Customsetting::get('checkout_postcode_api_key');
        if ($postcodeApi) {
            try {
                $response = Http::withHeaders([
                    'Content-Type' => 'Application/json',
                ])
                    ->withToken($postcodeApi)
                    ->retry(1, 500)
                    ->get('https://postcode.tech/api/v1/postcode', [
                        'postcode' => $zipCode,
                        'number' => preg_replace('/\D/', '', $houseNr),
                    ]);

                if ($response->successful()) {
                    $json = $response->json();

                    return [
                        'city' => $json['city'] ?? null,
                        'street' => $json['street'] ?? null,
                    ];
                }
            } catch (Exception $exception) {
                // niks
            }
        }

        return [];
    }

    public function updatedShippingMethod()
    {
        $this->fillPrices();
    }

    public function updatedPaymentMethod()
    {
        $this->fillPrices();
    }

    public function updatedPostpayPaymentMethod()
    {
        $this->fillPrices();
    }

    public function fillPrices(): void
    {
        cartHelper()->initialize($this->cartType);
        cartHelper()->setCartType($this->cartType);

        $this->requiresShipping = cartHelper()->requiresShipping();

        if (! $this->requiresShipping && blank($this->country)) {
            // Alleen digitale producten: geen afleveradres en geen
            // verzendmethode. Het land blijft zichtbaar en gekozen (btw, OSS,
            // verlegging, betaalmethodes); leeg valt het terug op Nederland.
            $this->country = 'Nederland';
        }

        $this->retrievePaymentMethods();
        $this->retrieveShippingMethods();

        $shippingZone = ShoppingCart::getShippingZoneByCountry($this->country);
        $vatReverseCharge = $this->shouldApplyVatReverseCharge(validateTaxId: true);

        cartHelper()->setShippingMethod($this->shippingMethod);
        cartHelper()->setShippingZone($shippingZone->id ?? null);
        cartHelper()->setPaymentMethod($this->paymentMethod);
        cartHelper()->setVatCountry($this->country);
        cartHelper()->setVatReverseCharge($vatReverseCharge);

        $this->depositPaymentMethods = cartHelper()->getDepositPaymentMethods();
        cartHelper()->setDepositPaymentMethod(is_numeric($this->depositPaymentMethod) ? (int) $this->depositPaymentMethod : null);

        cartHelper()->updateData();

        $this->subtotal = cartHelper()->getSubtotal();
        $this->discount = cartHelper()->getDiscount();
        $this->tax = cartHelper()->getTax();
        $this->total = cartHelper()->getTotal();
        $this->giftcards = cartHelper()->getGiftcardRedemptions();
        $this->amountToPay = cartHelper()->getAmountToPay();

        // Betalen de cadeaubonnen alles, of kost de wagen niets, dan is er geen
        // betaalmethode nodig en horen er ook geen betaalkosten op de order.
        $this->isFreeOrder = $this->cartIsFree();

        if ($this->paymentMethod && ($this->giftcardsCoverCart() || $this->isFreeOrder)) {
            $this->paymentMethod = null;
            cartHelper()->setPaymentMethod(null);
            cartHelper()->updateData();

            $this->subtotal = cartHelper()->getSubtotal();
            $this->discount = cartHelper()->getDiscount();
            $this->tax = cartHelper()->getTax();
            $this->total = cartHelper()->getTotal();
            $this->giftcards = cartHelper()->getGiftcardRedemptions();
            $this->amountToPay = cartHelper()->getAmountToPay();
        }

        $this->shippingCosts = cartHelper()->getShippingCosts();
        $this->paymentCosts = cartHelper()->getPaymentCosts();

        $this->depositPaymentMethods = cartHelper()->getDepositPaymentMethods();
        $this->postpayPaymentMethod = cartHelper()->getIsPostpayPaymentMethod();
        $this->depositAmount = cartHelper()->getDepositAmount();

        $this->getSuggestedProducts();
    }

    public function shouldApplyVatReverseCharge(bool $validateTaxId = true): bool
    {
        if (! filled($this->company) || ! filled($this->taxId) || ! filled($this->country)) {
            return false;
        }

        $shippingZone = ShoppingCart::getShippingZoneByCountry($this->country);

        if (! $shippingZone || ! $shippingZone->vat_reverse_charge) {
            return false;
        }

        if (! $validateTaxId) {
            return true;
        }

        return $this->validateTaxIdWithVies();
    }

    /**
     * De extra ordervelden die de checkout toont. Altijd server-side
     * opgebouwd: de publieke eigenschappen zijn alleen voor de view, want wat
     * hier in staat bepaalt welke kolommen van de order de klant mag vullen.
     */
    protected function checkoutCustomFields(): array
    {
        return collect(ecommerce()->builder('customOrderFields'))
            ->reject(fn ($customField) => ($customField['hideFromCheckout'] ?? false) === true)
            ->all();
    }

    protected function checkoutCustomFieldRules(): array
    {
        return collect($this->checkoutCustomFields())->mapWithKeys(function ($customField, $key) {
            return [
                'customFieldValues.'.$key => $customField['rules'] ?? [],
            ];
        })->toArray();
    }

    /**
     * Alleen velden die de checkout echt aanbiedt; anders kan een klant via
     * de Livewire-staat elke kolom van de order zetten (status, total).
     */
    protected function fillCustomOrderFields(Order $order): void
    {
        $allowedCustomFields = array_keys($this->checkoutCustomFields());

        foreach ($this->customFieldValues as $field => $value) {
            if (! in_array($field, $allowedCustomFields, true)) {
                continue;
            }

            if ($value) {
                $field = str($field)->snake()->toString();
                $order->$field = $value;
            }
        }
    }

    public function rules()
    {
        return array_merge([
            'firstName' => [
                'max:255',
                Rule::requiredIf($this->firstAndLastnameRequired == 1 || $this->postpayPaymentMethod),
            ],
            'lastName' => [
                'required',
                'max:255',
            ],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                new \Dashed\DashedCore\Rules\NotReservedEmailDomain(),
            ],
            'password' => [
                Rule::requiredIf(Customsetting::get('checkout_account') == 'required' && ! auth()->check()),
                'nullable',
                Password::defaults(),
                'max:255',
            ],
            'passwordConfirmation' => [
                'same:password',
            ],
            'street' => [
                Rule::requiredIf($this->requiresShipping),
                'max:255',
            ],
            'houseNr' => [
                Rule::requiredIf($this->requiresShipping),
                'max:255',
            ],
            'zipCode' => [
                Rule::requiredIf($this->requiresShipping),
                'max:10',
                $this->postcodeFormatRule($this->country, $this->requiresShipping),
            ],
            'city' => [
                Rule::requiredIf($this->requiresShipping),
                'max:255',
            ],
            'country' => [
                'required',
                'max:255',
                $this->knownCountryRule(),
            ],
            'phoneNumber' => [
                Rule::requiredIf($this->phoneNumberRequired == 1),
                'max:255',
            ],
            'company' => [
                Rule::requiredIf($this->companyRequired == 1),
                'max:255',
            ],
            'taxId' => [
                'max:255',
            ],
            'note' => [
                'max:1500',
            ],
            'invoiceStreet' => [
                'max:255',
            ],
            'invoiceHouseNr' => [
                Rule::requiredIf((bool) $this->invoiceStreet),
                'max:255',
            ],
            'invoiceZipCode' => [
                Rule::requiredIf((bool) $this->invoiceStreet),
                'max:255',
                $this->postcodeFormatRule($this->invoiceCountry, (bool) $this->invoiceStreet),
            ],
            'invoiceCity' => [
                Rule::requiredIf((bool) $this->invoiceStreet),
                'max:255',
            ],
            'invoiceCountry' => [
                Rule::requiredIf((bool) $this->invoiceStreet),
                'max:255',
                $this->knownCountryRule(),
            ],
            'shippingMethod' => [
                Rule::requiredIf($this->requiresShipping),
                'nullable',
                'max:255',
            ],
        ], $this->checkoutCustomFieldRules());
    }

    /**
     * Zet een NL-postcode om naar "1234 AB" en een BE-postcode naar "1234".
     * Andere landen en ongeldige invoer blijven ongemoeid, de regel hieronder
     * geeft dan de foutmelding.
     */
    protected function normalizePostcode(?string $zip, ?string $country): string
    {
        $zip = trim((string) $zip);

        if (Countries::getCountryIsoCode($country) === 'NL' && preg_match('/^([1-9][0-9]{3})\s?([A-Za-z]{2})$/', $zip, $m)) {
            return $m[1] . ' ' . strtoupper($m[2]);
        }

        return $zip;
    }

    protected function postcodeFormatRule(?string $country, bool $applies): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($country, $applies) {
            if (! $applies || blank($value)) {
                return;
            }

            $iso = Countries::getCountryIsoCode($country);

            if ($iso === 'NL' && ! preg_match('/^[1-9][0-9]{3}\s?[A-Za-z]{2}$/', trim((string) $value))) {
                $fail(Translation::get('invalid-postcode-nl', 'checkout', 'Vul een volledige postcode in, bijvoorbeeld 1234 AB.'));
            }

            if ($iso === 'BE' && ! preg_match('/^[1-9][0-9]{3}$/', trim((string) $value))) {
                $fail(Translation::get('invalid-postcode-be', 'checkout', 'Vul een geldige Belgische postcode in van 4 cijfers.'));
            }
        };
    }

    /**
     * Een land waar geen landcode uit te halen is, gaat zonder landcode naar
     * de betaalprovider, en achteraf betalen (Riverty) weigert dan de
     * betaling. Het factuurland is een vrij tekstveld, dus hier vangen.
     */
    protected function knownCountryRule(): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) {
            if (filled($value) && ! Countries::getCountryIsoCode($value)) {
                $fail(Translation::get('unknown-country', 'checkout', 'We herkennen dit land niet, controleer de spelling'));
            }
        };
    }

    /**
     * Custom validation messages for submit(), passed to the validator as
     * its third argument (e.g. ['street.required' => 'Vul je straatnaam in.']).
     * Empty by default, so Laravel's standard messages are used.
     *
     * @return array<string, string>
     */
    protected function validationMessages(): array
    {
        return [];
    }

    /**
     * Custom attribute names for submit()'s validation messages, passed to the
     * validator as its fourth argument (e.g. ['street' => 'straatnaam']).
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [];
    }

    /**
     * Whether a failed submit() validation shows its first error as a
     * notification and a showAlert event. Override with false when the
     * checkout shows the errors inline itself; submit() then returns null.
     */
    protected function shouldShowValidationToast(): bool
    {
        return true;
    }

    /**
     * The checkout validator with the overridable messages and attributes.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     */
    protected function makeCheckoutValidator(array $data, array $rules): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make($data, $rules, $this->validationMessages(), $this->validationAttributes());
    }

    /**
     * Leg vast waarom de checkout strandt vóór order-creatie. Error-veilig:
     * mag de checkout nooit breken.
     */
    protected function recordAbandonment(string $reason, array $context = []): void
    {
        try {
            $cart = cartHelper()->getCart();

            CheckoutAbandonment::record(
                reason: $reason,
                context: $context,
                cartId: $cart?->id,
                email: $this->email ?: null,
                cartTotal: (float) cartHelper()->getTotal(),
            );
        } catch (\Throwable $e) {
            // Bewust stil: uitval-logging mag het afrekenen niet verstoren.
        }
    }

    /**
     * Store which fields failed (with the rejected value) on the cart and
     * alert the admin when it looks unusual. Never breaks the checkout.
     *
     * @param  array<string, mixed>  $data
     */
    protected function recordValidationFailure(\Illuminate\Contracts\Validation\Validator $validator, array $data): void
    {
        try {
            CheckoutValidationFailure::record(
                validator: $validator,
                data: $data,
                cartId: cartHelper()->getCart()?->id,
                email: $this->email ?: null,
                cartTotal: (float) cartHelper()->getTotal(),
            );
        } catch (\Throwable $e) {
            // Bewust stil: uitval-logging mag het afrekenen niet verstoren.
        }
    }

    /**
     * A country stored on the customer's account that the checkout does not
     * recognise (e.g. an e-mail address left there by browser autofill)
     * would block every order on the known-country rule. Fall back instead.
     */
    protected function prefillCountry(?string $value, string $fallback): string
    {
        return filled($value) && Countries::getCountryIsoCode($value) ? $value : $fallback;
    }

    public function submit()
    {
        // Bijbestelling: opnieuw controleren of het aanbod van de eerdere order nog open is.
        if ($this->refuseClosedOrderAddOn()) {
            return null;
        }

        $result = $this->submitCheckout();

        // De order is aangemaakt (doorgestuurd naar betalen of de bedankpagina): de modus is klaar.
        if (($result instanceof \Symfony\Component\HttpFoundation\RedirectResponse || $result instanceof \Livewire\Features\SupportRedirects\Redirector)
            && CheckoutMode::requestedParentId()) {
            CheckoutMode::stop();
        }

        return $result;
    }

    protected function submitCheckout()
    {
        // Wat de klant bij de laatste render zag, vóór fillPrices() het
        // opnieuw uitrekent. Alleen gebruikt om af te breken: wie hiermee
        // knoeit, krijgt hooguit een extra ververste checkout.
        $sawFullGiftcardCoverage = $this->sawFullGiftcardCoverage();

        cartHelper()->initialize($this->cartType);
        cartHelper()->setCartType($this->cartType);

        $checkoutSubmittedItems = [];
        $checkoutSubmittedLoop = 0;
        foreach ($this->cartItems as $cartItem) {
            $model = $cartItem->model ?? null;
            if (! $model) {
                continue;
            }

            $checkoutSubmittedItems[] = [
                'item_id' => $model->id,
                'item_name' => $model->name,
                'index' => $checkoutSubmittedLoop,
                'item_category' => $model->productCategories->first()?->name ?? null,
                'price' => number_format((float) ($cartItem->price ?? 0), 2, '.', ''),
                'quantity' => (int) ($cartItem->qty ?? 0),
            ];

            $checkoutSubmittedLoop++;
        }

        $this->dispatch('checkoutSubmitted', [
            'cartTotal' => number_format(cartHelper()->getTotal(), 2, '.', ''),
            'items' => $checkoutSubmittedItems,
        ]);

        $this->fillPrices();
        $this->checkCart();

        // De klant zag dat de cadeaubonnen alles betaalden (en dus geen
        // betaalmethode), maar intussen is er saldo elders gebruikt. Geen
        // order: de prijzen zijn hierboven ververst, de klant kiest een
        // betaalmethode voor de rest.
        if ($sawFullGiftcardCoverage && ! $this->giftcardsCoverCart()) {
            return $this->refuseChangedGiftcardBalance();
        }

        $this->applyOrderAddOnFields();

        $this->zipCode = $this->normalizePostcode($this->zipCode, $this->country);
        $this->invoiceZipCode = $this->normalizePostcode($this->invoiceZipCode, $this->invoiceCountry);

        $validator = $this->makeCheckoutValidator($validationData = [
            'shippingMethod' => $this->shippingMethod,
            'paymentMethod' => $this->paymentMethod,
            'depositPaymentMethod' => $this->depositPaymentMethod,
            'note' => $this->note,
            'marketing' => $this->marketing,
            'generalCondition' => $this->generalCondition,
            'gender' => $this->gender,
            'dateOfBirth' => $this->dateOfBirth,
            'email' => $this->email,
            'password' => $this->password,
            'passwordConfirmation' => $this->passwordConfirmation,
            'phoneNumber' => $this->phoneNumber,
            'firstName' => $this->firstName,
            'lastName' => $this->lastName,
            'street' => $this->street,
            'houseNr' => $this->houseNr,
            'zipCode' => $this->zipCode,
            'city' => $this->city,
            'country' => $this->country,
            'invoiceStreet' => $this->invoiceStreet,
            'invoiceHouseNr' => $this->invoiceHouseNr,
            'invoiceZipCode' => $this->invoiceZipCode,
            'invoiceCity' => $this->invoiceCity,
            'invoiceCountry' => $this->invoiceCountry,
            'company' => $this->company,
            'taxId' => $this->taxId,
            'customFieldValues' => $this->customFieldValues,
        ], $this->rules());

        if ($validator->fails()) {
            $this->recordValidationFailure($validator, $validationData);

            if (! $this->shouldShowValidationToast()) {
                return null;
            }

            Notification::make()
                ->danger()
                ->title(collect($validator->errors())->first()[0])
                ->send();

            return $this->dispatch('showAlert', 'error', collect($validator->errors())->first()[0]);
        }

        $shippingZone = ShoppingCart::getShippingZoneByCountry($this->country);

        if (
            $shippingZone?->vat_reverse_charge
            && filled($this->company)
            && filled($this->taxId)
            && ! $this->validateTaxIdWithVies()
        ) {
            $this->addError('taxId', $this->taxIdValidationMessage);

            Notification::make()
                ->danger()
                ->title($this->taxIdValidationMessage)
                ->send();

            $this->recordAbandonment('invalid_vat_id');

            return $this->dispatch('showAlert', 'error', $this->taxIdValidationMessage);
        }

        foreach ($this->requiresShipping ? ecommerce()->builder('fulfillmentProviders') : [] as $fulfillmentProvider) {
            if ($fulfillmentProvider['class']::isConnected() && method_exists($fulfillmentProvider['class'], 'validateAddress')) {
                $addressValid = $fulfillmentProvider['class']::validateAddress($this->street, $this->houseNr, $this->zipCode, $this->city, $this->country);

                if (! $addressValid['success']) {
                    Notification::make()
                        ->danger()
                        ->title(Translation::get(
                            'address-invalid-'.str($fulfillmentProvider['name'])->slug().'-'.str($addressValid['message'])->slug(),
                            'checkout',
                            $addressValid['message']
                        ))
                        ->send();

                    $this->recordAbandonment('address_rejected', [
                        'provider' => $fulfillmentProvider['name'],
                        'message' => $addressValid['message'],
                    ]);

                    return $this->dispatch('showAlert', 'error', Translation::get(
                        'address-invalid-'.str($fulfillmentProvider['name'])->slug().'-'.str($addressValid['message'])->slug(),
                        'checkout',
                        $addressValid['message']
                    ));
                }
            }
        }

        // Kortingscodes die pas met het e-mailadres te beoordelen zijn (een
        // verwijscode geldt alleen voor de eerste bestelling van een ander dan
        // de verwijzer). Een guard geeft een melding terug of null; bij een
        // melding gaat de code eruit en ziet de klant het nieuwe totaal.
        foreach (ecommerce()->builder('checkoutDiscountGuards') as $guard) {
            $refusal = is_callable($guard) ? $guard(cartHelper()->getDiscountCode(), $this->email, auth()->id()) : null;

            if ($refusal) {
                cartHelper()->applyDiscountCode(null);
                $this->discountCode = '';
                $this->fillPrices();

                Notification::make()->danger()->title($refusal)->send();
                $this->recordAbandonment('discount_refused');

                return $this->dispatch('showAlert', 'error', $refusal);
            }
        }

        $cartItems = cartHelper()->getCartItems();

        // getCartItems() geeft een Collection, en een lege Collection is
        // truthy: zo werd een lege winkelwagen een bestelling met alleen
        // verzend- en betaalkosten. Regels zonder product slaat de lus
        // hieronder over, dus die tellen hier ook niet mee.
        if (collect($cartItems)->filter(fn ($cartItem) => $cartItem->model)->isEmpty()) {
            Notification::make()
                ->danger()
                ->title(Translation::get('no-items-in-cart', 'cart', 'You dont have any products in your shopping cart'))
                ->send();

            $this->recordAbandonment('no_items');

            return $this->dispatch('showAlert', 'error', Translation::get('no-items-in-cart', 'cart', 'You dont have any products in your shopping cart'));
        }

        // Aankooplimiet over alle varianten samen en/of eerdere bestellingen
        // (bijv. "1 actiebox per klant"). Pas hier bekend: e-mail en adres.
        $purchaseLimitRefusal = CustomerPurchaseLimit::refusal($cartItems, [
            'email' => $this->email,
            'zip_code' => $this->zipCode,
            'house_nr' => $this->houseNr,
            'ip' => request()->ip(),
        ]);

        if ($purchaseLimitRefusal) {
            Notification::make()->danger()->title($purchaseLimitRefusal)->send();
            $this->recordAbandonment('purchase_limit');

            return $this->dispatch('showAlert', 'error', $purchaseLimitRefusal);
        }

        $extraOptionIds = [];
        foreach ($cartItems as $cartItem) {
            foreach ($cartItem->options['options'] ?? [] as $optionId => $option) {
                if (! str($optionId)->contains('product-extra-')) {
                    $extraOptionIds[] = $optionId;
                }
            }
        }

        $extraOptionIds = array_values(array_unique($extraOptionIds));

        $productExtraOptions = $extraOptionIds
            ? ProductExtraOption::whereIn('id', $extraOptionIds)->get()->keyBy('id')
            : collect();

        // Betalen de cadeaubonnen alles, of kost de wagen niets, dan hoort er geen betaalmethode (en geen aanbetaling) bij.
        $giftcardsCoverCart = $this->giftcardsCoverCart() || $this->cartIsFree();

        $paymentMethods = ShoppingCart::getPaymentMethods(total: $this->paymentMethodsTotal());
        $paymentMethod = '';
        foreach ($paymentMethods as $thisPaymentMethod) {
            if (! $giftcardsCoverCart && $thisPaymentMethod['id'] == $this->paymentMethod) {
                $paymentMethod = $thisPaymentMethod;
            }
        }

        $paymentMethodPresent = (bool) $paymentMethod || $giftcardsCoverCart;
        if (! $paymentMethodPresent) {
            foreach (ecommerce()->builder('paymentServiceProviders') as $psp) {
                if ($psp['class']::isConnected()) {
                    $paymentMethodPresent = true;
                }
            }

            if (! $paymentMethodPresent) {
                Notification::make()
                    ->danger()
                    ->title(Translation::get('no-valid-payment-method-chosen', 'cart', 'You did not choose a valid payment method'))
                    ->send();

                $this->recordAbandonment('no_payment_method');

                return $this->dispatch('showAlert', 'error', Translation::get('no-valid-payment-method-chosen', 'cart', 'You did not choose a valid payment method'));
            }
        }

        $shippingMethods = $this->requiresShipping ? ShoppingCart::getAvailableShippingMethods($this->country) : [];
        $shippingMethod = '';
        foreach ($shippingMethods as $thisShippingMethod) {
            if ($thisShippingMethod['id'] == $this->shippingMethod) {
                $shippingMethod = $thisShippingMethod;
            }
        }

        if ($this->requiresShipping && ! $shippingMethod) {
            Notification::make()
                ->danger()
                ->title(Translation::get('no-valid-payment-method-chosen', 'cart', 'You did not choose a valid shipping method'))
                ->send();

            $this->recordAbandonment('no_shipping_method', ['country' => $this->country]);

            return $this->dispatch('showAlert', 'error', Translation::get('no-valid-shipping-method-chosen', 'cart', 'You did not choose a valid shipping method'));
        }

        $depositAmount = $giftcardsCoverCart ? 0.0 : cartHelper()->getDepositAmount();
        if ($depositAmount > 0.00) {
            $validator = $this->makeCheckoutValidator([
                'depositPaymentMethod' => $this->depositPaymentMethod,
            ], [
                'depositPaymentMethod' => ['required'],
            ]);

            if ($validator->fails()) {
                Notification::make()
                    ->danger()
                    ->title(collect($validator->errors())->first()[0])
                    ->send();

                $this->recordAbandonment('deposit_method_missing');

                return $this->dispatch('showAlert', 'error', collect($validator->errors())->first()[0]);
            }

            $depositPaymentMethod = '';
            foreach ($paymentMethods as $thisPaymentMethod) {
                if ($thisPaymentMethod['id'] == $this->depositPaymentMethod) {
                    $depositPaymentMethod = $thisPaymentMethod;
                }
            }

            if (! $depositPaymentMethod) {
                Notification::make()
                    ->danger()
                    ->title(Translation::get('no-valid-deposit-payment-method-chosen', 'cart', 'You did not choose a valid payment method for the deposit'))
                    ->send();

                $this->recordAbandonment('deposit_method_missing');

                return $this->dispatch('showAlert', 'error', Translation::get('no-valid-deposit-payment-method-chosen', 'cart', 'You did not choose a valid payment method for the deposit'));
            }
        }

        if (Customsetting::get('checkout_account') != 'disabled' && auth()->guest() && $this->password) {
            if (User::where('email', $this->email)->count()) {
                Notification::make()
                    ->danger()
                    ->title(Translation::get('email-duplicate-for-user', 'cart', 'The email you chose has already been used to create a account'))
                    ->send();

                $this->recordAbandonment('email_duplicate');

                return $this->dispatch('showAlert', 'error', Translation::get('email-duplicate-for-user', 'cart', 'The email you chose has already been used to create a account'));
            }

            $user = new User();
            $user->first_name = $this->firstName;
            $user->last_name = $this->lastName;
            $user->email = $this->email;
            $user->password = Hash::make($this->password);

            try {
                $user->save();
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Two simultaneous requests with the same email: the unique index caught the second one.
                Notification::make()
                    ->danger()
                    ->title(Translation::get('email-duplicate-for-user', 'cart', 'The email you chose has already been used to create a account'))
                    ->send();

                $this->recordAbandonment('email_duplicate');

                return $this->dispatch('showAlert', 'error', Translation::get('email-duplicate-for-user', 'cart', 'The email you chose has already been used to create a account'));
            }

            Auth::login($user, 1);
            IdentifiedVisitor::mark();
        }

        $order = new Order();
        $order->first_name = $this->firstName;
        $order->gender = $this->gender;
        $order->date_of_birth = $this->dateOfBirth ? Carbon::parse($this->dateOfBirth) : null;
        $order->last_name = $this->lastName;
        $order->email = $this->email;
        $order->phone_number = $this->phoneNumber;
        $order->street = $this->street;
        $order->house_nr = $this->houseNr;
        $order->zip_code = $this->zipCode;
        $order->city = $this->city;

        // Een digitale bestelling heeft geen afleveradres. Velden die nog uit
        // het profiel of van een weggehaald fysiek product in de staat staan,
        // gaan niet mee: een vervoerder (Veloyd, MyParcel) pusht een betaalde
        // order met een straat en zonder verzendmethode anders als pakket.
        if (! $this->requiresShipping) {
            $order->street = null;
            $order->house_nr = null;
            $order->zip_code = null;
            $order->city = null;
        }
        $order->country = $this->country;
        $order->marketing = $this->marketing;
        $order->company_name = $this->company;
        $order->btw_id = $this->normalizeTaxId($this->taxId);
        $order->note = $this->note;
        $order->invoice_street = $this->invoiceStreet;
        $order->invoice_house_nr = $this->invoiceHouseNr;
        $order->invoice_zip_code = $this->invoiceZipCode;
        $order->invoice_city = $this->invoiceCity;
        $order->invoice_country = $this->invoiceCountry;
        $order->invoice_id = 'PROFORMA';

        $this->fillCustomOrderFields($order);

        $shippingCosts = cartHelper()->getShippingCosts();
        $paymentCosts = cartHelper()->getPaymentCosts();

        $order->total = cartHelper()->getTotal();
        $order->subtotal = cartHelper()->getSubtotal();
        $order->btw = cartHelper()->getTax();
        $order->vat_percentages = cartHelper()->getTaxPercentages();
        $order->discount = cartHelper()->getDiscount();
        $order->status = 'pending';
        $order->vat_reverse_charge = $this->shouldApplyVatReverseCharge(validateTaxId: true);

        $gaUserId = preg_replace("/^.+\.(.+?\..+?)$/", '\\1', @$_COOKIE['_ga']);
        $order->ga_user_id = $gaUserId;
        $order->abandoned_cart_recovery = (bool) session()->pull('abandoned_cart_recovery', false);

        if (cartHelper()->getDiscount() && cartHelper()->getDiscountCode()) {
            $order->discount_code_id = cartHelper()->getDiscountCode()->id;
        }

        $order->shipping_method_id = $shippingMethod ? $shippingMethod['id'] : null;

        // Bewaard voor een latere deelretour: zakt de order dan onder deze
        // drempel, dan mogen de verzendkosten alsnog verrekend worden.
        $order->free_shipping_threshold = ($shippingMethod['sort'] ?? null) === 'free_delivery'
            ? (float) ($shippingMethod['minimum_order_value'] ?? 0)
            : null;
        $order->payment_method_id = $paymentMethod ? $paymentMethod['id'] : null;

        if (auth()->check()) {
            $order->user_id = auth()->user()->id;
        }

        $cartForVatMode = cartHelper()->getCart();
        $order->cart_id = $cartForVatMode->id;
        $order->prices_ex_vat = (bool) ($cartForVatMode->prices_ex_vat ?? false);

        $order->save();

        // Bijbestelling: meteen koppelen, vóór er een betaling kan binnenkomen.
        $this->linkOrderAddOn($order, $shippingMethod);

        try {
            // Zorg dat de attributie-data uit cart of sessie ook na de save
            // op de order staat (idempotent: bestaande waardes blijven).
            AttributionTracker::attachToOrder($order, $cartForVatMode ?? null);
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            // De cookiekeuze van dit moment: een betaalwebhook heeft geen
            // cookie, en de Purchase naar Meta leest deze momentopname.
            AttributionTracker::recordConsent($order);
        } catch (\Throwable $e) {
            report($e);
        }

        CartActivityLogger::orderConverted($order->cart_id, $order->id);

        $this->writeAbandonedCartSummaryLog($order);

        // Link abandoned cart email to conversion
        $abandonedCartEmailId = session()->pull('abandoned_cart_email_id');
        if ($abandonedCartEmailId) {
            AbandonedCartEmail::where('id', $abandonedCartEmailId)->update([
                'order_id' => $order->id,
                'converted_at' => now(),
            ]);
        }

        $orderContainsPreOrders = false;

        foreach ($cartItems as $cartItem) {
            if (! $cartItem->model) {
                continue;
            }

            $orderProduct = new OrderProduct();
            $orderProduct->quantity = $cartItem->qty;
            $orderProduct->product_id = $cartItem->model->id;
            $orderProduct->order_id = $order->id;
            $orderProduct->name = $cartItem->model->name;
            $orderProduct->sku = $cartItem->model->sku;

            $originalPrice = (float) Product::getShoppingCartItemPrice($cartItem);
            $discountedPrice = (float) Product::getShoppingCartItemPrice($cartItem, cartHelper()->getDiscountCode());

            if ($order->vat_reverse_charge) {
                $vatRate = $this->getVatRateForProduct($cartItem->model);

                $originalPrice = $this->getPriceExcludingVat($originalPrice, $vatRate);
                $discountedPrice = $this->getPriceExcludingVat($discountedPrice, $vatRate);
            }

            $orderProduct->price = $discountedPrice;
            $orderProduct->discount = round($originalPrice - $discountedPrice, 2);
            $orderProduct->vat_rate = $order->vat_reverse_charge
                ? 0
                : $this->getVatRateForProduct($cartItem->model);

            $productExtras = [];
            foreach ($cartItem->options['options'] ?? [] as $optionId => $option) {
                $price = 0;

                if (! str($optionId)->contains('product-extra-')) {
                    $price = optional($productExtraOptions->get($optionId))->priceForUser() ?? 0;
                }

                $productExtras[] = [
                    'id' => $optionId,
                    'name' => $option['name'],
                    'value' => $option['value'],
                    'path' => $option['path'] ?? '',
                    'price' => $price,
                ];
            }

            $orderProduct->product_extras = $productExtras;
            $orderProduct->hidden_options = $cartItem->options['hiddenOptions'] ?? [];
            $orderProduct->added_via = $cartItem->options['addedVia'] ?? null;

            if ($cartItem->model->backorderedQuantity((int) $cartItem->qty) > 0) {
                $orderProduct->is_pre_order = true;
                $orderProduct->pre_order_restocked_date = $cartItem->model->resolvePreOrderRestockedDate();
                $orderContainsPreOrders = true;
            }

            $orderProduct->save();

            foreach ($cartItem->model->bundleProducts as $bundleProduct) {
                $bundleOrderProduct = new OrderProduct();
                $bundleOrderProduct->quantity = $cartItem->qty;
                $bundleOrderProduct->product_id = $bundleProduct->id;
                $bundleOrderProduct->order_id = $order->id;
                $bundleOrderProduct->name = $bundleProduct->name;
                $bundleOrderProduct->sku = $bundleProduct->sku;
                $bundleOrderProduct->price = 0;
                $bundleOrderProduct->discount = 0;

                if ($bundleProduct->backorderedQuantity((int) $cartItem->qty) > 0) {
                    $bundleOrderProduct->is_pre_order = true;
                    $bundleOrderProduct->pre_order_restocked_date = $bundleProduct->resolvePreOrderRestockedDate();
                    $orderContainsPreOrders = true;
                }

                $bundleOrderProduct->save();
            }
        }

        if ($paymentCosts) {
            $orderProduct = new OrderProduct();
            $orderProduct->quantity = 1;
            $orderProduct->product_id = null;
            $orderProduct->order_id = $order->id;
            $orderProduct->name = $paymentMethod['name'];
            $orderProduct->price = $paymentCosts;
            $orderProduct->vat_rate = $order->vat_reverse_charge ? 0 : 21;

            if ($order->paymentMethod) {
                $orderProduct->btw = cartHelper()->getVatForPaymentMethod();
            }

            $orderProduct->discount = 0;
            $orderProduct->product_extras = [];
            $orderProduct->sku = 'payment_costs';
            $orderProduct->save();
        }

        if ($shippingCosts && $order->shipping_method_id) {
            $orderProduct = new OrderProduct();
            $orderProduct->quantity = 1;
            $orderProduct->product_id = null;
            $orderProduct->order_id = $order->id;
            $orderProduct->name = $order->shippingMethod->name;
            $orderProduct->price = $shippingCosts;
            $orderProduct->btw = cartHelper()->getVatForShippingMethod();
            $orderProduct->vat_rate = cartHelper()->getVatRateForShippingMethod();
            $orderProduct->discount = 0;
            $orderProduct->product_extras = [];
            $orderProduct->sku = 'shipping_costs';
            $orderProduct->save();
        }

        if ($orderContainsPreOrders) {
            $order->contains_pre_orders = true;
            $order->save();
        }

        // Verkochte cadeaubonnen: elke bon wordt een betaling op de order en
        // het saldo wordt gereserveerd. Wat er daarna openstaat gaat naar de
        // betaalprovider; is dat niets, dan is de order hiermee betaald.
        $giftcardPayment = $this->payWithGiftcards($order);

        if ($giftcardPayment && $this->giftcardsCoverOrder($order)) {
            $this->writeOrderCreatedLog($order);

            OrderCreatedEvent::dispatch($order);

            $order->changeStatus('paid');

            return redirect(url(ShoppingCart::getCompleteUrl()).'?paymentId='.$giftcardPayment->hash);
        }

        // Een bestelling van € 0 (bijvoorbeeld een gratis pakket): er valt
        // niets af te rekenen bij een betaalprovider, die zou een bedrag van
        // € 0 weigeren. Eén betaalde betaling van € 0 en de order is betaald.
        if (! $giftcardPayment && $this->orderIsFree($order)) {
            $freePayment = new OrderPayment();
            $freePayment->order_id = $order->id;
            $freePayment->amount = 0;
            $freePayment->psp = 'free';
            $freePayment->payment_method_id = null;
            $freePayment->payment_method = Translation::get('free-order-payment-method', 'checkout', 'Gratis');
            $freePayment->status = 'paid';
            $freePayment->save();
            $freePayment->refresh();

            $this->writeOrderCreatedLog($order);

            OrderCreatedEvent::dispatch($order);

            $order->changeStatus('paid');

            return redirect(url(ShoppingCart::getCompleteUrl()).'?paymentId='.$freePayment->hash);
        }

        // Zonder gekozen betaalmethode gaat de rest naar een gekoppelde
        // betaalprovider, die zelf de methode laat kiezen. Dat gebeurt ook als
        // de wagen volledige dekking liet zien en het saldo pas tussen de
        // controle hierboven en het reserveren elders is gebruikt.
        $psp = $paymentMethod ? $paymentMethod['psp'] : $this->connectedPaymentServiceProvider();

        // Laatste redmiddel: geen methode en geen gekoppelde provider (kan
        // alleen bij die race). De order kan niet betaald worden, dus laten
        // vervallen; het gereserveerde saldo gaat terug op de bon.
        if (! $psp) {
            $order->changeStatus('cancelled');

            $this->fillPrices();

            return $this->refuseChangedGiftcardBalance();
        }

        $orderPayment = new OrderPayment();
        $orderPayment->amount = $this->amountForPaymentProvider($order);
        $orderPayment->order_id = $order->id;
        $orderPayment->psp = $psp;

        $onAccountMethod = null;

        if (! $paymentMethod) {
            $orderPayment->payment_method = $psp;
        } elseif ($orderPayment->psp == 'own') {
            $orderPayment->payment_method_id = $paymentMethod['id'];

            $onAccountMethod = PaymentMethod::find($paymentMethod['id']);

            if ($onAccountMethod?->on_account) {
                $orderPayment->payment_method = $onAccountMethod->name;
            } elseif ($depositAmount > 0.00) {
                // Nooit meer dan wat er na de cadeaubonnen openstaat.
                $orderPayment->amount = min($depositAmount, $this->amountForPaymentProvider($order));

                $depositPaymentMethod = '';
                foreach ($paymentMethods as $thisPaymentMethod) {
                    if ($thisPaymentMethod['id'] == $this->depositPaymentMethod) {
                        $depositPaymentMethod = $thisPaymentMethod;
                    }
                }

                $orderPayment->psp = $depositPaymentMethod['psp'];
                $orderPayment->payment_method_id = $depositPaymentMethod['id'];

                $order->has_deposit = true;
                $order->save();
            } else {
                $orderPayment->amount = 0;
                $orderPayment->status = 'paid';
            }
        } else {
            $orderPayment->payment_method = $paymentMethod['name'];
            $orderPayment->payment_method_id = $paymentMethod['id'];
        }

        $orderPayment->save();
        $orderPayment->refresh();

        $this->writeOrderCreatedLog($order);

        OrderCreatedEvent::dispatch($order);

        if ($onAccountMethod?->on_account) {
            try {
                OnAccountOrderPlacer::placeFromCheckout($order, $orderPayment, $onAccountMethod, auth()->user());
            } catch (OnAccountRefused $e) {
                $order->changeStatus('cancelled');

                return $this->dispatch('showAlert', 'error', $e->getMessage());
            }

            return redirect(url(ShoppingCart::getCompleteUrl()).'?paymentId='.$orderPayment->hash);
        }

        if ($orderPayment->psp == 'own' && $orderPayment->status == 'paid') {
            $newPaymentStatus = 'waiting_for_confirmation';
            $order->changeStatus($newPaymentStatus);

            return redirect(url(ShoppingCart::getCompleteUrl()).'?paymentId='.$orderPayment->hash);
        }

        try {
            $transaction = PaymentTransactionStarter::start($orderPayment, PaymentTransactionStarter::CONTEXT_CHECKOUT);
        } catch (Exception $exception) {
            if (app()->isLocal()) {
                throw new Exception('Cannot start payment: '.$exception->getMessage());
            }

            Notification::make()
                ->danger()
                ->title(Translation::get('failed-to-start-payment-try-again', 'cart', 'The payment could not be started, please try again'))
                ->send();

            $this->recordAbandonment('payment_start_failed');

            return $this->dispatch('showAlert', 'error', Translation::get('failed-to-start-payment-try-again', 'cart', 'The payment could not be started, please try again'));
        }

        return redirect($transaction['redirectUrl'], 303);
    }

    protected function writeOrderCreatedLog(Order $order): void
    {
        $orderLog = new OrderLog();
        $orderLog->order_id = $order->id;
        $orderLog->user_id = auth()->check() ? auth()->user()->id : null;
        $orderLog->tag = 'order.created';
        $orderLog->save();

        // Cancel any pending abandoned cart emails for this cart
        $currentCart = CartHelper::$cart;
        if ($currentCart) {
            AbandonedCartEmail::cancelAllForCart($currentCart->id);
        }
    }

    /**
     * De verkochte cadeaubonnen op de wagen, met wat elke bon betaalt.
     *
     * @return array<int, array{code: string, discount_code_id: int, redeemed: float}>
     */
    protected function giftcardRedemptions(): array
    {
        return cartHelper()->getGiftcardRedemptions();
    }

    /**
     * Betalen de verkochte cadeaubonnen op de wagen alles wat er te betalen is?
     */
    protected function giftcardsCoverCart(): bool
    {
        return cartHelper()->getGiftcardsTotal() > 0 && cartHelper()->getAmountToPay() <= 0;
    }

    /**
     * Het bedrag waarop betaalmethodes (available_from_amount, op rekening)
     * getoetst worden: met cadeaubonnen alleen wat er na de bonnen overblijft,
     * anders null (dan geldt het totaal van de wagen, zoals altijd).
     */
    protected function paymentMethodsTotal(): ?float
    {
        return cartHelper()->getGiftcardsTotal() > 0 ? cartHelper()->getAmountToPay() : null;
    }

    /**
     * Reserveert het saldo van de verkochte cadeaubonnen op de wagen en zet
     * per bon een betaalde betaling op de order. Het totaal en de btw van de
     * order blijven de volle bedragen. Heeft een bon intussen minder saldo dan
     * de wagen liet zien, dan betaalt hij alleen dat en gaat de rest naar de
     * betaalprovider. Geeft de laatste bonbetaling terug, of null.
     */
    protected function payWithGiftcards(Order $order): ?OrderPayment
    {
        $redemptions = $this->giftcardRedemptions();

        if (! $redemptions) {
            return null;
        }

        $payment = null;

        foreach (GiftcardLedger::reserve($order, $redemptions) as $redemption) {
            $payment = new OrderPayment();
            $payment->order_id = $order->id;
            $payment->amount = $redemption['redeemed'];
            $payment->psp = 'giftcard';
            $payment->payment_method_id = null;
            $payment->payment_method = 'Cadeaubon '.$redemption['code'];
            $payment->status = 'paid';
            $payment->save();
            $payment->refresh();
        }

        // De bonnen blijven op de wagen staan: die verdwijnt zodra de order
        // betaald is. Mislukt de betaling, dan gaat het saldo bij het
        // annuleren terug op de bon en kan de klant het opnieuw proberen.
        return $payment;
    }

    /**
     * Kost de wagen niets? Telt zonder betaalkosten (die vallen weg zodra er
     * geen betaalmethode meer gekozen is) en alleen zonder cadeaubonnen: die
     * hebben hun eigen route. Een lege wagen is nooit gratis.
     */
    protected function cartIsFree(): bool
    {
        if (cartHelper()->getGiftcardsTotal() > 0) {
            return false;
        }

        if (collect(cartHelper()->getCartItems())->filter(fn ($cartItem) => $cartItem->model ?? null)->isEmpty()) {
            return false;
        }

        return round(cartHelper()->getTotal() - cartHelper()->getPaymentCosts(), 2) <= 0;
    }

    protected function orderIsFree(Order $order): bool
    {
        return round((float) $order->total, 2) <= 0 && $order->outstandingAmount() <= 0;
    }

    protected function giftcardsCoverOrder(Order $order): bool
    {
        return $order->orderPayments()->where('psp', 'giftcard')->where('status', 'paid')->exists()
            && $order->outstandingAmount() <= 0;
    }

    protected function connectedPaymentServiceProvider(): ?string
    {
        $psp = null;

        foreach (ecommerce()->builder('paymentServiceProviders') as $pspId => $ecommercePSP) {
            if ($ecommercePSP['class']::isConnected()) {
                $psp = $pspId;
            }
        }

        return $psp;
    }

    /**
     * Liet de laatste render zien dat de cadeaubonnen alles betalen?
     */
    protected function sawFullGiftcardCoverage(): bool
    {
        return ! empty($this->giftcards) && (float) $this->amountToPay <= 0;
    }

    protected function refuseChangedGiftcardBalance()
    {
        $message = Translation::get('giftcard-balance-changed', 'cart', 'Het saldo van je cadeaubon is intussen gewijzigd. Kies een betaalmethode voor het restbedrag.');

        Notification::make()
            ->danger()
            ->title($message)
            ->send();

        $this->recordAbandonment('giftcard_balance_changed');

        return $this->dispatch('showAlert', 'error', $message);
    }

    /**
     * Wat er naar de betaalprovider gaat: het totaal min wat de cadeaubonnen
     * al betaald hebben.
     */
    protected function amountForPaymentProvider(Order $order): float
    {
        return round($order->outstandingAmount(), 2);
    }

    protected function normalizeTaxId(?string $taxId): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $taxId));
    }

    protected function getCountryCodeForVies(?string $country): ?string
    {
        if (! $country) {
            return null;
        }

        $country = trim((string) $country);

        $map = [
            'nederland' => 'NL',
            'netherlands' => 'NL',
            'belgië' => 'BE',
            'belgie' => 'BE',
            'belgium' => 'BE',
            'duitsland' => 'DE',
            'germany' => 'DE',
            'frankrijk' => 'FR',
            'france' => 'FR',
            'spanje' => 'ES',
            'spain' => 'ES',
            'italië' => 'IT',
            'italie' => 'IT',
            'italy' => 'IT',
            'oostenrijk' => 'AT',
            'austria' => 'AT',
            'polen' => 'PL',
            'poland' => 'PL',
            'ierland' => 'IE',
            'ireland' => 'IE',
            'portugal' => 'PT',
            'zweden' => 'SE',
            'sweden' => 'SE',
            'denemarken' => 'DK',
            'denmark' => 'DK',
            'finland' => 'FI',
            'roemenië' => 'RO',
            'roemenie' => 'RO',
            'romania' => 'RO',
            'tsjechië' => 'CZ',
            'tsjechie' => 'CZ',
            'czech republic' => 'CZ',
            'slowakije' => 'SK',
            'slovakia' => 'SK',
            'hongarije' => 'HU',
            'hungary' => 'HU',
            'bulgarije' => 'BG',
            'bulgaria' => 'BG',
            'griekenland' => 'EL',
            'greece' => 'EL',
            'kroatië' => 'HR',
            'kroatie' => 'HR',
            'croatia' => 'HR',
            'slovenië' => 'SI',
            'slovenie' => 'SI',
            'slovenia' => 'SI',
            'litouwen' => 'LT',
            'lithuania' => 'LT',
            'letland' => 'LV',
            'latvia' => 'LV',
            'estland' => 'EE',
            'estonia' => 'EE',
            'luxemburg' => 'LU',
            'luxembourg' => 'LU',
            'malta' => 'MT',
            'cyprus' => 'CY',
        ];

        $key = mb_strtolower($country);

        if (isset($map[$key])) {
            return $map[$key];
        }

        if (strlen($country) === 2) {
            return strtoupper($country);
        }

        return null;
    }

    protected function validateTaxIdWithVies(): bool
    {
        $taxId = $this->normalizeTaxId($this->taxId);
        $countryCode = $this->getCountryCodeForVies($this->country);

        if (! $taxId || ! $countryCode) {
            $this->taxIdValidated = false;
            $this->taxIdValidationMessage = Translation::get(
                'invalid-tax-id-missing-data',
                'checkout',
                'Vul een geldig btw-nummer en land in.'
            );

            return false;
        }

        if (
            $this->lastValidatedTaxId === $taxId
            && $this->lastValidatedTaxCountry === $countryCode
            && $this->taxIdValidated !== null
        ) {
            return (bool) $this->taxIdValidated;
        }

        $this->lastValidatedTaxId = $taxId;
        $this->lastValidatedTaxCountry = $countryCode;
        $this->taxIdValidationMessage = null;

        try {
            $number = $taxId;

            if (str_starts_with($number, $countryCode)) {
                $number = substr($number, 2);
            }

            $number = preg_replace('/[^A-Z0-9]/', '', $number);

            $response = Http::timeout(15)
                ->acceptJson()
                ->get("https://ec.europa.eu/taxation_customs/vies/rest-api/ms/{$countryCode}/vat/{$number}", []);

            if (! $response->successful()) {
                $this->taxIdValidated = false;
                $this->taxIdValidationMessage = Translation::get(
                    'invalid-tax-id-vies-unavailable',
                    'checkout',
                    'Het btw-nummer kon niet worden gecontroleerd. Controleer het nummer en probeer het opnieuw.'
                );

                return false;
            }

            $data = $response->json();

            $isValid = (bool) data_get($data, 'isValid', false);

            $this->taxIdValidated = $isValid;
            $this->taxIdValidationMessage = $isValid
                ? null
                : Translation::get(
                    'invalid-tax-id-vies',
                    'checkout',
                    'Het ingevulde btw-nummer is niet geldig.'
                );

            return $isValid;
        } catch (\Throwable $e) {
            $this->taxIdValidated = false;
            $this->taxIdValidationMessage = Translation::get(
                'invalid-tax-id-vies-unavailable',
                'checkout',
                'Het btw-nummer kon niet worden gecontroleerd. Controleer het nummer en probeer het opnieuw.'
            );

            return false;
        }
    }

    protected function getPriceExcludingVat(float $price, float $vatRate): float
    {
        if ($vatRate <= 0) {
            return round($price, 2);
        }

        if (! Customsetting::get('taxes_prices_include_taxes')) {
            return round($price, 2);
        }

        return round($price / (100 + $vatRate) * 100, 2);
    }

    protected function getVatRateForProduct(Product $product): float
    {
        return (float) ($product->options['vat_rate'] ?? $product->vat_rate ?? 0);
    }

    public function render()
    {
        return view(config('dashed-core.site_theme', 'dashed').'.checkout.checkout');
    }

    protected function writeAbandonedCartSummaryLog(Order $order): void
    {
        if (! $order->cart_id) {
            return;
        }

        $logs = CartLog::query()
            ->where('cart_id', $order->cart_id)
            ->whereIn('event', ['cart.abandoned-email.scheduled', 'cart.abandoned-email.sent'])
            ->orderBy('created_at')
            ->get();

        if ($logs->isEmpty()) {
            return;
        }

        $sent = $logs->where('event', 'cart.abandoned-email.sent');
        $scheduled = $logs->firstWhere('event', 'cart.abandoned-email.scheduled');
        $flowName = $scheduled?->data['flow_name'] ?? null;
        $discountCode = $sent->pluck('data.discount_code')->filter()->last();

        $parts = [];
        if ($flowName) {
            $parts[] = sprintf('flow "%s"', $flowName);
        }
        $parts[] = sprintf('%d mail(s) verzonden', $sent->count());
        if ($discountCode) {
            $parts[] = sprintf('kortingscode %s', $discountCode);
        }

        OrderLog::createLog(
            orderId: $order->id,
            note: 'Order volgt uit abandoned cart flow - '.implode(', ', $parts),
            tag: 'abandoned-cart.converted',
        );
    }
}
