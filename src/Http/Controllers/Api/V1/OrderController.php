<?php

declare(strict_types=1);

namespace Dashed\DashedEcommerceCore\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Database\Eloquent\Builder;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Classes\Orders;
use Dashed\DashedEcommerceCore\Models\OrderLog;
use Dashed\DashedEcommerceCore\Classes\ParcelType;
use Dashed\DashedEcommerceCore\Mail\OrderNoteMail;
use Dashed\DashedEcommerceCore\Models\ProcessedOperation;
use Dashed\DashedEcommerceCore\Support\Orders\UserPayload;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\Display;
use Dashed\DashedEcommerceCore\Support\Orders\OrderPresence;
use Dashed\DashedEcommerceCore\Classes\OrderTotalsCalculator;
use Dashed\DashedEcommerceCore\Support\Orders\OrderAssignment;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Dashed\DashedEcommerceCore\Classes\OrderModificationService;
use Dashed\DashedEcommerceCore\Http\Resources\Api\Mobile\OrderResource;
use Dashed\DashedEcommerceCore\Http\Resources\Api\Mobile\OrderSummaryResource;
use Dashed\DashedEcommerceCore\Services\Shipping\LabelProblems\LabelProblemFixer;
use Dashed\DashedEcommerceCore\Services\Shipping\LabelProblems\CarrierErrorParser;
use Dashed\DashedEcommerceCore\Services\Shipping\LabelProblems\LabelProblemDetector;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\Concerns\MapsCarrierLabelStatus;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Actions\SendPaymentLinkAction;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Actions\RegenerateInvoiceAction;

class OrderController extends Controller
{
    use MapsCarrierLabelStatus;

    private const CHANGEABLE_STATUSES = ['paid', 'partially_paid', 'cancelled', 'waiting_for_confirmation'];

