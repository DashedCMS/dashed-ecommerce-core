<?php

namespace Dashed\DashedEcommerceCore\Filament\Pages\Settings;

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
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedCore\Traits\HasSettingsPermission;
use Dashed\DashedEcommerceCore\Classes\PerSiteSettings;

class AbandonedCartSettingsPage extends Page
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasSettingsPermission;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-shopping-cart';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationLabel = 'Verlaten winkelwagen emails';
    protected static ?string $title = 'Verlaten winkelwagen emails';

    protected string $view = 'dashed-core::settings.pages.default-settings';
    public array $data = [];

    /**
     * veldnaam => [sleutel, standaard, cast]. De sleutel is gelijk aan de veldnaam.
     */
    public const SITE_FIELDS = [
        'abandoned_cart_emails_enabled' => [false, 'bool'],
        'abandoned_cart_email1_delay_hours' => [1, 'int'],
        'abandoned_cart_email1_subject' => ['Je hebt iets achtergelaten', 'string'],
        'abandoned_cart_email2_delay_hours' => [24, 'int'],
        'abandoned_cart_email2_subject' => ['Je :product wacht nog op je', 'string'],
        'abandoned_cart_email3_enabled' => [false, 'bool'],
        'abandoned_cart_email3_delay_hours' => [72, 'int'],
        'abandoned_cart_email3_subject' => ['Speciaal voor jou: een cadeautje', 'string'],
        'abandoned_cart_email3_incentive_type' => ['amount', 'string'],
        'abandoned_cart_email3_incentive_value' => [5, 'float'],
        'abandoned_cart_email3_valid_days' => [7, 'int'],
    ];

    private static function cast(string $type): \Closure
    {
        return match ($type) {
            'bool' => fn ($v) => (bool) $v,
            'int' => fn ($v) => (int) $v,
            'float' => fn ($v) => (float) $v,
            default => fn ($v) => (string) ($v ?? ''),
        };
    }

    public function mount(): void
    {
        $formData = [];

        foreach (Sites::getSites() as $site) {
            foreach (self::SITE_FIELDS as $name => [$default, $type]) {
                $value = Customsetting::get($name, $site['id'], is_bool($default) ? null : (string) $default);
                $formData[PerSiteSettings::field($name, $site['id'])] = $value === null ? $default : self::cast($type)($value);
            }
        }

        $this->form->fill($formData);
    }

    public function form(Schema $schema): Schema
    {
        $tabs = PerSiteSettings::tabs(function (array $site): array {
            $f = fn (string $name) => PerSiteSettings::field($name, $site['id']);

            return [
                Section::make(__('Algemeen'))
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make($f('abandoned_cart_emails_enabled'))
                            ->label(__('Verlaten winkelwagen emails inschakelen'))
                            ->helperText(__('Stuur automatisch emails naar bezoekers die hun winkelwagen hebben achtergelaten.')),
                    ]),

                Section::make(__('Email 1 - 1 uur na verlaten'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make($f('abandoned_cart_email1_delay_hours'))
                            ->label(__('Uren na verlaten'))
                            ->numeric()
                            ->minValue(1)
                            ->suffix(__('uur')),
                        TextInput::make($f('abandoned_cart_email1_subject'))
                            ->label(__('Onderwerpregel'))
                            ->maxLength(255),
                    ])
                    ->columns(2),

                Section::make(__('Email 2 - 24 uur later'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make($f('abandoned_cart_email2_delay_hours'))
                            ->label(__('Uren na email 1'))
                            ->numeric()
                            ->minValue(1)
                            ->suffix(__('uur')),
                        TextInput::make($f('abandoned_cart_email2_subject'))
                            ->label(__('Onderwerpregel'))
                            ->helperText(__('Gebruik :product voor de productnaam.'))
                            ->maxLength(255),
                    ])
                    ->columns(2),

                Section::make(__('Email 3 - 72 uur later (optioneel)'))
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make($f('abandoned_cart_email3_enabled'))
                            ->label(__('Email 3 inschakelen')),
                        TextInput::make($f('abandoned_cart_email3_delay_hours'))
                            ->label(__('Uren na email 2'))
                            ->numeric()
                            ->minValue(1)
                            ->suffix(__('uur')),
                        TextInput::make($f('abandoned_cart_email3_subject'))
                            ->label(__('Onderwerpregel'))
                            ->maxLength(255),
                        Select::make($f('abandoned_cart_email3_incentive_type'))
                            ->label(__('Incentive type'))
                            ->options([
                                'none' => __('Geen kortingscode'),
                                'amount' => __('Vast bedrag (bijv. €5)'),
                                'percentage' => __('Percentage (bijv. 10%)'),
                            ]),
                        TextInput::make($f('abandoned_cart_email3_incentive_value'))
                            ->label(__('Kortingswaarde'))
                            ->numeric()
                            ->minValue(0)
                            ->helperText(__('Bedrag in euro\'s of percentage.')),
                        TextInput::make($f('abandoned_cart_email3_valid_days'))
                            ->label(__('Geldigheid kortingscode'))
                            ->numeric()
                            ->minValue(1)
                            ->suffix(__('dagen')),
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
        $fields = [];
        foreach (self::SITE_FIELDS as $name => [$default, $type]) {
            $fields[$name] = [$name, self::cast($type)];
        }

        PerSiteSettings::persist($state, $fields, $sites);
    }
}
