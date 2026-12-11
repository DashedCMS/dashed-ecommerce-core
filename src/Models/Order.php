<?php

namespace Dashed\DashedEcommerceCore\Models;

use Exception;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Dashed\DashedCore\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Dashed\DashedCore\Classes\Mails;
use Dashed\DashedCore\Classes\Sites;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Dashed\ReceiptPrinter\ReceiptPrinter;
use Illuminate\Database\Eloquent\Builder;
use Dashed\DashedCore\Classes\EmailCapture;
use Dashed\DashedCore\Models\Customsetting;
use Spatie\Activitylog\Traits\LogsActivity;
use Illuminate\Database\Eloquent\SoftDeletes;
use Dashed\DashedEcommerceCore\Classes\Orders;
use Dashed\DashedEcommerceCore\Classes\OssVat;
use Dashed\DashedCore\Traits\HasDynamicRelation;
use Dashed\DashedEcommerceCore\Classes\OrderVat;
use Dashed\DashedEcommerceCore\Classes\Printing;
use Dashed\DashedEcommerceCore\Classes\Countries;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedCore\Notifications\AdminNotifier;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Dashed\DashedEcommerceCore\Classes\ShippingVat;
use Dashed\DashedEcommerceCore\Jobs\SendInvoiceJob;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Dashed\DashedEcommerceCore\Classes\ShoppingCart;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Dashed\DashedEcommerceCore\Mail\OrderCancelledMail;
use Dashed\DashedEcommerceCore\Jobs\SyncProductStockJob;
use Dashed\DashedEcommerceCore\Jobs\SendGAEcommerceHitJob;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Dashed\DashedEcommerceCore\Mail\ProductOnLowStockEmail;
use Dashed\DashedEcommerceCore\Mail\AdminOrderCancelledMail;
use Dashed\DashedEcommerceCore\Database\Factories\OrderFactory;
use Dashed\DashedEcommerceCore\Events\Orders\InvoiceCreatedEvent;
use Dashed\DashedEcommerceCore\Events\Orders\OrderCancelledEvent;
use Dashed\DashedEcommerceCore\Mail\OrderCancelledWithCreditMail;
use Dashed\DashedEcommerceCore\Services\Giftcards\GiftcardIssuer;
use Dashed\DashedEcommerceCore\Services\Giftcards\GiftcardLedger;
use Dashed\DashedEcommerceCore\Events\Orders\OrderMarkedAsPaidEvent;
use Dashed\DashedEcommerceCore\Jobs\UpdateProductStockInformationJob;
use Dashed\DashedEcommerceCore\Services\Attribution\AttributionTracker;
use Dashed\DashedEcommerceCore\Jobs\SendAutomaticFulfillmentProductsJob;
use Dashed\DashedEcommerceCore\Events\Orders\OrderFulfillmentStatusChangedEvent;
use Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusPackedMail;
use Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusHandledMail;
use Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusShippedMail;
use Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusUnhandledMail;
use Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusInTreatmentMail;
use Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusReadyForPickupMail;

class Order extends Model
{
    use HasDynamicRelation;
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    public const STATUS_CONCEPT = 'concept';

    /**
     * Versie van de btw-rekenregels waarmee een order is gemaakt (kolom
     * vat_calculation). 2: verzendkosten-btw naar verhouding van de omzet per
     * tarief, een korting op orderniveau (vast bedrag, promobon) met 21% eraf
     * (zie OrderVat). null: een order van daarvoor; die houdt in de
     * verzamelfactuur en bij creditering de oude berekening, zodat een al
     * aangegeven periode niet verandert.
     */
    public const VAT_CALCULATION = 2;

    protected static ?bool $hasVatCalculationColumn = null;

    /**
     * Statussen waaruit een order later betaald kan worden zonder al omzet
     * te tellen. Zie alignCreatedAtToFirstPayment().
     */
    public const LATE_PAYMENT_SOURCE_STATUSES = ['pending', 'cancelled'];

    /**
     * Logregels die markeren dat een order omzet ging tellen. De oudste is
     * het betaalmoment waarop realignLatePaidCreatedAtToPaymentDate()
     * terugvalt.
     */
    public const REVENUE_LOG_TAGS = [
        'order.paid',
        'order.marked-as-paid',
        'order.partially_paid',
        'order.waiting_for_confirmation',
    ];

    /**
     * Fulfilmentstatussen waarvoor de verzenddeadline niet meer telt.
     */
    public const DEADLINE_DONE_FULFILLMENT_STATUSES = ['packed', 'handled', 'shipped', 'ready_for_pickup'];

    /**
     * App-resolver voor de verzenddeadline. Krijgt de order en geeft null of
     * ['ship_by' => ?CarbonInterface, 'deliver_by' => ?CarbonInterface, 'source' => string].
     *
     * @var (\Closure(self): ?array)|null
     */
    protected static ?\Closure $shippingDeadlineResolver = null;

    protected static $logFillable = true;

    protected $table = 'dashed__orders';

    /** De statussen die als omzet tellen; scopeIsPaid() en de rapportbronnen lezen deze. */
    public const PAID_STATUSES = ['paid', 'waiting_for_confirmation', 'partially_paid'];

    /** Betaald of retour, zonder het filter op orderwijzigingen: voor facturen en exports naar de boekhouding. */
    public const PAID_OR_RETURN_STATUSES = ['paid', 'waiting_for_confirmation', 'partially_paid', 'return'];

    protected $casts = [
        'vat_percentages' => 'array',
        'prices_ex_vat' => 'boolean',
        'concept_cart_snapshot' => 'array',
        'attribution_extra' => 'array',
        'attribution_first_touch_at' => 'datetime',
        'attribution_last_touch_at' => 'datetime',
        'applied_discount_codes' => 'array',
        'applied_gift_cards' => 'array',
        'packed_at' => 'datetime',
        'on_hold_at' => 'datetime',
        'assigned_at' => 'datetime',
        'free_shipping_threshold' => 'decimal:2',
        'fulfillment_reopened_at' => 'datetime',
        'is_proforma' => 'boolean',
        'proforma_allow_shipping' => 'boolean',
        'proforma_sent_at' => 'datetime',
        'payment_due_at' => 'datetime',
        'payment_reminders_paused_at' => 'datetime',
        'ship_by_date' => 'date',
        'deliver_by_date' => 'date',
    ];

    protected $appends = [
        'name',
        'invoiceName',
        'paymentMethod',
        'paidAmount',
        'openAmount',
    ];

    protected $with = [
        'orderProducts',
        'orderPayments',
    ];

    protected static function newFactory(): OrderFactory
    {
        return OrderFactory::new();
    }

    public static function hasVatCalculationColumn(): bool
    {
        return static::$hasVatCalculationColumn ??= \Illuminate\Support\Facades\Schema::hasColumn('dashed__orders', 'vat_calculation');
    }

