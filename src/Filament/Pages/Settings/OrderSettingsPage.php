<?php

namespace Dashed\DashedEcommerceCore\Filament\Pages\Settings;

use UnitEnum;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Dashed\DashedCore\Models\User;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Dashed\DashedCore\Classes\Locales;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Classes\PerSiteSettings;
use Filament\Forms\Components\CheckboxList;
use Dashed\DashedEcommerceCore\Models\Order;
use Filament\Infolists\Components\TextEntry;
use Dashed\DashedEcommerceCore\Classes\Orders;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Schema as DBSchema;
use Dashed\DashedCore\Traits\HasSettingsPermission;
use Dashed\DashedEcommerceCore\Classes\OrderOrigins;
use Dashed\DashedCore\Notifications\NotificationChannels;
use Dashed\DashedEcommerceCore\Jobs\BackfillApiSubscriptionsJob;

class OrderSettingsPage extends Page
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasSettingsPermission;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'Bestelling instellingen';
    protected static string|UnitEnum|null $navigationGroup = 'Systeem';
    protected static ?string $title = 'Bestelling instellingen';

    protected string $view = 'dashed-core::settings.pages.default-settings';

    public array $data = [];

    public function mount(): void
    {
        $formData = [];
        $sites = Sites::getSites();
        $locales = Locales::getLocales();
        foreach ($sites as $site) {
            $formData["notification_invoice_emails_{$site['id']}"] = Customsetting::get('notification_invoice_emails', $site['id']);
            $formData["notification_low_stock_emails_{$site['id']}"] = Customsetting::get('notification_low_stock_emails', $site['id']);
            $formData["notification_bcc_order_emails_{$site['id']}"] = Customsetting::get('notification_bcc_order_emails', $site['id']);
            $formData["revenue_alarm_enabled_{$site['id']}"] = (bool) Customsetting::get('revenue_alarm_enabled', $site['id'], true);
            $formData["checkout_error_alert_enabled_{$site['id']}"] = (bool) Customsetting::get('checkout_error_alert_enabled', $site['id'], true);
            $formData["notification_checkout_error_emails_{$site['id']}"] = Customsetting::get('notification_checkout_error_emails', $site['id']);

            $overridesForSite = Customsetting::get('admin_notify_per_order_origin', $site['id'], []);
            $overridesForSite = is_array($overridesForSite) ? $overridesForSite : [];
            $channels = NotificationChannels::all();
            foreach (OrderOrigins::all($site['id']) as $origin) {
                $originOverride = $overridesForSite[$origin['key']] ?? null;
                foreach ($channels as $channel) {
                    $formKey = "admin_notify_origin_{$site['id']}_{$origin['key']}_{$channel['key']}";

                    if (is_bool($originOverride)) {
                        $formData[$formKey] = $originOverride;

                        continue;
                    }

                    if (is_array($originOverride) && array_key_exists($channel['key'], $originOverride)) {
                        $formData[$formKey] = (bool) $originOverride[$channel['key']];

                        continue;
                    }

                    $formData[$formKey] = $origin['default_notify'];
                }
            }

            $formData["cart_suggestions_enabled_{$site['id']}"] = filter_var(Customsetting::get('cart_suggestions_enabled', $site['id'], '1'), FILTER_VALIDATE_BOOLEAN);
            $formData["cart_suggestions_limit_cart_{$site['id']}"] = (int) Customsetting::get('cart_suggestions_limit_cart', $site['id'], '6');
            $formData["cart_suggestions_limit_checkout_{$site['id']}"] = (int) Customsetting::get('cart_suggestions_limit_checkout', $site['id'], '4');
            $formData["cart_suggestions_limit_popup_{$site['id']}"] = (int) Customsetting::get('cart_suggestions_limit_popup', $site['id'], '3');
            $formData["cart_suggestions_boost_slots_{$site['id']}"] = (int) Customsetting::get('cart_suggestions_boost_slots', $site['id'], '3');
            $formData["cart_suggestions_gap_min_factor_{$site['id']}"] = (float) Customsetting::get('cart_suggestions_gap_min_factor', $site['id'], '0.8');
            $formData["cart_suggestions_gap_max_factor_{$site['id']}"] = (float) Customsetting::get('cart_suggestions_gap_max_factor', $site['id'], '1.5');
            $formData["cart_suggestions_require_in_stock_{$site['id']}"] = filter_var(Customsetting::get('cart_suggestions_require_in_stock', $site['id'], '1'), FILTER_VALIDATE_BOOLEAN);
            $formData["cart_suggestions_fallback_random_{$site['id']}"] = filter_var(Customsetting::get('cart_suggestions_fallback_random', $site['id'], '1'), FILTER_VALIDATE_BOOLEAN);
        }

        $formData = array_merge($formData, PerSiteSettings::load(self::SITE_FIELDS, $sites));
        foreach ($sites as $site) {
            $formData["apis_{$site['id']}"] = Customsetting::get('apis', $site['id'], []) ?? [];
            $formData["attribution_tracking_enabled_{$site['id']}"] = (bool) ($formData["attribution_tracking_enabled_{$site['id']}"] ?? true);
            $formData["attribution_show_on_invoice_{$site['id']}"] = (bool) ($formData["attribution_show_on_invoice_{$site['id']}"] ?? false);
            $formData["order_handled_flow_review_url_{$site['id']}"] = (string) ($formData["order_handled_flow_review_url_{$site['id']}"] ?? '');
            $formData["order_flow_max_sends_per_run_{$site['id']}"] = (int) ($formData["order_flow_max_sends_per_run_{$site['id']}"] ?? 0);
        }
        $formData["invoice_printer_connector_type"] = Customsetting::get('invoice_printer_connector_type', null, '');
        $formData["invoice_printer_connector_descriptor"] = Customsetting::get('invoice_printer_connector_descriptor', null, '');
        $formData["packing_slip_printer_connector_type"] = Customsetting::get('packing_slip_printer_connector_type', null, '');
        $formData["packing_slip_printer_connector_descriptor"] = Customsetting::get('packing_slip_printer_connector_descriptor', null, '');
        $formData["invoice_printer_connector_type"] = Customsetting::get('invoice_printer_connector_type', null, '');
        $formData["invoice_printer_connector_descriptor"] = Customsetting::get('invoice_printer_connector_descriptor', null, '');

        foreach ($locales as $locale) {
            $formData["track_and_trace_mail_enabled_{$locale['id']}"] = (bool) Customsetting::get('track_and_trace_mail_enabled', null, '1', $locale['id']);

            foreach (Orders::getFulfillmentStatusses() as $fulfillmentStatus => $name) {
                $formData["fulfillment_status_{$fulfillmentStatus}_enabled_{$locale['id']}"] = Customsetting::get('fulfillment_status_' . $fulfillmentStatus . '_enabled', null, false, $locale['id']) ? true : false;
            }
        }

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $sites = Sites::getSites();
        $locales = Locales::getLocales();
        $tabGroups = [];

        $apiFields = [];

        foreach (forms()->builder('orderApiClasses') as $api) {
            foreach ($api['class']::formFields() as $field) {
                $apiFields[] = $field
                    ->visible(fn (Get $get) => $get('class') == $api['class']);
            }
        }

        $newSchema = [
            TextEntry::make('label')
                ->state("Algemene instelling voor bestellingen"),
            Section::make(__('Facturen printer'))->columnSpanFull()
                ->schema([
                    Select::make("invoice_printer_connector_type")
                        ->options([
                            'cups' => __('cups'),
                            'network' => __('network'),
                            'windows' => __('windows'),
                        ])
                        ->reactive()
                        ->label(__('Printer connectie type')),
                    TextInput::make("invoice_printer_connector_descriptor")
                        ->label(__('Naam van de printer'))
                        ->required(fn (Get $get) => $get("invoice_printer_connector_type"))
                        ->reactive()
                        ->helperText(__('Als je dit koppelt worden de facturen automatisch geprint als ze worden aangemaakt bij een nieuwe bestelling')),
                ])
                ->columns(2),
            Section::make(__('Pakbon printer'))->columnSpanFull()
                ->schema([
                    Select::make("packing_slip_printer_connector_type")
                        ->options([
                            'cups' => __('cups'),
                            'network' => __('network'),
                            'windows' => __('windows'),
                        ])
                        ->reactive()
                        ->label(__('Printer connectie type')),
                    TextInput::make("packing_slip_printer_connector_descriptor")
                        ->label(__('Naam van de printer'))
                        ->required(fn (Get $get) => $get("packing_slip_printer_connector_type"))
                        ->reactive()
                        ->helperText(__('Als je dit koppelt worden de pakbonnen automatisch geprint als ze worden aangemaakt bij een nieuwe bestelling')),
                ])
                ->columns(2),
        ];

        $tabGroups[] = Section::make()->columnSpanFull()
            ->schema($newSchema)
            ->columns([
                'default' => 1,
                'lg' => 2,
            ]);

        $tabs = [];
        foreach ($sites as $site) {
            $channels = NotificationChannels::all();
            $newSchema = [
                TextEntry::make("Notificaties voor bestellingen op {$site['name']}")
                    ->state('Stel extra opties in voor de notificaties.')
                    ->columnSpan(2),
                TagsInput::make("notification_invoice_emails_{$site['id']}")
                    ->suggestions(User::query()->panelUsers()->pluck('email')->toArray())
                    ->label(__('Emails om de bevestigingsmail van een bestelling naar te sturen'))
                    ->placeholder(__('Voer een email in'))
                    ->reactive(),
                TagsInput::make("notification_low_stock_emails_{$site['id']}")
                    ->suggestions(User::query()->panelUsers()->pluck('email')->toArray())
                    ->label(__('Emails om de notificaties van lage voorraad naartoe te sturen'))
                    ->placeholder(__('Voer een email in'))
                    ->reactive(),
                TagsInput::make("notification_bcc_order_emails_{$site['id']}")
                    ->suggestions(User::query()->panelUsers()->pluck('email')->toArray())
                    ->label(__('Emails om alle bestel notificaties van de klant naar te sturen in BCC'))
                    ->placeholder(__('Voer een email in'))
                    ->reactive(),
                Toggle::make("checkout_error_alert_enabled_{$site['id']}")
                    ->label(__('Mail bij checkoutfouten'))
                    ->helperText(__('Mail als een klant niet kan afrekenen door een opvallende formulierfout (bijv. een onbekend land, een verkeerd postcodeformaat of drie keer hetzelfde veld). Hoogstens één mail per winkelwagen per dag. Alle fouten staan ook bij de winkelwagen en onder Statistieken → Checkout-uitval.'))
                    ->reactive()
                    ->columnSpanFull(),
                TagsInput::make("notification_checkout_error_emails_{$site['id']}")
                    ->suggestions(User::query()->panelUsers()->pluck('email')->toArray())
                    ->label(__('Emails voor checkoutfouten'))
                    ->helperText(__('Leeg = de emails voor de bevestigingsmail van een bestelling.'))
                    ->placeholder(__('Voer een email in'))
                    ->visible(fn ($get) => (bool) $get("checkout_error_alert_enabled_{$site['id']}"))
                    ->columnSpanFull(),
                Toggle::make("revenue_alarm_enabled_{$site['id']}")
                    ->label(__('Omzetalarm'))
                    ->helperText(__('Mail en melding als er drie uur lang duidelijk minder betaalde bestellingen binnenkomen dan normaal op dat moment van de week. Meestal betekent dat een kapotte checkout of betaalprovider.'))
                    ->columnSpanFull(),
                Repeater::make("apis_{$site['id']}")
                    ->label(__('APIs'))
                    ->helperText(__('Stel hier in welke APIs er bij een nieuwe bestelling aangeroepen moeten worden.'))
                    ->visible(count(forms()->builder('orderApiClasses')))
                    ->reactive()
                    ->schema(fn (Get $get) => array_merge([
                        Select::make('class')
                            ->label(__('API class'))
                            ->options(collect(forms()->builder('orderApiClasses'))->pluck('name', 'class')->toArray())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->reactive(),
                        Toggle::make('sync_always')
                            ->label(__('Altijd synchroniseren (ook zonder marketing-toestemming)'))
                            ->helperText(__('Standaard wordt deze API alleen aangeroepen als de klant in de checkout marketing-toestemming heeft gegeven. Zet aan om altijd te syncen.'))
                            ->default(false)
                            ->columnSpanFull(),
                    ], $apiFields))
                    ->columnSpanFull()
                    ->addActionLabel(__('API toevoegen'))
                    ->columns([
                        'default' => 1,
                        'lg' => 2,
                    ]),
                Section::make(__('UTM- / herkomst-tracking'))
                    ->description(__('Vangt UTM-parameters (utm_source, utm_medium, ...) en click-IDs (gclid, fbclid, msclkid) automatisch op uit de querystring zodra een bezoeker op de webshop landt. Deze waardes worden bewaard op de winkelwagen en bij plaatsing op de bestelling, zodat je per bestelling kunt zien via welk kanaal of welke campagne een klant binnenkwam.'))
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make("attribution_tracking_enabled_{$site['id']}")
                            ->label(__('UTM-tracking inschakelen'))
                            ->helperText(__('Als dit uitstaat, slaat de middleware geen UTM-parameters meer op. Bestaande data op orders blijft bewaard.'))
                            ->default(true),
                        Toggle::make("attribution_show_on_invoice_{$site['id']}")
                            ->label(__('Toon UTM-velden in factuur-PDF'))
                            ->helperText(__('Voegt een klein blok met de bron-, medium- en campagne-waardes onderaan de factuur toe. Standaard uit, want klanten hoeven dit normaal niet te zien.'))
                            ->default(false),
                    ])
                    ->columns(2),
                Section::make(__('Order opvolg flow'))
                    ->description(__('Globale fallback voor de :reviewUrl: variabele in de order-opvolg-mails. Wordt alleen gebruikt wanneer een flow geen eigen review-URLs heeft staan.'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make("order_handled_flow_review_url_{$site['id']}")
                            ->label(__('Standaard review-URL'))
                            ->helperText(__('Wordt als :reviewUrl: in opvolg-mails ingevuld wanneer de flow zelf geen review-URLs heeft staan. Vul per flow meerdere URLs in om A/B-testen tussen platformen mogelijk te maken.'))
                            ->url()
                            ->maxLength(2048)
                            ->columnSpanFull(),
                        TextInput::make("order_flow_max_sends_per_run_{$site['id']}")
                            ->label(__('Max. opvolg-mails per verzendronde'))
                            ->helperText(__('Begrenst hoeveel opvolg-mails de verzender per run (uurlijks) verstuurt voor bestellingen van deze site. Handig om een grote achterstand gespreid te versturen i.p.v. in één keer. 0 = geen limiet.'))
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->columnSpanFull(),
                    ])
                    ->columns(1),
                Section::make(__('Admin notificaties per bestel kanaal'))
                    ->columnSpanFull()
                    ->schema(
                        collect(OrderOrigins::all($site['id']))
                            ->map(fn ($origin) => Section::make($origin['label'])
                                ->schema(
                                    collect($channels)
                                        ->map(fn ($channel) => Toggle::make("admin_notify_origin_{$site['id']}_{$origin['key']}_{$channel['key']}")
                                            ->label($channel['label'])
                                            ->inline(false))
                                        ->all()
                                )
                                ->columns(max(1, count($channels))))
                            ->all()
                    )
                    ->visible(count($channels) > 0)
                    ->collapsible()
                    ->collapsed(),
            ];

            $tabs[] = Tab::make($site['id'])
                ->label(ucfirst($site['name']))
                ->schema($newSchema)
                ->columns([
                    'default' => 1,
                    'lg' => 2,
                ]);
        }
        $tabGroups[] = Tabs::make('Sites')
            ->tabs($tabs);

        $tabs = [];
        foreach ($locales as $locale) {
            $newSchema = [
                TextEntry::make('label')
                    ->state("Fulfillment notificaties voor {$locale['name']}")
                    ->helperText(__('Vink hieronder aan welke fulfillment-status wijzigingen een mail naar de klant triggeren. De onderwerp- en inhoud-velden beheer je per status via de E-mail templates.')),
            ];

            $newSchema = array_merge($newSchema, [
                Toggle::make("track_and_trace_mail_enabled_{$locale['id']}")
                    ->label(__('Mail klant bij een nieuwe track & trace'))
                    ->helperText(__('Staat dit uit, dan krijgt de klant geen aparte mail zodra er een verzendlabel wordt aangemaakt. De trackingcode zit ook in de fulfillment-statusmails hieronder, dus zet bijvoorbeeld "Ingepakt" aan om de klant op dat moment te informeren. Voeg je zelf een track & trace toe, dan kies je per keer of de klant een mail krijgt.'))
                    ->reactive()
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 2,
                    ]),
            ]);

            foreach (Orders::getFulfillmentStatusses() as $fulfillmentStatus => $name) {
                $newSchema = array_merge($newSchema, [
                    Toggle::make("fulfillment_status_{$fulfillmentStatus}_enabled_{$locale['id']}")
                        ->label(__('Mail klant bij status ":status"', ['status' => $name]))
                        ->reactive()
                        ->columnSpan([
                            'default' => 1,
                            'lg' => 2,
                        ]),
                ]);
            }

            $tabs[] = Tab::make($locale['id'])
                ->label(ucfirst($locale['name']))
                ->schema($newSchema)
                ->columns([
                    'default' => 1,
                    'lg' => 2,
                ]);
        }
        $tabGroups[] = Tabs::make('Sites')
            ->tabs($tabs);

        $tabs = [];
        foreach ($sites as $site) {
            $tabs[] = Tab::make("suggestions-{$site['id']}")
                ->label('Suggesties - '.ucfirst($site['name']))
                ->schema([
                    Toggle::make("cart_suggestions_enabled_{$site['id']}")
                        ->label(__('Cart-suggesties aan'))
                        ->helperText(__('Master kill-switch voor alle voorgestelde producten in cart, checkout en popup.'))
                        ->columnSpanFull(),
                    TextInput::make("cart_suggestions_limit_cart_{$site['id']}")
                        ->label(__('Aantal kaarten - cart-pagina'))
                        ->numeric()->minValue(1)->maxValue(20)->default(6),
                    TextInput::make("cart_suggestions_limit_checkout_{$site['id']}")
                        ->label(__('Aantal kaarten - checkout'))
                        ->numeric()->minValue(1)->maxValue(20)->default(4),
                    TextInput::make("cart_suggestions_limit_popup_{$site['id']}")
                        ->label(__('Aantal kaarten - cart popup'))
                        ->numeric()->minValue(1)->maxValue(10)->default(3),
                    TextInput::make("cart_suggestions_boost_slots_{$site['id']}")
                        ->label(__('Gegarandeerde slots voor gap-closers'))
                        ->helperText(__('Aantal posities dat gereserveerd is voor producten die gratis verzending overbruggen.'))
                        ->numeric()->minValue(0)->maxValue(10)->default(3),
                    TextInput::make("cart_suggestions_gap_min_factor_{$site['id']}")
                        ->label(__('Gap-factor min'))
                        ->helperText(__('Sweet-spot ondergrens als factor van het gap (default 0.8 = 80%).'))
                        ->numeric()->step(0.1)->default(0.8),
                    TextInput::make("cart_suggestions_gap_max_factor_{$site['id']}")
                        ->label(__('Gap-factor max'))
                        ->helperText(__('Sweet-spot bovengrens als factor van het gap (default 1.5 = 150%).'))
                        ->numeric()->step(0.1)->default(1.5),
                    Toggle::make("cart_suggestions_require_in_stock_{$site['id']}")
                        ->label(__('Alleen producten met voorraad')),
                    Toggle::make("cart_suggestions_fallback_random_{$site['id']}")
                        ->label(__('Random fallback aan'))
                        ->helperText(__('Vult op met willekeurige producten als cross-sell + categorie-match niet genoeg geeft.')),
                ])
                ->columns(['default' => 1, 'lg' => 2]);
        }
        $tabGroups[] = Tabs::make('Suggesties')
            ->tabs($tabs);

        return $schema->schema($tabGroups)
            ->statePath('data');
    }

    /**
     * Per site, met de tab van die site. `apis` en de review-URL horen bij de
     * winkel waar de bestelling binnenkomt; ze stonden eerst op de eerste site.
     */
    public const SITE_FIELDS = [
        'attribution_tracking_enabled' => ['attribution_tracking_enabled', true],
        'attribution_show_on_invoice' => ['attribution_show_on_invoice', false],
        'order_handled_flow_review_url' => ['order_handled_flow_review_url', ''],
        'order_flow_max_sends_per_run' => ['order_flow_max_sends_per_run', 0],
    ];

    /**
     * @param  array<string, mixed>  $state
     */
    public static function storeSiteSettings(array $state, ?array $sites = null): void
    {
        PerSiteSettings::persist($state, [
            'attribution_tracking_enabled' => ['attribution_tracking_enabled', fn ($v) => (bool) ($v ?? true)],
            'attribution_show_on_invoice' => ['attribution_show_on_invoice', fn ($v) => (bool) $v],
            'order_handled_flow_review_url' => ['order_handled_flow_review_url', fn ($v) => (string) ($v ?? '')],
            'order_flow_max_sends_per_run' => ['order_flow_max_sends_per_run', fn ($v) => (int) ($v ?? 0)],
            'apis' => ['apis', fn ($v) => array_values((array) ($v ?? []))],
        ], $sites);
    }

    public function submit()
    {
        $sites = Sites::getSites();
        $locales = Locales::getLocales();
        $formState = $this->form->getState();

        foreach ($sites as $site) {
            $emails = $this->form->getState()["notification_invoice_emails_{$site['id']}"];
            foreach ($emails ?? [] as $key => $email) {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    unset($emails[$key]);
                }
            }
            Customsetting::set('notification_invoice_emails', $emails, $site['id']);
            $formState["notification_invoice_emails_{$site['id']}"] = $emails;

            $emails = $this->form->getState()["notification_low_stock_emails_{$site['id']}"];
            foreach ($emails ?? [] as $key => $email) {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    unset($emails[$key]);
                }
            }
            Customsetting::set('notification_low_stock_emails', $emails, $site['id']);
            $formState["notification_low_stock_emails_{$site['id']}"] = $emails;

            $emails = $this->form->getState()["notification_bcc_order_emails_{$site['id']}"];
            foreach ($emails ?? [] as $key => $email) {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    unset($emails[$key]);
                }
            }
            Customsetting::set('notification_bcc_order_emails', $emails, $site['id']);
            $formState["notification_bcc_order_emails_{$site['id']}"] = $emails;

            $overrides = [];
            $channels = NotificationChannels::all();
            foreach (OrderOrigins::all($site['id']) as $origin) {
                $channelValues = [];
                foreach ($channels as $channel) {
                    $formKey = "admin_notify_origin_{$site['id']}_{$origin['key']}_{$channel['key']}";
                    $channelValues[$channel['key']] = (bool) ($this->form->getState()[$formKey] ?? false);
                }
                $overrides[$origin['key']] = $channelValues;
            }
            Customsetting::set('admin_notify_per_order_origin', $overrides, $site['id']);
            Customsetting::set('revenue_alarm_enabled', $this->form->getState()["revenue_alarm_enabled_{$site['id']}"] ? '1' : '0', $site['id']);
            Customsetting::set('checkout_error_alert_enabled', ($formState["checkout_error_alert_enabled_{$site['id']}"] ?? true) ? '1' : '0', $site['id']);
            $emails = array_values(array_filter(
                $formState["notification_checkout_error_emails_{$site['id']}"] ?? [],
                fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL),
            ));
            Customsetting::set('notification_checkout_error_emails', $emails, $site['id']);
            $formState["notification_checkout_error_emails_{$site['id']}"] = $emails;

            Customsetting::set('cart_suggestions_enabled', $this->form->getState()["cart_suggestions_enabled_{$site['id']}"] ? '1' : '0', $site['id']);
            Customsetting::set('cart_suggestions_limit_cart', (string) ($this->form->getState()["cart_suggestions_limit_cart_{$site['id']}"] ?? 6), $site['id']);
            Customsetting::set('cart_suggestions_limit_checkout', (string) ($this->form->getState()["cart_suggestions_limit_checkout_{$site['id']}"] ?? 4), $site['id']);
            Customsetting::set('cart_suggestions_limit_popup', (string) ($this->form->getState()["cart_suggestions_limit_popup_{$site['id']}"] ?? 3), $site['id']);
            Customsetting::set('cart_suggestions_boost_slots', (string) ($this->form->getState()["cart_suggestions_boost_slots_{$site['id']}"] ?? 3), $site['id']);
            Customsetting::set('cart_suggestions_gap_min_factor', (string) ($this->form->getState()["cart_suggestions_gap_min_factor_{$site['id']}"] ?? 0.8), $site['id']);
            Customsetting::set('cart_suggestions_gap_max_factor', (string) ($this->form->getState()["cart_suggestions_gap_max_factor_{$site['id']}"] ?? 1.5), $site['id']);
            Customsetting::set('cart_suggestions_require_in_stock', $this->form->getState()["cart_suggestions_require_in_stock_{$site['id']}"] ? '1' : '0', $site['id']);
            Customsetting::set('cart_suggestions_fallback_random', $this->form->getState()["cart_suggestions_fallback_random_{$site['id']}"] ? '1' : '0', $site['id']);
        }

        static::storeSiteSettings($formState, $sites);

        foreach ($locales as $locale) {
            Customsetting::set('track_and_trace_mail_enabled', (bool) ($this->form->getState()["track_and_trace_mail_enabled_{$locale['id']}"] ?? true), null, $locale['id']);

            foreach (Orders::getFulfillmentStatusses() as $fulfillmentStatus => $name) {
                Customsetting::set('fulfillment_status_' . $fulfillmentStatus . '_enabled', $this->form->getState()["fulfillment_status_{$fulfillmentStatus}_enabled_{$locale['id']}"], null, $locale['id']);
            }
        }

        Customsetting::set('invoice_printer_connector_type', $this->form->getState()["invoice_printer_connector_type"], $site['id']);
        Customsetting::set('invoice_printer_connector_descriptor', $this->form->getState()["invoice_printer_connector_descriptor"], $site['id']);
        Customsetting::set('packing_slip_printer_connector_type', $this->form->getState()["packing_slip_printer_connector_type"], $site['id']);
        Customsetting::set('packing_slip_printer_connector_descriptor', $this->form->getState()["packing_slip_printer_connector_descriptor"], $site['id']);
        Customsetting::set('invoice_printer_connector_type', $this->form->getState()["invoice_printer_connector_type"], $site['id']);
        Customsetting::set('invoice_printer_connector_descriptor', $this->form->getState()["invoice_printer_connector_descriptor"], $site['id']);

        $this->form->fill($formState);

        Notification::make()
            ->title(__('De bestellings instellingen zijn opgeslagen'))
            ->success()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backfillApiSubscriptions')
                ->label(__('Bestaande e-mails synchroniseren'))
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->visible(count(forms()->builder('orderApiClasses')) > 0)
                ->modalHeading(__('Bestaande e-mails synchroniseren naar APIs'))
                ->modalDescription(__('Stuurt eerder verzamelde e-mailadressen alsnog naar de geselecteerde APIs. Reeds gesynchroniseerde combinaties van e-mail + API worden overgeslagen op basis van het log.'))
                ->modalSubmitActionLabel(__('Backfill starten'))
                ->form(function () {
                    $apiOptions = [];
                    foreach (Customsetting::get('apis', Sites::getActive(), []) ?? [] as $configuredApi) {
                        if (! is_array($configuredApi) || empty($configuredApi['class'])) {
                            continue;
                        }
                        $class = $configuredApi['class'];
                        $label = $class;
                        if (class_exists($class)) {
                            $registry = collect(forms()->builder('orderApiClasses'));
                            $match = $registry->firstWhere('class', $class);
                            if ($match && ! empty($match['name'])) {
                                $label = $match['name'];
                                if (! empty($configuredApi['list_id'])) {
                                    $label .= ' (lijst: ' . $configuredApi['list_id'] . ')';
                                }
                            } else {
                                $label = class_basename($class);
                            }
                        }
                        $apiOptions[$class] = $label;
                    }

                    $sourceOptions = [];
                    if (DBSchema::hasTable('dashed__orders') && DBSchema::hasColumn('dashed__orders', 'email')) {
                        $sourceOptions['orders'] = 'Bestellingen (dashed__orders)';
                    }
                    if (DBSchema::hasTable('dashed__carts')) {
                        if (DBSchema::hasColumn('dashed__carts', 'email') || DBSchema::hasColumn('dashed__carts', 'abandoned_email')) {
                            $sourceOptions['carts'] = 'Winkelwagens (dashed__carts)';
                        }
                    }
                    if (DBSchema::hasTable('dashed__popup_views') && DBSchema::hasColumn('dashed__popup_views', 'email')) {
                        $sourceOptions['popup_views'] = 'Popup-inzendingen (dashed__popup_views)';
                    }
                    if (DBSchema::hasTable('dashed__form_input_fields') && DBSchema::hasTable('dashed__form_fields')) {
                        $sourceOptions['form_inputs'] = 'Formulier-inzendingen (dashed__form_inputs)';
                    }
                    if (DBSchema::hasTable('users') && DBSchema::hasColumn('users', 'email')) {
                        $sourceOptions['users'] = 'Klantaccounts (users)';
                    }

                    $orderOriginOptions = [];
                    if (\Illuminate\Support\Facades\Schema::hasColumn('dashed__orders', 'order_origin')) {
                        $orderOriginOptions = \Illuminate\Support\Facades\DB::table('dashed__orders')
                            ->select('order_origin')
                            ->whereNotNull('order_origin')
                            ->where('order_origin', '!=', '')
                            ->groupBy('order_origin')
                            ->orderBy('order_origin')
                            ->pluck('order_origin', 'order_origin')
                            ->toArray();
                    }
                    $defaultOrigins = array_values(array_diff(array_keys($orderOriginOptions), ['Bol']));

                    return [
                        CheckboxList::make('api_classes')
                            ->label(__('APIs'))
                            ->helperText(__('Kies de APIs waar e-mails naartoe gestuurd moeten worden.'))
                            ->options($apiOptions)
                            ->default(array_keys($apiOptions))
                            ->columns(1)
                            ->required(),
                        CheckboxList::make('sources')
                            ->label(__('Bronnen'))
                            ->helperText(__('Kies waar de e-mailadressen vandaan moeten komen.'))
                            ->options($sourceOptions)
                            ->default(array_keys($sourceOptions))
                            ->columns(1)
                            ->required(),
                        CheckboxList::make('order_origins')
                            ->label(__('Order-origins (alleen voor bron "orders")'))
                            ->helperText(__('Kies welke order-origins meegenomen worden uit de orders-bron. Bol-bestellingen staan standaard uit.'))
                            ->options($orderOriginOptions)
                            ->default($defaultOrigins)
                            ->columns(1)
                            ->visible(! empty($orderOriginOptions)),
                        Toggle::make('only_marketing')
                            ->label(__('Alleen waar marketing-toestemming aanwezig is'))
                            ->helperText(__('Filtert bestellingen + klantaccounts op marketing = true. Bronnen zonder marketing-kolom worden volledig meegenomen.'))
                            ->default(false),
                        TextInput::make('batch_size')
                            ->label(__('Batchgrootte'))
                            ->helperText(__('Aantal records per batch om rate-limits van externe APIs te respecteren.'))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(500)
                            ->default(50)
                            ->required(),
                    ];
                })
                ->action(function (array $data): void {
                    BackfillApiSubscriptionsJob::dispatch(
                        apiClasses: array_values($data['api_classes'] ?? []),
                        sources: array_values($data['sources'] ?? []),
                        onlyMarketing: (bool) ($data['only_marketing'] ?? false),
                        batchSize: (int) ($data['batch_size'] ?? 50),
                        orderOrigins: array_values($data['order_origins'] ?? []),
                        startedByUserId: auth()->id(),
                        siteId: Sites::getActive(),
                    );

                    Notification::make()
                        ->title(__('Backfill gestart - resultaten verschijnen in het log'))
                        ->success()
                        ->send();
                }),
            ...$this->getActions(),
        ];
    }

    protected function getActions(): array
    {
        return [
            Action::make('testInvoicePrinter')
                ->label(__('Test factuur printer'))
                ->visible(Customsetting::get('invoice_printer_connector_descriptor', null, false))
                ->action(function () {
                    $order = Order::isPaid()->latest()->first();

                    if (! $order) {
                        $this->error('No paid orders found to test with');

                        return;
                    }

                    $order->printInvoice();
                }),
            Action::make('testPackingSlipPrinter')
                ->label(__('Test pakbon printer'))
                ->visible(Customsetting::get('packing_slip_printer_connector_descriptor', null, false))
                ->action(function () {
                    $order = Order::isPaid()->latest()->first();

                    if (! $order) {
                        $this->error('No paid orders found to test with');

                        return;
                    }

                    $order->printPackingSlip();
                }),
        ];
    }
}
