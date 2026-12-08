<?php

namespace Dashed\DashedEcommerceCore\Filament\Resources;

use UnitEnum;
use BackedEnum;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Dashed\DashedCore\Models\User;
use Filament\Tables\Filters\Filter;
use Illuminate\Contracts\View\View;
use Dashed\DashedCore\Classes\Sites;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Filters\TernaryFilter;
use LynX39\LaraPdfMerger\Facades\PdfMerger;
use Dashed\DashedEcommerceCore\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Dashed\DashedEcommerceCore\Classes\Orders;
use Filament\Schemas\Components\Utilities\Get;
use Dashed\DashedEcommerceCore\Models\OrderLog;
use Dashed\DashedEcommerceCore\Classes\Countries;
use Dashed\DashedEcommerceCore\Classes\ParcelType;
use Dashed\DashedEcommerceCore\Mail\OrderNoteMail;
use Dashed\DashedEcommerceCore\Models\OrderPayment;
use Dashed\DashedEcommerceCore\Models\PaymentMethod;
use Dashed\DashedEcommerceCore\Models\ShippingMethod;
use Dashed\DashedEcommerceCore\Classes\CurrencyHelper;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Dashed\DashedCore\Classes\QueryHelpers\TokenizedSearch;
use Dashed\DashedEcommerceCore\Classes\ConceptOrderService;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\Display;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\Settings;
use Dashed\DashedEcommerceCore\Support\Orders\OrderPresence;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Pages\EditOrder;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Pages\ViewOrder;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Pages\ListOrders;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Pages\CreateOrder;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Pages\ModifyOrder;

