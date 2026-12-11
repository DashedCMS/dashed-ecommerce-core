<?php

namespace Dashed\DashedEcommerceCore\Filament\Pages\Settings;

use UnitEnum;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Dashed\ReceiptPrinter\ReceiptPrinter;
use Dashed\DashedCore\Models\Customsetting;
use Filament\Infolists\Components\TextEntry;
use Dashed\DashedEcommerceCore\Classes\Orders;
use Filament\Schemas\Components\Utilities\Get;
use Dashed\DashedEcommerceCore\Classes\POSHelper;
use Dashed\DashedEcommerceCore\Classes\PerSiteSettings;
use Dashed\DashedCore\Traits\HasSettingsPermission;

class POSSettingsPage extends Page
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasSettingsPermission;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'POS instellingen';
    protected static string|UnitEnum|null $navigationGroup = 'Systeem';
    protected static ?string $title = 'POS instellingen';

    protected string $view = 'dashed-core::settings.pages.default-settings';
    public array $data = [];

    /**
     * veldnaam => [sleutel, standaard]. Elke site heeft zijn eigen kassa-instellingen;
     * `pos_site_id` (welke site de kassa verkoopt) staat los hiervan en geldt voor
     * de hele installatie.
     */
    public const SITE_FIELDS = [
        'pos_enabled' => ['pos_enabled', false],
        'pos_layout' => ['pos_layout', 'classic'],
        'receipt_printer_connector_type' => ['receipt_printer_connector_type', ''],
        'receipt_printer_connector_descriptor' => ['receipt_printer_connector_descriptor', ''],
        'cash_register_available' => ['cash_register_available', false],
        'cash_register_track_cash_book' => ['cash_register_track_cash_book', ''],
        'cash_register_amount' => ['cash_register_amount', 0],
        'pos_auto_print_receipt' => ['pos_auto_print_receipt', true],
        'pos_auto_print_other_orders' => ['pos_auto_print_other_orders', false],
        'pos_allow_proforma' => ['pos_allow_proforma', false],
    ];

    public function mount(): void
    {
        $formData = PerSiteSettings::load(self::SITE_FIELDS);

        foreach (Sites::getSites() as $site) {
            $formData[PerSiteSettings::field('pos_fulfillment_status_after_payment', $site['id'])] = POSHelper::fulfillmentStatusAfterPayment($site['id']);
        }

        $formData['pos_site_id'] = Customsetting::get('pos_site_id', Sites::getFirstSite()['id'], '');

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $tabs = PerSiteSettings::tabs(function (array $site): array {
            $sid = $site['id'];
            $f = fn (string $name) => PerSiteSettings::field($name, $sid);

            return [
                TextEntry::make("POS instellingen voor {$sid}")
                    ->label(__('POS instellingen'))
                    ->columnSpanFull(),
                Toggle::make($f('pos_enabled'))
                    ->reactive()
                    ->label(__('POS activeren')),
                Select::make($f('pos_layout'))
                    ->label(__('Kassa-layout'))
                    ->helperText(__('Klassiek = de bestaande indeling. Modern = de nieuwe, opgeschoonde indeling.'))
                    ->options([
                        'classic' => __('Klassiek'),
                        'modern' => __('Modern (nieuw)'),
                    ])
                    ->default('classic')
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->visible(fn (Get $get) => $get($f('pos_enabled'))),
                Select::make($f('receipt_printer_connector_type'))
                    ->options([
                        'cups' => __('cups'),
                        'network' => __('network'),
                        'windows' => __('windows'),
                    ])
                    ->reactive()
                    ->visible(fn (Get $get) => $get($f('pos_enabled')))
                    ->label(__('Bonnen printer connectie type')),
                TextInput::make($f('receipt_printer_connector_descriptor'))
                    ->label(__('Naam van de printer'))
                    ->visible(fn (Get $get) => $get($f('pos_enabled')))
                    ->required(fn (Get $get) => $get($f('receipt_printer_connector_type'))),
                Toggle::make($f('cash_register_available'))
                    ->reactive()
                    ->visible(fn (Get $get) => $get($f('pos_enabled')))
                    ->label(__('Kassa beschikbaar')),
                Toggle::make($f('cash_register_track_cash_book'))
                    ->label(__('Kasboek bijhouden'))
                    ->reactive()
                    ->visible(fn (Get $get) => $get($f('pos_enabled')) && $get($f('cash_register_available'))),
                TextInput::make($f('cash_register_amount'))
                    ->label(__('Bedrag in de kassa'))
                    ->required()
                    ->numeric()
                    ->prefix('€')
                    ->minValue(0)
                    ->maxValue(100000)
                    ->visible(fn (Get $get) => $get($f('pos_enabled')) && $get($f('cash_register_track_cash_book'))),
                Toggle::make($f('pos_auto_print_receipt'))
                    ->label(__('Automatisch een bon printen na een bestelling'))
                    ->visible(fn (Get $get) => $get($f('pos_enabled')))
                    ->reactive(),
                Toggle::make($f('pos_auto_print_other_orders'))
                    ->label(__('Automatisch een bon printen bestellingen buiten de kassa om'))
                    ->visible(fn (Get $get) => $get($f('pos_enabled')))
                    ->reactive(),
                Select::make($f('pos_fulfillment_status_after_payment'))
                    ->label(__('Fulfilmentstatus na betaling'))
                    ->helperText(__('De status die een betaalde kassabestelling krijgt. Kies Niet afgehandeld als kassabestellingen via de gewone afhandeling lopen.'))
                    ->options(fn () => array_map(fn (string $label) => __($label), Orders::getFulfillmentStatusses()))
                    ->selectablePlaceholder(false)
                    ->required(fn (Get $get) => $get($f('pos_enabled')))
                    ->visible(fn (Get $get) => $get($f('pos_enabled'))),
                Toggle::make($f('pos_allow_proforma'))
                    ->label(__('Proforma vanuit POS toestaan'))
                    ->visible(fn (Get $get) => $get($f('pos_enabled')))
                    ->reactive(),
            ];
        });

        return $schema->schema([
            Select::make('pos_site_id')
                ->label(__('Site van de kassa'))
                ->helperText(__('De kassa verkoopt voor deze site: producten, prijzen, voorraad, betaalmethodes en bestellingen. Leeg: de site van het domein waarop de kassa open staat. Geldt voor de hele installatie.'))
                ->options(collect(Sites::getSites())->pluck('name', 'id')->all())
                ->placeholder(__('Volgt het domein'))
                ->visible(fn () => Sites::getAmountOfSites() > 1)
                ->columnSpanFull(),
            $tabs,
        ])->statePath('data');
    }

    protected function getActions(): array
    {
        return [
            Action::make('testPrinter')
                ->label(__('Test bonnen printer'))
                ->visible(Customsetting::get('receipt_printer_connector_type', default: false))
                ->action(function () {
                    try {
                        $printer = new ReceiptPrinter();
                        $printer->init(
                            Customsetting::get('receipt_printer_connector_type'),
                            Customsetting::get('receipt_printer_connector_descriptor')
                        );
                        $printer->setCurrency('€');
                        $printer->setStore(rand(1000, 10000), 'Store name', 'Store address', 'Store phone', 'Store email', 'Store website');
                        $printer->addItem('Dit is een test transactie', 1, 1234);

                        $printer->printReceipt();
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title(__('Er is een fout opgetreden'))
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('testRegister')
                ->label(__('Test kassalade'))
                ->visible(Customsetting::get('receipt_printer_connector_type', default: false) && Customsetting::get('cash_register_available', default: false))
                ->action(function () {
                    try {
                        $printer = new ReceiptPrinter();
                        $printer->init(
                            Customsetting::get('receipt_printer_connector_type'),
                            Customsetting::get('receipt_printer_connector_descriptor')
                        );
                        $printer->openDrawer();
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title(__('Er is een fout opgetreden'))
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    public function submit()
    {
        static::store($this->form->getState());

        Notification::make()
            ->title(__('De POS instellingen zijn opgeslagen'))
            ->success()
            ->send();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function store(array $state): void
    {
        // Geldt voor de installatie; staat op de eerste site, zoals de IP-lijst.
        Customsetting::set('pos_site_id', (string) ($state['pos_site_id'] ?? ''), Sites::getFirstSite()['id']);

        foreach (Sites::getSites() as $site) {
            $sid = $site['id'];
            $value = fn (string $name) => $state[PerSiteSettings::field($name, $sid)] ?? null;

            if ($value('pos_enabled')) {
                Customsetting::set('cash_register_available', (bool) $value('cash_register_available'), $sid);
                Customsetting::set('cash_register_track_cash_book', (bool) $value('cash_register_track_cash_book'), $sid);
                Customsetting::set('cash_register_amount', $value('cash_register_amount') ?? 0, $sid);
                Customsetting::set('receipt_printer_connector_type', $value('receipt_printer_connector_type') ?? '', $sid);
                Customsetting::set('receipt_printer_connector_descriptor', $value('receipt_printer_connector_descriptor') ?? '', $sid);
                Customsetting::set('pos_auto_print_receipt', (bool) $value('pos_auto_print_receipt'), $sid);
                Customsetting::set('pos_fulfillment_status_after_payment', $value('pos_fulfillment_status_after_payment') ?? 'handled', $sid);
                Customsetting::set('pos_auto_print_other_orders', (bool) $value('pos_auto_print_other_orders'), $sid);
                Customsetting::set('pos_allow_proforma', (bool) $value('pos_allow_proforma'), $sid);
                Customsetting::set('pos_layout', $value('pos_layout') ?? 'classic', $sid);
            }

            Customsetting::set('pos_enabled', (bool) $value('pos_enabled'), $sid);
        }
    }
}
