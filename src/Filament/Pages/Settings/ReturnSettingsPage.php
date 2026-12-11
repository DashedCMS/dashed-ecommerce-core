<?php

namespace Dashed\DashedEcommerceCore\Filament\Pages\Settings;

use UnitEnum;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\DatePicker;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedPages\Models\Page as PageModel;
use Dashed\DashedCore\Traits\HasSettingsPermission;
use Dashed\DashedEcommerceCore\Models\ProductCategory;
use Dashed\DashedEcommerceCore\Classes\PerSiteSettings;

class ReturnSettingsPage extends Page
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasSettingsPermission;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-arrow-uturn-left';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'Retour-instellingen';
    protected static string | UnitEnum | null $navigationGroup = 'Retouren';
    protected static ?string $title = 'Retour-instellingen';
    protected static ?int $navigationSort = 10;

    protected string $view = 'dashed-core::settings.pages.default-settings';

    public array $data = [];

    public function mount(): void
    {
        $formData = [];

        foreach (Sites::getSites() as $site) {
            $sid = $site['id'];
            $f = fn (string $name) => PerSiteSettings::field($name, $sid);
            $maxAmount = Customsetting::get('returns_auto_accept_max_amount', $sid);

            $formData[$f('return_page_id')] = Customsetting::get('return_page_id', $sid);
            $formData[$f('returns_schema_return_fees')] = Customsetting::get('returns_schema_return_fees', $sid) === 'free' ? 'free' : 'customer';
            $formData[$f('returns_auto_accept_enabled')] = (bool) Customsetting::get('returns_auto_accept_enabled', $sid, false);
            $formData[$f('returns_auto_accept_max_days')] = (int) Customsetting::get('returns_auto_accept_max_days', $sid, 14);
            $formData[$f('returns_auto_accept_excluded_category_ids')] = (array) (Customsetting::get('returns_auto_accept_excluded_category_ids', $sid) ?: []);
            $formData[$f('returns_auto_accept_excluded_order_origins')] = (array) (Customsetting::get('returns_auto_accept_excluded_order_origins', $sid) ?: []);
            $formData[$f('returns_auto_accept_max_amount')] = ($maxAmount === '' ? null : $maxAmount);
            $formData[$f('returns_refund_days')] = (int) Customsetting::get('returns_refund_days', $sid, 14);
            $formData[$f('returns_charge_shipping_below_threshold')] = (bool) Customsetting::get('returns_charge_shipping_below_threshold', $sid, false);
            $formData[$f('returns_charge_shipping_from')] = Customsetting::get('returns_charge_shipping_from', $sid);
        }

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $categoryOptions = ProductCategory::all()->pluck('name', 'id');

        $orderOrigins = [];
        foreach (Order::distinct('order_origin')->pluck('order_origin')->unique() as $orderOrigin) {
            if ($orderOrigin) {
                $orderOrigins[$orderOrigin] = ucfirst($orderOrigin);
            }
        }

        $tabs = PerSiteSettings::tabs(function (array $site) use ($categoryOptions, $orderOrigins): array {
            $f = fn (string $name) => PerSiteSettings::field($name, $site['id']);

            return [
                Section::make(__('Retourpagina'))
                    ->columnSpanFull()
                    ->schema([
                        Select::make($f('return_page_id'))
                            ->label(__('Standaard retourpagina'))
                            ->helperText(__('De pagina met het retourformulier waar klanten hun retour aanmelden. Wordt automatisch aangemaakt; hier kun je een andere pagina kiezen.'))
                            ->searchable()
                            ->options(PageModel::pluck('name', 'id')),
                        Select::make($f('returns_schema_return_fees'))
                            ->label(__('Kosten van de retourzending'))
                            ->helperText(__('Gaat mee in de productgegevens voor Google. Laat dit gelijk aan wat op je retourpagina en in Merchant Center staat.'))
                            ->options([
                                'customer' => __('Klant betaalt de retourzending'),
                                'free' => __('Gratis retourneren (wij betalen)'),
                            ])
                            ->required(),
                    ]),

                Section::make(__('Automatisch goedkeuren'))
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make($f('returns_auto_accept_enabled'))
                            ->label(__('Retouren automatisch goedkeuren'))
                            ->helperText(__('Keur binnenkomende retouren automatisch goed wanneer ze aan de onderstaande voorwaarden voldoen.')),
                        TextInput::make($f('returns_auto_accept_max_days'))
                            ->label(__('Automatisch goedkeuren binnen (dagen)'))
                            ->numeric()
                            ->minValue(1)
                            ->default(14)
                            ->suffix(__('dagen')),
                    ])
                    ->columns(2),

                Section::make(__('Verwerken'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make($f('returns_refund_days'))
                            ->label(__('Terugbetaling binnen (dagen)'))
                            ->helperText(__('Staat als :refundDays: in de mail "Retour: verwerkt".'))
                            ->numeric()
                            ->minValue(1)
                            ->default(14)
                            ->suffix(__('dagen')),
                    ])
                    ->columns(2),

                Section::make(__('Gratis verzending'))
                    ->columnSpanFull()
                    ->description(__('Zakt een gratis verzonden bestelling door een deelretour of deelannulering onder de drempel, dan stelt het systeem voor het normale verzendtarief in te houden op de terugbetaling. Zet dit alleen aan als het in je voorwaarden en bij je verzendinformatie staat.'))
                    ->schema([
                        Toggle::make($f('returns_charge_shipping_below_threshold'))
                            ->label(__('Verzendkosten voorstellen als de bestelling onder de drempel zakt'))
                            ->live(),
                        DatePicker::make($f('returns_charge_shipping_from'))
                            ->label(__('Geldt voor bestellingen vanaf'))
                            ->helperText(__('De dag waarop de voorwaarde op de site kwam. Oudere bestellingen blijven erbuiten.'))
                            ->required(fn ($get) => (bool) $get($f('returns_charge_shipping_below_threshold')))
                            ->visible(fn ($get) => (bool) $get($f('returns_charge_shipping_below_threshold'))),
                    ]),

                Section::make(__('Uitsluitingen'))
                    ->columnSpanFull()
                    ->schema([
                        Select::make($f('returns_auto_accept_excluded_category_ids'))
                            ->label(__('Uitgesloten categorieen'))
                            ->helperText(__('Retouren met een product uit deze categorieen worden niet automatisch goedgekeurd.'))
                            ->multiple()
                            ->searchable()
                            ->options($categoryOptions),
                        Select::make($f('returns_auto_accept_excluded_order_origins'))
                            ->label(__('Uitgesloten herkomsten (order origins)'))
                            ->helperText(__('Retouren van bestellingen met deze herkomst worden niet automatisch goedgekeurd.'))
                            ->multiple()
                            ->searchable()
                            ->options($orderOrigins),
                        TextInput::make($f('returns_auto_accept_max_amount'))
                            ->label(__('Maximaal retourbedrag (leeg = geen limiet)'))
                            ->numeric()
                            ->minValue(0)
                            ->prefix('€'),
                    ])
                    ->columns(2),
            ];
        });

        return $schema
            ->statePath('data')
            ->schema([$tabs]);
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('Opslaan'))
                ->action('save'),
        ];
    }

    public function submit(): void
    {
        $this->save();
    }

    public function save(): void
    {
        static::store($this->form->getState());

        Notification::make()->title(__('Instellingen opgeslagen'))->success()->send();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function store(array $state, ?array $sites = null): void
    {
        foreach ($sites ?? Sites::getSites() as $site) {
            $sid = $site['id'];
            $value = fn (string $name) => $state[PerSiteSettings::field($name, $sid)] ?? null;

            Customsetting::set('return_page_id', $value('return_page_id') ?? '', $sid);
            Customsetting::set('returns_schema_return_fees', $value('returns_schema_return_fees') === 'free' ? 'free' : 'customer', $sid);
            Customsetting::set('returns_auto_accept_enabled', ! empty($value('returns_auto_accept_enabled')) ? '1' : '0', $sid);
            Customsetting::set('returns_auto_accept_max_days', (int) ($value('returns_auto_accept_max_days') ?: 14), $sid);
            Customsetting::set('returns_auto_accept_excluded_category_ids', array_values(array_map('intval', (array) ($value('returns_auto_accept_excluded_category_ids') ?? []))), $sid);
            Customsetting::set('returns_auto_accept_excluded_order_origins', array_values((array) ($value('returns_auto_accept_excluded_order_origins') ?? [])), $sid);

            $maxAmount = $value('returns_auto_accept_max_amount');
            Customsetting::set('returns_auto_accept_max_amount', ($maxAmount === '' || $maxAmount === null) ? '' : $maxAmount, $sid);

            Customsetting::set('returns_refund_days', (int) ($value('returns_refund_days') ?: 14), $sid);

            Customsetting::set('returns_charge_shipping_below_threshold', ! empty($value('returns_charge_shipping_below_threshold')) ? '1' : '0', $sid);
            if (! empty($value('returns_charge_shipping_from'))) {
                Customsetting::set('returns_charge_shipping_from', Carbon::parse($value('returns_charge_shipping_from'))->toDateString(), $sid);
            }
        }
    }
}
