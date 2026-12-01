<?php

namespace Dashed\DashedEcommerceCore\Filament\Pages\Settings;

use UnitEnum;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs\Tab;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedCore\Traits\HasSettingsPermission;
use Dashed\DashedEcommerceCore\Services\GoogleAds\GoogleAdsConversion;

class DefaultEcommerceSettingsPage extends Page
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasSettingsPermission;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-document-report';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'Facturatie instellingen';
    protected static string | UnitEnum | null $navigationGroup = 'Systeem';
    protected static ?string $title = 'Facturatie instellingen';

    protected string $view = 'dashed-core::settings.pages.default-settings';

    public array $data = [];

    public function mount(): void
    {
        $formData = [];
        $sites = Sites::getSites();
        foreach ($sites as $site) {
            $formData["google_merchant_center_id_{$site['id']}"] = Customsetting::get('google_merchant_center_id', $site['id']);
            $formData["enable_google_merchant_center_review_survey_{$site['id']}"] = Customsetting::get('enable_google_merchant_center_review_survey', $site['id']);
            $formData["enable_google_merchant_center_review_badge_{$site['id']}"] = Customsetting::get('enable_google_merchant_center_review_badge', $site['id']);
            $formData["google_ads_conversion_id_{$site['id']}"] = Customsetting::get(GoogleAdsConversion::SETTING_CONVERSION_ID, $site['id']);
            $formData["google_ads_purchase_conversion_label_{$site['id']}"] = Customsetting::get(GoogleAdsConversion::SETTING_PURCHASE_LABEL, $site['id']);
            $formData["google_ads_enhanced_conversions_{$site['id']}"] = (bool) Customsetting::get(GoogleAdsConversion::SETTING_ENHANCED, $site['id'], false);
        }

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $sites = Sites::getSites();
        $tabGroups = [];

        $tabs = [];
        foreach ($sites as $site) {
            $newSchema = [
                TextInput::make("google_merchant_center_id_{$site['id']}")
                    ->label(__('Google Merchant Center ID'))
                    ->columnSpanFull(),
                Toggle::make("enable_google_merchant_center_review_survey_{$site['id']}")
                    ->label(__('Google Merchant Center Review Survey aanzetten'))
                    ->columnSpanFull(),
                Toggle::make("enable_google_merchant_center_review_badge_{$site['id']}")
                    ->label(__('Google Merchant Center Review Badge aanzetten'))
                    ->columnSpanFull(),
                TextInput::make("google_ads_conversion_id_{$site['id']}")
                    ->label(__('Google Ads conversie-ID'))
                    ->placeholder(__('AW-123456789'))
                    ->helperText(__('Te vinden in Google Ads bij Doelen, Conversies, de aankoopactie, Tag instellen. Leeg laten zet de Google Ads-conversie uit.'))
                    ->regex(GoogleAdsConversion::CONVERSION_ID_INPUT_PATTERN)
                    ->maxLength(32),
                TextInput::make("google_ads_purchase_conversion_label_{$site['id']}")
                    ->label(__('Google Ads conversielabel voor aankopen'))
                    ->helperText(__('Het deel na de schuine streep in send_to, bijvoorbeeld AbC-D_efG-h12_34-567.'))
                    ->regex(GoogleAdsConversion::LABEL_PATTERN)
                    ->maxLength(64),
                Toggle::make("google_ads_enhanced_conversions_{$site['id']}")
                    ->label(__('Enhanced conversions aanzetten'))
                    ->helperText(__('Stuurt e-mail, telefoon en adres van de bestelling gehasht (SHA-256) mee met de aankoopconversie. Zet enhanced conversions ook aan bij de conversieactie in Google Ads. Alleen met marketingtoestemming van de bezoeker.'))
                    ->columnSpanFull(),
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

        return $schema->schema($tabGroups)
            ->statePath('data');
    }

    public function submit()
    {
        $sites = Sites::getSites();

        foreach ($sites as $site) {
            Customsetting::set('google_merchant_center_id', $this->form->getState()["google_merchant_center_id_{$site['id']}"], $site['id']);
            Customsetting::set('enable_google_merchant_center_review_survey', $this->form->getState()["enable_google_merchant_center_review_survey_{$site['id']}"], $site['id']);
            Customsetting::set('enable_google_merchant_center_review_badge', $this->form->getState()["enable_google_merchant_center_review_badge_{$site['id']}"], $site['id']);
            Customsetting::set(GoogleAdsConversion::SETTING_CONVERSION_ID, strtoupper(trim((string) $this->form->getState()["google_ads_conversion_id_{$site['id']}"])) ?: null, $site['id']);
            Customsetting::set(GoogleAdsConversion::SETTING_PURCHASE_LABEL, trim((string) $this->form->getState()["google_ads_purchase_conversion_label_{$site['id']}"]) ?: null, $site['id']);
            Customsetting::set(GoogleAdsConversion::SETTING_ENHANCED, (bool) $this->form->getState()["google_ads_enhanced_conversions_{$site['id']}"], $site['id']);
        }

        Notification::make()
            ->title(__('De algemene ecommerce instellingen zijn opgeslagen'))
            ->success()
            ->send();
    }
}
