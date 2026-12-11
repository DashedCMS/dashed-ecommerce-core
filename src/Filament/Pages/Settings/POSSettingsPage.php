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

    public function mount(): void
    {
        $formData = [];
        $formData["cash_register_available"] = Customsetting::get('cash_register_available', null, false);
        $formData["receipt_printer_connector_type"] = Customsetting::get('receipt_printer_connector_type', null, '');
        $formData["receipt_printer_connector_descriptor"] = Customsetting::get('receipt_printer_connector_descriptor', null, '');
        $formData["cash_register_track_cash_book"] = Customsetting::get('cash_register_track_cash_book', null, '');
        $formData["cash_register_amount"] = Customsetting::get('cash_register_amount', null, 0);
        $formData["pos_auto_print_receipt"] = Customsetting::get('pos_auto_print_receipt', null, true);
        $formData["pos_fulfillment_status_after_payment"] = POSHelper::fulfillmentStatusAfterPayment();
        $formData["pos_auto_print_other_orders"] = Customsetting::get('pos_auto_print_other_orders', null, false);
        $formData["pos_allow_proforma"] = Customsetting::get('pos_allow_proforma', null, false);
        $formData["pos_enabled"] = Customsetting::get('pos_enabled', null, false);
        $formData["pos_site_id"] = Customsetting::get('pos_site_id', Sites::getFirstSite()['id'], '');
        $formData["pos_layout"] = Customsetting::get('pos_layout', null, 'classic');

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $newSchema = [
            TextEntry::make("POS instellingen voor")
                ->label(__('POS instellingen'))
                ->columnSpanFull(),
            Toggle::make("pos_enabled")
                ->reactive()
                ->label(__('POS activeren')),
            Select::make("pos_site_id")
                ->label(__('Site van de kassa'))
                ->helperText(__('De kassa verkoopt voor deze site: producten, prijzen, voorraad, betaalmethodes en bestellingen. Leeg: de site van het domein waarop de kassa open staat.'))
                ->options(collect(Sites::getSites())->pluck('name', 'id')->all())
                ->placeholder(__('Volgt het domein'))
                ->visible(fn (Get $get) => Sites::getAmountOfSites() > 1 && $get("pos_enabled")),
            Select::make("pos_layout")
                ->label(__('Kassa-layout'))
                ->helperText(__('Klassiek = de bestaande indeling. Modern = de nieuwe, opgeschoonde indeling.'))
                ->options([
                    'classic' => __('Klassiek'),
                    'modern' => __('Modern (nieuw)'),
                ])
                ->default('classic')
                ->selectablePlaceholder(false)
                ->native(false)
                ->visible(fn (Get $get) => $get("pos_enabled")),
            Select::make("receipt_printer_connector_type")
                ->options([
                    'cups' => __('cups'),
                    'network' => __('network'),
                    'windows' => __('windows'),
                ])
                ->reactive()
                ->visible(fn (Get $get) => $get("pos_enabled"))
                ->label(__('Bonnen printer connectie type')),
            TextInput::make("receipt_printer_connector_descriptor")
                ->label(__('Naam van de printer'))
                ->visible(fn (Get $get) => $get("pos_enabled"))
                ->required(fn (Get $get) => $get("receipt_printer_connector_type")),
            Toggle::make("cash_register_available")
                ->reactive()
                ->visible(fn (Get $get) => $get("pos_enabled"))
                ->label(__('Kassa beschikbaar')),
            Toggle::make("cash_register_track_cash_book")
                ->label(__('Kasboek bijhouden'))
                ->reactive()
                ->visible(fn (Get $get) => $get("pos_enabled") && $get("cash_register_available")),
            TextInput::make("cash_register_amount")
                ->label(__('Bedrag in de kassa'))
                ->required()
                ->numeric()
                ->prefix('€')
                ->minValue(0)
                ->maxValue(100000)
                ->visible(fn (Get $get) => $get("pos_enabled") && $get("cash_register_track_cash_book")),
            Toggle::make("pos_auto_print_receipt")
                ->label(__('Automatisch een bon printen na een bestelling'))
                ->visible(fn (Get $get) => $get("pos_enabled"))
                ->reactive(),
            Toggle::make("pos_auto_print_other_orders")
                ->label(__('Automatisch een bon printen bestellingen buiten de kassa om'))
                ->visible(fn (Get $get) => $get("pos_enabled"))
                ->reactive(),
            Select::make("pos_fulfillment_status_after_payment")
                ->label(__('Fulfilmentstatus na betaling'))
                ->helperText(__('De status die een betaalde kassabestelling krijgt. Kies Niet afgehandeld als kassabestellingen via de gewone afhandeling lopen.'))
                ->options(fn () => array_map(fn (string $label) => __($label), Orders::getFulfillmentStatusses()))
                ->selectablePlaceholder(false)
                ->required(fn (Get $get) => $get("pos_enabled"))
                ->visible(fn (Get $get) => $get("pos_enabled")),
            Toggle::make("pos_allow_proforma")
                ->label(__('Proforma vanuit POS toestaan'))
                ->visible(fn (Get $get) => $get("pos_enabled"))
                ->reactive(),
        ];

        return $schema->schema([
            Section::make($newSchema)->columnSpanFull()
                ->columns(2),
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
        $sites = Sites::getSites();

        // Geldt voor de installatie; staat op de eerste site, zoals de IP-lijst.
        Customsetting::set('pos_site_id', (string) ($this->form->getState()["pos_site_id"] ?? ''), Sites::getFirstSite()['id']);

        foreach ($sites as $site) {
            if ($this->form->getState()["pos_enabled"]) {
                Customsetting::set('cash_register_available', $this->form->getState()["cash_register_available"] ?? false, $site['id']);
                Customsetting::set('cash_register_track_cash_book', $this->form->getState()["cash_register_track_cash_book"] ?? false, $site['id']);
                Customsetting::set('cash_register_amount', $this->form->getState()["cash_register_amount"] ?? 0, $site['id']);
                Customsetting::set('receipt_printer_connector_type', $this->form->getState()["receipt_printer_connector_type"] ?? '', $site['id']);
                Customsetting::set('receipt_printer_connector_descriptor', $this->form->getState()["receipt_printer_connector_descriptor"] ?? '', $site['id']);
                Customsetting::set('pos_auto_print_receipt', $this->form->getState()["pos_auto_print_receipt"] ?? false, $site['id']);
                Customsetting::set('pos_fulfillment_status_after_payment', $this->form->getState()["pos_fulfillment_status_after_payment"] ?? 'handled', $site['id']);
                Customsetting::set('pos_auto_print_other_orders', $this->form->getState()["pos_auto_print_other_orders"] ?? false, $site['id']);
                Customsetting::set('pos_allow_proforma', $this->form->getState()["pos_allow_proforma"] ?? false, $site['id']);
                Customsetting::set('pos_layout', $this->form->getState()["pos_layout"] ?? 'classic', $site['id']);
            }
            Customsetting::set('pos_enabled', $this->form->getState()["pos_enabled"], $site['id']);
        }

        Notification::make()
            ->title(__('De POS instellingen zijn opgeslagen'))
            ->success()
            ->send();
    }
}
