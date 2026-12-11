<?php

namespace Dashed\DashedEcommerceCore\Filament\Resources;

use Closure;
use UnitEnum;
use BackedEnum;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Dashed\DashedAi\Facades\Ai;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Actions\DeleteAction;
use Illuminate\Support\Facades\DB;
use Filament\Actions\RestoreAction;
use Filament\Tables\Filters\Filter;
use Dashed\DashedCore\Classes\Sites;
use Filament\Support\Icons\Heroicon;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Dashed\DashedCore\Classes\Locales;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\ImageColumn;
use Filament\Forms\Components\FileUpload;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Dashed\DashedAi\Jobs\GenerateAiContent;
use Filament\Actions\ForceDeleteBulkAction;
use Dashed\DashedEcommerceCore\Models\Product;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Dashed\DashedEcommerceCore\Models\ProductTab;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedEcommerceCore\Models\ProductExtra;
use Dashed\DashedEcommerceCore\Models\ProductGroup;
use Filament\Forms\Components\Repeater\TableColumn;
use Dashed\DashedEcommerceCore\Models\ShippingClass;
use Dashed\DashedEcommerceCore\Classes\CurrencyHelper;
use Dashed\DashedEcommerceCore\Models\ProductCategory;
use Dashed\DashedCore\Classes\QueryHelpers\SearchQuery;
use Dashed\DashedCore\Filament\Concerns\HasVisitableTab;
use Dashed\DashedCore\Filament\Concerns\HasCustomBlocksTab;
use Dashed\DashedCore\Filament\Concerns\HasLastEditedColumn;
use Dashed\DashedEcommerceCore\Models\ProductCharacteristics;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Dashed\DashedCore\Classes\Actions\ActionGroups\ToolbarActions;
use Dashed\DashedCore\Classes\QueryHelpers\RelationshipSearchQuery;
use Dashed\DashedEcommerceCore\Filament\Actions\BulkPriceUpdateBulkAction;
use Dashed\DashedEcommerceCore\Filament\Actions\BulkAssignCategoriesBulkAction;
use Dashed\DashedEcommerceCore\Filament\Actions\BulkDeliveryTimeUpdateBulkAction;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Pages\EditProduct;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Pages\ListProducts;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Pages\CreateProduct;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\RelationManagers\ChildProductsRelationManager;

