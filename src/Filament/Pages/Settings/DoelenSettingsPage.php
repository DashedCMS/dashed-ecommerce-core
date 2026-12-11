<?php

namespace Dashed\DashedEcommerceCore\Filament\Pages\Settings;

use UnitEnum;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Contracts\HasSchemas;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedCore\Traits\HasSettingsPermission;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Dashed\DashedEcommerceCore\Classes\PerSiteSettings;

class DoelenSettingsPage extends Page implements HasSchemas
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasSettingsPermission;
    use InteractsWithSchemas;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-flag';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'Verkoopdoelen';
    protected static string | UnitEnum | null $navigationGroup = 'Systeem';
    protected static ?string $title = 'Verkoopdoelen';

    protected string $view = 'dashed-core::settings.pages.default-settings';

    public array $data = [];

    private const PERIODS = [
        'today' => 'Vandaag',
        'week' => 'Deze week',
        'month' => 'Deze maand',
        'year' => 'Dit jaar',
    ];

    public function mount(): void
    {
        $formData = [];
        foreach (Sites::getSites() as $site) {
            foreach (array_keys(self::PERIODS) as $key) {
                $revenue = (float) Customsetting::get('dashboard_revenue_target_' . $key, $site['id']);
                $orders = (int) Customsetting::get('dashboard_orders_target_' . $key, $site['id']);
                $formData[PerSiteSettings::field('revenue_target_' . $key, $site['id'])] = $revenue > 0 ? $revenue : null;
                $formData[PerSiteSettings::field('orders_target_' . $key, $site['id'])] = $orders > 0 ? $orders : null;
            }
        }

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $tabs = PerSiteSettings::tabs(function (array $site): array {
            $sections = [];
            foreach (self::PERIODS as $key => $label) {
                $sections[] = Section::make($label)
                    ->columnSpanFull()
                    ->description(__('Laat leeg of 0 voor geen doel.'))
                    ->columns(2)
                    ->schema([
                        TextInput::make(PerSiteSettings::field('revenue_target_' . $key, $site['id']))
                            ->label(__('Omzetdoel (€)'))
                            ->numeric()
                            ->minValue(0)
                            ->prefix('€'),
                        TextInput::make(PerSiteSettings::field('orders_target_' . $key, $site['id']))
                            ->label(__('Bestellingsdoel (aantal)'))
                            ->numeric()
                            ->minValue(0)
                            ->integer(),
                    ]);
            }

            return $sections;
        });

        return $schema->schema([$tabs])->statePath('data');
    }

    public function submit(): void
    {
        static::store($this->form->getState());

        Notification::make()->title(__('Verkoopdoelen opgeslagen'))->success()->send();

        redirect(DoelenSettingsPage::getUrl());
    }

    /**
     * @param  array<string, mixed>  $formData
     */
    public static function store(array $formData, ?array $sites = null): void
    {
        foreach ($sites ?? Sites::getSites() as $site) {
            foreach (array_keys(self::PERIODS) as $key) {
                Customsetting::set('dashboard_revenue_target_' . $key, (float) ($formData[PerSiteSettings::field('revenue_target_' . $key, $site['id'])] ?? 0), $site['id']);
                Customsetting::set('dashboard_orders_target_' . $key, (int) ($formData[PerSiteSettings::field('orders_target_' . $key, $site['id'])] ?? 0), $site['id']);
            }
        }
    }
}