    /**
     * Of deze order met de huidige btw-rekenregels is gemaakt (zie VAT_CALCULATION).
     */
    public function usesCurrentVatCalculation(): bool
    {
        return (int) ($this->vat_calculation ?? 0) >= static::VAT_CALCULATION;
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function ($order) {
            // Een creditorder rekent zoals zijn originele order; elke andere
            // nieuwe order met de huidige regels. Alleen als de kolom er al is,
            // zodat een order tussen deploy en migratie niet faalt.
            if ($order->vat_calculation === null && static::hasVatCalculationColumn()) {
                $order->vat_calculation = $order->credit_for_order_id
                    ? static::query()->whereKey($order->credit_for_order_id)->value('vat_calculation')
                    : static::VAT_CALCULATION;
            }

            $order->ip = request()->ip();
            $order->hash = Str::random(32);
            $order->locale = app()->getLocale();
            $order->initials = $order->first_name ? strtoupper($order->first_name[0]).'.' : '';
            $order->site_id = Sites::getActive();

            // Sluitstuk voor de e-mail-captura: orders gemaakt via Bol,
            // marketplaces of POS hebben geen browser-flow gehad, maar bij
            // online checkouts is dit een extra-safety voor het geval de
            // Checkout-livewire-event niet gevuurd heeft.
            if (! empty($order->email)) {
                try {
                    EmailCapture::capture(
                        (string) $order->email,
                        'order:'.($order->order_origin ?? 'own')
                    );
                } catch (\Throwable $e) {
                    // Captura mag een order-save nooit blokkeren.
                    report($e);
                }
            }

            // Vangnet: altijd attributie proberen mee te schrijven. attachToOrder
            // is idempotent (empty()-check per kolom) en merget cart + sessie,
            // zodat ook gedeeltelijke UTM-sets correct worden aangevuld.
            try {
                if (AttributionTracker::hasAttributionColumns($order->getTable())) {
                    $cart = $order->cart_id ? $order->cart : null;
                    AttributionTracker::attachToOrder($order, $cart);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });

        static::saved(function ($order) {
            // On insert Eloquent does not fill getChanges() yet, so the creating save is
            // recognised by wasRecentlyCreated plus a still-dirty status.
            $statusJustSet = $order->wasChanged('status') || ($order->wasRecentlyCreated && $order->isDirty('status'));

            if ($order->status !== 'paid' || ! $statusJustSet) {
                return;
            }

            try {
                $order->applyShippingDeadline();
            } catch (\Throwable $e) {
                report($e);
            }
        });

        static::created(function ($order) {
            if ($order->discountCode && $order->discount > 0) {
                if ($order->discountCode->is_giftcard) {
                    $order->discountCode->reserved_amount = $order->discountCode->reserved_amount + $order->discount;
                    $order->discountCode->discount_amount = $order->discountCode->discount_amount - $order->discount;
                    $order->discountCode->save();

                    $order->discountCode->createLog(tag: 'giftcard.order.transaction.started', newAmount: $order->discountCode->discount_amount, oldAmount: $order->discountCode->discount_amount + $order->discount, orderId: $order->id);
                }
            }
        });
    }

    public static function resolveShippingDeadlineUsing(?\Closure $resolver): void
    {
        static::$shippingDeadlineResolver = $resolver;
    }

    /**
     * Zet de verzenddeadline via de resolver. Geeft true als er iets gezet is.
     */
    public function applyShippingDeadline(bool $force = false): bool
    {
        if ($this->deadline_source === 'handmatig') {
            return false;
        }

        if (! $force && $this->effectiveDeadline()) {
            return false;
        }

        if (! static::$shippingDeadlineResolver) {
            return false;
        }

        $result = (static::$shippingDeadlineResolver)($this);

        if (! is_array($result)) {
            return false;
        }

        $shipBy = $result['ship_by'] ?? null;
        $deliverBy = $result['deliver_by'] ?? null;

        if (! $shipBy && ! $deliverBy) {
            return false;
        }

        $this->setShippingDeadline($shipBy, $deliverBy, (string) ($result['source'] ?? 'webshop'));

        return true;
    }

    /**
     * Zet de deadlinekolommen. Een handmatige deadline wordt alleen door een
     * andere handmatige wijziging overschreven.
     */
    public function setShippingDeadline(?\Carbon\CarbonInterface $shipBy, ?\Carbon\CarbonInterface $deliverBy, string $source, bool $quietly = true): void
    {
        if ($this->deadline_source === 'handmatig' && $source !== 'handmatig') {
            return;
        }

        $values = [
            'ship_by_date' => $shipBy?->copy()->startOfDay(),
            'deliver_by_date' => $deliverBy?->copy()->startOfDay(),
            'deadline_source' => ($shipBy || $deliverBy) ? $source : null,
        ];

        if ($quietly && $this->exists) {
            // Direct query: no events, and the outer save's change tracking
            // (wasChanged('status')) stays intact.
            static::query()->whereKey($this->getKey())->update([
                'ship_by_date' => $values['ship_by_date']?->toDateString(),
                'deliver_by_date' => $values['deliver_by_date']?->toDateString(),
                'deadline_source' => $values['deadline_source'],
            ]);

            foreach ($values as $key => $value) {
                $this->setAttribute($key, $value);
                $this->syncOriginalAttribute($key);
            }

            return;
        }

        foreach ($values as $key => $value) {
            $this->setAttribute($key, $value);
        }

        $quietly ? $this->saveQuietly() : $this->save();
    }

    public function effectiveDeadline(): ?Carbon
    {
        // De leverdatum is leidend; alleen zonder leverdatum (Etsy) telt de verzenddatum.
        $date = $this->deliver_by_date ?? $this->ship_by_date;

        return $date ? Carbon::instance($date)->startOfDay() : null;
    }

    public function deadlineIsDone(): bool
    {
        return ! in_array($this->status, ['paid', 'partially_paid'], true)
            || in_array($this->fulfillment_status, self::DEADLINE_DONE_FULFILLMENT_STATUSES, true);
    }

    public function deadlineUrgency(?\Carbon\CarbonInterface $now = null): ?string
    {
        $deadline = $this->effectiveDeadline();

        if (! $deadline || $this->deadlineIsDone()) {
            return null;
        }

        $today = Carbon::instance($now ?? now())->startOfDay();

        if ($deadline->lt($today)) {
            return 'late';
        }

        if ($deadline->eq($today)) {
            return 'today';
        }

        if ($deadline->eq($today->copy()->addDay())) {
            return 'tomorrow';
        }

        return 'later';
    }

    public function deadlineLabel(): ?string
    {
        $deadline = $this->effectiveDeadline();

        if (! $deadline) {
            return null;
        }

        if (! $this->deliver_by_date) {
            return __('Verzenden vóór :date', ['date' => $deadline->format('d-m-Y')]);
        }

        if ($this->deadline_source === 'bol') {
            return __('Bol: uiterlijk geleverd :date', ['date' => $deadline->format('d-m-Y')]);
        }

        return __('Uiterlijk geleverd :date', ['date' => $deadline->format('d-m-Y')]);
    }

    public function scopeDeadlineOpen(Builder $query): Builder
    {
        return $query->whereIn($this->getTable().'.status', ['paid', 'partially_paid'])
            ->where(function ($q) {
                $q->whereNull($this->getTable().'.fulfillment_status')
                    ->orWhereNotIn($this->getTable().'.fulfillment_status', self::DEADLINE_DONE_FULFILLMENT_STATUSES);
            })
            ->where(function ($q) {
                $q->whereNotNull($this->getTable().'.ship_by_date')
                    ->orWhereNotNull($this->getTable().'.deliver_by_date');
            });
    }

    public function scopeOrderByDeadline(Builder $query, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $table = $this->getTable();

        $expr = "COALESCE({$table}.deliver_by_date, {$table}.ship_by_date)";

        return $query->orderByRaw("CASE WHEN {$expr} IS NULL THEN 1 ELSE 0 END")
            ->orderByRaw("{$expr} {$direction}");
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults();
    }

    /**
     * Latest activity-log entry for this order. Eager-load in list-table
     * queries via `with('latestActivity.causer')` to surface the
     * `LastEditedColumn` without N+1.
     */
    public function latestActivity(): MorphOne
    {
        return $this->morphOne(Activity::class, 'subject')
            ->latestOfMany('created_at');
    }

    public function getNameAttribute(): string
    {
        if ($this->first_name || $this->last_name) {
            if ($this->first_name && $this->last_name) {
                return "$this->first_name $this->last_name";
            } elseif ($this->first_name) {
                return $this->first_name;
            } else {
                return $this->last_name;
            }
        } else {
            return $this->email ?: 'Geen naam';
        }
    }

    public function getInvoiceNameAttribute(): string
    {
        if ($this->invoice_first_name || $this->invoice_last_name) {
            if ($this->invoice_first_name && $this->invoice_last_name) {
                return "$this->invoice_first_name $this->invoice_last_name";
            } elseif ($this->invoice_first_name) {
                return $this->invoice_first_name;
            } else {
                return $this->invoice_last_name;
            }
        } else {
            return $this->name;
        }
    }

    public function getPspIdAttribute(): ?string
    {
        return $this->orderPayments->first() ? $this->orderPayments->first()->psp_id : '';
    }

    public function getPaymentMethodAttribute(): string
    {
        return $this->mainPaymentMethod ? $this->mainPaymentMethod->name : ($this->orderPayments->first() ? $this->orderPayments->first()->payment_method_name : Translation::get('no-payment-method-available', 'orders', 'Geen methode beschikbaar'));
    }

    /**
     * Alle methodes waarmee betaald is, zoals het betaalmethodefilter in de
     * orderlijst ze ziet ("Pin + Contant"). Zonder betaalde betaling valt
     * dit terug op de hoofdmethode. Leest orderPayments, dus laad die mee
     * waar het per rij wordt aangeroepen.
     */
    public function paidPaymentMethodsLabel(): string
    {
        $names = $this->orderPayments
            ->where('status', 'paid')
            ->sortBy('id')
            ->map(fn (OrderPayment $payment) => $payment->payment_method_name)
            ->filter()
            ->unique()
            ->values();

        return $names->isNotEmpty() ? $names->implode(' + ') : $this->payment_method;
    }

    public function getPaymentMethodInstructionsAttribute(): string
    {
        return $this->orderPayments->first() ? $this->orderPayments->first()->paymentMethodInstructions : '';
    }

    public function getPaidAmountAttribute()
    {
        return $this->orderPayments->where('status', 'paid')->sum('amount');
    }

    public function getOpenAmountAttribute()
    {
        return $this->getRawOriginal('total') - $this->paidAmount;
    }

    public function getStatusLabelsAttribute(): array
    {
        $labels = [];

        if ($this->contains_pre_orders) {
            $labels[] = [
                'status' => 'Bevat pre-orders',
                'color' => 'warning',
            ];
        }

        return $labels;
    }

    public function orderProducts(): HasMany
    {
        return $this->hasMany(OrderProduct::class)->withTrashed();
    }

    public function orderProductsWithProduct(): HasMany
    {
        return $this->hasMany(OrderProduct::class)->whereNotNull('product_id')->withTrashed();
    }

    /**
     * Samenvatting van de voorraadstatus op besteldatum over alle regels die er
     * een hebben (voorraadbeheer-producten): 'all_in_stock' (alles op voorraad),
     * 'none_in_stock' (niets op voorraad) of 'partial' (deels). Regels zonder
     * status (geen voorraadbeheer, onbekend) tellen niet mee. Null als geen
     * enkele regel een status heeft, zodat er dan niets getoond wordt.
     */
    public function stockStatusAtOrderSummary(): ?string
    {
        $statuses = $this->orderProducts
            ->pluck('stock_status_at_order')
            ->filter(fn ($status) => $status !== null && $status !== '');

        if ($statuses->isEmpty()) {
            return null;
        }

        $hasInStock = $statuses->contains(OrderProduct::STOCK_STATUS_IN_STOCK);
        $hasOutOfStock = $statuses->contains(OrderProduct::STOCK_STATUS_OUT_OF_STOCK);

        if ($hasInStock && $hasOutOfStock) {
            return 'partial';
        }

        return $hasOutOfStock ? 'none_in_stock' : 'all_in_stock';
    }

    public function orderPayments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function tracking(): HasOne
    {
        return $this->hasOne(OrderTracking::class);
    }

    public function paymentReminders(): HasMany
    {
        return $this->hasMany(OrderPaymentReminder::class)->orderBy('stage');
    }

    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function parentCreditOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'credit_for_order_id');
    }

    /**
     * Retouren die op deze bestelling zijn aangemeld (portaal of beheerder).
     */
    public function orderReturns(): HasMany
    {
        return $this->hasMany(OrderReturn::class, 'order_id');
    }

    /**
     * Voor een creditorder: de retour waaruit hij is ontstaan. Leeg voor een
     * creditorder uit de annuleerknop of een orderwijziging.
     */
    public function originReturn(): HasOne
    {
        return $this->hasOne(OrderReturn::class, 'credit_order_id');
    }

    public function replacedByOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'replaced_by_order_id');
    }

    public function replacesOrder(): HasOne
    {
        return $this->hasOne(Order::class, 'replaced_by_order_id');
    }

    /** De bijbestel-koppeling als deze order zelf een bijbestelling is (linked of separate). */
    public function addOnLink(): HasOne
    {
        return $this->hasOne(OrderAddOn::class, 'order_id');
    }

    /**
     * Bijbestellingen die (nog) in dezelfde doos meegaan met deze order: gekoppeld, betaald en niet
     * geannuleerd/geretourneerd. De checkout koppelt al vóór de betaling; een openstaande, verlopen of
     * geannuleerde bijbestelling hoort niet op de pakbon, de banner, de lijst of in de app.
     */
    public function addOnOrders(): HasManyThrough
    {
        return $this->hasManyThrough(Order::class, OrderAddOn::class, 'parent_order_id', 'id', 'id', 'order_id')
            ->where('dashed__order_add_ons.status', OrderAddOn::LINKED)
            ->whereNotNull('dashed__order_add_ons.paid_at')
            ->whereNotIn('dashed__orders.status', OrderAddOn::GONE_ORDER_STATUSES);
    }

    /** Gaat deze order als bijbestelling mee in de doos van een andere order? */
    public function isAddOnOrder(): bool
    {
        return $this->addOnLink?->status === OrderAddOn::LINKED;
    }

    /**
     * De order waarmee deze bijbestelling meegaat: alleen zolang de koppeling linked is, de bijbestelling
     * betaald is en niet geannuleerd/geretourneerd (zelfde regel als addOnOrders()).
     */
    public function addOnParent(): ?Order
    {
        if (! $this->isAddOnOrder() || ! $this->addOnLink->paid_at || in_array($this->status, OrderAddOn::GONE_ORDER_STATUSES, true)) {
            return null;
        }

        return $this->addOnLink->parentOrder;
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class)
            ->withTrashed();
    }

    public function mainPaymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id')
            ->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function onHoldByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_hold_by');
    }

    /** On hold: mag (nog) niet uitgeleverd worden, bijv. wachten op de klant. */
    public function isOnHold(): bool
    {
        return $this->on_hold_at !== null;
    }

    public function scopeOnHold($query)
    {
        return $query->whereNotNull('on_hold_at');
    }

    public function scopeNotOnHold($query)
    {
        return $query->whereNull('on_hold_at');
    }

    /**
     * Zet de bestelling on hold (of werk de reden bij als hij dat al is).
     * Raakt de fulfilmentstatus niet aan; logt in het orderlogboek.
     */
    public function putOnHold(?string $reason = null, ?int $userId = null): void
    {
        $reason = trim((string) $reason) ?: null;
        $wasOnHold = $this->isOnHold();

        if ($wasOnHold && $reason === $this->on_hold_reason) {
            return;
        }

        $this->forceFill([
            'on_hold_at' => $this->on_hold_at ?? now(),
            'on_hold_reason' => $reason,
            'on_hold_by' => $userId ?? auth()->id() ?? $this->on_hold_by,
        ])->save();

        OrderLog::logOnHoldChange($this, $wasOnHold ? 'updated' : 'placed');
    }

    /** Haal de bestelling van on hold af. */
    public function releaseHold(bool $system = false): void
    {
        if (! $this->isOnHold()) {
            return;
        }

        $this->forceFill([
            'on_hold_at' => null,
            'on_hold_reason' => null,
            'on_hold_by' => null,
        ])->save();

        OrderLog::logOnHoldChange($this, $system ? 'auto-released' : 'released');
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(OrderLog::class);
    }

    public function trackAndTraces(): HasMany
    {
        return $this->hasMany(OrderTrackAndTrace::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(OrderFlowEnrollment::class, 'order_id');
    }

    public function publicLogs(): HasMany
    {
        return $this->hasMany(OrderLog::class)
            ->where('public_for_customer', 1);
    }

    public function creditOrders()
    {
        return $this->hasMany(self::class, 'credit_for_order_id');
    }

    //    public function montaPortalOrder()
    //    {
    //        return $this->hasOne(MontaportalOrder::class);
    //    }

    //    public function exactonlineOrder()
    //    {
    //        return $this->hasOne(ExactonlineOrder::class);
    //    }

    //    public function eboekhoudenOrderConnection()
    //    {
    //        return $this->belongsTo(EboekhoudenOrderConnection::class);
    //    }

    public function isPaidFor(): bool
    {
        if ($this->status == 'paid' || $this->status == 'partially_paid' || $this->status == 'waiting_for_confirmation') {
            return true;
        }

        return false;
    }

    public function isConcept(): bool
    {
        return $this->status === self::STATUS_CONCEPT;
    }

    /**
     * Omzet telt op created_at, en hoort te tellen op de dag dat een order
     * betaald wordt. Deze methode draait vlak voordat een order voor het
     * eerst in een omzetstatus komt (paid, partially_paid,
     * waiting_for_confirmation) en schuift created_at daarvoor op.
     *
     * Twee gevallen:
     *
     * - Een concept/proforma (bijv. vanuit de POS gemaild): created_at wordt
     *   de eerste betaalde OrderPayment. Die regels worden pas bij het
     *   afrekenen aangemaakt, dus hun created_at is het betaalmoment.
     * - Een order die open (pending) of geannuleerd stond en op een latere
     *   dag alsnog betaald wordt: created_at wordt nu. Hier niet de
     *   betaalregel, want een overboeking of betaallink heeft zijn regel al
     *   bij het afrekenen gekregen en alleen de status verschuift later.
     *   Gebeurt het op dezelfde dag, dan blijft created_at staan.
     *
     * Een order die al omzet telt (waiting_for_confirmation of partially_paid
     * naar paid) verschuift niet meer: zijn factuur met die datum is al de
     * deur uit, en de omzet stond al in de goede periode.
     *
     * $force omzeilt de statuscontrole voor een order die nooit 'concept' is
     * geweest maar wel op de eerste betaaldatum moet staan: de vervangende
     * order uit OrderModificationService::replaceWithNewOrder() wordt vandaag
     * aangemaakt terwijl de betalingen die erheen verhuizen van maanden
     * geleden kunnen zijn. Zonder deze aanroep verschuift de omzet van de
     * oorspronkelijke betaalmaand naar de maand van de wijziging.
     */
    public function alignCreatedAtToFirstPayment(bool $force = false): void
    {
        if ($force || $this->isConcept()) {
            $firstPaidPayment = $this->orderPayments()
                ->where('status', 'paid')
                ->oldest('created_at')
                ->first();

            $this->created_at = $firstPaidPayment?->created_at ?? now();

            return;
        }

        if (in_array($this->status, self::LATE_PAYMENT_SOURCE_STATUSES, true)
            && $this->created_at
            && ! $this->created_at->isSameDay(now())) {
            $this->created_at = now();
        }
    }

    /**
     * Terugwerkende correctie voor orders die op een latere dag betaald zijn
     * dan ze aangemaakt werden. Er is geen betaaldatum-kolom; het moment dat
     * een order omzet ging tellen staat wel in het orderlogboek, als de
     * oudste regel met een van REVENUE_LOG_TAGS. created_at schuift alleen
     * vooruit, en alleen als die regel op een andere dag valt.
     *
     * Proforma's zijn al door realignProformaCreatedAtToFirstPayment()
     * rechtgezet, en een vervangende order uit een orderwijziging staat
     * bewust op de oorspronkelijke betaaldatum terwijl zijn logregels van
     * het wijzigmoment zijn. Beide blijven hier dus buiten.
     *
     * Query-builder update zodat er geen events/observers/updated_at-bump
     * meegaan.
     */
    public static function realignLatePaidCreatedAtToPaymentDate(): int
    {
        $tags = self::REVENUE_LOG_TAGS;

        $firstRevenueLog = fn ($query) => $query
            ->selectRaw('min(dashed__order_logs.created_at)')
            ->from('dashed__order_logs')
            ->whereColumn('dashed__order_logs.order_id', 'dashed__orders.id')
            ->whereIn('dashed__order_logs.tag', $tags);

        $updated = 0;

        static::query()
            ->withTrashed()
            ->whereIn('status', ['paid', 'partially_paid', 'waiting_for_confirmation'])
            ->where(fn ($query) => $query->where('is_proforma', false)->orWhereNull('is_proforma'))
            ->whereNotExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('dashed__orders as replaced')
                ->whereColumn('replaced.replaced_by_order_id', 'dashed__orders.id'))
            ->select('dashed__orders.id', 'dashed__orders.created_at')
            ->selectSub($firstRevenueLog, 'first_revenue_at')
            ->toBase()
            ->orderBy('dashed__orders.id')
            ->chunk(1000, function ($orders) use (&$updated) {
                foreach ($orders as $order) {
                    if (! $order->first_revenue_at || ! $order->created_at) {
                        continue;
                    }

                    $createdAt = Carbon::parse($order->created_at);
                    $firstRevenueAt = Carbon::parse($order->first_revenue_at);

                    if ($firstRevenueAt->lessThanOrEqualTo($createdAt) || $firstRevenueAt->isSameDay($createdAt)) {
                        continue;
                    }

                    $updated += DB::table('dashed__orders')
                        ->where('id', $order->id)
                        ->update(['created_at' => $order->first_revenue_at]);
                }
            });

        return $updated;
    }

    /**
     * Terugwerkende correctie: bestaande betaalde proforma-orders die nog op hun
     * aanmaakdatum staan i.p.v. de eerste betaaldatum rechttrekken. Query-builder
     * update zodat er geen events/observers/updated_at-bump meegaan.
     */
    public static function realignProformaCreatedAtToFirstPayment(): int
    {
        return static::query()
            ->where('is_proforma', true)
            ->whereIn('status', ['paid', 'partially_paid', 'waiting_for_confirmation'])
            ->whereExists(fn ($query) => $query
                ->selectRaw('1')
                ->from('dashed__order_payments')
                ->whereColumn('dashed__order_payments.order_id', 'dashed__orders.id')
                ->where('dashed__order_payments.status', 'paid'))
            ->toBase()
            ->update([
                'created_at' => DB::raw(
                    "(select min(created_at) from dashed__order_payments
                      where dashed__order_payments.order_id = dashed__orders.id
                      and dashed__order_payments.status = 'paid')"
                ),
            ]);
    }

    /**
     * Een echt factuurnummer: PROFORMA, RETURN en leeg tellen niet mee.
     */
    public function hasRealInvoice(): bool
    {
        return filled($this->invoice_id)
            && ! in_array($this->invoice_id, ['PROFORMA', 'RETURN'], true);
    }

    /**
     * Een verwijderbare draft: een concept of proforma zonder echt factuurnummer
     * en zonder betaalverplichting.
     *
     * Een order die uit een offerte komt valt erbuiten, ook al ziet hij er als
     * proforma precies zo uit. Weggooien laat de geaccepteerde offerte naar een
     * verwijderde order wijzen: de klant krijgt op zijn offertepagina geen
     * betaallink meer, en de order is ook niet opnieuw te maken: orders uit een
     * offerte komen alleen via QuoteConverter, en een nieuwe omzetting loopt
     * vast op de unieke index op quote_id, die de verwijderde order bezet
     * houdt. Dat akkoord is een toezegging van de klant en hoort niet met een
     * verwijderknop te verdampen.
     */
    public function isDeletableDraft(): bool
    {
        return ($this->isConcept() || (bool) $this->is_proforma)
            && ! $this->quote_id
            && ! $this->hasRealInvoice()
            && ! $this->isPaidFor();
    }

    /**
     * Mag deze order via het wijzigscherm aangepast worden? Niet geannuleerd
     * of geretourneerd, niet al vervangen, en zelf geen creditnota voor een
     * andere order. Losstaand van canModifyInPlace(): dit bepaalt of de
     * bestelling er überhaupt aan mag komen, niet welke route (in-place of
     * vervangend) daarna genomen wordt.
     */
    public function isModifiable(): bool
    {
        return ! in_array($this->status, ['cancelled', 'return'], true)
            && ! $this->replaced_by_order_id
            && ! $this->credit_for_order_id;
    }

    /**
     * Wat er meer betaald is dan de order kost. Tegenhanger van
     * outstandingAmount(), gebruikt na een wijziging naar een lager totaal.
     */
    public function overpaidAmount(): float
    {
        $paid = $this->orderPayments()->where('status', 'paid')->sum('amount');

        return (float) max(0, $paid - $this->total);
    }

    public function outstandingAmount(): float
    {
        $paid = $this->orderPayments()->where('status', 'paid')->sum('amount');

        return (float) max(0, $this->total - $paid);
    }

    /**
     * De bestelling is volledig gedekt door geregistreerde betalingen, maar de
     * status is blijven hangen op een niet-betaalde waarde (bijv. handmatig
     * teruggezet naar 'wachten op bevestiging' terwijl de PSP-betaling al
     * binnen was). Annuleringen, retouren en concepten blijven met rust: dat
     * zijn bewuste eindstatussen, geen achterlopende.
     */
    public function needsPaidStatusCorrection(): bool
    {
        if (in_array($this->status, ['paid', 'cancelled', 'return'], true) || $this->isConcept()) {
            return false;
        }

        return $this->total > 0 && $this->outstandingAmount() <= 0;
    }

    public function isReturnStatus(): bool
    {
        if ($this->status == 'return') {
            return true;
        }

        return false;
    }

    /**
     * Betaalde orders die als omzet tellen. Een order die bij een wijziging
     * vervangen is (OrderModificationService::replaceWithNewOrder()) telt niet
     * mee: zijn vervanger staat op dezelfde betaaldatum en draagt het bedrag
     * nu, dus zonder deze regel telt de omzet van die dag dubbel. Zie ook
     * scopeWithoutModificationCredits().
     */
    public function scopeIsPaid($query)
    {
        return $query->whereIn('status', self::PAID_STATUSES)->withoutReplacedOrders();
    }

    /**
     * Laat de vervangen order van een wijziging weg, en ook de creditorder
     * die bij die wijziging is gemaakt: markAsCancelledWithCredit() kopieert
     * de oude order met replicate(), dus die creditorder draagt dezelfde
     * replaced_by_order_id. Een retour van vóór de wijziging heeft die kolom
     * leeg en blijft gewoon meetellen. Facturen en exports voor de
     * boekhouding horen alle orders te tonen en gebruiken deze scope niet.
     */
    public function scopeWithoutReplacedOrders($query)
    {
        return $query->whereNull($this->qualifyColumn('replaced_by_order_id'));
    }

    /**
     * Betaalde orders zoals ze in de omzet horen. Sinds isPaid() zelf de
     * vervangen orders van een wijziging weglaat is dit hetzelfde; de scope
     * blijft bestaan omdat de omzetwidgets en de app hem gebruiken.
     */
    public function scopeCountsAsRevenue($query)
    {
        return $query->isPaid();
    }

    /**
     * Orders met minstens één betaalde betaling via een van deze methodes.
     * Een gesplitste betaling (pin + contant) valt onder beide, een
     * mislukte poging telt niet. Oude betaalregels hebben alleen de naam
     * als tekst en geen id; die worden op elke vertaling van de naam
     * gevonden.
     *
     * @param  array<int, int|string>  $paymentMethodIds
     */
    public function scopePaidWithPaymentMethod(Builder $query, array $paymentMethodIds): Builder
    {
        return self::whereHasPaymentVia($query, $paymentMethodIds, ['paid']);
    }

    /**
     * Orders met minstens één mislukte of geannuleerde betaalpoging via een
     * van deze methodes, ook als de order daarna alsnog betaald is. De
     * doorklik vanuit de statistieken per betaalmethode.
     *
     * @param  array<int, int|string>  $paymentMethodIds
     */
    public function scopeWithFailedPaymentAttempt(Builder $query, array $paymentMethodIds): Builder
    {
        return self::whereHasPaymentVia($query, $paymentMethodIds, \Dashed\DashedEcommerceCore\Services\Statistics\PaymentMethodStatistics::FAILED_STATUSES);
    }

    /**
     * @param  array<int, int|string>  $paymentMethodIds
     * @param  array<int, string>  $statuses
     */
    private static function whereHasPaymentVia(Builder $query, array $paymentMethodIds, array $statuses): Builder
    {
        $ids = array_values(array_filter(array_map('intval', $paymentMethodIds)));

        if ($ids === []) {
            return $query;
        }

        $names = PaymentMethod::withTrashed()
            ->whereIn('id', $ids)
            ->get()
            ->flatMap(fn (PaymentMethod $paymentMethod) => array_values($paymentMethod->getTranslations('name')))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $query->whereHas('orderPayments', fn ($payments) => $payments
            ->whereIn('status', $statuses)
            ->where(fn ($match) => $match
                ->whereIn('payment_method_id', $ids)
                ->when($names !== [], fn ($legacy) => $legacy->orWhere(fn ($byName) => $byName
                    ->whereNull('payment_method_id')
                    ->whereIn('payment_method', $names)))));
    }

    /**
     * Naam van de methode van de eerste betaalde betaling, als subquery om
     * op te sorteren. Leeg voor een order zonder betaalde betaling.
     */
    public static function firstPaidPaymentMethodNameQuery(): \Illuminate\Database\Query\Builder
    {
        $payments = (new OrderPayment())->getTable();
        $methods = (new PaymentMethod())->getTable();

        return DB::table($payments)
            ->join($methods, "{$methods}.id", '=', "{$payments}.payment_method_id")
            ->whereColumn("{$payments}.order_id", (new static())->getTable() . '.id')
            ->where("{$payments}.status", 'paid')
            ->orderBy("{$payments}.id")
            ->limit(1)
            ->select("{$methods}.name->" . app()->getLocale());
    }

    /** Creditorders als retour, zonder de tegenboeking van een orderwijziging (zie scopeWithoutReplacedOrders()). */
    public function scopeIsReturn($query)
    {
        return $query->whereIn('status', ['return'])->withoutReplacedOrders();
    }

    /** Omzet en retour samen, zonder de orders van een wijziging; per saldo verandert er niets, maar de losse reeksen tellen niet dubbel. */
    public function scopeIsPaidOrReturn($query)
    {
        return $query->whereIn('status', self::PAID_OR_RETURN_STATUSES)->withoutReplacedOrders();
    }

    /**
     * Orders op rekening met een openstaand bedrag. Het open bedrag is
     * total min de betaalde betalingen; de pending placeholder van de
     * rekening telt nergens mee.
     */
    public function scopeOnAccountOpen($query)
    {
        return $query
            ->whereNotNull($this->qualifyColumn('payment_due_at'))
            ->whereNull($this->qualifyColumn('credit_for_order_id'))
            ->whereNotIn($this->qualifyColumn('status'), ['cancelled', 'return'])
            ->whereRaw(\Dashed\DashedEcommerceCore\Services\OnAccount\OnAccountBalance::outstandingSql($this->getTable()).' > 0.004');
    }

    public function scopeForCustomerOf(Builder $query, Order $anchor): Builder
    {
        return $query->where(function (Builder $q) use ($anchor) {
            $applied = false;

            if ($anchor->user_id) {
                $q->orWhere('user_id', $anchor->user_id);
                $applied = true;
            }

            if ($anchor->email) {
                $q->orWhere('email', $anchor->email);
                $applied = true;
            }

            if ($anchor->first_name && $anchor->last_name) {
                $q->orWhere(function (Builder $q) use ($anchor) {
                    $q->where('first_name', $anchor->first_name)
                        ->where('last_name', $anchor->last_name);
                });
                $applied = true;
            }

            if (! $applied) {
                // Anchor has no identifiers we can match on - return empty set.
                $q->whereRaw('1 = 0');
            }
        });
    }

    public function scopeThisSite($query)
    {
        return $query->where('site_id', Sites::getActive());
    }

    public function scopeCalculatableForStats($query)
    {
        return $query->whereNotIn('invoice_id', ['PROFORMA', 'RETURN'])
            ->where('status', '!=', 'cancelled');
        //        return $query->whereNotIn('invoice_id', ['PROFORMA', 'RETURN'])->whereIn('order_origin', ['own', 'pos']);
    }

    public function scopeUnhandled($query)
    {
        return $query->where('fulfillment_status', 'unhandled')->isPaid();
    }

    public function scopeNotHandled($query)
    {
        return $query->where('fulfillment_status', '!=', 'handled')->isPaid();
    }

    public function scopeConcept($query)
    {
        return $query->where('status', self::STATUS_CONCEPT);
    }

    public function scopeProformaAwaitingPayment($query)
    {
        return $query->where('status', self::STATUS_CONCEPT)->where('is_proforma', true);
    }

    /**
     * Alleen "echte" bestellingen: betaald of met een echt factuurnummer.
     * Sluit concepten (geen invoice_id) en de PROFORMA/RETURN-placeholders uit,
     * zodat ze niet als openstaande bestelling meetellen tot ze betaald zijn of
     * een factuurnummer hebben.
     */
    public function scopeWithRealInvoice($query)
    {
        return $query->whereNotNull('invoice_id')
            ->where('invoice_id', '!=', '')
            ->whereNotIn('invoice_id', ['PROFORMA', 'RETURN']);
    }

    public function scopeNotConcept($query)
    {
        return $query->where('status', '!=', self::STATUS_CONCEPT);
    }

    //    public function scopePushableToEfulfillmentShop($query)
    //    {
    //        return $query->where('pushable_to_efulfillment_shop', 1)->where('pushed_to_efulfillment_shop', 0)->isPaid()->thisSite();
    //    }
    //
    //    public function scopePushedToEfulfillmentShop($query)
    //    {
    //        return $query->where('pushable_to_efulfillment_shop', 1)->where('pushed_to_efulfillment_shop', 1)->isPaid()->thisSite();
    //    }
    //
    //    public function scopePushableToEboekhouden($query)
    //    {
    //        return $query->where('pushable_to_eboekhouden', 1)->where('pushed_to_eboekhouden', 0);
    //    }

    public function scopeSearch($query, $search = null)
    {
        $search = strtolower($search ?: request()->get('search'));
        if ($search) {
            $query->where('hash', 'LIKE', "%$search%")
                ->orWhere('id', 'LIKE', "%$search%")
                ->orWhere('ip', 'LIKE', "%$search%")
                ->orWhere('first_name', 'LIKE', "%$search%")
                ->orWhere('last_name', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%")
                ->orWhere('street', 'LIKE', "%$search%")
                ->orWhere('house_nr', 'LIKE', "%$search%")
                ->orWhere('zip_code', 'LIKE', "%$search%")
                ->orWhere('city', 'LIKE', "%$search%")
                ->orWhere('country', 'LIKE', "%$search%")
                ->orWhere('company_name', 'LIKE', "%$search%")
                ->orWhere('btw_id', 'LIKE', "%$search%")
                ->orWhere('note', 'LIKE', "%$search%")
                ->orWhere('invoice_first_name', 'LIKE', "%$search%")
                ->orWhere('invoice_last_name', 'LIKE', "%$search%")
                ->orWhere('invoice_street', 'LIKE', "%$search%")
                ->orWhere('invoice_house_nr', 'LIKE', "%$search%")
                ->orWhere('invoice_zip_code', 'LIKE', "%$search%")
                ->orWhere('invoice_city', 'LIKE', "%$search%")
                ->orWhere('invoice_country', 'LIKE', "%$search%")
                ->orWhere('invoice_id', 'LIKE', "%$search%")
                ->orWhere('status', 'LIKE', "%$search%");
        }
    }

    public function scopeQuickSearch($query, $search)
    {
        $search = strtolower($search ?: request()->get('search'));
        if ($search) {
            $query->Where('id', 'LIKE', "%$search%")
                ->orWhere('first_name', 'LIKE', "%$search%")
                ->orWhere('last_name', 'LIKE', "%$search%")
                ->orWhere('email', 'LIKE', "%$search%")
                ->orWhere('street', 'LIKE', "%$search%")
                ->orWhere('house_nr', 'LIKE', "%$search%")
                ->orWhere('city', 'LIKE', "%$search%")
                ->orWhere('country', 'LIKE', "%$search%")
                ->orWhere('company_name', 'LIKE', "%$search%")
                ->orWhere('status', 'LIKE', "%$search%")
                ->orWhere('invoice_id', 'LIKE', "%$search%")
                ->orWhere('id', 'LIKE', "%$search%");
        }
    }

    public function getCountryIsoCodeAttribute()
    {
        return Countries::getCountryIsoCode($this->country);
    }

    public function labelPrinted()
    {
        //        if ($this->keen_delivery_label_printed) {
        //            return true;
        //        }

        return false;
    }

    public function generateInvoiceId()
    {
        if (($this->invoice_id == 'PROFORMA' || $this->invoice_id == 'RETURN')) {
            //        if (in_array($this->order_origin, ['own', 'pos']) && ($this->invoice_id == 'PROFORMA' || $this->invoice_id == 'RETURN')) {
            if (Customsetting::get('random_invoice_number')) {
                $invoiceNumber = '';
                foreach (str_split(Customsetting::get('invoice_id_replacement', config('dashed.currentSite'), '*****')) as $codeCharacter) {
                    if ($codeCharacter == '*') {
                        $codeCharacter = strtoupper(Str::random(1));
                    }
                    $invoiceNumber .= $codeCharacter;
                }

                $invoiceId = Customsetting::get('invoice_id_prefix').$invoiceNumber.Customsetting::get('invoice_id_suffix');
                while (Order::where('invoice_id', $invoiceId)->count()) {
                    $invoiceNumber = '';
                    foreach (str_split(Customsetting::get('invoice_id_replacement', config('dashed.currentSite'), '*****')) as $codeCharacter) {
                        if ($codeCharacter == '*') {
                            $codeCharacter = strtoupper(Str::random(1));
                        }
                        $invoiceNumber .= $codeCharacter;
                    }

                    $invoiceId = Customsetting::get('invoice_id_prefix').$invoiceNumber.Customsetting::get('invoice_id_suffix');
                }
            } else {
                // Onder een lock: twee orders die tegelijk betaald raakten (bijv. Bol-orders
                // die parallel door queue-workers gaan) lazen dezelfde teller en kregen
                // hetzelfde factuurnummer. De teller wordt binnen de lock vers uit de
                // database gelezen, en een nummer dat al op een order staat wordt overgeslagen.
                $siteId = config('dashed.currentSite');
                Cache::lock('invoice-number:'.$siteId, 10)->block(10, function () use ($siteId) {
                    // Kreeg deze order intussen al een nummer (zelfde order parallel verwerkt)?
                    $current = static::withTrashed()->whereKey($this->getKey())->value('invoice_id');
                    if ($current && $current != 'PROFORMA' && $current != 'RETURN') {
                        $this->invoice_id = $current;
                        $this->syncOriginalAttribute('invoice_id');

                        return;
                    }

                    $invoiceNumber = (int) Customsetting::get('current_invoice_number', $siteId, 1000, disableCache: true);
                    do {
                        $invoiceNumber++;
                        $invoiceId = Customsetting::get('invoice_id_prefix').$invoiceNumber.Customsetting::get('invoice_id_suffix');
                    } while (static::withTrashed()->where('invoice_id', $invoiceId)->exists());

                    Customsetting::set('current_invoice_number', $invoiceNumber, $siteId);
                    $this->invoice_id = $invoiceId;
                    $this->save();
                });

                return;
            }
            $this->invoice_id = $invoiceId;
            $this->save();
        }
    }

    public function createInvoice()
    {
        if ($this->isConcept()) {
            $this->createConceptConfirmation();

            return;
        }

        //        if (in_array($this->order_origin, ['own', 'pos'])) {
        if ($this->parentCreditOrder) {
            //                OrderLog::createLog(orderId: $this->id, note: 'Creating credit invoice', isDebugLog: true);
            $this->createCreditInvoice();
        } elseif ($this->status == 'paid' || $this->status == 'waiting_for_confirmation' || $this->status == 'partially_paid') {
            //                OrderLog::createLog(orderId: $this->id, note: 'Creating normal invoice', isDebugLog: true);
            $this->createNormalInvoice();
        } else {
            //                OrderLog::createLog(orderId: $this->id, note: 'Creating no invoice, WRONG', isDebugLog: true);
        }
        //        }
    }

    public function deleteInvoice(): void
    {
        $path = $this->invoicePath();

        if ($path && Storage::disk('dashed')->exists($path)) {
            Storage::disk('dashed')->delete($path);
        }
    }

    public function createConceptConfirmation(): void
    {
        $order = $this;
        $invoicePath = $this->invoicePath();
        if (Storage::disk('dashed')->exists($invoicePath)) {
            return;
        }

        $view = View::make('dashed-ecommerce-core::invoices.invoice', compact('order'));
        $contents = $view->render();
        $pdf = App::make('dompdf.wrapper');
        $pdf->loadHTML($contents);
        $output = $pdf->output();

        Storage::disk('dashed')->put($invoicePath, $output, 'private');
    }

    public function createNormalInvoice()
    {
        //        if (in_array($this->order_origin, ['own', 'pos'])) {
        //            OrderLog::createLog(orderId: $this->id, note: 'Generating invoice id', isDebugLog: true);
        $this->generateInvoiceId();
        //            OrderLog::createLog(orderId: $this->id, note: 'Generating invoice id done', isDebugLog: true);
        //            OrderLog::createLog(orderId: $this->id, note: 'Retrieving order again', isDebugLog: true);
        $order = Order::find($this->id);
        //            OrderLog::createLog(orderId: $this->id, note: 'Retrieving order again done', isDebugLog: true);
        $invoicePath = '/dashed/invoices/invoice-'.$order->invoice_id.'-'.$order->hash.'.pdf';
        if (! Storage::disk('dashed')->exists($invoicePath)) {
            //                OrderLog::createLog(orderId: $this->id, note: 'Invoice does not exists yet, creating view', isDebugLog: true);
            $view = View::make('dashed-ecommerce-core::invoices.invoice', [
                'order' => $order,
            ]);
            OrderLog::createLog(orderId: $this->id, note: 'Rendering view', isDebugLog: true);
            $contents = $view->render();
            OrderLog::createLog(orderId: $this->id, note: 'Creating PDF app', isDebugLog: true);
            $pdf = App::make('dompdf.wrapper');
            OrderLog::createLog(orderId: $this->id, note: 'Loading HTML', isDebugLog: true);
            $pdf->loadHTML($contents);
            OrderLog::createLog(orderId: $this->id, note: 'Getting the output', isDebugLog: true);

            try {
                $output = $pdf->output();
            } catch (Exception $e) {
                OrderLog::createLog(orderId: $this->id, note: 'Error: '.$e->getMessage(), isDebugLog: true);

                throw new Exception($e->getMessage());
            }
            OrderLog::createLog(orderId: $this->id, note: 'Output retrieved', isDebugLog: true);

            //                OrderLog::createLog(orderId: $this->id, note: 'Put on disk', isDebugLog: true);
            Storage::disk('dashed')->put($invoicePath, $output, 'private');
            //                OrderLog::createLog(orderId: $this->id, note: 'Put on disk done', isDebugLog: true);

            //                OrderLog::createLog(orderId: $this->id, note: 'Dispatch InvoiceCreatedEvent', isDebugLog: true);
            InvoiceCreatedEvent::dispatch($this);
            //                OrderLog::createLog(orderId: $this->id, note: 'Dispatch InvoiceCreatedEvent done', isDebugLog: true);
        }

        //        }
    }

    /** @param  bool  $force  render again even when a stored slip exists (e.g. download, so the verzendvorm is current) */
    public function createPackingSlip(bool $force = false)
    {
        if ($this->status == 'paid' || $this->status == 'waiting_for_confirmation' || $this->status == 'partially_paid' || $this->parentCreditOrder) {
            $order = Order::find($this->id);
            if ($force || ! Storage::disk('dashed')->exists('/packing-slips/packing-slip-'.($order->invoice_id ?: $order->id).'-'.$order->hash.'.pdf')) {
                $view = View::make('dashed-ecommerce-core::invoices.packing-slip', compact('order'));
                $contents = $view->render();
                $pdf = App::make('dompdf.wrapper');
                $pdf->loadHTML($contents);
                $output = $pdf->output();

                $invoicePath = '/dashed/packing-slips/packing-slip-'.($order->invoice_id ?: $order->id).'-'.$order->hash.'.pdf';
                Storage::disk('dashed')->put($invoicePath, $output, 'private');
            }
        }
    }

    public function createCreditInvoice()
    {
        if (($this->status == 'paid' || $this->status == 'waiting_for_confirmation' || $this->status == 'partially_paid' || $this->parentCreditOrder)) {
            //        if (in_array($this->order_origin, ['own', 'pos']) && ($this->status == 'paid' || $this->status == 'waiting_for_confirmation' || $this->status == 'partially_paid' || $this->parentCreditOrder)) {
            $this->generateInvoiceId();
            $order = $this;
            if (! Storage::disk('dashed')->exists('/invoices/invoice-'.$order->invoice_id.'-'.$order->hash.'.pdf')) {
                $view = View::make('dashed-ecommerce-core::invoices.invoice', compact('order'));
                $contents = $view->render();
                $pdf = App::make('dompdf.wrapper');
                $pdf->loadHTML($contents);
                $output = $pdf->output();

                $invoicePath = '/dashed/invoices/invoice-'.$order->invoice_id.'-'.$order->hash.'.pdf';
                Storage::disk('dashed')->put($invoicePath, $output, 'private');

                InvoiceCreatedEvent::dispatch($this);
            }
        }
    }

    public function deductStock()
    {
        foreach ($this->orderProducts as $orderProduct) {
            if ($orderProduct->product) {
                // Voorraad (en prijs) van de site waarop is besteld, niet van dit verzoek.
                $orderProduct->product->useSite((string) $this->site_id);
                // Een gekozen productoptie kan de voorraad met rust laten; de
                // verkoopteller loopt dan wel gewoon door.
                if ($orderProduct->product->use_stock && ! $orderProduct->skip_stock) {
                    $orderProduct->product->stock = $orderProduct->product->stock - $orderProduct->quantity;
                }
                $orderProduct->product->purchases = $orderProduct->product->purchases + $orderProduct->quantity;
                $orderProduct->product->save();
                if (! $orderProduct->skip_stock && $orderProduct->product->parent && $orderProduct->product->parent->use_parent_stock) {
                    if ($orderProduct->product->parent->use_stock) {
                        $orderProduct->product->parent->stock = $orderProduct->product->parent->stock - $orderProduct->quantity;
                    }
                    $orderProduct->product->parent->save();
                }

                if (! $orderProduct->skip_stock && $orderProduct->product->stockSyncGroup()) {
                    SyncProductStockJob::dispatch($orderProduct->product)->onQueue('ecommerce');
                }
            }
        }

        foreach (Product::whereIn('id', $this->orderProducts->pluck('product_id'))->get() as $product) {
            if ($product->low_stock_notification && $product->use_stock && ! $product->out_of_stock_sellable && $product->stock() < $product->low_stock_notification_limit) {
                try {
                    foreach (Mails::getAdminLowStockNotificationEmails() as $lowStockNotificationEmail) {
                        AdminNotifier::send(new ProductOnLowStockEmail($product), $lowStockNotificationEmail);
                    }
                } catch (Exception $e) {
                }
            }
        }
    }

    public function deductDiscount()
    {
        if ($this->discountCode) {
            if ($this->discountCode->use_stock) {
                $this->discountCode->stock = $this->discountCode->stock - 1;
            }
            $this->discountCode->stock_used = $this->discountCode->stock_used + 1;
            $this->discountCode->save();

            if ($this->discountCode->is_giftcard) {
                $this->discountCode->used_amount = $this->discountCode->used_amount + $this->discount;
                $this->discountCode->reserved_amount = $this->discountCode->reserved_amount - $this->discount;
                $this->discountCode->save();
                $this->discountCode->createLog(tag: 'giftcard.order.transaction.completed', orderId: $this->id, oldAmount: $this->discountCode->discount_amount, newAmount: $this->discountCode->discount_amount);
            }
        }
    }

    public function refillStock($refillPurchases = true)
    {
        foreach ($this->orderProducts as $orderProduct) {
            if ($orderProduct->product) {
                $orderProduct->product->useSite((string) $this->site_id);
                if ($orderProduct->product->use_stock && ! $orderProduct->skip_stock) {
                    if ($orderProduct->quantity < 0) {
                        $orderProduct->product->stock = $orderProduct->product->stock - $orderProduct->quantity;
                    } else {
                        $orderProduct->product->stock = $orderProduct->product->stock + $orderProduct->quantity;
                    }
                }
                if ($refillPurchases) {
                    if ($orderProduct->quantity < 0) {
                        $orderProduct->product->purchases = $orderProduct->product->purchases + $orderProduct->quantity;
                    } else {
                        $orderProduct->product->purchases = $orderProduct->product->purchases - $orderProduct->quantity;
                    }
                }
                $orderProduct->product->save();
                if (! $orderProduct->skip_stock && $orderProduct->product->parent && $orderProduct->product->parent->use_parent_stock) {
                    if ($orderProduct->product->parent->use_stock) {
                        if ($orderProduct->product->quantity < 0) {
                            $orderProduct->product->parent->stock = $orderProduct->product->parent->stock - $orderProduct->quantity;
                        } else {
                            $orderProduct->product->parent->stock = $orderProduct->product->parent->stock + $orderProduct->quantity;
                        }
                        $orderProduct->product->parent->save();
                    }
                }

                if (! $orderProduct->skip_stock && $orderProduct->product->stockSyncGroup()) {
                    SyncProductStockJob::dispatch($orderProduct->product)->onQueue('ecommerce');
                }
            }
        }
    }

    /**
     * Registreer een (gedeeltelijke) retour voor deze bestelling: boek de
     * geretourneerde aantallen per regel, herbereken de retour-status (volledig
     * vs. gedeeltelijk) en — indien gewenst — boek de voorraad terug.
     *
     * Hergebruikt door zowel het CMS als de mobiele API zodat de retour-logica
     * (validatie + voorraad-terugboeking) maar op één plek staat. Verplaatst
     * GEEN geld: bij `markForRefund` wordt enkel een markering (OrderLog) gezet,
     * net als de handmatige "te verwerken terugbetaling" in het CMS — de PSP-
     * terugbetaling blijft een bewuste handmatige actie in het CMS.
     *
     * @param  array<int, array{order_product_id: int, quantity: int}>  $lines
     * @return array{returned_lines: int, returned_quantity: int, retour_status: string}
     *
     * @throws \InvalidArgumentException als een regel niet bij de order hoort of het aantal de (resterende) gekochte hoeveelheid overschrijdt
     */
    public function registerReturn(array $lines, bool $restock = true, bool $markForRefund = false): array
    {
        if (empty($lines)) {
            throw new \InvalidArgumentException('Er zijn geen retourregels opgegeven.');
        }

        // Regels valideren + normaliseren vóór we iets muteren (alles of niets).
        $orderProducts = $this->orderProducts()->get()->keyBy('id');
        $normalized = [];
        foreach ($lines as $line) {
            $orderProductId = (int) ($line['order_product_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);

            if ($quantity < 1) {
                throw new \InvalidArgumentException('Een retour-aantal moet minimaal 1 zijn.');
            }

            /** @var OrderProduct|null $orderProduct */
            $orderProduct = $orderProducts->get($orderProductId);
            if (! $orderProduct) {
                throw new \InvalidArgumentException("Regel {$orderProductId} hoort niet bij deze bestelling.");
            }

            $alreadyReturned = (int) ($orderProduct->returned_quantity ?? 0);
            $remaining = (int) $orderProduct->quantity - $alreadyReturned;
            if ($quantity > $remaining) {
                throw new \InvalidArgumentException("Je kunt niet meer retourneren dan er nog over is voor {$orderProduct->name} (nog {$remaining}).");
            }

            // Meerdere regels voor hetzelfde order-product samenvoegen.
            if (isset($normalized[$orderProductId])) {
                $normalized[$orderProductId]['quantity'] += $quantity;
                if ($normalized[$orderProductId]['quantity'] > $remaining) {
                    throw new \InvalidArgumentException("Je kunt niet meer retourneren dan er nog over is voor {$orderProduct->name} (nog {$remaining}).");
                }
            } else {
                $normalized[$orderProductId] = ['orderProduct' => $orderProduct, 'quantity' => $quantity];
            }
        }

        $returnedQuantity = 0;
        foreach ($normalized as $entry) {
            /** @var OrderProduct $orderProduct */
            $orderProduct = $entry['orderProduct'];
            $quantity = $entry['quantity'];

            $orderProduct->returned_quantity = (int) ($orderProduct->returned_quantity ?? 0) + $quantity;
            $orderProduct->save();

            $returnedQuantity += $quantity;

            if ($restock) {
                $this->restockOrderProduct($orderProduct, $quantity);
            }
        }

        // Status bepalen: volledig als élke regel (op het volledige gekochte
        // aantal) is geretourneerd, anders gedeeltelijk.
        $allFullyReturned = $this->orderProducts()->get()
            ->every(fn (OrderProduct $op) => (int) ($op->returned_quantity ?? 0) >= (int) $op->quantity);

        $this->retour_status = $allFullyReturned ? 'returned' : 'partially_returned';
        $this->save();

        OrderLog::createLog(
            orderId: $this->id,
            tag: $allFullyReturned ? 'order.return.full' : 'order.return.partial',
            note: "Retour geregistreerd: {$returnedQuantity} stuk(s)" . ($restock ? ' (voorraad teruggeboekt)' : ''),
        );

        // Conservatief: GEEN geldbeweging. Markeer alleen dat er nog een
        // terugbetaling handmatig verwerkt moet worden (zoals de CMS-markering
        // voor een openstaande terugbetaling).
        if ($markForRefund) {
            OrderLog::createLog(
                orderId: $this->id,
                tag: 'order.return.refund-requested',
                note: 'Terugbetaling aangevraagd via de app — handmatig te verwerken in het CMS. Er is automatisch géén geld teruggeboekt.',
            );
        }

        return [
            'returned_lines' => count($normalized),
            'returned_quantity' => $returnedQuantity,
            'retour_status' => $this->retour_status,
        ];
    }

    /**
     * Boek de voorraad van één order-product terug met het geretourneerde aantal.
     * Spiegelt de voorraad-terugboeking in refillStock() (incl. parent-voorraad +
     * stock-sync), maar dan gericht op een specifiek aantal.
     */
    protected function restockOrderProduct(OrderProduct $orderProduct, int $quantity): void
    {
        $product = $orderProduct->product;
        if (! $product) {
            return;
        }
        $product->useSite((string) $this->site_id);

        // Spiegelt deductStock(): boekte deze regel nooit af, dan boekt hij
        // ook niets terug.
        if ($orderProduct->skip_stock) {
            return;
        }

        if ($product->use_stock) {
            $product->stock = $product->stock + $quantity;
        }
        $product->save();

        if ($product->parent && $product->parent->use_parent_stock && $product->parent->use_stock) {
            $product->parent->stock = $product->parent->stock + $quantity;
            $product->parent->save();
        }

        if ($product->stockSyncGroup()) {
            SyncProductStockJob::dispatch($product)->onQueue('ecommerce');
        }
    }

    public function refillDiscount()
    {
        if ($this->discountCode) {
            if ($this->discountCode->use_stock) {
                $this->discountCode->stock = $this->discountCode->stock + 1;
            }
            $this->discountCode->stock_used = $this->discountCode->stock_used - 1;
            $this->discountCode->save();

            $this->refillGiftcard();
        }
    }

    public function refillGiftcard()
    {
        if ($this->discountCode && $this->discountCode->is_giftcard) {
            $this->discountCode->discount_amount = $this->discountCode->discount_amount + $this->discount;
            $this->discountCode->reserved_amount = $this->discountCode->reserved_amount - $this->discount;
            $this->discountCode->save();
            $this->discountCode->createLog(tag: 'giftcard.order.transaction.cancelled', orderId: $this->id, oldAmount: $this->discountCode->discount_amount - $this->discount, newAmount: $this->discountCode->discount_amount);
        }
    }

    public function refillGiftcardFromPaidOrder()
    {
        if ($this->discountCode && $this->discountCode->is_giftcard) {
            $this->discountCode->discount_amount = $this->discountCode->discount_amount + $this->discount;
            $this->discountCode->save();
            $this->discountCode->createLog(tag: 'giftcard.order.transaction.cancelled', orderId: $this->id, oldAmount: $this->discountCode->discount_amount - $this->discount, newAmount: $this->discountCode->discount_amount);
        }
    }

    /**
     * Zet tot $amount terug op de verkochte cadeaubonnen van deze order en
     * boekt per bon een negatieve, betaalde bonbetaling op de creditorder.
     * Geeft het teruggezette totaal terug.
     */
    public function refundSoldGiftcardsTo(Order $creditOrder, float $amount): float
    {
        $result = GiftcardLedger::refundDetailed($this, $amount);
        $refunded = $result['total'];

        if ($refunded <= 0) {
            return 0.0;
        }

        // Eén betaling per teruggezette bonregel, zoals de ledger hem
        // rapporteert (ook bij twee regels voor dezelfde bon).
        foreach ($result['cards'] as $card) {
            $creditOrder->orderPayments()->create([
                'status' => 'paid',
                'amount' => 0 - $card['amount'],
                'psp' => 'giftcard',
                'payment_method' => 'Cadeaubon ' . $card['code'],
                'attributes' => [
                    'refund' => true,
                    'discount_code_id' => $card['discount_code_id'],
                ],
            ]);
        }

        OrderLog::createLog(
            orderId: $this->id,
            tag: 'order.giftcard.refunded',
            note: 'Teruggezet op cadeaubon: ' . number_format($refunded, 2, ',', '.'),
        );

        return $refunded;
    }

    public function updateOrderProductsProductInformation()
    {
        foreach ($this->orderProducts as $orderProduct) {
            if ($orderProduct->product) {
                UpdateProductStockInformationJob::dispatch($orderProduct->product)->onQueue('ecommerce');
            }
        }
    }

    public function changeStatus($newStatus = null, $sendMail = false)
    {
        //        Cache::lock('order.updateStatus.' . $this->id, 10)
        //            ->block(15, function () use ($newStatus) {
        if ($newStatus && $this->status != $newStatus) {
            match ($newStatus) {
                'paid' => $this->markAsPaid(),
                'partially_paid' => $this->markAsPartiallyPaid(),
                'cancelled' => $this->markAsCancelled((bool) $sendMail),
                'waiting_for_confirmation' => $this->markAsWaitingForConfirmation(),
            };
        }
        //            });
    }

    /**
     * Beperkt een query op zendingen of labels van deze bestelling tot wat
     * is aangemaakt na de laatste heropening (terugzet van afgehandeld naar
     * open). Zonder heropening blijft de query ongewijzigd.
     *
     * De carrier-syncs (MyParcel, Veloyd) leiden de fulfilment-status af
     * uit de zendingen. Na een heropening zijn de oude zendingen al bezorgd
     * en zeggen ze niets meer over wat er nog nagestuurd moet worden.
     */
    public function sinceFulfillmentReopened($query)
    {
        if ($this->fulfillment_reopened_at) {
            $query->where('created_at', '>=', $this->fulfillment_reopened_at);
        }

        return $query;
    }

    public function changeFulfillmentStatus($newStatus, ?string $note = null)
    {
        $oldStatus = $this->fulfillment_status;

        if ($oldStatus == $newStatus) {
            return;
        }

        $this->fulfillment_status = $newStatus;

        // Verzonden of afgehandeld: dan wachten we niet meer, hold vervalt.
        if (in_array($newStatus, ['shipped', 'handled'], true) && $this->isOnHold()) {
            $this->releaseHold(system: true);
        }

        // Terug van afgehandeld naar open: vanaf hier tellen alleen zendingen
        // van na dit moment mee voor het automatisch afhandelen. Anders zet
        // de eerstvolgende carrier-sync de bestelling meteen weer op
        // afgehandeld, want de oude pakketten zijn al bezorgd.
        if ($oldStatus === 'handled') {
            $this->fulfillment_reopened_at = now();
        }

        $this->save();

        // Elke fulfilment-statuswijziging hoort in het orderlogboek, juist ook
        // de automatische vanuit track & trace-syncs en koppelingen. De
        // handmatige schermen loggen daarom niet meer zelf; zonder ingelogde
        // gebruiker is dit per definitie een systeemregel.
        $orderLog = new OrderLog();
        $orderLog->order_id = $this->id;
        // Alleen een Dashed-gebruiker telt; de printer-API logt in als Printer.
        $orderLog->user_id = OrderLog::currentUserId();
        $orderLog->tag = 'order.changed-fulfillment-status-to-' . $newStatus;
        $orderLog->note = $note;
        $orderLog->is_system = $orderLog->user_id === null;
        $orderLog->save();

        // Trigger order-opvolg-flows op elke fulfillment-status-wijziging. De
        // listener filtert op flows die expliciet voor deze nieuwe status
        // geconfigureerd zijn (trigger_status). Inschrijvingen worden
        // bijgehouden in dashed__order_flow_enrollments zodat meerdere flows
        // tegelijk voor dezelfde order kunnen lopen.
        OrderFulfillmentStatusChangedEvent::dispatch($this, $oldStatus, $newStatus);

        if ($this->isPaidFor()) {
            $mailableMap = [
                'unhandled' => FulfillmentStatusUnhandledMail::class,
                'handled' => FulfillmentStatusHandledMail::class,
                'in_treatment' => FulfillmentStatusInTreatmentMail::class,
                'packed' => FulfillmentStatusPackedMail::class,
                'ready_for_pickup' => FulfillmentStatusReadyForPickupMail::class,
                'shipped' => FulfillmentStatusShippedMail::class,
            ];

            $key = $this->fulfillment_status;
            $mailable = $mailableMap[$key] ?? null;

            if ($mailable && $this->email && Customsetting::get("fulfillment_status_{$key}_enabled", null, false, $this->locale)) {
                try {
                    Mail::to($this->email)->send(new $mailable($this));
                } catch (Exception $e) {
                    OrderLog::createLog(orderId: $this->id, tag: "order.fulfillment-status-update-to-{$key}.mail.not-send");
                }
            }
        }
    }

    public function markAsPaid()
    {
        $this->alignCreatedAtToFirstPayment();

        // Verkochte cadeaubonnen waarmee deze order (deels) betaald is: de
        // reservering wordt verbruik. Idempotent, dus ook veilig vanuit
        // partially_paid of waiting_for_confirmation.
        GiftcardLedger::commit($this);

        if ($this->status == 'waiting_for_confirmation' || $this->status == 'partially_paid') {
            $this->status = 'paid';
            $this->save();

            OrderLog::createLog(orderId: $this->id, tag: 'order.marked-as-paid');
        } else {
            $this->status = 'paid';
            $this->save();

            if (auth()->check() && auth()->user()->id != $this->user_id) {
                OrderLog::createLog(orderId: $this->id, tag: 'order.marked-as-paid');
            } else {
                //                OrderLog::createLog(orderId: $this->id, note: 'Marked as paid from url ' . url()->current(), isDebugLog: true);

                OrderLog::createLog(orderId: $this->id, tag: 'order.paid');
            }

            // Invoice rendering loopt nu binnen SendInvoiceJob zelf; dat
            // houdt zowel de POS-bezetting als de webshop checkout snel.
            SendInvoiceJob::dispatch($this, auth()->check() ? auth()->user() : null);
            //            OrderLog::createLog(orderId: $this->id, note: 'Invoice created', isDebugLog: true);

            //            OrderLog::createLog(orderId: $this->id, note: 'Deducting stock', isDebugLog: true);
            $this->deductStock();
            //            OrderLog::createLog(orderId: $this->id, note: 'Stock deducted', isDebugLog: true);
            //            OrderLog::createLog(orderId: $this->id, note: 'Discount deducted', isDebugLog: true);
            $this->deductDiscount();
            //            OrderLog::createLog(orderId: $this->id, note: 'Deducted discount', isDebugLog: true);

            SendAutomaticFulfillmentProductsJob::dispatch($this);

            //            OrderLog::createLog(orderId: $this->id, note: 'Mark as paid event dispatch start', isDebugLog: true);
            OrderMarkedAsPaidEvent::dispatch($this);
            //            OrderLog::createLog(orderId: $this->id, note: 'Mark as paid event dispatch end', isDebugLog: true);

            // Delete linked cart from database
            if ($this->cart_id && $this->cart) {
                $this->cart->items()->delete();
                $this->cart->delete();
            }
            cartHelper()->emptyCart();

            SendGAEcommerceHitJob::dispatch($this);
        }

        \Dashed\DashedEcommerceCore\Services\OnAccount\OnAccountOrderPlacer::settle($this);

        $this->updateOrderProductsProductInformation();
    }

    public function markAsPartiallyPaid()
    {
        if ($this->status == 'partially_paid') {
            return;
        }

        $this->alignCreatedAtToFirstPayment();

        // Vanuit waiting_for_confirmation zijn voorraad, korting, het
        // betaald-event en de winkelwagen al afgehandeld. Nog een keer
        // afboeken gebeurde bij elke deelbetaling op een order op rekening
        // of een overboeking die in delen binnenkwam.
        $alreadyConfirmed = $this->status === 'waiting_for_confirmation';

        $this->status = 'partially_paid';
        $this->save();

        OrderLog::createLog(orderId: $this->id, tag: 'order.partially_paid');

        // Invoice rendering loopt nu binnen SendInvoiceJob zelf.
        SendInvoiceJob::dispatch($this, auth()->check() ? auth()->user() : null);

        if (! $alreadyConfirmed) {
            $this->deductStock();
            $this->deductDiscount();

            OrderMarkedAsPaidEvent::dispatch($this);

            if ($this->cart_id && $this->cart) {
                $this->cart->items()->delete();
                $this->cart->delete();
            }
            cartHelper()->emptyCart();

            $this->sendGAEcommerceHit();
        }

        $this->updateOrderProductsProductInformation();
    }

    public function markAsWaitingForConfirmation()
    {
        $this->alignCreatedAtToFirstPayment();

        $this->status = 'waiting_for_confirmation';
        $this->save();

        OrderLog::createLog(orderId: $this->id, tag: 'order.waiting_for_confirmation');

        $this->generateInvoiceId();

        $this->createInvoice();

        SendInvoiceJob::dispatch($this, auth()->check() ? auth()->user() : null);

        $this->deductStock();
        $this->deductDiscount();
        OrderMarkedAsPaidEvent::dispatch($this);

        if ($this->cart_id && $this->cart) {
            $this->cart->items()->delete();
            $this->cart->delete();
        }
        cartHelper()->emptyCart();

        $this->sendGAEcommerceHit();
        $this->updateOrderProductsProductInformation();
    }

    /**
     * $refillDiscount uit zetten laat de kortingstellers (stock, stock_used en
     * bij een cadeaubon discount_amount/reserved_amount) met rust. Nodig
     * wanneer de annulering geen echte annulering is maar een verplaatsing:
     * bij OrderModificationService::replaceWithNewOrder() erft de vervangende
     * order dezelfde kortingscode, dus de code blijft gewoon verbruikt en mag
     * niet eerst teruggegeven en daarna opnieuw afgeboekt worden.
     */
    public function markAsCancelled($sendMail = false, $refillStock = true, $refillDiscount = true)
    {
        if ($this->status == 'paid') {
            if ($refillStock) {
                $this->refillStock();
            }
            if ($refillDiscount) {
                $this->refillDiscount();
            }
        } else {
            if ($refillDiscount) {
                $this->refillGiftcard();

                // Onbetaald vervallen (ook een verlopen betaling): het
                // gereserveerde saldo van verkochte cadeaubonnen gaat terug.
                // Zonder refillDiscount is dit een wijziging: de vervanger
                // erft applied_gift_cards en de bonbetalingen, het saldo
                // blijft dus gereserveerd.
                GiftcardLedger::release($this);
            }
        }

        foreach ($this->orderPayments()->where('status', 'pending')->get() as $orderPayment) {
            $orderPayment->changeStatus('cancelled');
        }

        $this->status = 'cancelled';
        $this->changeFulfillmentStatus('handled');
        $this->save();

        OrderLog::createLog(orderId: $this->id, tag: app()->runningInConsole() ? 'order.system.cancelled' : 'order.cancelled');

        if ($sendMail) {
            if (app()->runningInConsole()) {
                try {
                    Mail::to($this->email)->send(new OrderCancelledMail($this));
                } catch (Exception $e) {
                    OrderLog::createLog(orderId: $this->id, tag: 'order.system.cancelled.mail.send.failed', note: 'Error: '.$e->getMessage());
                }
            } else {
                try {
                    Mail::to($this->email)->send(new OrderCancelledMail($this));
                } catch (Exception $e) {
                    OrderLog::createLog(orderId: $this->id, tag: 'order.cancelled.mail.send.failed', note: 'Error: '.$e->getMessage());
                }
            }
        }

        OrderCancelledEvent::dispatch($this);

        $this->updateOrderProductsProductInformation();
    }

    /**
     * $sendAdminEmail en $refillGiftcard staan standaard op het bestaande
     * gedrag (altijd melden, cadeaubon altijd terugstorten) zodat het gewone
     * annuleerscherm ongewijzigd blijft. Ze bestaan voor
     * OrderModificationService::replaceWithNewOrder(): daar is de creditorder
     * geen annulering maar een tegenboeking bij een wijziging. De beheerder
     * hoeft dan geen annuleringsmail te krijgen, en de cadeaubon mag niet
     * teruggestort worden omdat de vervangende order dezelfde kortingscode
     * erft en het bedrag dus verbruikt blijft.
     * $freeShippingReversalAmount (incl. btw) zet een positieve verzendregel op de creditorder,
     * voor een deelretour waarbij de rest onder de gratis-verzendingdrempel zakt.
     * $refundSoldGiftcards zet het bonbedrag van verkochte cadeaubonnen
     * (applied_gift_cards) terug op de bon, met een bonbetaling op de
     * creditorder; alleen de rest wordt als geld terugbetaald. Dit staat los
     * van $refillGiftcard (promobonnen via discount_code_id). Uit bij een
     * orderwijziging: daar neemt de vervanger de bonbetaling over.
     */
    public function markAsCancelledWithCredit($sendCustomerEmail, $productsMustBeReturned, $restock, $refundDiscountCosts, $extraOrderLineName, $extraOrderLinePrice, $chosenOrderProducts, $fulfillmentStatus, $paymentMethodId, $sendAdminEmail = true, $refillGiftcard = true, $freeShippingReversalAmount = null, $refundSoldGiftcards = true, $voidSoldGiftcards = true)
    {
        $newOrder = $this->replicate();
        $newOrder->invoice_id = 'RETURN';
        $newOrder->total = 0;
        $newOrder->subtotal = 0;
        $newOrder->btw = 0;
        $newOrder->discount = 0;
        $newOrder->status = 'return';
        $newOrder->fulfillment_status = 'waiting_for_return';
        $newOrder->credit_for_order_id = $this->id;
        // replicate() neemt de rekeningvelden mee; een creditorder is geen vordering.
        $newOrder->payment_due_at = null;
        $newOrder->payment_reminders_paused_at = null;
        if ($productsMustBeReturned) {
            $newOrder->retour_status = 'waiting_for_return';
        } else {
            $newOrder->retour_status = 'handled';
        }
        $newOrder->save();

        if (app()->runningInConsole()) {
            OrderLog::createLog(orderId: $newOrder->id, tag: 'order.system.cancelled');
        } else {
            OrderLog::createLog(orderId: $newOrder->id, tag: 'order.cancelled');
        }

        $calculateInclusiveTax = Customsetting::get('taxes_prices_include_taxes');

        $discountToGet = $this->discount;
        $discountToSave = 0;

        $vatPercentagesForOrder = [];
        // Gecrediteerde productomzet per tarief: de basis voor de verdeling van
        // verzendkosten-btw (zie ShippingVat).
        $creditedAmountPerRate = [];
        $originalAmountPerRate = ShippingVat::amountPerRateFromOrderProducts($this->orderProducts()->get());

        foreach ($chosenOrderProducts as $chosenOrderProduct) {
            if ($chosenOrderProduct['refundQuantity'] > 0) {
                $orderProduct = new OrderProduct();
                $orderProduct->quantity = 0 - $chosenOrderProduct['refundQuantity'];
                $orderProduct->product_id = $chosenOrderProduct['product_id'];
                $orderProduct->name = $chosenOrderProduct['name'];
                $orderProduct->price = 0 - (($chosenOrderProduct['price'] / $chosenOrderProduct['quantity']) * $chosenOrderProduct['refundQuantity']);
                $orderProduct->discount = 0 - $chosenOrderProduct['discount'];
                $orderProduct->product_extras = $chosenOrderProduct['product_extras'];
                $orderProduct->sku = $chosenOrderProduct['sku'];
                $orderProduct->vat_rate = $chosenOrderProduct['vat_rate'];
                $orderProduct->order_id = $newOrder->id;
                $orderProduct->save();

                $discountToGet -= $chosenOrderProduct['discount'];
                $discountToSave += $chosenOrderProduct['discount'];

                $price = $orderProduct->price;

                $newOrder->total += $price;

                if ($orderProduct->sku === 'shipping_costs' && $this->usesCurrentVatCalculation()) {
                    // Verzendkosten volgen de omzet per tarief van de
                    // oorspronkelijke order, net als bij het afrekenen. Een order
                    // van vóór die regels crediteert tegen het tarief op de regel.
                    $taxPerRate = ShippingVat::split((float) $price, $originalAmountPerRate, (bool) $calculateInclusiveTax);
                } else {
                    $rateKey = OssVat::rateKey((float) $orderProduct->vat_rate);
                    $taxPerRate = [$rateKey => $calculateInclusiveTax
                        ? $price / (100 + $orderProduct->vat_rate) * $orderProduct->vat_rate
                        : $price / 100 * $orderProduct->vat_rate];

                    if ($orderProduct->sku !== 'payment_costs') {
                        $creditedAmountPerRate[$rateKey] = ($creditedAmountPerRate[$rateKey] ?? 0) + abs((float) $price);
                    }
                }

                foreach ($taxPerRate as $vatRate => $taxPrice) {
                    $newOrder->btw += $taxPrice;
                    // round() i.p.v. number_format(): dat gaf vanaf 1000 een
                    // string met duizendtalscheiding die niet op te tellen is.
                    $vatPercentagesForOrder[$vatRate] = ($vatPercentagesForOrder[$vatRate] ?? 0) + round($taxPrice, 2);
                }
            }
        }

        if ($extraOrderLineName || $extraOrderLinePrice > 0) {
            $orderProduct = new OrderProduct();
            $orderProduct->quantity = 1;
            $orderProduct->product_id = null;
            $orderProduct->name = $extraOrderLineName ?: 'Extra';
            $orderProduct->price = 0 - $extraOrderLinePrice;
            $orderProduct->discount = 0;
            $orderProduct->order_id = $newOrder->id;
            $orderProduct->sku = Str::slug($orderProduct->name);
            $orderProduct->vat_rate = 21;
            $orderProduct->save();

            $price = $orderProduct->price;

            $newOrder->total += $price;

            if ($calculateInclusiveTax) {
                $taxPrice = $price / 121 * 21;
            } else {
                $taxPrice = $price / 100 * 21;
            }

            $newOrder->btw += $taxPrice;

            $vatRate = '21'; // Hardcoded BTW percentage
            $vatPercentagesForOrder[$vatRate] = ($vatPercentagesForOrder[$vatRate] ?? 0) + round($taxPrice, 2);
        }

        if ($freeShippingReversalAmount !== null && round((float) $freeShippingReversalAmount, 2) > 0) {
            // Positieve regel op een negatieve order: het creditbedrag daalt
            // met de verzendkosten die de klant alsnog verschuldigd is.
            $orderProduct = new OrderProduct();
            $orderProduct->quantity = 1;
            $orderProduct->product_id = null;
            $orderProduct->name = Translation::get('free-shipping-reversal-line', 'returns', 'Verzendkosten (bestelling onder gratis verzending)');
            $orderProduct->price = round((float) $freeShippingReversalAmount, 2);
            $orderProduct->discount = 0;
            $orderProduct->order_id = $newOrder->id;
            $orderProduct->sku = \Dashed\DashedEcommerceCore\Services\OrderReturn\FreeShippingReversal::SKU;
            // Verzendkosten: de btw volgt de omzet per tarief van de gecrediteerde
            // regels (zie ShippingVat), zodat OSS en gemengde tarieven kloppen.
            // Zonder gecrediteerde productregels valt hij terug op de hele order.
            // Het tarief op de regel is het gemiddelde, alleen ter informatie;
            // een creditorderregel houdt een meegegeven tarief in de hook.
            $reversalVatPerRate = ShippingVat::split(
                (float) $orderProduct->price,
                $creditedAmountPerRate ?: $originalAmountPerRate,
                (bool) $calculateInclusiveTax,
                OssVat::rateForOrder($this, (float) ShippingVat::FALLBACK_RATE)
            );
            $orderProduct->vat_rate = ShippingVat::effectiveRate((float) $orderProduct->price, $reversalVatPerRate, (bool) $calculateInclusiveTax);
            $orderProduct->btw = round(array_sum($reversalVatPerRate), 2);
            $orderProduct->save();

            $newOrder->total += $orderProduct->price;

            foreach ($reversalVatPerRate as $vatRate => $taxPrice) {
                $newOrder->btw += $taxPrice;
                $vatPercentagesForOrder[$vatRate] = ($vatPercentagesForOrder[$vatRate] ?? 0) + $taxPrice;
            }
        }

        $newOrder->subtotal = $newOrder->total;

        if ($refundDiscountCosts && $discountToGet > 0.00) {
            // De korting op orderniveau haalde 21% btw van de order af (zie
            // OrderVat); de creditorder draait precies dat bedrag terug, op
            // hetzelfde tarief. Een verkochte cadeaubon is betaalmiddel en
            // raakte de btw niet, dus dan ook geen btw-correctie.
            if ($this->discountCode?->isSoldGiftcard()) {
                // Betaalmiddel: geen btw-correctie.
            } elseif ($this->usesCurrentVatCalculation()) {
                $discountRate = OrderVat::orderDiscountRate($this);
                $discountVat = DiscountCode::amountDiscountVat((float) $discountToGet, $discountRate);
                $discountRateKey = OssVat::rateKey($discountRate);

                $newOrder->btw += $discountVat;
                $vatPercentagesForOrder[$discountRateKey] = ($vatPercentagesForOrder[$discountRateKey] ?? 0) + round($discountVat, 2);
            } else {
                // Een order van vóór de huidige regels drukte de korting naar
                // verhouding van de omzet per tarief; de creditorder draait dat
                // op dezelfde manier terug.
                $revenue = array_filter($originalAmountPerRate, fn ($amount) => $amount > 0);
                $revenueTotal = array_sum($revenue);

                foreach ($revenue as $rateKey => $amount) {
                    $rate = (float) $rateKey;
                    if ($rate <= 0 || $revenueTotal <= 0) {
                        continue;
                    }

                    $share = $discountToGet * ($amount / $revenueTotal);
                    $discountVat = $calculateInclusiveTax ? $share / (100 + $rate) * $rate : $share / 100 * $rate;

                    $newOrder->btw += $discountVat;
                    $vatPercentagesForOrder[$rateKey] = ($vatPercentagesForOrder[$rateKey] ?? 0) + round($discountVat, 2);
                }
            }

            $newOrder->total += $discountToGet;
            $discountToSave += $discountToGet;
        }

        $newOrder->discount = 0 - $discountToSave;
        $newOrder->vat_percentages = array_map(fn ($amount) => round((float) $amount, 2), $vatPercentagesForOrder);
        // Btw-totaal = som van de afgeronde bedragen per tarief.
        $newOrder->btw = round(array_sum($newOrder->vat_percentages), 2);

        $newOrder->save();
        $newOrder->refresh();
        if ($refillGiftcard) {
            $this->refillGiftcardFromPaidOrder();
        }

        // Gekochte cadeaubonnen die gecrediteerd worden, vervallen. Niet bij
        // een orderwijziging: daar neemt de vervanger de bonnen over.
        if ($voidSoldGiftcards) {
            foreach ($chosenOrderProducts as $chosenOrderProduct) {
                $quantity = (int) ($chosenOrderProduct['refundQuantity'] ?? 0);
                $lineId = (int) ($chosenOrderProduct['id'] ?? 0);

                if ($quantity > 0 && $lineId) {
                    GiftcardIssuer::voidForLine($this, $lineId, $quantity);
                }
            }
        }

        // Een open bedrag op een order op rekening wordt verrekend met de
        // creditorder in plaats van terugbetaald: de klant heeft het geld
        // nooit betaald. $settled is 0 voor een gewone order, dus
        // $refundAmount is dan gelijk aan het oude $newOrder->total en
        // verandert er niets aan bestaand gedrag.
        $settled = \Dashed\DashedEcommerceCore\Services\OnAccount\OnAccountSettlement::applyCredit($this, $newOrder);
        $refundAmount = round((float) $newOrder->total + $settled, 2);

        // Verkochte cadeaubonnen: het bonbedrag gaat eerst terug op de bon
        // (nooit meer dan ervan betaald is), alleen de rest wordt geld.
        $giftcardRefunded = 0.0;
        if ($refundSoldGiftcards && $refundAmount < 0) {
            $giftcardRefunded = $this->refundSoldGiftcardsTo($newOrder, abs($refundAmount));
            $refundAmount = round($refundAmount + $giftcardRefunded, 2);
        }

        // Alleen overslaan als de verrekening of de bon het hele restant al
        // dekte; in elk ander geval (ook een gewone order met $refundAmount
        // 0) blijft het oude gedrag staan: een terugbetaling aanmaken zodra
        // er een betaalmethode gekozen is.
        $coveredElsewhere = ($settled > 0 || $giftcardRefunded > 0) && $refundAmount == 0.0;
        if ($paymentMethodId && ! $coveredElsewhere) {
            $newOrderPayment = $newOrder->orderPayments()->create([
                'payment_method_id' => $paymentMethodId,
                'payment_method' => PaymentMethod::find($paymentMethodId)->name,
                'amount' => $refundAmount,
                'psp' => 'own',
            ]);
            $newOrderPayment->psp = 'own';
            $newOrderPayment->save();
            $newOrderPayment->changeStatus('paid');
        }

        $newOrder->createInvoice();

        if ($sendCustomerEmail) {
            try {
                Mail::to($this->email)->send(new OrderCancelledWithCreditMail($newOrder));
            } catch (Exception $e) {
                OrderLog::createLog(
                    orderId: $newOrder->id,
                    tag: app()->runningInConsole() ? 'order.system.cancelled.mail.send.failed' : 'order.cancelled.mail.send.failed',
                    note: 'Error: '.$e->getMessage(),
                );
            }
            $newOrder->invoice_send_to_customer = 1;
            $newOrder->save();
        }

        // Always send the invoice to admins
        if ($sendAdminEmail) {
            try {
                //                foreach (Mails::getAdminNotificationEmails() as $notificationInvoiceEmail) {
                AdminNotifier::send(new AdminOrderCancelledMail($newOrder), Mails::getAdminNotificationEmails());
                //                }
            } catch (Exception $e) {
            }
        }

        if ($restock) {
            $newOrder->refillStock(false);
        }

        $this->changeFulfillmentStatus($fulfillmentStatus);

        $this->updateOrderProductsProductInformation();

        // Ook bij annuleren-met-credit een annuleringsmelding sturen (zelfde event
        // als de gewone annulering). De abandoned-cart-listener no-opt op betaalde
        // orders, dus dit triggert alleen de push.
        OrderCancelledEvent::dispatch($this);

        return $newOrder;
    }

    public function sendGAEcommerceHit()
    {
        if ($this->ga_user_id && ! $this->ga_commerce_hit_send && app()->isProduction() && Customsetting::get('google_analytics_id')) {
            if (! Customsetting::get('google_tagmanager_id')) {
                $data = [
                    'v' => 1,
                    'tid' => Customsetting::get('google_analytics_id'),
                    'cid' => $this->ga_user_id,
                    't' => 'event',
                ];

                $data['ti'] = $this->invoice_id;
                $data['ta'] = url('/');
                $data['tr'] = $this->total;
                $data['tt'] = $this->btw;
                $data['cu'] = 'EUR';
                $data['pa'] = 'purchase';
                $url = 'https://www.google-analytics.com/collect';
                $content = http_build_query($data);
                $content = utf8_encode($content);
                $user_agent = urlencode($_SERVER['HTTP_USER_AGENT']);

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-type: application/x-www-form-urlencoded']);
                curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
                curl_exec($ch);
                curl_close($ch);
            }

            $this->ga_commerce_hit_send = 1;
            $this->save();
        }
    }

    /**
     * Facturen en pakbonnen staan prive op de schijf en de downloadroute eist
     * een handtekening (of een ingelogde eigenaar of beheerder, zie
     * InvoiceAccess). De link is daarom altijd ondertekend, zonder vervaldatum:
     * hij staat in de bevestigingsmail en moet daar blijven werken.
     */
    public function downloadInvoiceUrl(): ?string
    {
        if (Storage::disk('dashed')->exists($this->invoicePath())) {
            return $this->onOrderOrigin(fn () => URL::signedRoute('dashed.frontend.download-invoice', ['orderHash' => $this->hash]));
        }

        $this->createInvoice();

        if (Storage::disk('dashed')->exists($this->invoicePath())) {
            return $this->onOrderOrigin(fn () => URL::signedRoute('dashed.frontend.download-invoice', ['orderHash' => $this->hash]));
        }

        return null;
    }

    public function downloadPackingslipUrl(): ?string
    {
        if (Storage::disk('dashed')->exists($this->packingSlipPath())) {
            return $this->onOrderOrigin(fn () => URL::signedRoute('dashed.frontend.download-packing-slip', ['orderHash' => $this->hash]));
        }

        $this->createPackingSlip();

        if (Storage::disk('dashed')->exists($this->packingSlipPath())) {
            return $this->onOrderOrigin(fn () => URL::signedRoute('dashed.frontend.download-packing-slip', ['orderHash' => $this->hash]));
        }

        return null;
    }

    public function invoicePath(): ?string
    {
        return '/dashed/invoices/invoice-'.($this->invoice_id ?: $this->id).'-'.$this->hash.'.pdf';
    }

    /**
     * Links naar de klant (factuur, betaallink, bedankpagina) horen op het
     * domein waar de bestelling thuishoort. Zonder eigen domeinen voor de
     * site verandert er niets.
     */
    protected function onOrderOrigin(callable $callback): mixed
    {
        return \Dashed\DashedCore\Classes\Sites::withOrderOrigin($this->site_id, $this->locale, $callback);
    }

    public function paymentUrl(): string
    {
        return $this->onOrderOrigin(fn () => route('dashed.frontend.remainder-payment', $this->hash));
    }

    public function packingSlipPath(): ?string
    {
        return 'dashed/packing-slips/packing-slip-'.($this->invoice_id ?: $this->id).'-'.$this->hash.'.pdf';
    }

    public function getUrl()
    {
        $completeUrl = $this->onOrderOrigin(fn () => url(ShoppingCart::getCompleteUrl()));

        return $completeUrl.'?orderId='.$this->hash.'&paymentId='.($this->orderPayments()->count() ? $this->orderPayments()->latest()->first()->hash : '');
    }

    public function fulfillmentStatus()
    {
        if (! $this->credit_for_order_id) {
            if ($this->fulfillment_status == 'unhandled') {
                return [
                    'status' => Orders::getFulfillmentStatusses()[$this->fulfillment_status] ?? '',
                    'color' => 'danger',
                ];
            } else {
                return [
                    'status' => Orders::getFulfillmentStatusses()[$this->fulfillment_status] ?? '',
                    'color' => 'success',
                ];
            }
        } else {
            if ($this->retour_status == 'unhandled') {
                return [
                    'status' => $this->retourStatus(),
                    'color' => 'danger',
                ];
            } else {
                return [
                    'status' => $this->retourStatus(),
                    'color' => 'success',
                ];
            }
        }
        //        return Orders::getFulfillmentStatusses()[$this->fulfillment_status]['name'] ?? '';
    }

    public function orderStatus()
    {
        if ($this->isConcept()) {
            return [
                'status' => 'Concept',
                'color' => 'gray',
            ];
        }

        if ($this->status == 'pending') {
            return [
                'status' => 'Lopende aankoop',
                'color' => 'primary',
            ];
        } elseif ($this->status == 'cancelled') {
            return [
                'status' => 'Geannuleerd',
                'color' => 'danger',
            ];
        } elseif ($this->status == 'waiting_for_confirmation') {
            return [
                'status' => 'Wachten op betaling',
                'color' => 'purple',
            ];
        } elseif ($this->status == 'return') {
            return [
                'status' => 'Retour',
                'color' => 'warning',
            ];
        } elseif ($this->status == 'partially_paid') {
            return [
                'status' => 'Gedeeltelijk betaald',
                'color' => 'warning',
            ];
        } else {
            return [
                'status' => 'Betaald',
                'color' => 'success',
            ];
        }
    }

    public function retourStatus()
    {
        if ($this->retour_status == 'unhandled') {
            return 'Niet afgehandeld';
        } elseif ($this->retour_status == 'handled') {
            return 'Afgehandeld';
        } elseif ($this->retour_status == 'received') {
            return 'Ontvangen';
        } elseif ($this->retour_status == 'shipped') {
            return 'Verzonden';
        } elseif ($this->retour_status == 'waiting_for_return') {
            return 'Wachten op retour';
        } elseif ($this->retour_status == 'returned') {
            return 'Geretourneerd';
        } elseif ($this->retour_status == 'partially_returned') {
            return 'Deels geretourneerd';
        }
    }

    public function eligibleForFulfillmentProvider(string $provider): bool
    {
        return (bool) $this->orderProducts()->whereHas('product', function ($query) use ($provider) {
            $query->where('fulfillment_provider', $provider);
        })->count();
    }

    public function printReceipt($isCopy = false, ?string $channel = null)
    {
        $store_name = Customsetting::get('site_name');
        $store_address = Customsetting::get('company_street').' '.Customsetting::get('company_street_number').', '.Customsetting::get('company_postal_code').' '.Customsetting::get('company_city');
        $store_phone = Customsetting::get('company_phone_number');
        $store_email = Customsetting::get('site_to_email');
        $store_website = url('/');

        // Init printer
        $printer = new ReceiptPrinter();
        $printer->init(
            Customsetting::get('receipt_printer_connector_type', $this->site_id),
            Customsetting::get('receipt_printer_connector_descriptor', $this->site_id)
        );

        $printer->setStore($store_name, $store_address, $store_phone, $store_email, $store_website);
        $printer->setOrder($this);
        $printer->setQRcode('order-'.$this->id);
        $printer->setLogo(public_path('/receipts/logo/logo.png'));
        $printer->printReceipt($isCopy);

        $this->logDirectPrint($isCopy ? 'Kassabon (kopie)' : 'Kassabon', Customsetting::get('receipt_printer_connector_descriptor', $this->site_id), $channel ?? PrintJob::CHANNEL_POS);
    }

    /**
     * Orderlog voor een document dat direct (zonder printwachtrij) naar een
     * printer is gestuurd. Mag het printen nooit laten mislukken.
     */
    protected function logDirectPrint(string $document, ?string $printer, ?string $channel = null): void
    {
        if (! $this->id) {
            return;
        }

        $channel ??= PrintJob::detectChannel();

        rescue(fn () => OrderLog::createLog(
            orderId: $this->id,
            tag: 'order.print.queued',
            note: OrderLog::printNote($document, $printer ?: null, PrintJob::channelLabel($channel)),
            isSystem: $channel === PrintJob::CHANNEL_AUTOMATIC ? true : null,
        ), report: true);
    }

    /**
     * De btw die in de korting van deze order zit.
     *
     * Een regelkorting (procentuele code) gaat van de regel af en draagt dus
     * het tarief van die regel. Wat er dan nog van `discount` over is, is een
     * korting op orderniveau (vast bedrag, promobon, handmatig) en die draagt
     * 21% (zie OrderVat); een verkochte cadeaubon is betaalmiddel en draagt
     * geen btw. Een order van vóór die regels verdeelt de korting naar
     * verhouding van de omzet, zoals toen ook de btw is berekend.
     *
     * Voorheen kwam hier door een rekenfout de volledige btw van de order uit,
     * waardoor de bruto omzet in de financiële rapportage te laag was.
     */
    public function getDiscountTaxAttribute()
    {
        $discount = (float) $this->discount;

        if ($discount <= 0.00) {
            return 0.00;
        }

        $inclusive = (bool) Customsetting::get('taxes_prices_include_taxes');
        $lineDiscount = 0.0;
        $lineDiscountTax = 0.0;

        foreach ($this->orderProducts as $orderProduct) {
            $lineAmount = (float) ($orderProduct->discount ?? 0);
            $rate = (float) ($orderProduct->vat_rate ?? 0);

            if ($lineAmount <= 0) {
                continue;
            }

            $lineDiscount += $lineAmount;
            $lineDiscountTax += $inclusive
                ? $lineAmount / (100 + $rate) * $rate
                : $lineAmount / 100 * $rate;
        }

        $orderLevelDiscount = $this->discountCode?->isSoldGiftcard() ? 0.0 : max(0.0, $discount - $lineDiscount);

        if ($this->usesCurrentVatCalculation()) {
            return round($lineDiscountTax + DiscountCode::amountDiscountVat($orderLevelDiscount, OrderVat::orderDiscountRate($this)), 2);
        }

        // Een order van vóór de huidige regels drukte de korting naar
        // verhouding van de omzet per tarief.
        $revenue = array_filter(ShippingVat::amountPerRateFromOrderProducts($this->orderProducts), fn ($amount) => $amount > 0);
        $revenueTotal = array_sum($revenue);
        $orderLevelTax = 0.0;

        foreach ($revenue as $rateKey => $amount) {
            $rate = (float) $rateKey;
            if ($rate <= 0 || $revenueTotal <= 0) {
                continue;
            }

            $share = $orderLevelDiscount * ($amount / $revenueTotal);
            $orderLevelTax += $inclusive ? $share / (100 + $rate) * $rate : $share / 100 * $rate;
        }

        return round($lineDiscountTax + $orderLevelTax, 2);
    }

    public function getDiscountWithoutTaxAttribute()
    {
        return $this->discount - $this->discountTax;
    }

    /**
     * $mailCustomer laat de aanroeper de track & trace-mail forceren of
     * onderdrukken. Null (de integraties die een label aanmaken) laat de
     * instelling track_and_trace_mail_enabled beslissen.
     */
    public function addTrackAndTrace(?string $supplier = null, ?string $deliveryCompany = null, ?string $code = null, ?string $url = null, ?string $expectedDeliveryDate = null, ?bool $mailCustomer = null): void
    {
        if (! $this->trackAndTraces()->where('supplier', $supplier)->where('delivery_company', $deliveryCompany)->where('code', $code)->exists()) {
            $trackAndTrace = $this->trackAndTraces()->make([
                'supplier' => $supplier,
                'delivery_company' => $deliveryCompany,
                'code' => $code,
                'url' => $url,
                'expected_delivery_date' => $expectedDeliveryDate,
            ]);
            $trackAndTrace->mailCustomer = $mailCustomer;
            $trackAndTrace->save();
        }
    }

    public function customOrderFields(bool $onlyOnInvoice = false): array
    {
        $customOrderFields = [];

        foreach (ecommerce()->builder('customOrderFields') as $key => $field) {
            $key = str($key)->snake()->toString();

            if ($this->$key && (! $onlyOnInvoice || ($onlyOnInvoice && ($field['showOnInvoice'] ?? false)))) {
                $customOrderFields[$field['label']] = $this->$key;
            }
        }

        return $customOrderFields;
    }

    public function fulfillmentCompanies(): array
    {
        $fulfillmentCompanies = [];

        foreach ($this->orderProducts as $orderProduct) {
            if ($orderProduct && $orderProduct->fulfillment_provider) {
                if ($orderProduct->product->fulfillmentCompany) {
                    $fulfillmentCompanies[$orderProduct->fulfillmentCompany->id] = $orderProduct->fulfillmentCompany->name;
                } else {
                    $fulfillmentCompanies[$orderProduct->fulfillment_provider] = $orderProduct->fulfillment_provider;
                }
            }
        }

        return $fulfillmentCompanies;
    }

    public function sendAutomaticFulfillmentProducts(): void
    {
        foreach (FulfillmentCompany::where('process_automatically', true)->get() as $fulfillmentCompany) {
            $orderProducts = $this->orderProducts()->where('fulfillment_provider', $fulfillmentCompany->id)->get()->toArray();
            $fulfillmentCompany->sendOrder($this, $orderProducts);
        }
    }

    public function printInvoice(): void
    {
        $printerName = Customsetting::get('invoice_printer_connector_descriptor');

        if ($printerName) {
            $this->createInvoice();

            $pdfPath = 'files-to-download/'.Str::random(40).'.pdf';

            $content = Storage::disk('dashed')->get($this->invoicePath());
            Storage::disk('public')->put($pdfPath, $content);

            Printing::print($printerName, Storage::disk('public')->path($pdfPath));

            // delete() verwacht een relatief pad; met het absolute pad werd nooit iets
            // verwijderd en bleef de factuur-PDF met klantgegevens publiek staan.
            Storage::disk('public')->delete($pdfPath);

            $this->logDirectPrint('Factuur', $printerName);
        }
    }

    public function printPackingSlip(): void
    {
        $printerName = Customsetting::get('packing_slip_printer_connector_descriptor');
        if ($printerName) {
            $this->createPackingSlip();

            $pdfPath = 'files-to-download/'.Str::random(40).'.pdf';

            $content = Storage::disk('dashed')->get($this->packingSlipPath());
            Storage::disk('public')->put($pdfPath, $content);

            Printing::print($printerName, Storage::disk('public')->path($pdfPath));

            // Zie printInvoice(): verwijderen met het relatieve pad zodat de PDF niet publiek blijft staan.
            Storage::disk('public')->delete($pdfPath);

            $this->logDirectPrint('Pakbon', $printerName);
        }
    }

    public function getCountryCodeAttribute(): ?string
    {
        return Countries::getCountryIsoCode($this->country) ?: 'NL';
    }

    public static function getMarketingFields(): array
    {
        return [
            'first_name' => 'Voornaam',
            'last_name' => 'Achternaam',
            'email' => 'E-mail',
            'phone' => 'Telefoonnummer',
            'city' => 'Plaats',
            'country' => 'Land',
            'postal_code' => 'Postcode',
            'street' => 'Straat',
            'street_number' => 'Huisnummer',
            'company_name' => 'Bedrijfsnaam',
        ];
    }
}