class ProductResource extends Resource
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesResourceLabels;
    use HasCustomBlocksTab;
    use HasLastEditedColumn;
    use HasVisitableTab;
    use Translatable;

    protected static ?string $model = Product::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static string|UnitEnum|null $navigationGroup = 'Producten';

    protected static ?string $navigationLabel = 'Producten';

    protected static ?string $label = 'Product';

    protected static ?string $pluralLabel = 'Producten';

    protected static ?int $navigationSort = 1;

    public static function getGloballySearchableAttributes(): array
    {
        return [
            'site_ids',
            'name',
            'slug',
            'short_description',
            'description',
            'search_terms',
            'product_search_terms',
            'sku',
            'ean',
            'content',
        ];
    }

    public static function form(Schema $schema): Schema
    {
        config(['filament-tiptap-editor.directory' => 'dashed/products/images']);

        $newSchema = [];

        $newSchema[] = \Dashed\DashedEcommerceCore\Filament\Support\ProductSiteForm::section();

        $newSchema[] = Section::make(__('Algemene instellingen'))
            ->columnSpanFull()
            ->schema([
                Select::make('site_ids')
                    ->multiple()
                    ->label(__('Actief op sites'))
                    ->options(collect(Sites::getSites())->pluck('name', 'id')->toArray())
                    ->default([Sites::getFirstSite()['id']])
                    ->hidden(fn (Get $get) => ! (Sites::getAmountOfSites() > 1))
                    ->required(),
                Select::make('product_group_id')
                    ->label(__('Product groep'))
                    ->options(fn () => ProductGroup::pluck('name', 'id'))
                    ->searchable()
                    ->helperText(__('Dit waren voorheen bovenliggende producten, voortaan moet ELK product onder een product groep hangen'))
                    ->default(request()->get('productGroupId'))
//                    ->disabled(fn ($livewire) => ! ($livewire instanceof CreateProduct) || request()->get('productGroupId'))
                    ->columnSpanFull()
                    ->required(),
                Toggle::make('public')
                    ->label(__('Openbaar'))
                    ->default(1),
                Toggle::make('exclude_from_discounts')
                    ->label(__('Uitsluiten van korting'))
                    ->helperText(__('Kortingscodes, acties en staffelkorting gelden niet voor dit product. Een cadeaubon blijft bruikbaar. Kan ook voor een hele productgroep.')),
                Toggle::make('is_giftcard_product')
                    ->label(__('Is cadeaubon'))
                    ->helperText(__('Na betaling wordt er per stuk een cadeaubon-code aangemaakt en gemaild. Kan ook voor een hele productgroep.')),
                Toggle::make('is_digital')
                    ->label(__('Digitaal (geen verzending)'))
                    ->helperText(__('Dit product wordt niet verzonden. Kan ook voor een hele productgroep.')),
                Toggle::make('is_bundle')
                    ->label(__('Bundel product'))
                    ->helperText(__('Bestaat dit product uit meerdere andere producten?'))
                    ->reactive(),
                Toggle::make('use_bundle_product_price')
                    ->label(__('Gebruik onderliggend bundel product prijs'))
                    ->visible(fn ($get) => $get('is_bundle'))
                    ->reactive(),
                Repeater::make('bundleProducts')
                    ->label(__('Bundel producten'))
                    ->relationship('bundleProducts')
                    ->saveRelationshipsWhenHidden(false)
                    ->saveRelationshipsUsing(function ($record, $state) {
                        $bundleProductIds = [];

                        foreach ($state as $bundleProduct) {
                            if ($bundleProduct['bundle_product_id']) {
                                $bundleProductIds[] = $bundleProduct['bundle_product_id'];
                            }
                        }

                        $record->bundleProducts()->detach($bundleProductIds);
                        $record->bundleProducts()->sync($bundleProductIds);
                    })
                    ->reorderable()
                    ->name('Bundel producten')
                    ->reactive()
                    ->schema([
                        Select::make('bundle_product_id')
                            ->label(__('Bundel product'))
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $query) => Product::search($query)->limit(50)->pluck('name', 'id'))
                            ->getOptionLabelUsing(fn ($value): ?string => Product::find($value)?->name)
                            ->required(),
                    ])
                    ->required()
                    ->rules([
                        'required',
                        function () {
                            return function (string $attribute, $value, Closure $fail) {
                                $bundleProductIds = [];
                                foreach ($value as $bundleProduct) {
                                    if (! in_array($bundleProduct['bundle_product_id'], $bundleProductIds)) {
                                        $bundleProductIds[] = $bundleProduct['bundle_product_id'];
                                    } else {
                                        $fail('You cannot add more then 1 of the same product in the bundle products.');
                                    }
                                }
                            };
                        },
                    ])
                    ->visible(fn (Get $get) => $get('is_bundle')),
            ])
            ->columns(2)
            ->collapsible()
            ->persistCollapsed();

        $newSchema[] = Section::make(__('Voorraad beheren'))->columnSpanFull()
            ->schema(Product::stockFilamentSchema())
            ->columns([
                'default' => 1,
                'lg' => 4,
            ])
            ->hidden(fn ($record, Get $get) => ($record && $record->productGroup->use_parent_stock) || $get('is_bundle'))
            ->persistCollapsed()
            ->collapsible();

        $pricesSchema = [];

        foreach (ecommerce()->builder('productPriceFields') as $key => $priceField) {
            $pricesSchema[] = TextInput::make($key)
                ->label($priceField['label'])
                ->helperText($priceField['helperText'])
                ->prefix('€')
                ->minValue(0)
                ->maxValue(100000)
                ->numeric()
                ->required($priceField['required'] ?? false)
                ->default(fn ($record) => $record ? $record->{$key} : '')
                ->columnSpan([
                    'default' => 1,
                    'lg' => 3,
                ]);
        }

        $newSchema[] = Section::make(__('Praktische informatie beheren'))->columnSpanFull()
            ->schema(array_merge($pricesSchema, [
                TextInput::make('purchase_price')
                    ->label(__('Inkoop prijs'))
                    ->helperText(__('Voorbeeld: 3.50'))
                    ->prefix('€')
                    ->minValue(0)
                    ->maxValue(100000)
                    ->numeric()
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('vat_rate')
                    ->label(__('BTW percentage'))
                    ->helperText(__('21%, 9%, 0% of anders'))
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(100)
                    ->default(21)
                    ->suffix('%')
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('sku')
                    ->label(__('SKU van het product'))
                    ->helperText(__('Vaak gebruikt voor interne herkenning'))
                    ->maxLength(255)
                    ->required()
                    ->default('SKU'.rand(10000, 99999))
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('ean')
                    ->label(__('EAN van het product'))
                    ->helperText(__('Dit is een code die gekoppeld zit aan dit specifieke product'))
                    ->maxLength(255)
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('article_code')
                    ->label(__('Artikel code van het product'))
                    ->maxLength(255)
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('weight')
                    ->label(__('Gewicht'))
                    ->helperText(__('Berekend in KG'))
                    ->maxValue(100000)
                    ->numeric()
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('length')
                    ->label(__('Lengte'))
                    ->helperText(__('Berekend in CM'))
                    ->maxValue(100000)
                    ->numeric()
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('width')
                    ->label(__('Breedte'))
                    ->helperText(__('Berekend in CM'))
                    ->maxValue(100000)
                    ->numeric()
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
                TextInput::make('height')
                    ->label(__('Hoogte'))
                    ->helperText(__('Berekend in CM'))
                    ->maxValue(100000)
                    ->numeric()
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 3,
                    ]),
            ]))
            ->columns([
                'default' => 1,
                'lg' => 12,
            ])
            ->persistCollapsed()
            ->collapsible();

        $newSchema[] = Section::make(__('GS1 / EAN overrides'))
            ->description(__('Optioneel. Vul alleen in als dit product afwijkt van de shop- of categorie-defaults voor het GS1 export-bestand.'))
            ->columnSpanFull()
            ->collapsed()
            ->persistCollapsed()
            ->collapsible()
            ->schema([
                Toggle::make('gs1_excluded')
                    ->label(__('Nooit een GS1-code toewijzen'))
                    ->helperText(__('Dit product krijgt geen code uit een GS1-bestand en staat niet in de GS1-export. Een EAN die er al staat blijft staan. Kan ook voor een hele productgroep.'))
                    ->columnSpanFull(),
                TextInput::make('gs1_classification')
                    ->label(__('Productclassificatie (GPC)'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_packaging_type')
                    ->label(__('Verpakkingstype'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_brand')
                    ->label(__('Merk'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_sub_brand')
                    ->label(__('Submerk'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_language')
                    ->label(__('Taal'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_country')
                    ->label(__('Land'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_quantity')
                    ->label(__('Aantal'))
                    ->numeric()
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_unit')
                    ->label(__('Eenheid'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                Select::make('gs1_consumer_unit')
                    ->label(__('Consumenteneenheid'))
                    ->options([
                        '1' => __('Ja'),
                        '0' => __('Nee'),
                    ])
                    ->placeholder(__('Standaard van shop'))
                    ->columnSpan(['default' => 1, 'lg' => 4]),
                TextInput::make('gs1_image_url')
                    ->label(__('Afbeelding-URL voor GS1'))
                    ->url()
                    ->maxLength(500)
                    ->columnSpanFull(),
            ])
            ->columns([
                'default' => 1,
                'lg' => 12,
            ]);

        $newSchema[] = Section::make(__('Filters beheren'))
            ->columnSpanFull()
//            ->schema(fn($record) => getFilters($record))
            ->schema(function ($record) {
                $productFilterSchema = [];

                if ($record) {

                    $productFilters = $record->productGroup->activeProductFilters()->with(['productFilterOptions'])->get();
                    $enabledProductFilterOptionIds = $record->productGroup->enabledProductFilterOptions()->pluck('product_filter_option_id')->toArray();

                    $activeFilterOptionIds = $record->productFilters()
                        ->get()
                        ->map(fn ($f) => $f->id.'_'.$f->pivot->product_filter_option_id)
                        ->toArray();

                    foreach ($productFilters as $productFilter) {
                        $productFiltersSchema = [];

                        foreach ($productFilter->productFilterOptions as $productFilterOption) {
                            $isActive = in_array($productFilter->id.'_'.$productFilterOption->id, $activeFilterOptionIds);

                            $productFiltersSchema[] = Checkbox::make("product_filter_{$productFilter->id}_option_{$productFilterOption->id}")
                                ->label(__(':filter: :optie', ['filter' => $productFilter->name, 'optie' => $productFilterOption->name]))
                                ->default($isActive)
                                ->visible(fn ($record) => in_array($productFilterOption->id, $enabledProductFilterOptionIds));
                        }

                        $productFilterSchema[] = Section::make(__('Filter opties voor :naam', ['naam' => $productFilter->name]))
                            ->schema($productFiltersSchema)
                            ->saveRelationshipsUsing(function ($record, $state) use ($productFilter) {
                                $record->productFilters()->detach($productFilter->id);

                                foreach ($productFilter->productFilterOptions as $productFilterOption) {
                                    if ($state["product_filter_{$productFilter->id}_option_{$productFilterOption->id}"] ?? false) {
                                        $record->productFilters()->attach($productFilter->id, ['product_filter_option_id' => $productFilterOption->id]);
                                    }
                                }
                            })
                            ->collapsible()
                            ->collapsed();
                    }
                }

                return $productFilterSchema;
            })
            ->columns([
                'default' => 1,
                'lg' => 2,
            ])
            ->persistCollapsed()
            ->collapsible()
            ->hidden(fn ($livewire) => $livewire instanceof CreateProduct);

        $productCharacteristicsTableColumns = [
            TableColumn::make('Kenmerk'),
        ];
        $productCharacteristicsSchema = [
            Select::make('product_characteristic_id')
                ->label(__('Kenmerk'))
                ->reactive()
                ->helperText(fn (Get $get) => $get('product_characteristic_id') ? ProductCharacteristics::find($get('product_characteristic_id'))->notes : '')
                ->options(fn () => ProductCharacteristics::orderBy('order', 'ASC')->pluck('name', 'id'))
                ->searchable()
                ->required(),
        ];
        foreach (Locales::getLocales() as $locale) {
            $productCharacteristicsTableColumns[] = TableColumn::make("Waarde ({$locale['id']})");
            $productCharacteristicsSchema[] = TextInput::make('value_'.$locale['id']);
        }

        $newSchema[] = Section::make(__('Kenmerken beheren'))->columnSpanFull()
            ->schema([
                Repeater::make('productCharacteristics')
                    ->label(__('Kenmerken'))
                    ->relationship('productCharacteristics')
                    ->table($productCharacteristicsTableColumns)
                    ->mutateRelationshipDataBeforeFillUsing(function (array $data, $livewire): array {
                        foreach (Locales::getLocales() as $locale) {
                            $data['value_'.$locale['id']] = json_decode(DB::table('dashed__product_characteristic')->where('id', $data['id'])->first()->value, true)[$locale['id']] ?? '';
                        }

                        return $data;
                    })
                    ->saveRelationshipsUsing(function (array $state, $livewire, $record) {
                        $entryIds = [];
                        foreach ($state as $entry) {
                            if ($entry['id'] ?? false) {
                                $characteristic = $record->productCharacteristics()->where('id', $entry['id'])->first();
                            } else {
                                $characteristic = $record->productCharacteristics()->create([
                                    'product_characteristic_id' => $entry['product_characteristic_id'],
                                    'product_id' => $record->id,
                                    'value' => '',
                                ]);
                            }

                            foreach (Locales::getLocales() as $locale) {
                                $characteristic->setTranslation('value', $locale['id'], $entry['value_'.$locale['id']]);
                            }
                            $characteristic->save();
                            $entryIds[] = $characteristic->id;
                        }
                        $record->productCharacteristics()->whereNotIn('id', $entryIds)->delete();
                    })
                    ->columnSpanFull()
                    ->schema($productCharacteristicsSchema),
            ])
            ->columns([
                'default' => 1,
                'lg' => 3,
            ])
            ->persistCollapsed()
            ->collapsed()
            ->hidden(fn ($livewire, Get $get, $record) => $livewire instanceof CreateProduct);

        $newSchema[] = Section::make(__('Content beheren'))
            ->columnSpanFull()
            ->schema(array_merge([
                TextInput::make('name')
                    ->label(__('Naam'))
                    ->maxLength(255)
                    ->required(),
                TextInput::make('slug')
                    ->label(__('Slug'))
                    ->unique('dashed__products', 'slug', fn ($record) => $record)
                    ->helperText(__('Laat leeg om automatisch te laten genereren')),
                cms()->editorField('description', 'Uitgebreide beschrijving')
                    ->hintAction(
                        Action::make('generateDescription')
                            ->label(__('Genereer beschrijving'))
                            ->icon(Heroicon::PencilSquare)
                            ->schema([
                                Textarea::make('description')
                                    ->label(__('Beschrijving'))
                                    ->rows(7)
                                    ->required()
                                    ->helperText(__('Beschrijf hierin het product en bijvoorbeeld een voorbeeld beschrijving. De standaard prompt kan je aanpassen in vertalingen.')),
                            ])
                            ->fillForm(function ($record) {
                                return [
                                    'description' => Translation::get('product_description_prompt', 'product', 'Schrijf een uitgebreide product beschrijving voor het volgende product: :name:. Dit is de link van het product: :url:. Zorg dat de beschrijving aantrekkelijk is en de voordelen benoemd voor de klant. Je mag gebruikmaken van HTML voor bijvoorbeeld Bold tekst. Schrijf in een vlotte en overtuigende stijl. Vermeld ook de categorie waarin het product valt: :categoryName:. Gebruik maximaal 3000 tekens. Een voorbeeld beschrijving hoe wij het wensen is als volgt: naam met categorie, beschrijving, opsomming van kenmerken.', 'textarea', [
                                        'name' => $record->name,
                                        'url' => url($record->getUrl()),
                                        'categoryName' => $record->productCategories->first() ? $record->productCategories->first()->nameWithParents : 'Onbekend',
                                    ]),
                                ];
                            })
                            ->visible(fn ($record) => $record && class_exists(Ai::class) && Ai::hasProvider())
                            ->action(function ($data, Set $set, $record, $livewire) {
                                $description = $data['description'] ?? '';

                                GenerateAiContent::dispatch($record, 'description', $description, $livewire->activeLocale);

                                Notification::make()
                                    ->title(__('De beschrijving wordt gegenereerd. Refresh de pagina om de nieuwe beschrijving te zien.'))
                                    ->success()
                                    ->send();
                            })
                    )
                    ->helperText(__('Mogelijke variablen: :name:, :categorie naam:'))
                    ->rules([
                        'max:10000',
                    ])
                    ->columnSpan([
                        'default' => 1,
                        'lg' => 2,
                    ]),
                Textarea::make('short_description')
                    ->label(__('Korte beschrijving'))
                    ->helperText(__('Mogelijke variablen: :name:, :categorie naam:'))
                    ->rows(5)
                    ->maxLength(2500),
                Textarea::make('product_search_terms')
                    ->label(__('Zoekwoorden'))
                    ->rows(2)
                    ->helperText(__('Vul hier termen in waar het product nog meer op gevonden moet kunnen worden'))
                    ->maxLength(2500),
                TextInput::make('order')
                    ->label(__('Volgorde'))
                    ->required()
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(100000)
                    ->default(1),
                FileUpload::make('new_images')
                    ->label(__('Nieuwe afbeeldingen'))
                    ->visible(fn ($livewire) => $livewire instanceof EditProduct)
                    ->helperText(__('Deze afbeeldingen worden toegevoegd aan de product groep en achter de rest van de afbeeldingen geplaatst. Deze worden opgeslagen in de map: producten'))
                    ->directory(\Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Pages\EditProduct::NEW_IMAGES_DIRECTORY)
                    ->image()
                    ->preserveFilenames()
                    ->multiple()
                    ->columnSpanFull(),
                mediaHelper()->field('images', 'Afbeeldingen', required: false, multiple: true, defaultFolder: 'producten')
                    ->columnSpanFull(),
                cms()->getFilamentBuilderBlock(),
            ], static::customBlocksTab('productBlocks')))
            ->collapsible()
            ->persistCollapsed()
            ->columns([
                'default' => 1,
                'lg' => 2,
            ]);

        $newSchema[] = Section::make(__('Linkjes beheren'))
            ->columnSpanFull()
            ->schema([
                Select::make('productCategories')
                    ->multiple()
                    ->relationship('productCategories', 'name')
                    ->getSearchResultsUsing(fn ($search) => RelationshipSearchQuery::make(ProductCategory::class, $search))
                    ->searchable()
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->nameWithParents)
                    ->label(__('Link aan categorieeën'))
                    ->formatStateUsing(function ($state) {
                        return array_unique($state ?? []);
                    })
                    ->helperText(__('Bovenliggende categorieën worden automatisch geactiveerd. Let op dat bij de product groep synchroniseren uit staat als je deze aanpast.')),
                Select::make('shippingClasses')
                    ->multiple()
                    ->relationship('shippingClasses', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->name)
                    ->getSearchResultsUsing(fn ($search) => RelationshipSearchQuery::make(ShippingClass::class, $search))
                    ->label(__('Link verzendklasses')),
                Select::make('suggestedProducts')
                    ->multiple()
                    ->relationship('suggestedProducts', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->nameWithParents)
                    ->getSearchResultsUsing(fn ($search) => RelationshipSearchQuery::make(Product::class, $search))
                    ->label(__('Link voorgestelde producten')),
                Select::make('suggestedProductGroups')
                    ->multiple()
                    ->relationship('suggestedProductGroups', 'name')
                    ->searchable()
                    ->preload()
                    ->label(__('Link voorgestelde productgroepen')),
                Select::make('crossSellProducts')
                    ->multiple()
                    ->relationship('crossSellProducts', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->nameWithParents)
                    ->getSearchResultsUsing(fn ($search) => RelationshipSearchQuery::make(Product::class, $search))
                    ->label(__('Link cross sell producten'))
                    ->helperText(__('Dit mogen alleen maar producten zijn die zonder verplichte opties zijn')),
                Select::make('crossSellProductGroups')
                    ->multiple()
                    ->relationship('crossSellProductGroups', 'name')
                    ->searchable()
                    ->preload()
                    ->label(__('Link cross sell productgroepen'))
                    ->helperText(__('Een groep met meerdere varianten toont op de productpagina een popup om de juiste variant te kiezen')),
                Select::make('globalProductExtras')
                    ->multiple()
                    ->relationship('globalProductExtras', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->name)
                    ->getSearchResultsUsing(fn ($search, $query) => RelationshipSearchQuery::make(ProductExtra::class, $search, applyScopes: 'isGlobal'))
                    ->label(__('Link globale product extras')),
                Select::make('globalProductTabs')
                    ->multiple()
                    ->relationship('globalTabs', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->name)
                    ->getSearchResultsUsing(fn ($search, $query) => RelationshipSearchQuery::make(ProductTab::class, $search, applyScopes: 'isGlobal'))
                    ->label(__('Link globale product tabs')),
            ])
            ->columns([
                'default' => 1,
                'lg' => 2,
            ])
            ->persistCollapsed()
            ->collapsible();

        $newSchema[] = Section::make(__('Product extras'))->columnSpanFull()
            ->schema([
                Repeater::make('productExtras')
                    ->relationship('productExtras')
                    ->columns(2)
                    ->cloneable()
                    ->schema(array_merge(ProductExtra::getFilamentFields(), static::customBlocksTab('productExtraOptionBlocks'))),
            ])
            ->hidden(fn ($livewire) => $livewire instanceof CreateProduct)
            ->collapsible()
            ->persistCollapsed();

        $newSchema[] = Section::make(__('Product tabs'))->columnSpanFull()
            ->schema([
                Repeater::make('tabs')
                    ->label(__('Tabs'))
                    ->relationship('ownTabs')
                    ->cloneable()
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Naam'))
                            ->required()
                            ->maxLength(100),
                        cms()->editorField('content', 'Content')
                            ->required(),
                    ]),
            ])
            ->hidden(fn ($livewire) => $livewire instanceof CreateProduct)
            ->collapsible()
            ->persistCollapsed();

        $newSchema[] = Section::make(__('Meta data'))->columnSpanFull()
            ->schema(static::metadataTab())
            ->collapsible()
            ->persistCollapsed();

        return $schema->schema($newSchema);
    }

    public static function table(Table $table): Table
    {
        // STEP 1: columns only, no actions/filters
        return $table
            ->columns(array_merge([
                ImageColumn::make('image')
                    ->getStateUsing(function ($record, $livewire) {
                        static $preloadedPage = null;
                        $currentPage = $livewire->getTablePage() ?? 1;

                        if ($preloadedPage !== $currentPage) {
                            $preloadedPage = $currentPage;

                            try {
                                $imageIds = $livewire->getTableRecords()->map(fn ($r) => $r->firstImage)->filter()->values()->all();
                                if ($imageIds) {
                                    mediaHelper()->preloadMediaUrls($imageIds, 'original');
                                }
                            } catch (\Throwable $e) {
                            }
                        }

                        return $record->firstImage ? (mediaHelper()->getSingleMedia($record->firstImage, 'original')->url ?? '') : null;
                    })
                    ->label(''),
                TextColumn::make('name')
                    ->label(__('Naam'))
                    ->searchable(query: SearchQuery::make())
                    ->sortable(),
                TextColumn::make('price')
                    ->label(__('Prijs'))
                    ->sortable()
                    ->formatStateUsing(fn ($state) => CurrencyHelper::formatPrice($state)),
                TextColumn::make('stock')
                    ->label(__('Voorraad'))
                    ->formatStateUsing(fn ($record) => $record->stock.((! $record->use_stock && $record->stock_status == 'in_stock') || $record->out_of_stock_sellable ? ' - ∞' : ''))
                    ->sortable(),
                TextColumn::make('total_purchases')
                    ->label(__('Aantal verkopen'))
                    ->sortable(),
                TextColumn::make('open_orders')
                    ->label(__('Openstaande bestellingen'))
                    ->badge()
                    ->getStateUsing(fn ($record) => $record->openOrdersCount())
                    ->color(fn ($state) => $state > 0 ? 'warning' : 'gray'),
                TextColumn::make('completeness')
                    ->label(__('Compleet'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state === null ? '-' : $state.'%')
                    ->color(fn ($state) => match (true) {
                        $state === null => 'gray',
                        $state >= \Dashed\DashedEcommerceCore\Classes\ProductCompleteness::THRESHOLD => 'success',
                        $state >= 50 => 'warning',
                        default => 'danger',
                    })
                    ->sortable()
                    ->toggleable(),
                IconColumn::make('indexable')
                    ->label(__('Tonen in overzicht'))
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->sortable(),
                static::lastEditedColumn(),
            ], static::visitableTableColumns()))
            ->defaultPaginationPageOption(25)
            ->deferLoading()
            ->reorderable('order')
            ->modifyQueryUsing(fn ($query) => static::modifyTableQueryForLastEdited($query))
            ->recordActions([
                EditAction::make()
                    ->button(),
                Action::make('quickActions')
                    ->button()
                    ->label(__('Snelle acties'))
                    ->color('primary')
                    ->modalHeading(__('Snel bewerken'))
                    ->modalSubmitActionLabel(__('Opslaan'))
                    ->mountUsing(function ($form, Product $record) {
                        $data = [
                            'use_stock' => $record->use_stock,
                            'limit_purchases_per_customer' => $record->limit_purchases_per_customer,
                            'out_of_stock_sellable' => $record->out_of_stock_sellable,
                            'low_stock_notification' => $record->low_stock_notification,
                            'stock' => $record->stock,
                            'expected_in_stock_date' => $record->expected_in_stock_date,
                            'expected_delivery_in_days' => $record->expected_delivery_in_days,
                            'low_stock_notification_limit' => $record->low_stock_notification_limit,
                            'stock_status' => $record->stock_status,
                            'limit_purchases_per_customer_limit' => $record->limit_purchases_per_customer_limit,
                            'limit_purchases_whole_group' => $record->limit_purchases_whole_group,
                            'limit_purchases_previous_orders' => $record->limit_purchases_previous_orders,
                            'limit_purchases_match_on' => $record->limit_purchases_match_on ?: ['email'],
                            'limit_purchases_since' => $record->limit_purchases_since,
                            'fulfillment_provider' => $record->fulfillment_provider,
                        ];

                        foreach (ecommerce()->builder('productPriceFields') as $key => $priceField) {
                            $data[$key] = $record->{$key};
                        }

                        $form->fill($data);
                    })
                    ->schema([
                        Section::make(__('Beheer de prijzen'))
                            ->columnSpanFull()
                            ->schema(function () {
                                $schema = [];

                                foreach (ecommerce()->builder('productPriceFields') as $key => $priceField) {
                                    $schema[] = TextInput::make($key)
                                        ->label($priceField['label'])
                                        ->helperText($priceField['helperText'])
                                        ->numeric()
                                        ->prefix('€')
                                        ->minValue(0)
                                        ->maxValue(100000)
                                        ->required($priceField['required'] ?? false)
                                        ->default(fn ($record) => $record->{$key});
                                }

                                return $schema;
                            })
                            ->columns([
                                'default' => 1,
                                'lg' => 2,
                            ]),
                        Section::make(__('Voorraad beheren'))
                            ->schema(Product::stockFilamentSchema())
                            ->columns([
                                'default' => 1,
                                'lg' => 2,
                            ]),
                    ])
                    ->action(function (Product $record, array $data): void {
                        foreach ($data as $key => $value) {
                            $record[$key] = $value;
                        }
                        $record->save();

                        Notification::make()
                            ->title(__('Het product is aangepast'))
                            ->success()
                            ->send();
                    }),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions(ToolbarActions::getActions(array_merge(class_exists(\Dashed\DashedCore\Filament\Actions\BulkEditAction::class) ? [
                \Dashed\DashedCore\Filament\Actions\BulkEditAction::make(),
                \Dashed\DashedCore\Filament\Actions\ScheduleChangeAction::bulk(),
            ] : [], [
                BulkPriceUpdateBulkAction::make(),
                BulkAssignCategoriesBulkAction::make(),
                BulkDeliveryTimeUpdateBulkAction::make(),
                RestoreBulkAction::make(),
                ForceDeleteBulkAction::make(),
            ])))
            ->filters([
                TrashedFilter::make(),
                Filter::make('specificProductGroup')
                    ->schema([
                        Select::make('product_group_id')
                            ->label(__('Product groep'))
                            ->multiple()
                            ->options(fn () => cache()->remember('product_group_filter_options', 300, fn () => ProductGroup::whereHas('products', fn ($query) => $query->whereNull('deleted_at'))->pluck('name', 'id')->all())),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (! $data['product_group_id']) {
                            return $query;
                        }

                        return $query
                            ->whereIn(
                                'product_group_id',
                                $data['product_group_id'],
                            );
                    }),
                Filter::make('categories')
                    ->schema([
                        Select::make('categories')
                            ->multiple()
                            ->label(__('Categorieen'))
                            ->options(fn () => cache()->remember('product_category_filter_options', 300, fn () => ProductCategory::pluck('name', 'id')->all())),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (! $data['categories']) {
                            return $query;
                        }

                        return $query->whereHas('productCategories', fn (Builder $query) => $query->whereIn('product_category_id', $data['categories']));
                    }),
                Filter::make('indexable')
                    ->schema([
                        Select::make('indexable')
                            ->options([
                                1 => __('Ja'),
                                0 => __('Nee'),
                            ])
                            ->label(__('Getoond in overzicht')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if ($data['indexable'] === null || $data['indexable'] === '') {
                            return $query;
                        }

                        return $query->where('indexable', $data['indexable']);
                    }),
                Filter::make('incomplete')
                    ->label(__('Onder :procent% compleet', ['procent' => \Dashed\DashedEcommerceCore\Classes\ProductCompleteness::THRESHOLD]))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('completeness', '<', \Dashed\DashedEcommerceCore\Classes\ProductCompleteness::THRESHOLD)),
                TernaryFilter::make('out_of_stock')
                    ->label(__('Niet op voorraad'))
                    ->placeholder(__('Alle producten'))
                    ->trueLabel('Alleen niet voorradig')
                    ->falseLabel('Alle producten')
                    ->queries(
                        true: fn (Builder $q) => $q
                            ->where('use_stock', true)
                            ->where('stock', '<=', 0)
                            ->where('out_of_stock_sellable', false),
                        false: fn (Builder $q) => $q,
                        blank: fn (Builder $q) => $q,
                    ),
                Filter::make('without_ean')
                    ->label(__('Zonder EAN'))
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->withoutEan()),
            ])
            ->deferFilters(false);
    }

    public static function getRelations(): array
    {
        return [
            //            ChildProductsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
