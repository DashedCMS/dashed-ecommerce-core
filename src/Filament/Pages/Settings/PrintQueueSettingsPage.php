<?php

namespace Dashed\DashedEcommerceCore\Filament\Pages\Settings;

use UnitEnum;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Str;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\URL;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Placeholder;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedCore\Traits\HasSettingsPermission;
use Dashed\DashedEcommerceCore\Classes\PerSiteSettings;
use Dashed\DashedEcommerceCore\Filament\Resources\PrinterResource;

class PrintQueueSettingsPage extends Page
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasSettingsPermission;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-printer';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'Print queue';
    protected static string|UnitEnum|null $navigationGroup = 'Printers';
    protected static ?string $title = 'Print queue instellingen';

    protected string $view = 'dashed-core::settings.pages.default-settings';

    public array $data = [];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('discover_printers')
                ->label(__('Auto-import printers van een Pi, NAS of Mac'))
                ->icon('heroicon-o-magnifying-glass-plus')
                ->color('success')
                ->modalHeading(__('Auto-import printers van een Pi, NAS of Mac'))
                ->modalDescription(__('Genereert een eenmalig curl-commando. Draai het op de host (Raspberry Pi, NAS of een Mac) via SSH of Terminal; het script detecteert het besturingssysteem zelf en regelt alles in 1x: alle CUPS-printers detecteren en registreren in dit CMS (inclusief tokens), de daemon installeren en als service (systemd op Linux, launchd op macOS) starten.'))
                ->modalSubmitActionLabel(__('Genereer commando'))
                ->action(function (): void {
                    $nonce = Str::random(16);
                    $url = URL::temporarySignedRoute(
                        'dashed.print-queue.installer-discover',
                        now()->addHours(24),
                        ['nonce' => $nonce],
                    );

                    $oneLiner = 'curl -fsSL "' . $url . '" | sudo bash';

                    Notification::make()
                        ->title(__('Auto-import commando gegenereerd'))
                        ->body(new HtmlString(
                            '<p style="margin-bottom: 0.5rem;">Plak dit op je Pi/NAS in een SSH-sessie (geldig 24 uur):</p>'
                            . '<code style="display: block; background-color: #111827; color: #f3f4f6; padding: 0.5rem; border-radius: 0.375rem; font-family: ui-monospace, monospace; font-size: 0.75rem; word-break: break-all;">' . e($oneLiner) . '</code>'
                            . '<button type="button" onclick="navigator.clipboard.writeText(\'' . e($oneLiner) . '\'); this.textContent=\'Gekopieerd\'; setTimeout(()=>this.textContent=\'Kopieer commando\',1500);" style="margin-top: 0.5rem; background-color: #059669; color: #ffffff; border: none; padding: 0.375rem 0.75rem; border-radius: 0.375rem; font-size: 0.75rem; cursor: pointer; font-weight: 500;">Kopieer commando</button>'
                        ))
                        ->persistent()
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * Per site: veldnaam => [sleutel, standaard]. De veldnaam heeft geen punt
     * (Filament leest een punt als geneste staat).
     */
    public const SITE_FIELDS = [
        'auto_print_on_new_order' => ['print_queue.auto_print_on_new_order', null],
        'auto_print_label_on_generated' => ['print_queue.auto_print_label_on_generated', null],
        'label_sync_interval_minutes' => ['print_queue.label_sync_interval_minutes', '1'],
    ];

    public function mount(): void
    {
        $formData = PerSiteSettings::load(self::SITE_FIELDS);

        foreach (Sites::getSites() as $site) {
            $sid = $site['id'];
            $formData["auto_print_on_new_order_{$sid}"] = (bool) $formData["auto_print_on_new_order_{$sid}"];
            $formData["auto_print_label_on_generated_{$sid}"] = (bool) $formData["auto_print_label_on_generated_{$sid}"];
            $formData["label_sync_interval_minutes_{$sid}"] = (int) $formData["label_sync_interval_minutes_{$sid}"];
        }

        // Printers hebben geen site, dus deze drie gelden voor de hele installatie
        // en staan op de eerste site.
        $firstSiteId = Sites::getFirstSite()['id'];
        $formData['health_check_threshold_seconds'] = (int) Customsetting::get('print_queue.health_check_threshold_seconds', $firstSiteId, '60');
        $formData['job_retention_days'] = (int) Customsetting::get('print_queue.job_retention_days', $firstSiteId, '90');
        $formData['failed_job_retention_days'] = (int) Customsetting::get('print_queue.failed_job_retention_days', $firstSiteId, '365');

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $printerListUrl = class_exists(PrinterResource::class) ? PrinterResource::getUrl('index') : null;

        return $schema->schema([
            Section::make(__('Hoe stel je een printer in?'))
                ->columnSpanFull()
                ->schema([
                    Placeholder::make('how_to_setup')
                        ->hiddenLabel()
                        ->columnSpanFull()
                        ->content(fn () => new HtmlString(
                            '<div style="font-size: 0.875rem; line-height: 1.55; color: #374151; display: flex; flex-direction: column; gap: 1rem;">'
                            . '<div>'
                            . '<strong>3 stappen om een printer aan te sluiten:</strong>'
                            . '<ol style="list-style: decimal inside; margin-top: 0.5rem;">'
                            . '<li><strong>Op je Pi of NAS:</strong> registreer de printer in CUPS (eenmalig) met <code>sudo lpadmin -p &lt;naam&gt; -E -v &lt;device-uri&gt; -m everywhere</code>. Controleer met <code>lpstat -p</code> welke naam je hebt gekozen.</li>'
                            . '<li><strong>In dit CMS:</strong> ga naar ' . ($printerListUrl ? '<a href="' . e($printerListUrl) . '" style="text-decoration: underline; font-weight: 600;">Print queue &rarr; Printers</a>' : 'Print queue &rarr; Printers') . ', maak een nieuw record, vul je naam in, vul precies dezelfde <em>CUPS naam</em> in als op de Pi, kies type (pakbon/label/beide). Klik daarna op <strong>Genereer token</strong>.</li>'
                            . '<li><strong>Op de Pi of NAS:</strong> kopieer het commando dat in admin verschijnt na het genereren van het token en plak het in een SSH-sessie. Het script installeert een kleine daemon die elke 5 seconden bij dit CMS langs gaat.</li>'
                            . '</ol>'
                            . '</div>'
                            . '<div style="background-color: #eff6ff; border-left: 4px solid #2563eb; border-radius: 0.5rem; padding: 0.75rem; color: #1e3a8a;">'
                            . '<strong>Hoe weet ik de juiste CUPS naam?</strong>'
                            . '<p style="margin-top: 0.25rem;">SSH naar je Pi/NAS en run <code>lpstat -p</code>. Je ziet iets als <code>printer pakbon_brother is idle</code>. Dan is <code>pakbon_brother</code> de naam die je in dit CMS invult.</p>'
                            . '</div>'
                            . '<div style="background-color: #f3f4f6; border-radius: 0.5rem; padding: 0.75rem;">'
                            . '<strong>Tips voor de CUPS-printer aanmaken op een Pi/NAS:</strong>'
                            . '<ul style="list-style: disc inside; margin-top: 0.25rem;">'
                            . '<li>USB-printer: <code>lpinfo -v | grep usb</code> laat de device-URI zien. Dan <code>sudo lpadmin -p mijn_printer -E -v "usb://..." -m everywhere</code>.</li>'
                            . '<li>Netwerk (WiFi/LAN): <code>sudo lpadmin -p mijn_printer -E -v socket://192.168.1.50:9100 -m everywhere</code> voor HP/Brother JetDirect, of <code>ipp://192.168.1.50:631/ipp/print</code> voor IPP.</li>'
                            . '<li>Mooie web-UI om printers te beheren: open <code>http://&lt;pi-ip&gt;:631</code> in je browser na <code>sudo cupsctl ServerAlias=*</code>.</li>'
                            . '<li>Op een NAS: zelfde principe, alleen open je een SSH-sessie via de NAS-beheer-UI (Synology DSM Terminal &amp; SNMP, QNAP Telnet/SSH, UnRAID console, TrueNAS Shell).</li>'
                            . '</ul>'
                            . '</div>'
                            . '<div style="background-color: #f5f3ff; border-left: 4px solid #7c3aed; border-radius: 0.5rem; padding: 0.75rem; color: #4c1d95;">'
                            . '<strong>Een (oude) MacBook of Mac als print-host</strong>'
                            . '<p style="margin-top: 0.25rem;">CUPS zit al in macOS ingebouwd, dus een Mac werkt prima. Koppel eerst de printer(s) via Systeeminstellingen &rarr; Printers, en gebruik daarna gewoon de knop <strong>Auto-import printers van een Pi, NAS of Mac</strong> hierboven: het commando herkent macOS zelf en regelt alles in 1x (printers registreren, daemon installeren, launchd-service starten en slaapstand uitzetten). Plak het in Terminal op de Mac.</p>'
                            . '<p style="margin-top: 0.5rem;">Liever handmatig? De stappen staan in <code>resources/pi/README.md</code> onder "macOS (launchd)".</p>'
                            . '<p style="margin-top: 0.5rem;"><strong>Belangrijk &mdash; slaapstand:</strong> het script zet slaapstand uit op netstroom (<code>pmset -c sleep 0 disablesleep 1</code>), want een Mac in slaapstand stopt met printen. Terugdraaien kan met <code>sudo pmset -c sleep 1 disablesleep 0</code>.</p>'
                            . '</div>'
                            . '</div>'
                        )),
                ]),
            PerSiteSettings::tabs(function (array $site): array {
                $f = fn (string $name) => PerSiteSettings::field($name, $site['id']);

                return [
                    Section::make(__('Automatisch printen'))
                        ->columnSpanFull()
                        ->schema([
                            Toggle::make($f('auto_print_on_new_order'))
                                ->label(__('Automatisch pakbon printen na betaling'))
                                ->helperText(__('Voegt een pakbon-job toe aan de wachtrij zodra een bestelling betaald is (niet bij onbetaalde/afgehaakte bestellingen). Dit werkt alleen als minstens 1 printer type "pakbon" of "beide" actief is.')),
                            Toggle::make($f('auto_print_label_on_generated'))
                                ->label(__('Automatisch verzendlabel printen zodra label is aangemaakt'))
                                ->helperText(__('Pakt verzendlabels op die door MyParcel of Veloyd zijn gegenereerd. Werkt alleen als minstens 1 printer type "label" of "beide" actief is.')),
                        ])
                        ->columns(1),
                    Section::make(__('Sync'))
                        ->columnSpanFull()
                        ->schema([
                            TextInput::make($f('label_sync_interval_minutes'))
                                ->label(__('Sync interval verzendlabels (minuten)'))
                                ->helperText(__('Hoe vaak verzendlabels van shipping providers worden opgehaald.'))
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(60),
                        ])
                        ->columns(1),
                ];
            }),
            Section::make(__('Health'))
                ->description(__('Geldt voor alle sites: printers hebben geen eigen site.'))
                ->columnSpanFull()
                ->schema([
                    TextInput::make('health_check_threshold_seconds')
                        ->label(__('Health check threshold (seconden)'))
                        ->helperText(__('Een printer wordt als offline gemarkeerd als de laatste ping langer geleden is dan dit aantal seconden. Geldt voor alle sites.'))
                        ->numeric()
                        ->minValue(15)
                        ->maxValue(600),
                ])
                ->columns(1),
            Section::make(__('Retentie'))
                ->description(__('Geldt voor alle sites.'))
                ->columnSpanFull()
                ->schema([
                    TextInput::make('job_retention_days')
                        ->label(__('Bewaar afgeronde print jobs (dagen)'))
                        ->helperText(__('Afgeronde print jobs ouder dan dit aantal dagen worden opgeschoond. Geldt voor alle sites.'))
                        ->numeric()
                        ->minValue(7),
                    TextInput::make('failed_job_retention_days')
                        ->label(__('Bewaar mislukte print jobs (dagen)'))
                        ->helperText(__('Mislukte print jobs ouder dan dit aantal dagen worden opgeschoond. Geldt voor alle sites.'))
                        ->numeric()
                        ->minValue(30),
                ])
                ->columns(2),
        ])->statePath('data');
    }

    public function submit(): void
    {
        static::store($this->form->getState());

        Notification::make()
            ->title(__('De print queue instellingen zijn opgeslagen'))
            ->success()
            ->send();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function store(array $state, ?array $sites = null): void
    {
        PerSiteSettings::persist($state, [
            'auto_print_on_new_order' => ['print_queue.auto_print_on_new_order', fn ($v) => (bool) $v],
            'auto_print_label_on_generated' => ['print_queue.auto_print_label_on_generated', fn ($v) => (bool) $v],
            'label_sync_interval_minutes' => ['print_queue.label_sync_interval_minutes', fn ($v) => (int) ($v ?? 1)],
        ], $sites);

        // Installatie-breed, op de eerste site; hier leest de opruimer ze ook.
        $firstSiteId = ($sites ?? Sites::getSites())[0]['id'];
        Customsetting::set('print_queue.health_check_threshold_seconds', (int) ($state['health_check_threshold_seconds'] ?? 60), $firstSiteId);
        Customsetting::set('print_queue.job_retention_days', (int) ($state['job_retention_days'] ?? 90), $firstSiteId);
        Customsetting::set('print_queue.failed_job_retention_days', (int) ($state['failed_job_retention_days'] ?? 365), $firstSiteId);
    }
}