    /**
     * Betaalstatus-opties — gelijk aan de Filament order-resource.
     */
    private const STATUS_OPTIONS = [
        'paid' => 'Betaald',
        'partially_paid' => 'Gedeeltelijk betaald',
        'waiting_for_confirmation' => 'Wachten op bevestiging',
        'pending' => 'Lopende aankoop',
        'concept' => 'Concept',
        'cancelled' => 'Geannuleerd',
        'return' => 'Retour',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        // orderProducts + toegewezen medewerker eager-loaden voor de inline
        // product-preview en de assignee-badge in de lijst.
        // Plus what ParcelType needs for the verzendvorm per row (no N+1).
        $query = Order::thisSite()->with(array_merge(
            ['orderProducts:id,order_id,product_id,name,quantity,sku,hidden_options', 'assignedUser'],
            ParcelType::eagerLoads(),
        ));
        // Bijbestellingen per rij (aantal + hoofdorder) zonder N+1.
        Display::eagerLoadForList($query);

        // Dashboard-shortcut: alleen onafgehandelde orders.
        if ($request->boolean('unhandled')) {
            $query->unhandled();
        }

        // Alleen prioriteit-orders (handmatige markering, zie ook Filament-filter).
        if ($request->boolean('priority')) {
            $query->where('is_priority', true);
        }

        // On hold: `on_hold=1` alleen on-hold-orders, `on_hold=0` juist zonder.
        if ($request->has('on_hold')) {
            $request->boolean('on_hold') ? $query->onHold() : $query->notOnHold();
        }

        // Toewijzing: aan mij (ingelogde gebruiker) of aan een specifieke
        // medewerker. `assigned_to_me` wint van een losse user-id.
        if ($request->boolean('assigned_to_me')) {
            $query->where('assigned_to_user_id', $request->user()->id);
        } elseif ($assignedTo = (int) $request->query('assigned_to_user_id')) {
            $query->where('assigned_to_user_id', $assignedTo);
        }

        if ($request->boolean('label_problem')) {
            LabelProblemDetector::applyScope($query);
        }

        // has_label_problem per rij: een exists-subquery per beschikbare vervoerder, geen N+1.
        foreach (LabelProblemDetector::carriers() as $carrier => $config) {
            if (class_exists($config['model']) && Order::hasDynamicRelation($config['relation'])) {
                $query->withExists([$config['relation'] . ' as lp_' . $carrier => fn ($l) => LabelProblemDetector::constrainToErrors($l)]);
            }
        }

        $this->applyArrayFilter($query, 'status', $request->query('status'));
        $this->applyFulfillmentFilter($query, $request->query('fulfillment_status'));
        $this->applyRetourFilter($query, $request->query('retour_status'));
        $this->applyArrayFilter($query, 'order_origin', $request->query('order_origin'));
        $this->applyArrayFilter($query, 'utm_source', $request->query('utm_source'));
        $this->applyArrayFilter($query, 'utm_medium', $request->query('utm_medium'));
        $this->applyArrayFilter($query, 'utm_campaign', $request->query('utm_campaign'));
        $this->applyArrayFilter($query, 'country', $request->query('country'));

        if ($startDate = $request->query('start_date')) {
            $query->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate = $request->query('end_date')) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        if ($search = trim((string) $request->query('search'))) {
            // Slimme zoek: splits op spaties; ELK woord moet ergens matchen (over
            // de kolommen), en ALLE woorden samen (AND). Zo vindt "Jan Jansen"
            // een order met voornaam Jan + achternaam Jansen (en omgekeerd).
            // Naast klant/order ook op adres/contact (verzend- én factuuradres),
            // zodat je een bestelling op straat/postcode/plaats/telefoon vindt.
            $columns = [
                'invoice_id', 'first_name', 'last_name', 'email', 'phone_number', 'company_name', 'btw_id',
                'street', 'house_nr', 'zip_code', 'city', 'country',
                'invoice_first_name', 'invoice_last_name',
                'invoice_street', 'invoice_house_nr', 'invoice_zip_code', 'invoice_city', 'invoice_country',
            ];
            $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [$search];

            $query->where(function (Builder $outer) use ($terms, $columns): void {
                foreach ($terms as $term) {
                    $outer->where(function (Builder $q) use ($term, $columns): void {
                        foreach ($columns as $column) {
                            $q->orWhere($column, 'like', "%{$term}%");
                        }
                        if (is_numeric($term)) {
                            $q->orWhere('id', (int) $term);
                        }
                        $q->orWhereHas('orderProducts', fn (Builder $pq) => $pq->where('name', 'like', "%{$term}%"));
                    });
                }
            });
        }

        $perPage = (int) config('dashed-mobile-api.default_page_size', 25);

        // Sortering: default nieuwste eerst. `sort=deadline` zet de orders die het
        // eerst geleverd/verzonden moeten worden bovenaan (effectieve deadline =
        // leverdatum, anders verzenddatum); orders zonder deadline komen achteraan.
        if ((string) $request->query('sort') === 'deadline') {
            $direction = strtolower((string) $request->query('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
            $effective = 'COALESCE(deliver_by_date, ship_by_date)';
            $query->orderByRaw("{$effective} IS NULL")
                ->orderByRaw("{$effective} {$direction}")
                ->orderByDesc('created_at');
        } else {
            $query->orderByDesc('created_at');
        }

        $orders = $query->paginate($perPage);
        $request->attributes->set('order_presence', OrderPresence::presenceForMany(
            $orders->getCollection()->pluck('id')->all(),
            $request->user()?->id,
        ));

        return OrderSummaryResource::collection($orders);
    }

    /**
     * Beschikbare filteropties (statisch + dynamisch per site), zodat de app de
     * filter-UI kan vullen — gelijk aan de Filament order-resource.
     */
    public function filterOptions(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'statuses' => $this->mapOptions(self::STATUS_OPTIONS),
                'fulfillment_statuses' => $this->mapOptions(Orders::getFulfillmentStatusses()),
                'retour_statuses' => $this->mapOptions(Orders::getReturnStatusses()),
                'order_origins' => $this->distinctOptions('order_origin'),
                'utm_sources' => $this->distinctOptions('utm_source'),
                'utm_mediums' => $this->distinctOptions('utm_medium'),
                'utm_campaigns' => $this->distinctOptions('utm_campaign'),
                'countries' => $this->distinctOptions('country'),
            ],
        ]);
    }

    public function show(int $order): OrderResource
    {
        return $this->detail(Order::thisSite()->findOrFail($order));
    }

    /** Laadt de relaties die de detail-resource nodig heeft. */
    private function detail(Order $model): OrderResource
    {
        return new OrderResource($model->fresh()->load(array_merge(
            ['orderProducts.product', 'orderProducts.productionReadyBy', 'orderPayments', 'trackAndTraces', 'assignedUser'],
            Display::detailRelations(),
            ParcelType::eagerLoads(),
        )));
    }

    /** Wijst de bestelling toe aan een medewerker (User), of maakt de toewijzing leeg. */
    public function assign(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $userId = $data['user_id'] ?? null;

        // Via OrderAssignment: zet assigned_at en schrijft de overname-/vrijgeeflog.
        if ($userId !== null) {
            OrderAssignment::takeOver($model, (int) $userId, $request->user()?->id);
        } else {
            OrderAssignment::release($model, $request->user()?->id);
        }

        return $this->detail($model);
    }

    /** Vrijgeven: niemand is meer eigenaar van de bestelling. */
    public function unassign(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);
        OrderAssignment::release($model, $request->user()?->id);

        return $this->detail($model);
    }

    /**
     * "Bekijkt nu": de app pingt zolang de bestelling open staat en krijgt
     * meteen terug wie er nog meer kijkt of mee bezig is (zonder de vrager).
     */
    public function presence(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        OrderPresence::ping((int) $model->id, (int) $request->user()->id);

        return response()->json(OrderPresence::presenceFor((int) $model->id, (int) $request->user()->id));
    }

    /** Wie kijkt mee en wie is ermee bezig, zonder de vrager. */
    public function showPresence(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        return response()->json(OrderPresence::presenceFor((int) $model->id, (int) $request->user()->id));
    }

    /** De app heeft de bestelling gesloten. */
    public function leavePresence(Request $request, int $order): Response
    {
        $model = Order::thisSite()->findOrFail($order);
        OrderPresence::leave((int) $model->id, (int) $request->user()->id);

        return response()->noContent();
    }

    /**
     * Koppelt de bestelling automatisch aan de ingelogde medewerker zodra die
     * er actief mee aan de slag gaat (fulfilmentstatus wijzigen, inpakken, of
     * een label/factuur aanmaken, printen of downloaden) terwijl er nog niemand
     * is toegewezen. Een bestaande toewijzing blijft ongemoeid, en zonder
     * ingelogde gebruiker gebeurt er niets.
     */
    private function autoAssignCurrentUser(Order $model, Request $request): void
    {
        $userId = $request->user()?->id;
        if ($userId !== null) {
            OrderPresence::markWorking((int) $model->id, (int) $userId);
        }
        if ($userId === null || ! OrderAssignment::assignIfUnassigned($model, (int) $userId)) {
            return;
        }

        activity()->performedOn($model)->causedBy($request->user())
            ->log('mobile-api: order automatisch toegewezen');
    }

    public function update(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(self::CHANGEABLE_STATUSES)],
        ]);

        $model->changeStatus($data['status']);

        activity()
            ->performedOn($model)
            ->causedBy($request->user())
            ->withProperties($data)
            ->log('mobile-api: orderstatus gewijzigd');

        return $this->detail($model);
    }

    /**
     * Bewerk klant- en adresgegevens (spiegelt de velden van de CMS-`EditOrder`-
     * pagina: klantgegevens, verzendadres, bedrijfsinformatie, factuuradres).
     */
    public function updateDetails(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'first_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'btw_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string'],
            'street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'house_nr' => ['sometimes', 'nullable', 'string', 'max:255'],
            'zip_code' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'country' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoice_street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoice_house_nr' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoice_zip_code' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoice_city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'invoice_country' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $original = $model->getAttributes();
        $model->fill($data)->save();
        \Dashed\DashedEcommerceCore\Models\OrderLog::logDetailChanges($model, $original);

        activity()
            ->performedOn($model)
            ->causedBy($request->user())
            ->withProperties($data)
            ->log('mobile-api: ordergegevens bewerkt');

        return $this->detail($model);
    }

    /**
     * Valideer en normaliseer productregels voor een orderwijziging, in de
     * line-vorm die `OrderModificationService` verwacht. Gedeeld tussen
     * `modifyPreview` (muteert niets) en de daadwerkelijke wijzig-actie.
     *
     * `$model` is nodig om een meegegeven `order_product_id` te scopen: zonder
     * die check zou een cliënt een orderproduct-id van een ándere order kunnen
     * meesturen en zo diens sku/discount/is_pre_order (via `writeLines()`'s
     * bronregel-overname) op déze order laten overnemen, of in de preview de
     * korting van een vreemd orderproduct laten afleiden.
     *
     * @return array<int, array<string, mixed>>
     */
    private function validatedModifyLines(Request $request, Order $model): array
    {
        $orderProductIds = $model->orderProducts()->withTrashed()->pluck('id')->all();

        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.order_product_id' => [
                'sometimes', 'nullable', 'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($orderProductIds): void {
                    if ($value !== null && ! in_array((int) $value, $orderProductIds, true)) {
                        $fail('Dit orderproduct hoort niet bij deze bestelling.');
                    }
                },
            ],
            'lines.*.product_id' => ['sometimes', 'nullable', 'integer'],
            'lines.*.name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'lines.*.price' => ['required', 'numeric'], // regeltotaal na korting
            'lines.*.vat_rate' => ['sometimes', 'numeric'],
            'lines.*.discount' => ['sometimes', 'nullable', 'numeric'],
            'lines.*.product_extras' => ['sometimes', 'array'],
        ]);

        return array_map(static fn (array $l): array => [
            'order_product_id' => $l['order_product_id'] ?? null,
            'product_id' => $l['product_id'] ?? null,
            'name' => $l['name'],
            'quantity' => (int) $l['quantity'],
            'price' => (float) $l['price'],
            'vat_rate' => (float) ($l['vat_rate'] ?? 21),
            'discount' => isset($l['discount']) ? (float) $l['discount'] : null,
            'product_extras' => $l['product_extras'] ?? [],
        ], $data['lines']);
    }

    /**
     * Preview van een productwijziging: berekent de totalen-breakdown zonder
     * de order aan te passen, plus of de wijziging in-place kan (of een
     * vervangende order wordt) en of de order überhaupt bewerkbaar is. Zo kan
     * de app het effect tonen vóórdat de gebruiker bevestigt.
     */
    public function modifyPreview(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        $lines = $this->validatedModifyLines($request, $model);

        // breakdownForLines verwacht [{price, discount}] — leid de korting af
        // zoals OrderModificationService::writeLines dat ook doet.
        $previewLines = array_map(static function (array $l) use ($model): array {
            $source = $l['order_product_id']
                ? $model->orderProducts()->withTrashed()->find($l['order_product_id'])
                : null;

            return [
                'price' => $l['price'],
                'discount' => OrderModificationService::discountForLine($l, $source),
            ];
        }, $lines);

        $breakdown = OrderTotalsCalculator::breakdownForLines($model, $previewLines);

        return response()->json([
            'breakdown' => $breakdown,
            'in_place' => OrderModificationService::canModifyInPlace($model)
                || OrderModificationService::canModifyInPlaceKeepingTotals($model, $lines),
            'is_modifiable' => $model->isModifiable(),
        ]);
    }

    /**
     * Pas een productwijziging daadwerkelijk toe: in-place (regels overschrijven +
     * totalen herberekenen) wanneer `OrderModificationService::canModifyInPlace()`
     * of `canModifyInPlaceKeepingTotals()` dat toestaat, anders een vervangende order met verrekening van het al
     * betaalde bedrag (creditorder). Spiegelt `modifyPreview()` qua validatie,
     * maar muteert nu daadwerkelijk.
     *
     * Response-vorm: `{order: <zelfde platte velden als detail()>, replaced: bool,
     * replacement_order_id: ?int}`. `order` is de `OrderResource` rechtstreeks in
     * de JSON genest (niet via `->response()`), dus zonder `data`-wrapper — anders
     * dan `GET orders/{id}` (die wél wrapt, want daar retourneert de controller de
     * Resource als top-level actie-resultaat en past Laravel de standaard-wrap toe).
     */
    public function modify(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        if (! $model->isModifiable()) {
            return response()->json(['success' => false, 'message' => 'Deze bestelling kan niet meer gewijzigd worden.'], 422);
        }

        $lines = $this->validatedModifyLines($request, $model);
        $options = $request->validate([
            'send_customer_email' => ['sometimes', 'boolean'],
            'customer_note' => ['sometimes', 'nullable', 'string'],
            'products_must_be_returned' => ['sometimes', 'boolean'],
        ]);

        // Ook een betaalde bestelling past zichzelf aan zolang het totaal minder
        // dan tien cent verschuift; zie canModifyInPlaceKeepingTotals().
        $inPlace = OrderModificationService::canModifyInPlace($model)
            || OrderModificationService::canModifyInPlaceKeepingTotals($model, $lines);
        $target = $inPlace
            ? OrderModificationService::applyInPlace($model, $lines, $options)
            : OrderModificationService::replaceWithNewOrder($model, $lines, $options);

        activity()->performedOn($model)->causedBy($request->user())
            ->withProperties(['in_place' => $inPlace, 'lines' => count($lines)])
            ->log('mobile-api: order-producten gewijzigd');

        return response()->json([
            'order' => $this->detail($target),
            'replaced' => ! $inPlace,
            'replacement_order_id' => $inPlace ? null : $target->id,
        ]);
    }

    /** Markeer de bestelling als betaald (zoals Filament "Markeer als betaald"). */
    public function markAsPaid(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);

        // Zelfde pincode als de CMS-knoppen (MANUAL_PAID_PIN); zonder
        // pincode in .env is de controle uit.
        if ($error = \Dashed\DashedEcommerceCore\Classes\ManualPaymentPin::attempt($request->input('pin'), $model)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['pin' => $error]);
        }

        $model->markAsPaid();

        activity()->performedOn($model)->causedBy($request->user())->log('mobile-api: gemarkeerd als betaald');

        return $this->detail($model);
    }

    /** Stuur (opnieuw) de bevestigingsmail van de order naar de klant. */
    public function sendConfirmation(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'email' => ['sometimes', 'nullable', 'email'],
        ]);

        Orders::sendNotification($model, $data['email'] ?? null, $request->user());

        activity()->performedOn($model)->causedBy($request->user())
            ->log('mobile-api: bevestigingsmail verstuurd');

        return response()->json(['success' => true]);
    }

    /** Genereer de factuur-PDF opnieuw (zelfde guard als de Filament-actie). */
    public function regenerateInvoice(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        if (empty($model->invoice_id) || in_array($model->invoice_id, ['PROFORMA', 'RETURN'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Deze bestelling heeft geen definitieve factuur om te regenereren.',
            ], 422);
        }

        (new RegenerateInvoiceAction())->handle($model);

        activity()->performedOn($model)->causedBy($request->user())
            ->log('mobile-api: factuur opnieuw gegenereerd');

        return response()->json(['success' => true]);
    }

    /**
     * Registreer een (gedeeltelijke) retour/RMA voor de bestelling. Hergebruikt
     * de centrale Order::registerReturn-logica (voorraad-terugboeking + status).
     *
     * Conservatief m.b.t. geld: `refund=true` zet alléén een markering (zoals het
     * CMS doet voor een nog te verwerken terugbetaling) — er wordt nooit een echte
     * PSP-terugbetaling uitgevoerd vanuit de app.
     */
    public function returnOrder(Request $request, int $order): OrderResource|JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.order_product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'restock' => ['sometimes', 'boolean'],
            'refund' => ['sometimes', 'boolean'],
        ]);

        $restock = (bool) ($data['restock'] ?? true);
        $refund = (bool) ($data['refund'] ?? false);

        try {
            $result = DB::transaction(fn () => $model->registerReturn($data['lines'], $restock, $refund));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        activity()->performedOn($model)->causedBy($request->user())
            ->withProperties(['restock' => $restock, 'refund' => $refund] + $result)
            ->log('mobile-api: retour geregistreerd');

        return $this->detail($model);
    }

    /**
     * Retourneerbare regels + actieve retourredenen voor het "nieuwe retour
     * aanmelden"-scherm (spiegelt de Filament RegisterReturnAction). `remaining`
     * = besteld − al geretourneerd; alleen regels met restant > 0.
     */
    public function returnableLines(int $order): JsonResponse
    {
        $model = Order::thisSite()->with('orderProducts')->findOrFail($order);

        $lines = \Dashed\DashedEcommerceCore\Services\OrderReturn\ReturnableLines::forOrder($model)
            ->map(fn ($op) => [
                'order_product_id' => $op->id,
                'name' => $op->name,
                'remaining' => \Dashed\DashedEcommerceCore\Services\OrderReturn\ReturnableLines::remaining($op),
            ])->values()->all();

        $reasons = \Dashed\DashedEcommerceCore\Models\ReturnReason::active()->get()
            ->map(fn ($r) => ['id' => $r->id, 'label' => $r->label])->values()->all();

        return response()->json(['lines' => $lines, 'reasons' => $reasons]);
    }

    /**
     * Beheerder meldt zelf een RMA-retour aan (spiegelt Filament "Retour
     * aanmelden" → ReturnRegistrar). Begint direct als goedgekeurd.
     */
    public function registerReturn(Request $request, int $order): \Dashed\DashedEcommerceCore\Http\Resources\Api\Mobile\OrderReturnResource|JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.order_product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
            'lines.*.return_reason_id' => ['sometimes', 'nullable', 'integer'],
            'lines.*.reason_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'admin_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'notify_customer' => ['sometimes', 'boolean'],
        ]);

        try {
            $return = app(\Dashed\DashedEcommerceCore\Services\OrderReturn\ReturnRegistrar::class)->register(
                $model,
                $data['lines'],
                [
                    'admin_note' => $data['admin_note'] ?? null,
                    'notify_customer' => (bool) ($data['notify_customer'] ?? true),
                ],
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $return->load(['order:id,invoice_id,first_name,last_name,email', 'lines.orderProduct', 'lines.returnReason', 'creditOrder:id,invoice_id,total']);

        return new \Dashed\DashedEcommerceCore\Http\Resources\Api\Mobile\OrderReturnResource($return);
    }

    /**
     * Zoek een bestelling op een gescande code: track & trace-code of factuurnummer.
     * Zo kun je in de inpak-scanner naast de pakbon-barcode ook een T&T-label scannen
     * om de juiste order te openen.
     */
    public function match(Request $request): OrderResource
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:191'],
        ]);
        $code = trim($data['code']);

        // Pakbon-/order-barcode: Code128 van 'order-<id>' (zie packing-slip.blade,
        // gelijk aan de POS-conventie) → direct op order-id.
        if (str($code)->lower()->startsWith('order-')) {
            $orderId = (int) str($code)->after('-')->trim()->toString();
            $model = $orderId > 0 ? Order::thisSite()->find($orderId) : null;
            if ($model) {
                return $this->detail($model);
            }
        }

        $model = Order::thisSite()
            ->whereHas('trackAndTraces', fn (Builder $q) => $q->where('code', $code))
            ->latest()
            ->first();

        // Terugval: factuurnummer (bijv. een gescande pakbon-/factuur-barcode).
        if (! $model) {
            $model = Order::thisSite()->where('invoice_id', $code)->latest()->first();
        }

        abort_if($model === null, 404, 'Geen bestelling gevonden voor deze code.');

        return $this->detail($model);
    }

    /** Wijzig de fulfilment-/verwerkingsstatus. */
    public function changeFulfillment(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'fulfillment_status' => ['required', 'string', Rule::in(array_keys(Orders::getFulfillmentStatusses()))],
        ]);

        $model->changeFulfillmentStatus($data['fulfillment_status']);

        activity()->performedOn($model)->causedBy($request->user())->withProperties($data)->log('mobile-api: fulfilment-status gewijzigd');

        $this->autoAssignCurrentUser($model, $request);

        return $this->detail($model);
    }

    /** Factuur-PDF-URL (genereert 'm indien nodig). */
    public function invoiceUrl(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $this->autoAssignCurrentUser($model, $request);

        return response()->json(['url' => $model->downloadInvoiceUrl()]);
    }

    /** Pakbon-PDF-URL (genereert 'm indien nodig). */
    public function packingSlipUrl(int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        return response()->json(['url' => $model->downloadPackingslipUrl()]);
    }

    /** Verzendlabel-PDF-URL van de fulfillment-integratie (MyParcel/Veloyd), indien aangemaakt. */
    public function labelUrl(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            // Optioneel exact label targeten (uit de labellijst); anders het nieuwste.
            'carrier' => ['sometimes', 'nullable', Rule::in(['myparcel', 'veloyd'])],
            'label_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $url = (! empty($data['carrier']) && ! empty($data['label_id']))
            ? $this->specificLabelPublicUrl($model, (string) $data['carrier'], (int) $data['label_id'])
            : $this->firstLabelPublicUrl($model);

        // Geen PDF door een labelfout: geef de oorzaak (en het voorstel) mee.
        if (! $url && ($problem = LabelProblemDetector::forOrder($model))
            && (empty($data['carrier']) || empty($data['label_id'])
                || ($problem->carrier === $data['carrier'] && $problem->labelId === (int) $data['label_id']))) {
            return response()->json([
                'message' => $problem->cause,
                'label_problem' => $problem->toArray(),
            ], 422);
        }

        // Alleen koppelen als er echt een label-PDF is (de medewerker handelt af).
        if ($url) {
            $this->autoAssignCurrentUser($model, $request);
        }

        return response()->json(['url' => $url]);
    }

    /**
     * Lijst van verzendlabels voor deze order (zoals Filament toont): per
     * vervoerder elke zending met track&trace en of er al een PDF is.
     */
    public function labels(int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        return response()->json([
            'data' => $this->labelItems($model),
            'providers' => $this->labelProviders($model),
        ]);
    }

    /**
     * Per label record (ook mislukte zonder zending): `error` is de ruwe
     * vervoerderfout, `error_cause` de Nederlandse oorzaak (zelfde tekst als de banner).
     *
     * @return array<int, array<string, mixed>>
     */
    private function labelItems(Order $model): array
    {
        $labels = [];

        if (class_exists(\Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::class)) {
            foreach (\Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::where('order_id', $model->id)
                ->where(fn ($q) => $q->whereNotNull('shipment_id')->orWhere(fn ($e) => LabelProblemDetector::constrainToErrors($e)))->latest()->get() as $mp) {
                $st = $this->labelStatus($mp);
                $labels[] = [
                    'id' => (int) $mp->id,
                    'carrier' => 'myparcel',
                    'carrier_name' => $mp->carrier ?: 'MyParcel',
                    'track_trace' => $this->trackTraceString($mp->track_and_trace),
                    'has_pdf' => (bool) $mp->label_pdf_path,
                    'label_printed' => (bool) $mp->label_printed,
                    'status' => $st['key'],
                    'status_label' => $st['label'],
                    'status_tone' => $st['tone'],
                    'created_at' => optional($mp->created_at)->toIso8601String(),
                    'chosen_options' => $this->chosenOptionsFor($mp, 'myparcel'),
                    ...$this->labelErrorFields($mp, $model),
                ];
            }
        }

        if (class_exists(\Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::class)) {
            foreach (\Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::where('order_id', $model->id)
                ->where(fn ($q) => $q->whereNotNull('shipment_id')->orWhere(fn ($e) => LabelProblemDetector::constrainToErrors($e)))->latest()->get() as $v) {
                $st = $this->labelStatus($v);
                $labels[] = [
                    'id' => (int) $v->id,
                    'carrier' => 'veloyd',
                    'carrier_name' => $v->carrier ?: 'Veloyd',
                    'track_trace' => $this->trackTraceString($v->track_and_trace),
                    'has_pdf' => (bool) $v->label_pdf_path,
                    'label_printed' => (bool) $v->label_printed,
                    'status' => $st['key'],
                    'status_label' => $st['label'],
                    'status_tone' => $st['tone'],
                    'created_at' => optional($v->created_at)->toIso8601String(),
                    'chosen_options' => $this->chosenOptionsFor($v, 'veloyd'),
                    ...$this->labelErrorFields($v, $model),
                ];
            }
        }

        return $labels;
    }

    /** @return array{error: ?string, error_cause: ?string} */
    private function labelErrorFields($record, Order $order): array
    {
        $raw = trim((string) ($record->error ?? ''));
        if ($raw === '') {
            return ['error' => null, 'error_cause' => null];
        }

        return [
            'error' => $raw,
            'error_cause' => LabelProblemDetector::cause(CarrierErrorParser::parse($raw), $order),
        ];
    }

    /**
     * Lost het labelprobleem van deze order in één klik op (adresvoorstel
     * overnemen + label vervangen). 422 als er niets op te lossen valt.
     */
    public function fixLabelProblem(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        $problem = LabelProblemDetector::forOrder($model);

        if (! $problem || ! $problem->canFix()) {
            return response()->json(['message' => __('Er is geen oplosbaar labelprobleem voor deze bestelling.')], 422);
        }

        $result = LabelProblemFixer::apply($model, $problem, $request->user()?->id);

        return response()->json([
            'ok' => (bool) $result['ok'],
            'message' => $result['message'],
            'labels' => $this->labelItems($model->fresh()),
        ]);
    }

    /**
     * Leesbare `{key,label,value}[]` weergave van de gekozen verzendopties voor
     * één label-record: basis (vervoerder/pakkettype/verzendtype, code→label
     * via de provider-getters) + extra (`ProviderClass::readOptionsForDisplay()`).
     * Ontbrekende provider-methodes (oude package-versie) of een lege/legacy
     * `options`-kolom leveren gewoon minder — nooit een fout.
     *
     * @param  \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder|\Dashed\DashedEcommerceVeloyd\Models\VeloydOrder  $record
     * @return array<int, array{key: string, label: string, value: string}>
     */
    private function chosenOptionsFor($record, string $provider): array
    {
        $providerClass = $provider === 'veloyd'
            ? '\Dashed\DashedEcommerceVeloyd\Classes\Veloyd'
            : '\Dashed\DashedEcommerceMyParcel\Classes\MyParcel';

        $out = [];

        $carrier = (string) ($record->carrier ?? '');
        if ($carrier !== '') {
            $carriers = method_exists($providerClass, 'getCarriers') ? $providerClass::getCarriers() : [];
            $out[] = ['key' => 'carrier', 'label' => 'Vervoerder', 'value' => $carriers[$carrier] ?? $carrier];
        }

        $packageType = $record->package_type ?? null;
        if ($packageType !== null && $packageType !== '') {
            $types = method_exists($providerClass, 'getPackageTypes') ? $providerClass::getPackageTypes() : [];
            $out[] = ['key' => 'package_type', 'label' => 'Pakkettype', 'value' => (string) ($types[$packageType] ?? $packageType)];
        }

        $deliveryType = $record->delivery_type ?? null;
        if ($deliveryType !== null && $deliveryType !== '') {
            $types = method_exists($providerClass, 'getDeliveryTypes') ? $providerClass::getDeliveryTypes() : [];
            $out[] = ['key' => 'delivery_type', 'label' => 'Verzendtype', 'value' => (string) ($types[$deliveryType] ?? $deliveryType)];
        }

        if (method_exists($providerClass, 'readOptionsForDisplay')) {
            $out = array_merge($out, $providerClass::readOptionsForDisplay($record->options ?? []));
        }

        return $out;
    }

    /**
     * Maak een verzendlabel aan via de geconfigureerde provider (MyParcel/Veloyd)
     * met de standaard carrier/pakkettype per land. Optioneel `provider` om te
     * forceren. Geeft de bijgewerkte labellijst terug.
     */
    public function createLabel(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        // Optioneel: direct na het aanmaken de bestelling doorzetten (bv. naar
        // Ingepakt) — zelfde optie als de CMS-labelacties.
        $request->validate([
            'set_fulfillment_status' => ['nullable', 'string', Rule::in(array_keys(Orders::getFulfillmentStatusses()))],
        ]);
        $setStatus = (string) $request->input('set_fulfillment_status', '');

        $result = $this->attemptCreateLabel(
            $model,
            (string) $request->input('provider', ''),
            $this->labelOverrides($request->all()),
        );

        if ($result['ok']) {
            if ($setStatus !== '') {
                $model->changeFulfillmentStatus($setStatus);
            }

            $this->autoAssignCurrentUser($model, $request);

            return response()->json(['success' => true, 'provider' => $result['provider'], 'message' => $result['message']]);
        }

        return response()->json(['success' => false, 'message' => $result['message']], 422);
    }

    /**
     * Verwijder één verzendlabel (MyParcel/Veloyd) van deze order, net als de
     * prullenbak-knop in het CMS: het label-record én de gekoppelde track & trace
     * gaan weg. Het label wordt niet bij de vervoerder geannuleerd.
     */
    public function deleteLabel(int $order, string $carrier, int $label): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $cls = [
            'myparcel' => \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::class,
            'veloyd' => \Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::class,
        ][$carrier] ?? null;

        if (! $cls || ! class_exists($cls)) {
            return response()->json(['success' => false, 'message' => 'Onbekende vervoerder.'], 404);
        }

        $record = $cls::where('order_id', $model->id)->whereKey($label)->first();
        if (! $record) {
            return response()->json(['success' => false, 'message' => 'Label niet gevonden.'], 404);
        }

        DB::transaction(function () use ($model, $record) {
            $trackAndTrace = $record->track_and_trace;
            if (is_array($trackAndTrace) && ! empty($trackAndTrace[0]) && is_array($trackAndTrace[0])) {
                \Dashed\DashedEcommerceCore\Models\OrderTrackAndTrace::where('order_id', $model->id)
                    ->where('code', array_key_first($trackAndTrace[0]))
                    ->delete();
            }

            $record->delete();
        });

        OrderLog::createLog(
            orderId: $model->id,
            tag: 'order.note.created',
            note: 'Verzendlabel ('.($carrier === 'veloyd' ? 'Veloyd' : 'MyParcel').') verwijderd via de app',
        );

        return response()->json(['success' => true, 'message' => 'Verzendlabel verwijderd.']);
    }

    /**
     * De label-keuzes (vervoerder/pakkettype/verzendtype) uit het verzoek; lege
     * waarden vallen terug op de standaard per land in de provider-classes.
     * Overige (extra) request-keys — bv. `signature`, `insurance`, `age_check` —
     * gaan ongefilterd mee in `$overrides`, zodat de provider ze kan gebruiken;
     * de provider filtert/normaliseert zelf onbekende keys (`sanitizeExtraOptions`).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function labelOverrides(array $input): array
    {
        return self::mergeLabelOverrides($input);
    }

    /**
     * Pure merge-logica achter `labelOverrides()`, losgetrokken zodat ze zonder
     * Laravel-boot (dus buiten de Pest/SQLite-testharness om) te verifiëren is:
     * de basis-drie (`carrier`/`package_type`/`delivery_type`) worden — zoals
     * voorheen — leeg-gefilterd, maar de overige keys gaan ongewijzigd mee, dus
     * booleans (incl. `false`) en `0` overleven in `$overrides`.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function mergeLabelOverrides(array $input): array
    {
        $basis = array_filter([
            'carrier' => $input['carrier'] ?? null,
            'package_type' => $input['package_type'] ?? null,
            'delivery_type' => $input['delivery_type'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $extra = array_diff_key($input, array_flip(['provider', 'ids', 'carrier', 'package_type', 'delivery_type', 'set_fulfillment_status']));

        return $basis + $extra;
    }

    /**
     * Maak één verzendlabel aan via de geconfigureerde provider (Veloyd/MyParcel).
     * Gedeeld door het single- en het bulk-endpoint, zodat de business-logica
     * (provider-keuze + carrier-call) maar op één plek staat.
     *
     * Delegeert naar `LabelCreator`, dezelfde klasse die de `create_label`-
     * automatiseringshandler (`MobileOrderActions`) gebruikt — zo kunnen de
     * app en een automatiseringsregel nooit meer een andere vervoerder kiezen
     * voor dezelfde order. Gedrag/return-shape van deze methode blijven
     * ongewijzigd; dit is een pure delegatie.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{ok: bool, provider: ?string, message: string}
     */
    private function attemptCreateLabel(Order $model, string $provider, array $overrides): array
    {
        return \Dashed\DashedEcommerceCore\Support\Automation\LabelCreator::attempt($model, $provider, $overrides);
    }

    /**
     * De recente print-jobs van een order (nieuwste eerst), inclusief status en
     * foutmelding. Zo kan de app een mislukte print (bv. label niet op te halen
     * bij de carrier, of printer offline) tonen — die faalt async in de daemon
     * en was tot nu toe onzichtbaar in de app.
     */
    public function printJobs(int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $jobs = \Dashed\DashedEcommerceCore\Models\PrintJob::query()
            ->where('order_id', $model->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($j): array {
                $type = $j->type;
                $status = $j->status;

                return [
                    'id' => $j->id,
                    'type' => $type instanceof \BackedEnum ? $type->value : $type,
                    'type_label' => (is_object($type) && method_exists($type, 'label')) ? $type->label() : (string) ($type instanceof \BackedEnum ? $type->value : $type),
                    'status' => $status instanceof \BackedEnum ? $status->value : $status,
                    'error_message' => $j->error_message,
                    'attempts' => (int) $j->attempts,
                    'created_at' => optional($j->created_at)->toIso8601String(),
                    'failed_at' => optional($j->failed_at)->toIso8601String(),
                ];
            });

        return response()->json(['data' => $jobs]);
    }

    // ── Bulk-acties ──────────────────────────────────────────────────────────
    //
    // Dezelfde per-order logica als de single-endpoints hierboven, maar in een
    // loop over een lijst id's. Elke order wordt site-scoped opgehaald en in een
    // eigen DB-transactie verwerkt; een fout bij één order zet die op ok:false
    // (met error-melding) maar laat de rest doorlopen (partial success).

    /** Bulk: wijzig de betaalstatus van meerdere orders. */
    public function bulkStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'status' => ['required', 'string', Rule::in(self::CHANGEABLE_STATUSES)],
        ]);

        return $this->runBulk($request, $data['ids'], function (Order $model) use ($data): void {
            $model->changeStatus($data['status']);
        }, ['status' => $data['status']], 'mobile-api: bulk orderstatus gewijzigd');
    }

    /** Bulk: wijzig de fulfilment-/verwerkingsstatus van meerdere orders. */
    public function bulkFulfillment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'fulfillment_status' => ['required', 'string', Rule::in(array_keys(Orders::getFulfillmentStatusses()))],
        ]);

        return $this->runBulk($request, $data['ids'], function (Order $model) use ($data): void {
            $model->changeFulfillmentStatus($data['fulfillment_status']);
        }, ['fulfillment_status' => $data['fulfillment_status']], 'mobile-api: bulk fulfilment-status gewijzigd');
    }

    /** Bulk: maak verzendlabels aan voor meerdere orders (sequentieel; mag deels falen). */
    public function bulkCreateLabel(Request $request): JsonResponse
    {
        // Alleen `ids`/`provider` strikt valideren; carrier/package_type/delivery_type
        // én de extra label-opties (signature, insurance, age_check, …) worden hier
        // bewust niet meer strikt (Rule::in) gevalideerd — labelOverrides() haalt ze
        // uit het volledige request en de provider filtert onbekende keys downstream.
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'provider' => ['sometimes', 'nullable', 'string'],
        ]);

        $provider = (string) ($data['provider'] ?? '');
        $overrides = $this->labelOverrides($request->all());

        return $this->runBulk($request, $data['ids'], function (Order $model) use ($provider, $overrides): void {
            $result = $this->attemptCreateLabel($model, $provider, $overrides);
            if (! $result['ok']) {
                // Gooi door zodat runBulk dit als ok:false met de melding registreert.
                throw new \RuntimeException($result['message']);
            }
        }, [], 'mobile-api: bulk verzendlabel aangemaakt');
    }

    /**
     * Voer een per-order mutatie uit over een lijst id's. Per id: site-scoped
     * ophalen (niet gevonden → ok:false), in een eigen transactie de callback
     * draaien, fouten vangen → ok:false met melding (partial success).
     *
     * @param  array<int, int>  $ids
     * @param  callable(Order): void  $mutate
     * @param  array<string, mixed>  $logProperties
     * @return JsonResponse
     */
    private function runBulk(Request $request, array $ids, callable $mutate, array $logProperties, string $logMessage): JsonResponse
    {
        $results = [];
        $okCount = 0;
        $failCount = 0;

        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            $model = Order::thisSite()->find($id);

            if (! $model) {
                $results[] = ['id' => $id, 'ok' => false, 'error' => 'Bestelling niet gevonden.'];
                $failCount++;

                continue;
            }

            try {
                DB::transaction(fn () => $mutate($model));

                activity()->performedOn($model)->causedBy($request->user())
                    ->withProperties($logProperties)->log($logMessage);

                $results[] = ['id' => $id, 'ok' => true, 'error' => null];
                $okCount++;
            } catch (\Throwable $e) {
                report($e);
                $results[] = ['id' => $id, 'ok' => false, 'error' => $e->getMessage()];
                $failCount++;
            }
        }

        return response()->json([
            'results' => $results,
            'ok_count' => $okCount,
            'fail_count' => $failCount,
        ]);
    }

    /** Welke label-providers zijn (op basis van de API-sleutel) beschikbaar. */
    private function labelProviders(Order $model): array
    {
        $providers = [];

        if ($this->veloydConfigured($model)) {
            $providers[] = 'veloyd';
        }
        if ($this->myparcelConfigured($model)) {
            $providers[] = 'myparcel';
        }

        return $providers;
    }

    /**
     * Is Veloyd voor de site van deze order geconfigureerd?
     *
     * Delegeert naar `LabelCreator` (zelfde predicate als `attemptCreateLabel()`
     * en de `create_label`-automatiseringshandler), die de API-sleutel via de
     * provider-class zelf leest (met `disableCache: true`), zodat deze check
     * NOOIT op een verouderde settings-cache draait. Dat voorkomt de situatie
     * waarin het CMS (dat ook vers leest) wél een label kan maken maar de app
     * "Geen verzendprovider geconfigureerd" terugkrijgt.
     */
    private function veloydConfigured(Order $model): bool
    {
        return \Dashed\DashedEcommerceCore\Support\Automation\LabelCreator::veloydConfigured($model);
    }

    /** Idem voor MyParcel; `false` haalt de onbewerkte (niet-base64) sleutel op. */
    private function myparcelConfigured(Order $model): bool
    {
        return \Dashed\DashedEcommerceCore\Support\Automation\LabelCreator::myparcelConfigured($model);
    }

    /**
     * Keuze-opties (vervoerder / pakkettype / verzendtype) per beschikbare provider,
     * met de standaard-waarde per land — exact dezelfde opties als in het CMS-formulier.
     * De app toont deze vóór het aanmaken van een verzendlabel.
     */
    public function labelOptions(int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        $country = $model->countryIsoCode;
        $available = $this->labelProviders($model);
        $cs = '\Dashed\DashedCore\Models\Customsetting';
        $out = [];

        if (in_array('veloyd', $available, true)) {
            $v = '\Dashed\DashedEcommerceVeloyd\Classes\Veloyd';
            $fields = [
                $this->labelSelectField('carrier', 'Vervoerder', $v::getCarriers(), $cs::get("veloyd_default_carrier_{$country}", $model->site_id, 'PostNL')),
                $this->labelSelectField('package_type', 'Pakkettype', $v::getPackageTypes(), self::defaultPackageType($model, 'veloyd')),
                $this->labelSelectField('delivery_type', 'Verzendtype', $v::getDeliveryTypes(), $cs::get("veloyd_default_delivery_type_{$country}", $model->site_id, 'Standaard')),
            ];

            if (method_exists($v, 'extraLabelOptions')) {
                $fields = array_merge($fields, $v::extraLabelOptions($model));
            }

            $out[] = [
                'provider' => 'veloyd',
                'label' => 'Veloyd',
                'fields' => $fields,
            ];
        }

        if (in_array('myparcel', $available, true)) {
            $m = '\Dashed\DashedEcommerceMyParcel\Classes\MyParcel';
            $fields = [
                $this->labelSelectField('carrier', 'Vervoerder', $m::getCarriers(), $cs::get("my_parcel_default_carrier_{$country}", $model->site_id)),
                $this->labelSelectField('package_type', 'Pakkettype', $m::getPackageTypes(), self::defaultPackageType($model, 'myparcel')),
                $this->labelSelectField('delivery_type', 'Verzendtype', $m::getDeliveryTypes(), $cs::get("my_parcel_default_delivery_type_{$country}", $model->site_id, '2')),
            ];

            if (method_exists($m, 'extraLabelOptions')) {
                $fields = array_merge($fields, $m::extraLabelOptions($model));
            }

            $out[] = [
                'provider' => 'myparcel',
                'label' => 'MyParcel',
                'fields' => $fields,
            ];
        }

        return response()->json(['providers' => $out]);
    }

    /**
     * Default package type in the label form: the order's verzendvorm
     * (ParcelType, e.g. Brievenbus) when it maps to a carrier code, otherwise
     * the provider's country default as before.
     */
    public static function defaultPackageType(Order $model, string $provider): ?string
    {
        $code = \Dashed\DashedEcommerceCore\Classes\ParcelType::carrierCodeFor($model);

        if ($code !== null) {
            return (string) $code;
        }

        $setting = $provider === 'myparcel' ? 'my_parcel_default_package_type_' : 'veloyd_default_package_type_';

        $default = \Dashed\DashedCore\Models\Customsetting::get($setting . $model->countryIsoCode, $model->site_id, '1');

        return $default === null ? null : (string) $default;
    }

    /**
     * @param  array<int|string, string>  $options  value => label
     * @return array<string, mixed>
     */
    private function labelSelectField(string $name, string $label, array $options, mixed $default, string $group = 'basis'): array
    {
        $opts = [];
        foreach ($options as $value => $text) {
            $opts[] = ['value' => (string) $value, 'label' => (string) $text];
        }

        return [
            'name' => $name,
            'label' => $label,
            'type' => 'select',
            'required' => true,
            'options' => $opts,
            'default' => $default === null ? null : (string) $default,
            'group' => $group,
        ];
    }

    /** Eerste beschikbare label als publieke PDF-URL (MyParcel zo nodig on-demand). */
    private function firstLabelPublicUrl(Order $model): ?string
    {
        if (class_exists(\Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::class)) {
            $mp = \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::where('order_id', $model->id)
                ->whereNotNull('shipment_id')->latest()->first();
            if ($url = $this->publicUrlForLabelRecord($mp, 'myparcel')) {
                return $url;
            }
        }

        if (class_exists(\Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::class)) {
            $v = \Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::where('order_id', $model->id)
                ->whereNotNull('shipment_id')->latest()->first();
            if ($url = $this->publicUrlForLabelRecord($v, 'veloyd')) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Publieke PDF-URL voor één specifiek label (carrier + id uit de labellijst),
     * zodat exact dát label uit de "Download labels"-wachtrij verdwijnt i.p.v. het
     * nieuwste van de order. Null bij onbekende carrier of geen PDF.
     */
    private function specificLabelPublicUrl(Order $model, string $carrier, int $labelId): ?string
    {
        $map = [
            'myparcel' => \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::class,
            'veloyd' => \Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::class,
        ];
        $cls = $map[$carrier] ?? null;
        if (! $cls || ! class_exists($cls)) {
            return null;
        }

        $record = $cls::where('order_id', $model->id)->whereKey($labelId)->first();

        return $this->publicUrlForLabelRecord($record, $carrier);
    }

    /**
     * Levert de publieke PDF-URL van één label-record (downloadt de PDF zo nodig
     * bij de vervoerder) en haalt dat label uit de "Download labels"-wachtrij.
     * Null als er geen record of geen PDF beschikbaar is.
     *
     * @param  \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder|\Dashed\DashedEcommerceVeloyd\Models\VeloydOrder|null  $record
     */
    private function publicUrlForLabelRecord($record, string $carrier): ?string
    {
        if (! $record) {
            return null;
        }

        $path = $record->label_pdf_path;
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            try {
                if ($carrier === 'myparcel' && class_exists(\Dashed\DashedEcommerceMyParcel\Classes\MyParcel::class)) {
                    $path = \Dashed\DashedEcommerceMyParcel\Classes\MyParcel::downloadLabelForOrder($record);
                } elseif ($carrier === 'veloyd' && class_exists(\Dashed\DashedEcommerceVeloyd\Classes\Veloyd::class)) {
                    $path = \Dashed\DashedEcommerceVeloyd\Classes\Veloyd::downloadLabelForOrder($record);
                }
            } catch (\Throwable $e) {
                report($e);
                $path = null;
            }
        }

        if ($path && \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            // Label gedownload via de app → uit de wachtrij halen.
            if (! $record->label_printed) {
                $record->forceFill(['label_printed' => 1])->save();
            }

            \Dashed\DashedEcommerceCore\Models\OrderLog::createLog(
                orderId: (int) $record->order_id,
                tag: 'order.label.downloaded',
                note: 'Vervoerder: ' . ($carrier === 'myparcel' ? 'MyParcel' : ucfirst($carrier)) . ', via de app',
            );

            return \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        }

        return null;
    }

    /** Maakt van het track_and_trace-veld (array of string) een leesbare string. */
    private function trackTraceString($tt): ?string
    {
        if (blank($tt)) {
            return null;
        }
        if (is_string($tt)) {
            return $tt;
        }

        $codes = [];
        foreach ((array) $tt as $entry) {
            if (is_array($entry)) {
                foreach ($entry as $code => $url) {
                    $codes[] = (string) $code;
                }
            } elseif (is_string($entry)) {
                $codes[] = $entry;
            }
        }

        return $codes ? implode(', ', array_filter($codes)) : null;
    }

    /** Voeg een notitie/orderlog toe (optioneel zichtbaar voor de klant). */
    public function addNote(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'note' => ['required', 'string', 'max:5000'],
            'public_for_customer' => ['sometimes', 'boolean'],
            // Zelfde opties als de CMS-notitie: (optioneel) de klant mailen.
            'send_email_to_customer' => ['sometimes', 'boolean'],
            'email_subject' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $public = (bool) ($data['public_for_customer'] ?? false);
        $sendEmail = $public && (bool) ($data['send_email_to_customer'] ?? false);

        $orderLog = new OrderLog();
        $orderLog->order_id = $model->id;
        $orderLog->user_id = auth()->id();
        $orderLog->tag = 'order.note.created';
        $orderLog->note = $data['note'];
        $orderLog->public_for_customer = $public;
        $orderLog->send_email_to_customer = $sendEmail;
        $orderLog->email_subject = ($data['email_subject'] ?? null) ?: 'Je bestelling is bijgewerkt';
        $orderLog->save();

        if ($sendEmail && $model->email) {
            try {
                Mail::to($model->email)->send(new OrderNoteMail($model, $orderLog));
            } catch (\Throwable $e) {
                // Mail-fout mag het opslaan van de notitie niet blokkeren.
            }
        }

        return $this->detail($model);
    }

    /**
     * Stuur de klant een betaallink/-herinnering voor het openstaande bedrag.
     * Hergebruikt de Filament SendPaymentLinkAction zodat concept-activatie +
     * factuur identiek zijn aan het CMS. Standaard het volledige openstaande
     * bedrag + het order-e-mailadres; beide optioneel te overschrijven.
     */
    public function sendPaymentLink(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'amount' => ['sometimes', 'nullable', 'numeric', 'min:0.01'],
            'email' => ['sometimes', 'nullable', 'email'],
        ]);

        $outstanding = (float) $model->outstandingAmount();
        abort_if($outstanding <= 0, 422, 'Deze bestelling heeft geen openstaand bedrag.');

        $amount = isset($data['amount']) && $data['amount'] !== null ? (float) $data['amount'] : $outstanding;
        $email = ! empty($data['email']) ? (string) $data['email'] : (string) $model->email;
        abort_if($email === '', 422, 'Geen e-mailadres bekend voor deze bestelling.');

        (new SendPaymentLinkAction())->handle($model, ['amount' => $amount, 'email' => $email]);

        OrderLog::createLog(
            orderId: $model->id,
            tag: 'order.payment_link.sent',
            note: 'Betaallink verstuurd naar ' . $email . ' (€ ' . number_format($amount, 2, ',', '.') . ') via de app.',
            userId: auth()->id(),
        );

        return $this->detail($model);
    }

    /**
     * Print de pakbon of het verzendlabel naar de geconfigureerde netwerk-/CUPS-
     * printer door een PrintJob in de wachtrij te zetten (de printer-worker pakt
     * 'm op). Vereist een actieve printer van het juiste type.
     */
    public function print(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'type' => ['required', Rule::in(['packing_slip', 'shipping_label', 'invoice'])],
            'printer_id' => ['sometimes', 'nullable', 'integer'],
            // Optioneel: print een specifiek label (uit de labellijst).
            'carrier' => ['sometimes', 'nullable', Rule::in(['myparcel', 'veloyd'])],
            'label_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $jobType = match ($data['type']) {
            'shipping_label' => \Dashed\DashedEcommerceCore\Enums\PrintJobType::ShippingLabel,
            'invoice' => \Dashed\DashedEcommerceCore\Enums\PrintJobType::Invoice,
            default => \Dashed\DashedEcommerceCore\Enums\PrintJobType::PackingSlip,
        };
        // Facturen én pakbonnen gaan naar dezelfde A4-document-printer
        // (PrinterType::PackingSlip/Both); alleen verzendlabels hebben een eigen type.
        $printerType = $data['type'] === 'shipping_label'
            ? \Dashed\DashedEcommerceCore\Enums\PrinterType::ShippingLabel
            : \Dashed\DashedEcommerceCore\Enums\PrinterType::PackingSlip;

        // Een specifiek gekozen printer (uit de app) → de job gaat exact daarheen.
        // Anders: een actieve printer van het juiste type (type-routing).
        $printerId = $data['printer_id'] ?? null;
        if ($printerId) {
            $printer = \Dashed\DashedEcommerceCore\Models\Printer::active()->whereKey($printerId)->first();
            if (! $printer) {
                return response()->json(['success' => false, 'message' => 'De gekozen printer is niet (meer) actief.'], 422);
            }
        } else {
            $hasPrinter = \Dashed\DashedEcommerceCore\Models\Printer::active()
                ->whereIn('type', [$printerType->value, \Dashed\DashedEcommerceCore\Enums\PrinterType::Both->value])
                ->exists();

            if (! $hasPrinter) {
                return response()->json(['success' => false, 'message' => 'Geen actieve ' . strtolower($jobType->label()) . '-printer geconfigureerd.'], 422);
            }
        }

        // Optioneel een specifiek label targeten (uit de labellijst), zodat het
        // juiste label wordt opgehaald i.p.v. het nieuwste van de order.
        $printableType = null;
        $printableId = null;
        if ($jobType === \Dashed\DashedEcommerceCore\Enums\PrintJobType::ShippingLabel
            && ! empty($data['carrier']) && ! empty($data['label_id'])) {
            $map = [
                'myparcel' => \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::class,
                'veloyd' => \Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::class,
            ];
            $cls = $map[$data['carrier']] ?? null;
            if ($cls && class_exists($cls)) {
                $row = $cls::where('order_id', $model->id)->whereKey((int) $data['label_id'])->first();
                if ($row) {
                    $printableType = $cls;
                    $printableId = (int) $row->id;
                    // Label via de app geprint → uit de wachtrij halen.
                    if (! $row->label_printed) {
                        $row->forceFill(['label_printed' => 1])->save();
                    }
                }
            }
        }

        // Verzendlabel op order-niveau (geen specifiek label gekozen) → de labels
        // van deze order meteen uit de "Download labels"-wachtrij halen. Anders
        // gebeurt dat pas als de async print-daemon de job voltooit, en blijft het
        // label bij een trage of mislukte daemon onterecht in de wachtrij staan.
        // (Een specifiek label is hierboven al gemarkeerd; de daemon markeert bij
        // voltooiing nogmaals, maar dat is idempotent.)
        if ($jobType === \Dashed\DashedEcommerceCore\Enums\PrintJobType::ShippingLabel && $printableId === null) {
            foreach (\Dashed\DashedEcommerceCore\Models\PrintJob::shippingLabelSources() as $sourceModel) {
                $sourceModel::query()
                    ->where('order_id', $model->id)
                    ->where('label_printed', 0)
                    ->update(['label_printed' => 1]);
            }
        }

        \Dashed\DashedEcommerceCore\Models\PrintJob::create([
            'type' => $jobType,
            'order_id' => $model->id,
            'printer_id' => $printerId,
            'printable_type' => $printableType,
            'printable_id' => $printableId,
            'status' => \Dashed\DashedEcommerceCore\Enums\PrintJobStatus::Pending,
            'channel' => \Dashed\DashedEcommerceCore\Models\PrintJob::CHANNEL_APP,
        ]);

        activity()->performedOn($model)->causedBy($request->user())->withProperties($data)->log('mobile-api: ' . strtolower($jobType->label()) . ' geprint');

        $this->autoAssignCurrentUser($model, $request);

        return response()->json(['success' => true, 'message' => $jobType->label() . ' naar de printer gestuurd.']);
    }

    /**
     * Markeer een order als ingepakt (of maak dat ongedaan). Wordt gebruikt door
     * de Pick & Pack-flow: scan de pakbon → pak in → scan het label → ingepakt.
     */
    public function packed(Request $request, int $order): OrderResource
    {
        $model = Order::thisSite()->findOrFail($order);

        $data = $request->validate([
            'packed' => ['sometimes', 'boolean'],
            // Client-gegenereerd operatie-id voor idempotente (offline) sync.
            'op_id' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $packed = $data['packed'] ?? true;
        $opId = isset($data['op_id']) ? (string) $data['op_id'] : null;

        // Idempotentie: draagt de actie een op_id, dan voeren we 'm maar één keer
        // uit. Een replay (offline sync die per ongeluk twee keer afspeelt) is een
        // no-op die de order ongewijzigd teruggeeft. Zonder op_id: gedrag als vroeger.
        ProcessedOperation::once($opId, function () use ($request, $model, $packed): array {
            $model->forceFill(['packed_at' => $packed ? now() : null])->save();

            // Houd de fulfillment-status in het CMS in sync met de inpak-actie:
            // inpakken → 'packed' (Ingepakt); inpakken ongedaan maken → terug naar
            // 'unhandled', maar alléén als de order nog op 'packed' staat (zo
            // overschrijven we geen latere status zoals 'shipped'). changeFulfillmentStatus
            // is idempotent en verstuurt de geconfigureerde fulfillment-mail + event.
            $statusBefore = $model->fulfillment_status;
            if ($packed) {
                $model->changeFulfillmentStatus('packed');
            } elseif ($model->fulfillment_status === 'packed') {
                $model->changeFulfillmentStatus('unhandled');
            }

            // changeFulfillmentStatus logt een statuswijziging al. Alleen als de
            // status bleef staan (bv. inpakken ongedaan bij een verzonden
            // order) een eigen regel, anders stond alles dubbel in het logboek.
            if ($statusBefore === $model->fulfillment_status && ! ($packed && $statusBefore === 'packed')) {
                \Dashed\DashedEcommerceCore\Models\OrderLog::createLog(
                    orderId: $model->id,
                    tag: $packed ? 'order.packed' : 'order.unpacked',
                );
            }

            activity()->performedOn($model)->causedBy($request->user())
                ->log('mobile-api: order ' . ($packed ? 'ingepakt' : 'inpakken ongedaan gemaakt'));

            return ['id' => $model->id, 'packed' => $packed];
        });

        // Inpakken = de order afhandelen → koppel de medewerker als er nog niemand
        // is toegewezen. Bij inpakken-ongedaan laten we de toewijzing met rust.
        if ($packed) {
            $this->autoAssignCurrentUser($model, $request);
        }

        return $this->detail($model->fresh());
    }

    /**
     * Print pakbon én label in één keer (op type-routing naar de actieve printers).
     * Dedup: maakt geen nieuwe job aan als er voor de order al een onafgeronde job
     * van dat type in de wachtrij staat — geen dubbele jobs.
     */
    public function printDocuments(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        $queued = [];

        if ($this->activePrinterForType(\Dashed\DashedEcommerceCore\Enums\PrinterType::PackingSlip)
            && $this->queueJobOnce($model, \Dashed\DashedEcommerceCore\Enums\PrintJobType::PackingSlip)) {
            $queued[] = 'pakbon';
        }

        if ($this->orderHasShippingLabel($model)
            && $this->activePrinterForType(\Dashed\DashedEcommerceCore\Enums\PrinterType::ShippingLabel)
            && $this->queueJobOnce($model, \Dashed\DashedEcommerceCore\Enums\PrintJobType::ShippingLabel)) {
            $queued[] = 'label';
        }

        if (! empty($queued)) {
            $this->autoAssignCurrentUser($model, $request);
        }

        return response()->json([
            'success' => ! empty($queued),
            'queued' => $queued,
            'message' => $queued
                ? 'Naar de printer gestuurd: ' . implode(' + ', $queued)
                : 'Er staat al een job in de wachtrij, of er is geen geschikte printer/label.',
        ]);
    }

    /** Is er een actieve printer van dit type (of "beide")? */
    private function activePrinterForType(\Dashed\DashedEcommerceCore\Enums\PrinterType $type): bool
    {
        return \Dashed\DashedEcommerceCore\Models\Printer::hasActiveForType($type);
    }

    /** Heeft de order een verzendlabel (MyParcel-shipment of Veloyd-PDF)? */
    private function orderHasShippingLabel(Order $model): bool
    {
        $myParcel = class_exists(\Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::class)
            && \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::where('order_id', $model->id)
                ->whereNotNull('shipment_id')->exists();

        $veloyd = class_exists(\Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::class)
            && \Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::where('order_id', $model->id)
                ->whereNotNull('shipment_id')->exists();

        return $myParcel || $veloyd;
    }

    /**
     * Zet één job van dit type in de wachtrij, tenzij er al een onafgeronde
     * (pending/claimed/printing) job van dat type voor de order staat. Geeft
     * terug of er een nieuwe job is aangemaakt.
     */
    private function queueJobOnce(Order $model, \Dashed\DashedEcommerceCore\Enums\PrintJobType $type): bool
    {
        $exists = \Dashed\DashedEcommerceCore\Models\PrintJob::where('order_id', $model->id)
            ->where('type', $type->value)
            ->whereIn('status', [
                \Dashed\DashedEcommerceCore\Enums\PrintJobStatus::Pending->value,
                \Dashed\DashedEcommerceCore\Enums\PrintJobStatus::Claimed->value,
                \Dashed\DashedEcommerceCore\Enums\PrintJobStatus::Printing->value,
            ])
            ->exists();

        if ($exists) {
            return false;
        }

        \Dashed\DashedEcommerceCore\Models\PrintJob::create([
            'type' => $type,
            'order_id' => $model->id,
            'status' => \Dashed\DashedEcommerceCore\Enums\PrintJobStatus::Pending,
            'channel' => \Dashed\DashedEcommerceCore\Models\PrintJob::CHANNEL_APP,
        ]);

        return true;
    }

    /**
     * De order-acties (zoals op de Filament ViewOrder-pagina) die nú beschikbaar
     * zijn voor deze bestelling — dynamisch uit de registry, met per-order
     * opgeloste velden/standaardwaarden.
     */
    public function actions(int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        $registry = app(\Dashed\DashedMobileApi\MobileApiRegistry::class);

        $out = [];
        foreach ($registry->orderActions() as $action) {
            $visible = $action['visible'] ?? null;
            if (is_callable($visible) && ! $visible($model)) {
                continue;
            }

            $out[] = [
                'key' => $action['key'],
                'label' => $action['label'],
                'group' => $action['group'] ?? 'Acties',
                'icon' => $action['icon'] ?? 'ellipsis-horizontal',
                'destructive' => (bool) ($action['destructive'] ?? false),
                'confirm' => $action['confirm'] ?? null,
                'sequenceable' => (bool) ($action['sequenceable'] ?? false),
                'automatable' => (bool) ($action['automatable'] ?? false),
                'fields' => array_map(fn (array $field) => $this->mapActionField($field, $model), $action['fields'] ?? []),
            ];
        }

        return response()->json(['data' => $out]);
    }

    /**
     * Catalogus van de configureerbare, sequenceable fulfilment-stappen (voor
     * de "Afronden"-knop). Geen order in scope — dit is bewust site-breed en
     * negeert `visible` (dat bestaat juist om deze stappen uit de per-order
     * actielijst te houden, niet uit deze catalogus). Callable `options`/
     * `default` worden daarom overgeslagen i.p.v. aangeroepen: geen van de
     * huidige stappen heeft er een die een Order nodig heeft, maar een
     * toekomstige stap zou dat kunnen hebben.
     */
    public function actionCatalog(): JsonResponse
    {
        $registry = app(\Dashed\DashedMobileApi\MobileApiRegistry::class);

        $out = [];
        foreach ($registry->orderActions() as $action) {
            if (! ($action['sequenceable'] ?? false)) {
                continue;
            }

            $out[] = [
                'key' => $action['key'],
                'label' => $action['label'],
                'group' => $action['group'] ?? 'Acties',
                'icon' => $action['icon'] ?? 'ellipsis-horizontal',
                'fields' => array_map(fn (array $field) => $this->mapActionField($field, null), $action['fields'] ?? []),
            ];
        }

        return response()->json(['data' => $out]);
    }

    /**
     * Standaard-reeks voor de "Afronden"-knop wanneer een site nog niets heeft
     * opgeslagen: inpakken → verzendlabel aanmaken → fulfilment-status op
     * "handled" zetten.
     *
     * @var array<int, array{key: string, params: array<string, mixed>}>
     */
    private const DEFAULT_FULFIL_FLOW = [
        ['key' => 'mark_packed', 'params' => []],
        ['key' => 'create_label', 'params' => []],
        ['key' => 'set_fulfillment_status', 'params' => ['status' => 'handled']],
    ];

    /**
     * De per-site geconfigureerde stap-reeks voor de "Afronden"-knop. Zonder
     * opgeslagen reeks: de standaard-reeks hierboven.
     */
    public function fulfilFlow(): JsonResponse
    {
        $siteId = (string) \Dashed\DashedCore\Classes\Sites::getActive();
        $stored = \Dashed\DashedCore\Models\Customsetting::get('fulfil_flow_sequence', $siteId, null);

        // `Customsetting::get()` decodes a stored '[]' itself and hands back a
        // PHP array (an explicitly saved empty sequence); only json_decode()
        // when it's still the raw string.
        $steps = match (true) {
            $stored === null => self::DEFAULT_FULFIL_FLOW,
            is_array($stored) => $stored,
            default => (json_decode($stored, true) ?? []),
        };

        return response()->json(['steps' => $steps]);
    }

    /**
     * Sla de geconfigureerde stap-reeks voor de "Afronden"-knop op. Elke `key`
     * moet in de order-actie-registry bestaan én `sequenceable` zijn — dezelfde
     * notie als `actionCatalog()` hanteert. Een lege reeks is toegestaan (de
     * knop doet dan niets; de app waarschuwt daarvoor).
     */
    public function saveFulfilFlow(Request $request): JsonResponse
    {
        $registry = app(\Dashed\DashedMobileApi\MobileApiRegistry::class);

        $data = $request->validate([
            'steps' => ['present', 'array'],
            'steps.*.key' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail) use ($registry): void {
                    $action = $registry->orderAction((string) $value);
                    if (! $action || ! ($action['sequenceable'] ?? false)) {
                        $fail("Onbekende of niet-sequenceable stap: {$value}.");
                    }
                },
            ],
            'steps.*.params' => ['sometimes', 'array'],
        ]);

        $steps = array_values(array_map(fn (array $step) => [
            'key' => $step['key'],
            'params' => $step['params'] ?? [],
        ], $data['steps']));

        $siteId = (string) \Dashed\DashedCore\Classes\Sites::getActive();
        \Dashed\DashedCore\Models\Customsetting::set('fulfil_flow_sequence', json_encode($steps), $siteId);

        return response()->json(['steps' => $steps]);
    }

    /**
     * Serialiseert een order-actie-veld voor de app. Zonder `$model` (bv. de
     * order-loze catalogus) worden callable `options`/`default` overgeslagen
     * in plaats van aangeroepen.
     */
    private function mapActionField(array $field, ?Order $model): array
    {
        $options = $field['options'] ?? null;
        $options = is_callable($options) ? ($model ? $options($model) : null) : $options;
        $default = $field['default'] ?? null;
        $default = is_callable($default) ? ($model ? $default($model) : null) : $default;

        return [
            'name' => $field['name'],
            'label' => $field['label'],
            'type' => $field['type'] ?? 'text',
            'required' => (bool) ($field['required'] ?? false),
            // Selecties als lijst van {value,label} voor de app.
            'options' => is_array($options)
                ? array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => (string) $label], array_keys($options), array_values($options))
                : null,
            'default' => $default,
        ];
    }

    /** Voer een geregistreerde order-actie uit. */
    public function runAction(Request $request, int $order, string $key): OrderResource|JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        $registry = app(\Dashed\DashedMobileApi\MobileApiRegistry::class);
        $action = $registry->orderAction($key);

        if (! $action) {
            return response()->json(['message' => 'Onbekende actie.'], 404);
        }

        $visible = $action['visible'] ?? null;
        if (is_callable($visible) && ! $visible($model)) {
            return response()->json(['message' => 'Deze actie is niet beschikbaar voor deze bestelling.'], 422);
        }

        // Validatieregels uit de velddefinities.
        $rules = [];
        foreach ($action['fields'] ?? [] as $field) {
            $type = $field['type'] ?? 'text';
            if ($type === 'checkbox') {
                $rules[$field['name']] = ['sometimes', 'boolean'];

                continue;
            }
            $rule = [($field['required'] ?? false) ? 'required' : 'nullable'];
            if ($type === 'number') {
                $rule[] = 'numeric';
            } elseif ($type === 'email') {
                $rule[] = 'email';
            } else {
                $rule[] = 'string';
            }
            $rules[$field['name']] = $rule;
        }
        $data = $request->validate($rules);

        $handle = $action['handle'] ?? null;
        if (is_callable($handle)) {
            $handle($model, $data);
        }

        activity()->performedOn($model)->causedBy($request->user())->withProperties(['action' => $key])->log('mobile-api: order-actie ' . $key);

        return $this->detail($model->fresh());
    }

    private function applyArrayFilter(Builder $query, string $column, mixed $value): void
    {
        $values = $this->toList($value);
        if ($values) {
            $query->whereIn($column, $values);
        }
    }

    /** Markeer/ontmarkeer een bestelling als prioriteit (zelfde vlag als het CMS). */
    public function togglePriority(Request $request, int $order): JsonResponse
    {
        $model = Order::thisSite()->findOrFail($order);
        $on = $request->has('on') ? $request->boolean('on') : ! $model->is_priority;
        $wasPriority = (bool) $model->is_priority;
        $model->forceFill(['is_priority' => $on])->save();
        if ($wasPriority !== $on) {
            \Dashed\DashedEcommerceCore\Models\OrderLog::logPriorityChange($model);
        }

        return response()->json(['data' => ['id' => $model->id, 'is_priority' => (bool) $model->is_priority]]);
    }

    /**
     * Zet een bestelling on hold (`on: true`, optioneel `reason`) of haal hem
     * eraf (`on: false`). Zonder `on` wisselt hij om.
     */
    public function setOnHold(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'on' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $model = Order::thisSite()->findOrFail($order);
        $on = array_key_exists('on', $data) ? (bool) $data['on'] : ! $model->isOnHold();

        $on ? $model->putOnHold($data['reason'] ?? null, $request->user()?->id) : $model->releaseHold();
        $model->refresh();

        return response()->json(['data' => [
            'id' => $model->id,
            'on_hold' => $model->isOnHold(),
            'on_hold_reason' => $model->on_hold_reason,
            'on_hold_at' => optional($model->on_hold_at)->toIso8601String(),
            'on_hold_by' => $model->on_hold_by
                ? UserPayload::forId((int) $model->on_hold_by, $model->onHoldByUser)
                : null,
        ]]);
    }

    private function applyFulfillmentFilter(Builder $query, mixed $value): void
    {
        $values = $this->toList($value);
        if (! $values) {
            return;
        }

        // 'unhandled_virtual' (en de widget-shortcut 'unhandled') = alles behalve afgehandeld.
        if (in_array('unhandled_virtual', $values, true)) {
            $query->whereNotIn('fulfillment_status', ['handled', 'partially_handled']);

            return;
        }

        $query->whereIn('fulfillment_status', $values);
    }

    /**
     * Retourstatus-filter. De optie 'unhandled' ("Niet afgehandeld") bestaat niet
     * als opgeslagen kolomwaarde — die betekent "er is een retour, maar die is nog
     * niet afgehandeld". Daarom vertalen we die naar een virtuele voorwaarde
     * (retour_status gezet én ongelijk aan 'handled'); de overige waarden matchen
     * direct op de kolom.
     */
    private function applyRetourFilter(Builder $query, mixed $value): void
    {
        $values = $this->toList($value);
        if (! $values) {
            return;
        }

        $query->where(function (Builder $outer) use ($values): void {
            if (in_array('unhandled', $values, true)) {
                $outer->orWhere(function (Builder $q): void {
                    $q->whereNotNull('retour_status')->where('retour_status', '!=', 'handled');
                });
            }

            $direct = array_values(array_filter($values, fn ($v) => $v !== 'unhandled'));
            if ($direct) {
                $outer->orWhereIn('retour_status', $direct);
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function toList(mixed $value): array
    {
        if (is_array($value)) {
            $items = $value;
        } elseif (is_string($value) && $value !== '') {
            $items = explode(',', $value);
        } else {
            return [];
        }

        return array_values(array_filter(array_map('trim', $items), fn ($v) => $v !== ''));
    }

    /**
     * @param array<string, string> $map
     * @return array<int, array{value: string, label: string}>
     */
    private function mapOptions(array $map): array
    {
        $out = [];
        foreach ($map as $value => $label) {
            $out[] = ['value' => (string) $value, 'label' => (string) $label];
        }

        return $out;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function distinctOptions(string $column): array
    {
        return Order::thisSite()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->map(fn ($v) => ['value' => (string) $v, 'label' => ucfirst((string) $v)])
            ->values()
            ->all();
    }
}