class OrderResource extends Resource
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesResourceLabels;
    use WithFileUploads;
    use \Dashed\DashedCore\Filament\Concerns\HasLastEditedColumn;

    protected static ?string $model = Order::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = 'E-commerce';

    public static function getNavigationLabel(): string
    {
        return 'Bestellingen';
    }

    public static function getNavigationBadge(): ?string
    {
        return cache()->remember('orders_unhandled_count', 60, fn () => Order::unhandled()->count());
    }

    protected static ?string $label = 'Bestelling';

    protected static ?string $pluralLabel = 'Bestellingen';

    protected static ?int $navigationSort = 0;

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return "$record->invoice_id - $record->name";
    }

    public static function getGlobalSearchEloquentQuery(): EloquentBuilder
    {
        // Ook een vervangen order (orderwijziging) moet op nummer te vinden blijven.
        return parent::getGlobalSearchEloquentQuery()->whereIn('status', Order::PAID_STATUSES);
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return route('filament.dashed.resources.orders.view', ['record' => $record]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return array_merge([
            'hash',
            'id',
            'ip',
            'first_name',
            'last_name',
            'email',
            'street',
            'house_nr',
            'zip_code',
            'city',
            'country',
            'company_name',
            'btw_id',
            'note',
            'invoice_first_name',
            'invoice_last_name',
            'invoice_street',
            'invoice_house_nr',
            'invoice_zip_code',
            'invoice_city',
            'invoice_country',
            'invoice_id',
            'total',
            'subtotal',
            'btw',
            'discount',
            'status',
            'site_id',
            'trackAndTraces.code',
        ], collect(ecommerce()->builder('customOrderFields'))
            ->keys()
            ->map(fn ($key) => Str::snake($key))
            ->toArray());
    }

    public static function form(Schema $schema): Schema
    {
        $newSchema = [];

        $newSchema[] = Section::make(__('Account'))->columnSpanFull()
            ->schema([
                Select::make('user_id')
                    ->label(__('Gekoppeld account'))
                    ->nullable()
                    ->searchable()
                    ->getSearchResultsUsing(function (string $search) {
                        $userModel = config('auth.providers.users.model', User::class);

                        return TokenizedSearch::apply($userModel::query(), $search, ['first_name', 'last_name', 'email'])
                            ->limit(50)
                            ->get()
                            ->mapWithKeys(fn ($u) => [
                                $u->id => $u->name.($u->name !== $u->email ? ' ('.$u->email.')' : ''),
                            ])
                            ->toArray();
                    })
                    ->getOptionLabelUsing(function ($value) {
                        $userModel = config('auth.providers.users.model', User::class);
                        $u = $userModel::find($value);

                        return $u ? $u->name.($u->name !== $u->email ? ' ('.$u->email.')' : '') : null;
                    }),
            ])
            ->hiddenOn(ViewOrder::class)
            ->columns(1);

        $newSchema[] = Section::make(__('Persoonlijke informatie'))->columnSpanFull()
            ->schema([
                TextInput::make('first_name')
                    ->label(__('Voornaam'))
                    ->nullable()
                    ->maxLength(255),
                TextInput::make('last_name')
                    ->label(__('Achternaam'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label(__('Email'))
                    ->required()
                    ->maxLength(255)
                    ->email(),
                TextInput::make('phone_number')
                    ->label(__('Telefoonnummer'))
                    ->maxLength(255),
                TextInput::make('street')
                    ->label(__('Straat'))
                    ->maxLength(255)
                    ->reactive(),
                TextInput::make('house_nr')
                    ->label(__('Huisnummer'))
                    ->required(fn (Get $get) => $get('street'))
                    ->maxLength(255),
                TextInput::make('zip_code')
                    ->label(__('Postcode'))
                    ->required(fn (Get $get) => $get('street'))
                    ->maxLength(255),
                TextInput::make('city')
                    ->label(__('Stad'))
                    ->required(fn (Get $get) => $get('street'))
                    ->maxLength(255),
                Select::make('country')
                    ->label(__('Land'))
                    ->options(function () {
                        $countries = Countries::getAllSelectedCountries();
                        $options = [];
                        foreach ($countries as $country) {
                            $options[$country] = $country;
                        }

                        return $options;
                    })
                    ->required()
                    ->nullable()
                    ->lazy(),
                Textarea::make('note')
                    ->label(__('Notitie'))
                    ->nullable()
                    ->maxLength(5000)
                    ->columnSpanFull(),
            ])
            ->hiddenOn(ViewOrder::class)
            ->columns([
                'default' => 1,
                'lg' => 2,
            ]);

        $newSchema[] = Section::make(__('Bedrijfsinformatie'))->columnSpanFull()
            ->schema([
                TextInput::make('company_name')
                    ->label(__('Bedrijfsnaam'))
                    ->maxLength(255),
                TextInput::make('btw_id')
                    ->label(__('Btw ID'))
                    ->maxLength(255),
            ])
//            ->hiddenOn(ViewOrder::class)
            ->columns([
                'default' => 1,
                'lg' => 2,
            ]);

        $newSchema[] = Section::make(__('Factuur informatie'))->columnSpanFull()
            ->schema([
                TextInput::make('invoice_street')
                    ->label(__('Straat'))
                    ->maxLength(255)
                    ->reactive(),
                TextInput::make('invoice_house_nr')
                    ->label(__('Huisnummer'))
                    ->required(fn (Get $get) => $get('invoice_street'))
                    ->maxLength(255),
                TextInput::make('invoice_zip_code')
                    ->label(__('Postcode'))
                    ->required(fn (Get $get) => $get('invoice_street'))
                    ->maxLength(255),
                TextInput::make('invoice_city')
                    ->label(__('Stad'))
                    ->required(fn (Get $get) => $get('invoice_street'))
                    ->maxLength(255),
                Select::make('invoice_country')
                    ->label(__('Land'))
                    ->options(function () {
                        $countries = Countries::getAllSelectedCountries();
                        $options = [];
                        foreach ($countries as $country) {
                            $options[$country] = $country;
                        }

                        return $options;
                    })
                    ->required(fn (Get $get) => $get('invoice_street'))
                    ->nullable()
                    ->lazy(),
            ])
            ->hiddenOn(ViewOrder::class)
            ->columns([
                'default' => 1,
                'lg' => 2,
            ]);

        return $schema->schema($newSchema);
    }

    /**
     * Status filter logic extracted for testability.
     *
     * When the proforma filter is active the proformaAwaitingPayment() scope has
     * already constrained the query to status=concept + is_proforma=1.  Adding a
     * competing whereIn here would produce an impossible AND and return nothing,
     * so we read the proforma filter's live per-request state and skip.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  array<string,mixed>  $data
     * @param  mixed  $livewire  Filament-injected HasTable Livewire component
     */
    /**
     * The default value of the status filter.
     *
     * @var array<int, string>
     */
    public const DEFAULT_STATUS_FILTER = ['paid', 'partially_paid', 'waiting_for_confirmation'];

    /**
     * @param  array<int, string>  $values
     */
    public static function isDefaultStatusFilter(array $values): bool
    {
        $values = array_values(array_unique(array_map('strval', $values)));
        $default = self::DEFAULT_STATUS_FILTER;
        sort($values);
        sort($default);

        return $values === $default;
    }

    public static function statusFilterQuery(Builder $query, array $data, mixed $livewire): Builder
    {
        $proformaActive = (bool) ($livewire->getTableFilterState('proforma_awaiting_payment')['isActive'] ?? false);

        if ($proformaActive) {
            return $query;
        }

        $values = $data['values'] ?? [];

        if (empty($values)) {
            return $query;
        }

        // On the retouren tab (and while counting it) the default paid
        // statuses would hide every credit order; see OrderListTabs. Only the
        // default is skipped there: a status the admin chose still applies.
        if (is_object($livewire) && method_exists($livewire, 'ignoresStatusFilter') && $livewire->ignoresStatusFilter()
            && static::isDefaultStatusFilter($values)) {
            return $query;
        }

        return $query->whereIn('status', $values);
    }

    /**
     * Wie deze bestelling nu open heeft of ermee bezig is, zonder de ingelogde
     * gebruiker. Eén cache-many per rij; alleen bij kijkers een gebruikersquery.
     *
     * @return array{viewers: list<array<string, mixed>>, working_on: list<array<string, mixed>>}
     */
    public static function presenceForRow(int $orderId): array
    {
        return once(fn (): array => OrderPresence::presenceForMany([$orderId], auth()->id())[$orderId]
            ?? ['viewers' => [], 'working_on' => []]);
    }

    public static function hasPresence(int $orderId): bool
    {
        $presence = static::presenceForRow($orderId);

        return $presence['viewers'] !== [] || $presence['working_on'] !== [];
    }

    /**
     * Leesbaar label voor order_origin: own = Webshop, Bol, pos = Kassa/factuur
     * (kassa en handmatige factuurorders delen dezelfde waarde), etsy = Etsy.
     * Onbekende waarden blijven zichtbaar met een hoofdletter.
     */
    public static function originLabel(?string $origin): string
    {
        $origin = trim((string) $origin);

        return match (mb_strtolower($origin)) {
            '' => __('Overig'),
            'own' => __('Webshop'),
            'bol' => 'Bol',
            'pos' => __('Kassa/factuur'),
            'etsy' => 'Etsy',
            default => ucfirst($origin),
        };
    }

    public static function table(Table $table): Table
    {
        $orderOrigins = [];
        foreach (Order::distinct('order_origin')->pluck('order_origin')->unique() as $orderOrigin) {
            $orderOrigins[$orderOrigin] = static::originLabel($orderOrigin);
        }

        return $table
            // Ververst "kijkt"/"bezig" en nieuwe orders zonder herladen.
            ->poll('30s')
            ->columns([
                // A tap on the star flips the priority right in the table (same as the row action below).
                IconColumn::make('is_priority')
                    ->label(__('Prioriteit'))
                    ->boolean()
                    ->trueIcon('heroicon-s-star')
                    ->falseIcon('heroicon-o-star')
                    ->trueColor('warning')
                    ->falseColor('gray')
                    ->tooltip(fn ($record) => $record->is_priority ? __('Prioriteit uitzetten') : __('Markeer als prioriteit'))
                    ->action(function ($record) {
                        // forceFill: onafhankelijk van de mass-assignment-config van Order.
                        $record->forceFill(['is_priority' => ! $record->is_priority])->save();
                        \Dashed\DashedEcommerceCore\Models\OrderLog::logPriorityChange($record);
                    })
                    ->sortable()
                    ->toggleable(),
                IconColumn::make('on_hold_at')
                    ->label(__('On hold'))
                    ->state(fn ($record): bool => $record->on_hold_at !== null)
                    ->boolean()
                    ->trueIcon('heroicon-s-pause-circle')
                    ->falseIcon('heroicon-o-minus-small')
                    ->trueColor('warning')
                    ->falseColor('gray')
                    ->tooltip(fn ($record): ?string => $record->on_hold_at ? ($record->on_hold_reason ?: __('On hold')) : null)
                    ->sortable()
                    ->toggleable(),
                // Toegewezen medewerker, en daaronder wie de bestelling nu open heeft
                // ("kijkt") of ermee bezig is ("bezig"), met avatars. Per rij één
                // cache-many; de tabel pollt, zodat dit vanzelf bijwerkt.
                TextColumn::make('assignedUser.name')
                    ->label(__('Toegewezen aan'))
                    ->getStateUsing(fn ($record): ?string => $record->assignedUser?->name
                        ?? (static::hasPresence((int) $record->id) ? __('Niemand') : null))
                    ->formatStateUsing(fn ($state, $record) => new \Illuminate\Support\HtmlString(
                        '<span style="display:inline-flex;flex-direction:column;align-items:flex-start;gap:4px;">'
                        . ($record->assignedUser
                            ? '<span style="display:inline-flex;align-items:center;gap:6px;">'
                                . view('dashed-ecommerce-core::orders.partials.user-avatar', ['user' => $record->assignedUser, 'size' => 'sm'])->render()
                                . '<span>' . e($state) . '</span></span>'
                            : '<span>' . e($state) . '</span>')
                        . view('dashed-ecommerce-core::orders.partials.presence', ['presence' => static::presenceForRow((int) $record->id)])->render()
                        . '</span>'
                    ))
                    ->html()
                    ->placeholder('')
                    ->toggleable(),
                TextColumn::make('invoice_id')
                    ->label(__('Bestelling ID'))
                    ->toggleable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('order_origin')
                    ->label(__('Bron'))
                    ->badge()
                    ->formatStateUsing(fn ($state): string => static::originLabel($state))
                    ->toggleable()
                    ->sortable(),
                TextColumn::make('add_on')
                    ->label(__('Bijbestelling'))
                    ->visible(fn (): bool => Display::installed() && rescue(fn () => Settings::enabledForAnySite(), false, false))
                    ->toggleable()
                    ->badge()
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->getStateUsing(fn ($record): ?string => Display::listBadge($record)['label'] ?? null)
                    ->color(fn ($record): string => Display::listBadge($record)['color'] ?? 'gray'),
                TextColumn::make('payment_method')
                    ->label(__('Betaalmethode'))
                    ->toggleable()
                    ->getStateUsing(fn ($record) => $record->paidPaymentMethodsLabel())
                    ->limit(25)
                    // Sorteert op de methode van de eerste betaalde betaling;
                    // een order zonder betaalde betaling komt altijd achteraan.
                    ->sortable(query: function ($query, string $direction) {
                        $firstPaid = Order::firstPaidPaymentMethodNameQuery();

                        return $query
                            ->orderByRaw('(' . $firstPaid->toSql() . ') is null', $firstPaid->getBindings())
                            ->orderBy($firstPaid, $direction);
                    }),
                TextColumn::make('payment_status')
                    ->label(__('Betaalstatus'))
                    ->toggleable()
                    ->badge()
                    ->getStateUsing(fn ($record) => $record->orderStatus()['status'])
                    ->colors([
                        'primary' => fn ($state): bool => $state === 'Lopende aankoop',
                        'danger' => fn ($state): bool => $state === 'Geannuleerd',
                        'warning' => fn ($state): bool => in_array($state, ['Gedeeltelijk betaald', 'Retour']),
                        'success' => fn ($state): bool => in_array($state, ['Betaald', 'Wachten op betaling']),
                        'gray' => fn ($state): bool => $state === 'Concept',
                    ]),
                TextColumn::make('fulfillment_status')
                    ->label(__('Fulfillment status'))
                    ->toggleable()
                    ->badge()
                    ->getStateUsing(fn ($record) => $record->credit_for_order_id ? (Orders::getReturnStatusses()[$record->retour_status] ?? '') : (Orders::getFulfillmentStatusses()[$record->fulfillment_status] ?? ''))
                    ->colors([
                        'danger',
                        'warning' => fn ($state): bool => ($state === 'Ingepakt'),
                        'success' => fn ($state): bool => ($state === 'Afgehandeld' || $state === 'Verzonden' || $state == 'Klaar om opgehaald te worden'),
                    ]),
                TextColumn::make('parcel_type')
                    ->label(__('Verzendvorm'))
                    ->toggleable()
                    ->badge()
                    ->getStateUsing(fn ($record): string => ParcelType::forOrder($record)['label'])
                    ->color(fn ($record): array => ParcelType::filamentColor(ParcelType::forOrder($record)['key']))
                    ->icon(fn ($record): string => ParcelType::icon(ParcelType::forOrder($record)['key'])),
                TextColumn::make('deadline')
                    ->label(__('Deadline'))
                    ->toggleable()
                    ->badge()
                    ->getStateUsing(function ($record) {
                        $deadline = $record->effectiveDeadline();

                        if (! $deadline) {
                            return null;
                        }

                        return ($record->deadline_source === 'bol' ? 'Bol ' : '') . $deadline->format('d-m');
                    })
                    ->color(fn ($record): string => match ($record->deadlineUrgency()) {
                        'late', 'today' => 'danger',
                        'tomorrow' => 'warning',
                        default => 'gray',
                    })
                    ->tooltip(fn ($record): ?string => $record->deadlineLabel())
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderByDeadline($direction)),
                TextColumn::make('name')
                    ->label(__('Klant'))
                    ->toggleable()
                    ->searchable(array_merge([
                        'hash',
                        'id',
                        'ip',
                        'first_name',
                        'last_name',
                        'email',
                        'street',
                        'house_nr',
                        'zip_code',
                        'city',
                        'country',
                        'company_name',
                        'btw_id',
                        'note',
                        'invoice_first_name',
                        'invoice_last_name',
                        'invoice_street',
                        'invoice_house_nr',
                        'invoice_zip_code',
                        'invoice_city',
                        'invoice_country',
                        'invoice_id',
                        'total',
                        'subtotal',
                        'btw',
                        'discount',
                        'status',
                        'site_id',
                    ], collect(ecommerce()->builder('customOrderFields'))
                        ->keys()
                        ->map(fn ($key) => Str::snake($key))
                        ->toArray()))
                    // `name` is een accessor, geen kolom: sorteer zoals getNameAttribute() hem opbouwt.
                    ->sortable(query: fn ($query, string $direction) => $query
                        ->orderByRaw("coalesce(nullif(trim(concat_ws(' ', first_name, last_name)), ''), email) " . ($direction === 'desc' ? 'desc' : 'asc'))),
                TextColumn::make('total')
                    ->toggleable()
                    ->sortable()
                    ->label(__('Totaal'))
                    ->formatStateUsing(fn ($state) => CurrencyHelper::formatPrice($state)),
                TextColumn::make('orderProducts.name')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->getStateUsing(fn ($record) => str($record->orderProducts->map(fn ($product) => $product->name.' x '.$product->quantity)->join(', '))->limit(30))
                    ->tooltip(fn ($record) => $record->orderProducts->map(fn ($product) => $product->name.' x '.$product->quantity)->join(', '))
                    ->label(__('Bestelde producten'))
                    ->searchable(),
                TextColumn::make('trackAndTraces.code')
                    ->label(__('Track & trace'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->getStateUsing(fn ($record) => $record->trackAndTraces->pluck('code')->filter()->join(', '))
                    ->searchable(),
                TextColumn::make('created_at')
                    ->toggleable()
                    ->label(__('Aangemaakt op'))
                    ->getStateUsing(fn ($record) => $record->created_at->format('d-m-y H:i'))
                    ->tooltip(fn ($record) => $record->created_at->format('d-m-Y H:i:s'))
                    ->size('sm')
                    ->color('gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('utm_source')
                    ->label(__('Bron'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('utm_medium')
                    ->label(__('Medium'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('utm_campaign')
                    ->label(__('Campagne'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                static::lastEditedColumn(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('deadline')
                    ->label(__('Deadline'))
                    ->options([
                        'late' => __('Te laat'),
                        'today' => __('Vandaag'),
                        'tomorrow' => __('Morgen'),
                        'today_or_earlier' => __('Vandaag of eerder'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (! $value) {
                            return $query;
                        }

                        $table = $query->getModel()->getTable();
                        $expr = "COALESCE({$table}.deliver_by_date, {$table}.ship_by_date)";
                        $today = now()->toDateString();
                        $query->deadlineOpen();

                        return match ($value) {
                            'late' => $query->whereRaw("{$expr} < ?", [$today]),
                            'today' => $query->whereRaw("{$expr} = ?", [$today]),
                            'tomorrow' => $query->whereRaw("{$expr} = ?", [now()->addDay()->toDateString()]),
                            'today_or_earlier' => $query->whereRaw("{$expr} <= ?", [$today]),
                            default => $query,
                        };
                    }),
                Filter::make('is_priority')
                    ->toggle()
                    ->label(__('Alleen prioriteit'))
                    ->query(function (Builder $query, array $data): Builder {
                        if (! ($data['isActive'] ?? false)) {
                            return $query;
                        }

                        return $query->where('is_priority', true);
                    }),
                TernaryFilter::make('on_hold')
                    ->label(__('On hold'))
                    ->placeholder(__('Alle bestellingen'))
                    ->trueLabel(__('Alleen on hold'))
                    ->falseLabel(__('Zonder on hold'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('on_hold_at'),
                        false: fn (Builder $query) => $query->whereNull('on_hold_at'),
                    ),
                Filter::make('proforma_awaiting_payment')
                    ->toggle()
                    ->label(__('Wachtend op betaling (proforma)'))
                    ->query(function (Builder $query, array $data): Builder {
                        if (! ($data['isActive'] ?? false)) {
                            return $query;
                        }

                        return $query->proformaAwaitingPayment();
                    }),
                Filter::make('label_problems')
                    ->toggle()
                    ->label(__('Labels met problemen'))
                    ->query(fn (Builder $query, array $data): Builder => ($data['isActive'] ?? false) ? \Dashed\DashedEcommerceCore\Services\Shipping\LabelProblems\LabelProblemDetector::applyScope($query) : $query),
                Filter::make('on_account_open')
                    ->toggle()
                    ->label(__('Op rekening, openstaand'))
                    ->query(fn (Builder $query, array $data): Builder => ($data['isActive'] ?? false) ? $query->onAccountOpen() : $query),
                SelectFilter::make('status')
                    ->multiple()
                    ->form([
                        Select::make('values')
                            ->label(__('Betaalstatus'))
                            ->multiple()
                            ->options([
                                'paid' => __('Betaald'),
                                'partially_paid' => __('Gedeeltelijk betaald'),
                                'waiting_for_confirmation' => __('Wachten op bevestiging'),
                                'pending' => __('Lopende aankoop'),
                                'concept' => __('Concept'),
                                'cancelled' => __('Geannuleerd'),
                                'return' => __('Retour'),
                            ])
                            ->default(static::DEFAULT_STATUS_FILTER),
                    ])
                    ->query(fn (Builder $query, array $data, $livewire): Builder => static::statusFilterQuery($query, $data, $livewire)),
                SelectFilter::make('fulfillment_status')
                    ->multiple()
                    ->options(Orders::getFulfillmentStatusses() + [
                        'unhandled_virtual' => 'Onafgehandeld (alles behalve afgehandeld)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $values = $data['values'] ?? [];

                        // Widget-shortcut: ResourceFilterUrl stuurt
                        // filters[fulfillment_status][value]=unhandled mee.
                        // Strikt op 'unhandled' zodat de doorklik overeenkomt met
                        // de OrderUnhandledStat-teller. De brede variant blijft
                        // beschikbaar via de losse optie 'unhandled_virtual'.
                        if (isset($data['value']) && $data['value'] === 'unhandled') {
                            return $query->where('fulfillment_status', 'unhandled');
                        }

                        if (! is_array($values) || empty($values)) {
                            return $query;
                        }

                        if (in_array('unhandled_virtual', $values, true)) {
                            return $query->whereNotIn('fulfillment_status', ['handled', 'partially_handled']);
                        }

                        return $query->whereIn('fulfillment_status', $values);
                    }),
                SelectFilter::make('retour_status')
                    ->multiple()
                    ->options(Orders::getReturnStatusses()),
                SelectFilter::make('order_origin')
                    ->label(__('Kanaal'))
                    ->multiple()
                    ->options($orderOrigins),
                Filter::make('start_date')
                    ->form([
                        DatePicker::make('start_date')
                            ->label(__('Startdatum')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['start_date'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            );
                    }),
                Filter::make('end_date')
                    ->form([
                        DatePicker::make('end_date')
                            ->label(__('Einddatum')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['end_date'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),
                SelectFilter::make('utm_source')
                    ->label(__('Bron (UTM)'))
                    ->multiple()
                    ->searchable()
                    ->options(fn () => Order::query()
                        ->whereNotNull('utm_source')
                        ->where('utm_source', '!=', '')
                        ->groupBy('utm_source')
                        ->orderBy('utm_source')
                        ->pluck('utm_source', 'utm_source')
                        ->toArray()),
                SelectFilter::make('utm_medium')
                    ->label(__('Medium (UTM)'))
                    ->multiple()
                    ->searchable()
                    ->options(fn () => Order::query()
                        ->whereNotNull('utm_medium')
                        ->where('utm_medium', '!=', '')
                        ->groupBy('utm_medium')
                        ->orderBy('utm_medium')
                        ->pluck('utm_medium', 'utm_medium')
                        ->toArray()),
                SelectFilter::make('utm_campaign')
                    ->label(__('Campagne (UTM)'))
                    ->multiple()
                    ->searchable()
                    ->options(fn () => Order::query()
                        ->whereNotNull('utm_campaign')
                        ->where('utm_campaign', '!=', '')
                        ->groupBy('utm_campaign')
                        ->orderBy('utm_campaign')
                        ->pluck('utm_campaign', 'utm_campaign')
                        ->toArray()),
                SelectFilter::make('payment_method')
                    ->label(__('Betaalmethode'))
                    ->multiple()
                    ->searchable()
                    ->options(fn () => static::paymentMethodFilterOptions())
                    ->query(fn ($query, array $data) => $query->when(
                        filled($data['values'] ?? null),
                        fn ($query) => $query->paidWithPaymentMethod($data['values']),
                    )),
                SelectFilter::make('failed_payment_method')
                    ->label(__('Mislukte betaling met'))
                    ->multiple()
                    ->searchable()
                    ->options(fn () => static::paymentMethodFilterOptions())
                    ->query(fn ($query, array $data) => $query->when(
                        filled($data['values'] ?? null),
                        fn ($query) => $query->withFailedPaymentAttempt($data['values']),
                    )),
                SelectFilter::make('shipping_method_id')
                    ->label(__('Verzendmethode'))
                    ->multiple()
                    ->searchable()
                    ->options(fn () => static::shippingMethodFilterOptions()),
                SelectFilter::make('country')
                    ->label(__('Land'))
                    ->multiple()
                    ->searchable()
                    ->options(fn () => Order::query()
                        ->whereNotNull('country')
                        ->where('country', '!=', '')
                        ->groupBy('country')
                        ->orderBy('country')
                        ->pluck('country', 'country')
                        ->toArray()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('togglePriority')
                    ->label(fn ($record) => $record->is_priority ? __('Prioriteit uitzetten') : __('Markeer als prioriteit'))
                    ->icon(fn ($record) => $record->is_priority ? 'heroicon-s-star' : 'heroicon-o-star')
                    ->color(fn ($record) => $record->is_priority ? 'warning' : 'gray')
                    ->action(function ($record) {
                        // forceFill: onafhankelijk van de mass-assignment-config van Order.
                        $record->forceFill(['is_priority' => ! $record->is_priority])->save();
                        \Dashed\DashedEcommerceCore\Models\OrderLog::logPriorityChange($record);
                    }),
                Action::make('toggleOnHold')
                    ->label(fn ($record) => $record->isOnHold() ? __('Van on hold halen') : __('On hold zetten'))
                    ->icon('heroicon-o-pause-circle')
                    ->color('warning')
                    ->visible(fn ($record) => ! $record->credit_for_order_id)
                    ->modalHeading(fn ($record) => $record->isOnHold() ? __('Van on hold halen') : __('On hold zetten'))
                    ->modalSubmitActionLabel(fn ($record) => $record->isOnHold() ? __('Vrijgeven') : __('On hold zetten'))
                    ->schema(fn ($record) => $record?->isOnHold() ? [] : [
                        Textarea::make('reason')
                            ->label(__('Reden'))
                            ->placeholder(__('Bijv. wacht op akkoord van de klant over de gravering'))
                            ->rows(3)
                            ->maxLength(1000),
                    ])
                    ->action(function ($record, array $data) {
                        $record->isOnHold() ? $record->releaseHold() : $record->putOnHold($data['reason'] ?? null);
                    }),
                Action::make('deleteDraft')
                    ->label(__('Verwijderen'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn ($record) => $record->isDeletableDraft())
                    ->requiresConfirmation()
                    ->modalHeading(__('Concept/proforma verwijderen'))
                    ->modalDescription(__('Deze concept- of proforma-bestelling zonder factuur en zonder betaling wordt verwijderd (herstelbaar).'))
                    ->action(function ($record) {
                        ConceptOrderService::deleteDraft($record);

                        Notification::make()->success()->title(__('Bestelling verwijderd'))->send();
                    }),
                Action::make('quickActions')
                    ->button()
                    ->label(__('Acties'))
                    ->color('primary')
                    ->modalContent(fn (Order $record): View => view(
                        'dashed-ecommerce-core::orders.quick-view-order',
                        ['order' => $record],
                    ))
                    ->extraModalFooterActions([
                        Action::make('changeFulfillmentStatus')
                            ->label(__('Verander fulfillment status'))
                            ->color('primary')
                            ->fillForm(function ($record) {
                                return [
                                    'fulfillmentStatus' => $record->fulfillment_status,
                                ];
                            })
                            ->schema([
                                Select::make('fulfillmentStatus')
                                    ->label(__('Verander fulfilment status'))
                                    ->options(Orders::getFulfillmentStatusses())
                                    ->required(),
                            ])
                            ->visible(fn ($record) => ! $record->credit_for_order_id)
                            ->action(function ($record, $data) {
                                if ($record->fulfillment_status == $data['fulfillmentStatus']) {
                                    Notification::make()
                                        ->danger()
                                        ->title(__('Bestelling heeft al deze fulfillment status'))
                                        ->send();

                                    return;
                                }

                                // changeFulfillmentStatus() logt de wijziging zelf in de orderlogs.
                                $record->changeFulfillmentStatus($data['fulfillmentStatus']);

                                Notification::make()
                                    ->success()
                                    ->title(__('Bestelling fulfillment status aangepast'))
                                    ->send();
                            }),
                        Action::make('changeRetourFulfillmentStatus')
                            ->label(__('Verander retour fulfillment status'))
                            ->color('primary')
                            ->fillForm(function ($record) {
                                return [
                                    'retourStatus' => $record->retour_status,
                                ];
                            })
                            ->schema([
                                Select::make('retourStatus')
                                    ->label(__('Verander retour status'))
                                    ->options(Orders::getReturnStatusses())
                                    ->required(),
                            ])
                            ->visible(fn ($record) => $record->credit_for_order_id)
                            ->action(function ($record, $data) {
                                if ($record->retour_status == $data['retourStatus']) {
                                    Notification::make()
                                        ->danger()
                                        ->title(__('Bestelling heeft al deze retour status'))
                                        ->send();

                                    return;
                                }

                                $record->retour_status = $data['retourStatus'];
                                $record->save();

                                $orderLog = new OrderLog();
                                $orderLog->order_id = $record->id;
                                $orderLog->user_id = Auth::user()->id;
                                $orderLog->tag = 'order.changed-retour-status-to-'.$data['retourStatus'];
                                $orderLog->save();

                                Notification::make()
                                    ->success()
                                    ->title(__('Bestelling retour status aangepast'))
                                    ->send();
                            }),
                        Action::make('sendConfirmationEmail')
                            ->label(__('Stuur bevestigingsmail'))
                            ->color('primary')
                            ->fillForm(function ($record) {
                                return [
                                    'email' => $record->email,
                                ];
                            })
                            ->schema([
                                TextInput::make('email')
                                    ->label(__('Stuur de email naar'))
                                    ->email()
                                    ->required(),
                            ])
                            ->action(function ($record, $data) {
                                if (Orders::sendNotification($record, $data['email'], auth()->user())) {
                                    Notification::make()
                                        ->success()
                                        ->title(__('De bevestigingsmail is verstuurd'))
                                        ->send();

                                    return;
                                }

                                // Niet "verstuurd" zeggen als hij niet weg is; de reden
                                // staat in het logboek van de bestelling.
                                Notification::make()
                                    ->danger()
                                    ->title(__('De bevestigingsmail kon niet worden verstuurd'))
                                    ->body(__('De reden staat in het logboek onderaan deze bestelling, bij de regel "heeft de bestellings mail NIET laten versturen".'))
                                    ->send();
                            }),
                        Action::make('createOrderLog')
                            ->label(__('Maak bestellings notitie'))
                            ->color('primary')
                            ->fillForm(function ($record) {
                                return [
                                    'emailSubject' => 'Je bestelling is bijgewerkt',
                                ];
                            })
                            ->schema([
                                Toggle::make('publicForCustomer')
                                    ->label(__('Zichtbaar voor klant'))
                                    ->default(false)
                                    ->reactive(),
                                Toggle::make('sendEmailToCustomer')
                                    ->label(__('Moet de klant een notificatie van deze notitie ontvangen?'))
                                    ->default(false)
                                    ->visible(fn (Get $get) => $get('publicForCustomer'))
                                    ->reactive(),
                                TextInput::make('emailSubject')
                                    ->label(__('Onderwerp van de mail'))
                                    ->visible(fn (Get $get) => $get('publicForCustomer') && $get('sendEmailToCustomer')),
                                FileUpload::make('images')
                                    ->name('Bestanden')
                                    ->multiple()
                                    ->downloadable()
                                    ->openable()
                                    ->reorderable()
                                    ->acceptedFileTypes(['image/*', 'application/pdf'])
                                    ->directory('dashed/orders/logs/images')
                                    ->maxSize(50000),
                                Textarea::make('note')
                                    ->label(__('Notitie'))
                                    ->placeholder(__('Typ hier je notitie'))
                                    ->required()
                                    ->minLength(3)
                                    ->maxLength(1500)
                                    ->rows(3),
                            ])
                            ->action(function ($record, $data) {
                                $orderLog = new OrderLog();
                                $orderLog->order_id = $record->id;
                                $orderLog->user_id = Auth::user()->id;
                                $orderLog->tag = 'order.note.created';
                                $orderLog->note = $data['note'];
                                $orderLog->public_for_customer = $data['publicForCustomer'];
                                $orderLog->send_email_to_customer = $data['publicForCustomer'] && $data['sendEmailToCustomer'];
                                $orderLog->email_subject = $data['emailSubject'] ?? 'Je bestelling is bijgewerkt';

                                $orderLog->images = $data['images'];
                                $orderLog->save();

                                if ($orderLog->send_email_to_customer) {
                                    try {
                                        Mail::to($record->email)->send(new OrderNoteMail($record, $orderLog));
                                    } catch (\Exception $exception) {
                                    }
                                }

                                Notification::make()
                                    ->success()
                                    ->title(__('De notitie is aangemaakt'))
                                    ->send();
                            }),
                    ])
                    ->modalHeading(__('Bestelling bekijken'))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Sluiten'))
                    ->action(function (Order $record, array $data): void {
                        // Via de gewone weg, zodat elke wijziging in het
                        // orderlogboek komt (en de fulfillment-mail/event vuurt).
                        if (isset($data['fulfillment_status'])) {
                            $record->changeFulfillmentStatus($data['fulfillment_status']);
                        }
                        if (isset($data['retour_status']) && $data['retour_status'] !== $record->retour_status) {
                            $record->retour_status = $data['retour_status'];
                            $record->save();

                            OrderLog::createLog(orderId: $record->id, tag: 'order.changed-retour-status-to-' . $data['retour_status']);
                        }
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('downloadInvoices')
                    ->label(__('Download facturen'))
                    ->color('primary')
                    ->action(function (Collection $records, array $data) {
                        $hash = Str::random();
                        $pdfMerger = PdfMerger::init();

                        $hasPdf = false;
                        foreach ($records as $order) {
                            $url = $order->downloadInvoiceUrl();

                            if ($url) {
                                $invoice = Storage::disk('dashed')->get('dashed/invoices/invoice-'.$order->invoice_id.'-'.$order->hash.'.pdf');
                                Storage::disk('public')->put('/dashed/tmp-exports/'.$hash.'/invoices-to-export/invoice-'.$order->invoice_id.'-'.$order->hash.'.pdf', $invoice);
                                $invoicePath = storage_path('app/public/dashed/tmp-exports/'.$hash.'/invoices-to-export/invoice-'.$order->invoice_id.'-'.$order->hash.'.pdf');
                                $pdfMerger->addPDF($invoicePath, 'all');
                                $hasPdf = true;
                            }
                        }

                        if ($hasPdf) {
                            $pdfMerger->merge();

                            $invoicePath = '/dashed/tmp-exports/'.$hash.'/invoices/exported-invoice.pdf';
                            Storage::disk('public')->put($invoicePath, '');
                            $pdfMerger->save(storage_path('app/public'.$invoicePath));
                            Notification::make()
                                ->title(__('De export is gedownload'))
                                ->success()
                                ->send();

                            return Storage::disk('public')->download($invoicePath);
                        } else {
                            Notification::make()
                                ->title(__('Geen facturen om te downloaden'))
                                ->success()
                                ->send();
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('downloadPackingSlips')
                    ->label(__('Download pakbonnen'))
                    ->color('primary')
                    ->action(function (Collection $records, array $data) {
                        $hash = Str::random();
                        $pdfMerger = PdfMerger::init();

                        $hasPdf = false;
                        foreach ($records as $order) {
                            $url = $order->downloadPackingSlipUrl();

                            if ($url) {
                                $packingSlip = Storage::disk('dashed')->get('dashed/packing-slips/packing-slip-'.$order->invoice_id.'-'.$order->hash.'.pdf');
                                Storage::disk('public')->put('/dashed/tmp-exports/'.$hash.'/packing-slips-to-export/packing-slip-'.$order->invoice_id.'-'.$order->hash.'.pdf', $packingSlip);
                                $packingSlipPath = storage_path('app/public/dashed/tmp-exports/'.$hash.'/packing-slips-to-export/packing-slip-'.$order->invoice_id.'-'.$order->hash.'.pdf');
                                $pdfMerger->addPDF($packingSlipPath, 'all');
                                $hasPdf = true;
                            }
                        }

                        if ($hasPdf) {
                            $pdfMerger->merge();

                            $invoicePath = '/dashed/tmp-exports/'.$hash.'/packing-slips/exported-packing-slip.pdf';
                            Storage::disk('public')->put($invoicePath, '');
                            $pdfMerger->save(storage_path('app/public'.$invoicePath));
                            Notification::make()
                                ->title(__('De export is gedownload'))
                                ->success()
                                ->send();

                            return Storage::disk('public')->download($invoicePath);
                        } else {
                            Notification::make()
                                ->title(__('Geen pakbonnen om te downloaden'))
                                ->success()
                                ->send();
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('changeFulfillmentStatus')
                    ->color('primary')
                    ->label(__('Fulfillment status'))
                    ->schema([
                        Select::make('fulfillment_status')
                            ->label(__('Veranderd fulfillment status naar'))
                            ->options(Orders::getFulfillmentStatusses())
                            ->required(),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        foreach ($records as $record) {
                            $record->changeFulfillmentStatus($data['fulfillment_status']);
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('deleteDrafts')
                    ->label(__('Concepten/proforma verwijderen'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $deleted = 0;
                        foreach ($records as $record) {
                            if ($record->isDeletableDraft()) {
                                ConceptOrderService::deleteDraft($record);
                                $deleted++;
                            }
                        }

                        if ($deleted === 0) {
                            Notification::make()
                                ->warning()
                                ->title(__('Geen verwijderbare bestellingen in de selectie'))
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title(__(':aantal bestelling(en) verwijderd', ['aantal' => $deleted]))
                            ->send();
                    }),
            ])
            ->modifyQueryUsing(fn ($query, $livewire) => static::modifyTableQueryForLastEdited(
                Display::eagerLoadForList($query->without('orderProducts')->with(array_merge(
                    ['mainPaymentMethod', 'orderPayments.paymentMethod', 'assignedUser'],
                    ParcelType::eagerLoads(),
                    // Hidden by default; only load the codes when the column is switched on.
                    static::isListColumnVisible($livewire, 'trackAndTraces.code') ? ['trackAndTraces'] : [],
                )))
            ))
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormSchema(fn (array $filters): array => static::filtersFormLayout($filters))
            ->filtersFormColumns(1)
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->deferFilters(false)
            ->persistColumnSearchesInSession()
            ->persistFiltersInSession();
    }

    protected static function isListColumnVisible(mixed $livewire, string $column): bool
    {
        if (! is_object($livewire) || ! method_exists($livewire, 'isTableColumnToggledHidden')) {
            return true;
        }

        return ! $livewire->isTableColumnToggledHidden($column);
    }

    /**
     * Filters above the list: the four the design shows (period, channel,
     * payment status, shipping method) always visible, the rest in a
     * collapsed section. Any filter not named here lands in that section,
     * so a filter added later is never lost.
     *
     * @param  array<string, \Filament\Schemas\Components\Group>  $filters
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function filtersFormLayout(array $filters): array
    {
        $primaryNames = ['start_date', 'end_date', 'order_origin', 'status', 'shipping_method_id'];

        $primary = array_values(array_intersect_key($filters, array_flip($primaryNames)));
        $rest = array_values(array_diff_key($filters, array_flip($primaryNames)));

        return [
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 5])
                ->schema($primary),
            Section::make(__('Meer filters'))
                ->collapsible()
                ->collapsed()
                ->compact()
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->schema($rest),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected static function shippingMethodFilterOptions(): array
    {
        // The order list spans every site, so with more than one site the
        // site name goes in the label: methods often share a name per site.
        $multipleSites = Sites::getAmountOfSites() > 1;
        $siteNames = collect(Sites::getSites())->mapWithKeys(fn ($site) => [(string) $site['id'] => (string) ($site['name'] ?? $site['id'])]);

        return ShippingMethod::query()
            ->with('shippingZone')
            ->get()
            ->mapWithKeys(function (ShippingMethod $shippingMethod) use ($multipleSites, $siteNames) {
                $label = (string) $shippingMethod->name;
                $siteId = (string) ($shippingMethod->shippingZone?->site_id ?? $shippingMethod->site_id ?? '');

                if ($multipleSites && $siteId !== '') {
                    $label .= ' (' . ($siteNames[$siteId] ?? $siteId) . ')';
                }

                return [$shippingMethod->id => $label];
            })
            ->sort()
            ->toArray();
    }

    /**
     * Betaalmethodes voor de filters op betaalmethode: de actieve, plus
     * verwijderde methodes waar nog betalingen aan hangen.
     *
     * @return array<int, string>
     */
    protected static function paymentMethodFilterOptions(): array
    {
        return PaymentMethod::withTrashed()
            ->where(fn ($query) => $query
                ->whereNull('deleted_at')
                ->orWhereIn('id', OrderPayment::query()->whereNotNull('payment_method_id')->select('payment_method_id')))
            ->get()
            ->mapWithKeys(fn (PaymentMethod $paymentMethod) => [
                $paymentMethod->id => $paymentMethod->trashed()
                    ? __(':naam (verwijderd)', ['naam' => $paymentMethod->name])
                    : $paymentMethod->name,
            ])
            ->sort()
            ->toArray();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'create' => CreateOrder::route('/create'),
            'edit' => EditOrder::route('/{record}/edit'),
            'view' => ViewOrder::route('/{record}/view'),
            'modify' => ModifyOrder::route('/{record}/modify'),
        ];
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }
}
