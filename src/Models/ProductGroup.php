<?php

namespace Dashed\DashedEcommerceCore\Models;

use Illuminate\Support\Facades\DB;
use Dashed\DashedPages\Models\Page;
use Illuminate\Support\Facades\Cache;
use Dashed\DashedCore\Classes\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletes;
use Dashed\DashedCore\Traits\HasDynamicRelation;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedCore\Models\Concerns\IsVisitable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Dashed\DashedEcommerceCore\Classes\CurrencyHelper;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Dashed\DashedEcommerceCore\Jobs\UpdateProductInformationJob;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Products\ShowProduct;

class ProductGroup extends Model
{
    use SoftDeletes;
    use HasDynamicRelation;
    use IsVisitable;

    protected $table = 'dashed__product_groups';

    public $translatable = [
        'name',
        'slug',
        'short_description',
        'description',
        'content',
//        'images',
        'search_terms',
    ];

    protected $casts = [
        'site_ids' => 'array',
        'variation_index' => 'array',
        'images' => 'array',
        'missing_variations' => 'array',
        'excluded_variations' => 'array',
        'gs1_excluded' => 'boolean',
        'exclude_from_discounts' => 'boolean',
        'is_giftcard_product' => 'boolean',
        'is_digital' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected $with = [];

    protected static function booted()
    {
        static::saved(function ($productGroup) {
            $productGroup->removeInvalidImages();
            UpdateProductInformationJob::dispatch($productGroup)->onQueue('ecommerce');
        });

        static::deleting(function ($productGroup) {
            foreach ($productGroup->products as $product) {
                $product->delete();
            }
        });

        static::restoring(function ($productGroup) {
            Product::onlyTrashed()
                ->where('product_group_id', $productGroup->id)
                ->where('deleted_at', $productGroup->deleted_at)
                ->restore();
        });
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function firstSelectedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'first_selected_product_id');
    }

    public function activeProductFilters()
    {
        return $this->belongsToMany(ProductFilter::class, 'dashed__active_product_filter')
            ->orderBy('order')
            ->withPivot(['use_for_variations']);
    }

    public function activeProductFiltersForVariations()
    {
        return $this->belongsToMany(ProductFilter::class, 'dashed__active_product_filter')
            ->orderBy('created_at')
            ->wherePivot('use_for_variations', 1)
            ->withPivot(['use_for_variations']);
    }

    public function enabledProductFilterOptions()
    {
        return $this->belongsToMany(ProductFilter::class, 'dashed__product_enabled_filter_options')
            ->withPivot(['product_filter_option_id']);
    }

    public function productCharacteristics()
    {
        return $this->hasMany(ProductCharacteristic::class);
    }

    public function productCategories()
    {
        return $this->belongsToMany(ProductCategory::class, 'dashed__product_category');
    }

    public function suggestedProducts()
    {
        return $this->belongsToMany(Product::class, 'dashed__product_suggested_product', 'product_group_id', 'suggested_product_id');
    }

    public function suggestedProductGroups()
    {
        return $this->belongsToMany(self::class, 'dashed__product_suggested_product_group', 'product_group_id', 'suggested_product_group_id');
    }

    public function crossSellProducts()
    {
        return $this->belongsToMany(Product::class, 'dashed__product_crosssell_product', 'product_group_id', 'crosssell_product_id');
    }

    public function crossSellProductGroups()
    {
        return $this->belongsToMany(self::class, 'dashed__product_crosssell_product_group', 'product_group_id', 'crosssell_product_group_id');
    }

    public function tabs()
    {
        return $this->belongsToMany(ProductTab::class, 'dashed__product_tab_product', 'product_group_id', 'tab_id')
            ->orderBy('order');
    }

    public function globalTabs()
    {
        return $this->belongsToMany(ProductTab::class, 'dashed__product_tab_product', 'product_group_id', 'tab_id')
            ->orderBy('order')
            ->where('global', 1);
    }

    public function ownTabs()
    {
        return $this->belongsToMany(ProductTab::class, 'dashed__product_tab_product', 'product_group_id', 'tab_id')
            ->orderBy('order')
            ->where('global', 0);
    }

    public function faqs()
    {
        return $this->belongsToMany(ProductFaq::class, 'dashed__product_faq_product_group', 'product_group_id', 'faq_id')
            ->orderBy('order');
    }

    public function globalFaqs()
    {
        return $this->belongsToMany(ProductFaq::class, 'dashed__product_faq_product_group', 'product_group_id', 'faq_id')
            ->orderBy('order')
            ->where('global', 1);
    }

    public function ownFaqs()
    {
        return $this->belongsToMany(ProductFaq::class, 'dashed__product_faq_product_group', 'product_group_id', 'faq_id')
            ->orderBy('order')
            ->where('global', 0);
    }

    //    public function allProductExtras(): ?Collection
    //    {
    //        $productExtraIds = [];
    //
    //        $productExtraIds = array_merge($productExtraIds, $this->productExtras->pluck('id')->toArray());
    //        $productExtraIds = array_merge($productExtraIds, $this->globalProductExtras->pluck('id')->toArray());
    //
    //        if ($this->parent) {
    //            $productExtraIds = array_merge($productExtraIds, $this->parent->productExtras->pluck('id')->toArray());
    //            $productExtraIds = array_merge($productExtraIds, $this->parent->globalProductExtras->pluck('id')->toArray());
    //        }
    //
    //        return ProductExtra::whereIn('id', $productExtraIds)
    //            ->with(['ProductExtraOptions'])
    //            ->get();
    //    }

    public function ecommerceActionLogs(): HasMany
    {
        return $this->hasMany(EcommerceActionLog::class);
    }

    public function productExtras(): HasMany
    {
        return $this->hasMany(ProductExtra::class)
            ->orderBy('order')
            ->with(['productExtraOptions']);
    }

    public function globalProductExtras(): BelongsToMany
    {
        return $this->belongsToMany(ProductExtra::class, 'dashed__product_extra_product_groups', 'product_group_id', 'product_extra_id')
            ->where('global', 1)
            ->orderBy('order')
            ->with(['productExtraOptions']);
    }

    /**
     * Alle combinaties die nog niet bestaan en niet zijn uitgesloten. Dit is
     * de enige bron voor de badge, de vinklijst en de job zonder selectie,
     * zodat een uitsluiting overal tegelijk geldt.
     */
    public function missingVariations(): array
    {
        $variations = $this->possibleVariations();
        $excluded = $this->excludedVariations();

        foreach ($variations as $variationKey => $variation) {
            if ($this->variationExists($variation) || in_array(static::normalizeVariation($variation), $excluded, true)) {
                unset($variations[$variationKey]);
            }
        }

        return $variations;
    }

    /**
     * Uitgesloten combinaties, elk als gesorteerde lijst van
     * product_filter_option_id's zodat de filtervolgorde niet meetelt.
     *
     * @return array<int, array<int, int>>
     */
    public function excludedVariations(): array
    {
        return collect($this->excluded_variations ?? [])
            ->map(fn ($variation) => static::normalizeVariation((array) $variation))
            ->filter(fn ($variation) => count($variation))
            ->unique(fn ($variation) => implode('-', $variation))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<int, int>>  $variations
     */
    public function excludeVariations(array $variations): void
    {
        $this->saveExcludedVariations(array_merge($this->excludedVariations(), $variations));
    }

    /**
     * @param  array<int, array<int, int>>  $variations
     */
    public function restoreVariations(array $variations): void
    {
        $restore = collect($variations)->map(fn ($v) => static::normalizeVariation((array) $v))->all();

        $this->saveExcludedVariations(
            collect($this->excludedVariations())
                ->reject(fn ($variation) => in_array($variation, $restore, true))
                ->all()
        );
    }

    private function saveExcludedVariations(array $variations): void
    {
        $this->excluded_variations = collect($variations)
            ->map(fn ($variation) => static::normalizeVariation((array) $variation))
            ->filter(fn ($variation) => count($variation))
            ->unique(fn ($variation) => implode('-', $variation))
            ->values()
            ->all();
        $this->missing_variations = $this->missingVariations();
        $this->saveQuietly();
    }

    /**
     * @return array<int, int>
     */
    public static function normalizeVariation(array $variation): array
    {
        $ids = array_values(array_unique(array_map('intval', array_values($variation))));
        sort($ids);

        return $ids;
    }

    public function variationExists(array $array): bool
    {
        foreach ($this->products as $product) {
            $arrayToCheck = $array;
            foreach ($product->productFilters as $filter) {
                $key = array_search($filter->pivot->product_filter_option_id, $arrayToCheck);
                if ($key !== false) {
                    unset($arrayToCheck[$key]);
                }
            }
            if (count($arrayToCheck) == 0) {
                return true;
            }
        }

        return false;
    }

    public function possibleVariations(): array
    {
        $variations = [];

        $activeFilters = $this->activeProductFiltersForVariations;

        foreach ($activeFilters as $filter) {
            $variations[$filter->id] = $filter->productFilterOptions()->whereIn('id', $this->enabledProductFilterOptions()->pluck('product_filter_option_id'))->pluck('id');
        }

        return $this->getCombinations($variations);
    }

    public function getCombinations($arrays)
    {
        $result = [[]];
        foreach ($arrays as $property => $property_values) {
            $tmp = [];
            foreach ($result as $result_item) {
                foreach ($property_values as $property_value) {
                    $tmp[] = array_merge($result_item, [$property => $property_value]);
                }
            }
            $result = $tmp;
        }

        return $result;
    }

    public function simpleFilters(): array
    {
        $filters = [];
        $productIds = $this->products()->publicShowable()->pluck('id')->toArray();

        if (empty($productIds)) {
            return $filters;
        }

        // Pre-load: which product has which option, ordered by product order
        $optionToProductId = DB::table('dashed__product_filter')
            ->join('dashed__products', 'dashed__products.id', '=', 'dashed__product_filter.product_id')
            ->whereIn('dashed__product_filter.product_id', $productIds)
            ->orderBy('dashed__products.order')
            ->orderBy('dashed__products.id')
            ->select('dashed__product_filter.product_filter_option_id', 'dashed__product_filter.product_id')
            ->get()
            ->groupBy('product_filter_option_id')
            ->map(fn ($rows) => $rows->first()->product_id)
            ->toArray();

        // Pre-load first image per product
        $productImages = \Dashed\DashedEcommerceCore\Models\Product::query()
            ->whereIn('id', array_values(array_unique(array_filter($optionToProductId))))
            ->get()
            ->keyBy('id')
            ->map(fn ($p) => $p->firstImage)
            ->toArray();

        foreach ($this->activeProductFilters as $filter) {
            if ($filter->pivot->use_for_variations) {
                $productFilterOptionIds = DB::table('dashed__product_filter')
                    ->where('product_filter_id', $filter['id'])
                    ->whereIn('product_id', $productIds)
                    ->pluck('product_filter_option_id')
                    ->toArray();

                $filterOptions = $filter->productFilterOptions()
                    ->whereIn('id', $productFilterOptionIds)
                    ->get()
                    ->toArray();

                if (count($filterOptions)) {
                    foreach ($filterOptions as &$filterOption) {
                        $filterOption['name'] = $filterOption['name'][app()->getLocale()] ?? ($filterOption['name'][array_key_first($filterOption['name'])] ?? 'onbekend');

                        $variantProductId = $optionToProductId[$filterOption['id']] ?? null;
                        $filterOption['variant_product_id'] = $variantProductId;
                        $filterOption['variant_image'] = $variantProductId ? ($productImages[$variantProductId] ?? null) : null;
                    }
                    unset($filterOption);

                    $filters[] = [
                        'id' => $filter->id,
                        'name' => $filter['name'],
                        'options' => $filterOptions,
                        'type' => $filter->type,
                        'active' => null,
                        'contentBlocks' => $filter->contentBlocks,
                    ];
                }
            }
        }

        return $filters;
    }

    /** Per taal: namen en waarden van filters en kenmerken zijn vertaald. */
    public static function showableCharacteristicsCacheKey(int $id, bool $withoutFilters = false, ?string $locale = null): string
    {
        return 'product-group-showable-characteristics-'.($withoutFilters ? 'without-filters-' : '').$id.'-'.($locale ?? app()->getLocale());
    }

    public static function forgetShowableCharacteristics(int $id): void
    {
        Cache::forget('product-group-showable-characteristics-'.$id);
        Cache::forget('product-group-showable-characteristics-without-filters-'.$id);
        foreach (array_keys(Locales::getLocalesArray()) as $locale) {
            Cache::forget(self::showableCharacteristicsCacheKey($id, false, $locale));
            Cache::forget(self::showableCharacteristicsCacheKey($id, true, $locale));
        }
    }

    public function showableCharacteristics($withoutIds = [])
    {
        return Cache::rememberForever(self::showableCharacteristicsCacheKey($this->id), function () use ($withoutIds) {
            $characteristics = [];

            $activeFilters = $this->activeProductFilters;

            foreach ($activeFilters as $activeFilter) {
                $value = '';
                foreach ($activeFilter->productFilterOptions as $option) {
                    if ($this->enabledProductFilterOptions()->where('product_filter_option_id', $option->id)->exists()) {
                        if ($value) {
                            $value .= ', ';
                        }
                        $value .= $option->name;
                    }
                }
                $characteristics[] = [
                    'name' => $activeFilter->name,
                    'value' => $value,
                ];
            }

            $allProductCharacteristics = ProductCharacteristics::orderBy('order')->get();
            foreach ($allProductCharacteristics as $productCharacteristic) {
                $thisProductCharacteristic = $this->productCharacteristics()->where('product_characteristic_id', $productCharacteristic->id)->first();
                if ($thisProductCharacteristic && $thisProductCharacteristic->value && ! $productCharacteristic->hide_from_public && ! in_array($productCharacteristic->id, $withoutIds)) {
                    $characteristics[] = [
                        'name' => $productCharacteristic->name,
                        'value' => $thisProductCharacteristic->value,
                    ];
                }
            }

            return $characteristics;
        });
    }

    public function allCharacteristicsWithoutFilters($withoutIds = [])
    {
        $characteristics = [];

        // Eén query voor alle kenmerken van de groep in plaats van één per
        // kenmerk; zie Product::allCharacteristics().
        $ownCharacteristics = $this->productCharacteristics()->get()->unique('product_characteristic_id')->keyBy('product_characteristic_id');

        $allProductCharacteristics = ProductCharacteristics::orderBy('order')->get();
        foreach ($allProductCharacteristics as $productCharacteristic) {
            $thisProductCharacteristic = $ownCharacteristics->get($productCharacteristic->id);
            if ($thisProductCharacteristic && $thisProductCharacteristic->value && ! in_array($productCharacteristic->id, $withoutIds)) {
                $characteristics[] = [
                    'name' => $productCharacteristic->name,
                    'value' => $thisProductCharacteristic->value,
                ];
            }
        }

        return $characteristics;
    }

    public function showableCharacteristicsWithoutFilters($withoutIds = [])
    {
        return Cache::rememberForever(self::showableCharacteristicsCacheKey($this->id, true), function () use ($withoutIds) {
            $characteristics = [];

            $allProductCharacteristics = ProductCharacteristics::orderBy('order')->get();
            foreach ($allProductCharacteristics as $productCharacteristic) {
                $thisProductCharacteristic = $this->productCharacteristics()->where('product_characteristic_id', $productCharacteristic->id)->first();
                if ($thisProductCharacteristic && $thisProductCharacteristic->value && ! $productCharacteristic->hide_from_public && ! in_array($productCharacteristic->id, $withoutIds)) {
                    $characteristics[] = [
                        'name' => $productCharacteristic->name,
                        'value' => $thisProductCharacteristic->value,
                    ];
                }
            }

            return $characteristics;
        });
    }

    public function allProductTabs(): ?Collection
    {
        $productTabIds = [];

        $productTabIds = array_merge($productTabIds, $this->tabs->pluck('id')->toArray());
        $productTabIds = array_merge($productTabIds, $this->globalTabs->pluck('id')->toArray());

        return ProductTab::withoutExcludedFor(ProductTab::whereIn('id', $productTabIds)
            ->get(), $this);
    }

    public function allProductFaqs(): ?Collection
    {
        $productFaqIds = [];

        $productFaqIds = array_merge($productFaqIds, $this->faqs->pluck('id')->toArray());
        $productFaqIds = array_merge($productFaqIds, $this->globalFaqs->pluck('id')->toArray());

        return ProductFaq::withoutExcludedFor(ProductFaq::whereIn('id', $productFaqIds)
            ->get(), $this);
    }

    public function breadcrumbs()
    {
        $breadcrumbs = [
            [
                'name' => $this->name,
                'url' => $this->getUrl(),
            ],
        ];

        $productCategory = $this->productCategories()->first();

        //Check if has child, to make sure all categories show in breadcrumbs
        while ($productCategory && $productCategory->getFirstChilds()->whereIn('id', $this->productCategories->pluck('id'))->first()) {
            $productCategory = $productCategory->getFirstChilds()->whereIn('id', $this->productCategories->pluck('id'))->first();
        }

        if ($productCategory) {
            while ($productCategory) {
                $breadcrumbs[] = [
                    'name' => $productCategory->name,
                    'url' => $productCategory->getUrl(),
                ];
                $productCategory = ProductCategory::find($productCategory->parent_id);
            }
        }

        $homePage = Page::isHome()->publicShowable()->first();
        if ($homePage) {
            $breadcrumbs[] = [
                'name' => $homePage->name,
                'url' => $homePage->getUrl(),
            ];
        }

        return array_reverse($breadcrumbs);
    }

    public function getUrl($activeLocale = null, bool $native = true)
    {
        $originalLocale = app()->getLocale();

        if (! $activeLocale) {
            $activeLocale = $originalLocale;
        }

        $overviewPage = Product::getOverviewPage();
        if ($overviewPage) {
            $url = "{$overviewPage->getUrl($activeLocale)}/{$this->getTranslation('slug', $activeLocale)}";
        } else {
            $url = $this->getTranslation('slug', $activeLocale);
        }

        $absolute = str($url)->startsWith('http');
        if (! $absolute && ! str($url)->startsWith('/')) {
            $url = '/' . $url;
        }
        // Prefix only counts as a whole segment: a slug such as "deko" or "energy" is not localised yet.
        if (! $absolute && $activeLocale != \Dashed\DashedCore\Classes\LocaleUrl::unprefixedLocale() && $url !== "/{$activeLocale}" && ! str($url)->startsWith("/{$activeLocale}/")) {
            $url = '/' . $activeLocale . $url;
        }

        // Een taal met een eigen domein heeft geen prefix in het pad.
        $url = \Dashed\DashedCore\Classes\LocaleUrl::stripPrefix($url, $activeLocale);

        return $native ? $url : url($url);
    }

    public static function getOverviewPage(): ?Page
    {
        return Product::getOverviewPage();
    }

    public static function canHaveParent(): bool
    {
        return false;
    }

    public static function returnForRoute(): array
    {
        return [
            'livewireComponent' => ShowProduct::class,
        ];
    }

    public function volumeDiscounts(): HasMany
    {
        return $this->hasMany(ProductGroupVolumeDiscount::class);
    }

    public function inStock(): bool
    {
        foreach ($this->products as $product) {
            if ($product->inStock()) {
                return true;
            }
        }

        return false;
    }

    public function stock()
    {
        $stock = 0;

        foreach ($this->products as $product) {
            $stock += $product->total_stock;
            $stock -= $product->reservedStock();
        }

        return $stock;
    }

    public function hasDirectSellableStock(): bool
    {
        foreach ($this->products as $product) {
            if ($product->hasDirectSellableStock()) {
                return true;
            }
        }

        return false;
    }

    public function getFirstImageAttribute(): ?string
    {
        if (is_array($this->images) && count($this->images)) {
            return $this->images[0];
        }

        foreach ($this->products as $product) {
            if ($product->firstImage) {
                return $product->firstImage;
            }
        }

        return null;
    }

    /**
     * Laagste effectieve prijs over de varianten via de currentPrice-accessor
     * (priceForUser: prijsgroep-leidend, dan persoonlijk, dan basis; inclusief
     * ex-BTW-weergave). Zo volgt "Vanaf" de groepsprijs i.p.v. de basisprijs.
     */
    public function lowestCurrentPrice(): ?float
    {
        $lowestPrice = $this->products
            ->map(fn ($product) => (float) $product->currentPrice)
            ->filter(fn ($price) => $price > 0)
            ->min();

        return $lowestPrice ?: ($this->min_price ?: null);
    }

    public function fromPrice(): string
    {
        $lowestPrice = $this->lowestCurrentPrice();

        return Translation::get('product-price-from', 'product', 'Vanaf :price:', 'text', [
            'price' => $lowestPrice ? CurrencyHelper::formatPrice($lowestPrice) : '€0,00',
        ]);
    }

    public function betweenPrice(): string
    {
        $prices = $this->products
            ->map(fn ($product) => (float) $product->currentPrice)
            ->filter(fn ($price) => $price > 0);

        $lowestPrice = $prices->min();
        $highestPrice = $prices->max();

        if (! isset($lowestPrice) || ! $lowestPrice) {
            $lowestPrice = $this->min_price;
        }

        if (! isset($highestPrice) || ! $highestPrice) {
            $highestPrice = $this->max_price;
        }

        if ($lowestPrice === $highestPrice) {
            return Translation::get('product-price-static', 'product', ':price:', 'text', [
                'price' => $lowestPrice ? CurrencyHelper::formatPrice($lowestPrice) : '€0,00',
            ]);
        }

        return Translation::get('product-price-between', 'product', ':lowestPrice: tot :highestPrice:', 'text', [
            'lowestPrice' => $lowestPrice ? CurrencyHelper::formatPrice($lowestPrice) : '€0,00',
            'highestPrice' => $highestPrice ? CurrencyHelper::formatPrice($highestPrice) : '€0,00',
        ]);
    }

    public function showSingleProduct(): bool
    {
        return $this->only_show_parent_product || $this->child_products_count <= 1;
    }

    public function removeInvalidImages(): void
    {
        $images = $this->images;
        if (is_array($images)) {
            foreach ($images as $key => $image) {
                if (! mediaHelper()->getSingleMedia($image, 'original')) {
                    unset($images[$key]);
                }
            }
            $images = array_values($images);
            $this->images = $images;
        }
        $this->saveQuietly();
    }

    public function getImagesToShowAttribute(): array
    {
        $images = is_array($this->images) ? $this->images : [];

        return $images;
    }

    public function getOriginalImagesToShowAttribute(): array
    {
        $images = [];

        foreach ($this->imagesToShow as $image) {
            $images[] = mediaHelper()->getSingleMedia($image, 'original')->url ?? '';
        }

        return $images;
    }

    public function replaceContentVariables(null|array|string $content, ?array $filters = [], ?Product $product = null): ?string
    {
        if (is_array($content)) {
            $content = cms()->convertToHtml($content);
        }

        $variables = [
            'name' => $product ? $product->name : $this->name,
        ];

        foreach ($filters as $filterKey => $filter) {
            $filterName = str($filter['name'])->lower()->toString();
            if ($filter['active'] && collect($filter['options'])->where('id', $filter['active'])->count()) {
                $variables[$filterName] = collect($filter['options'])->where('id', $filter['active'])->first()['name'];
            } else {
                $variables[$filterName] = implode(', ', collect($filter['options'])->pluck('name')->toArray());
            }
        }

        foreach ($variables as $key => $value) {
            if (is_array($content)) {
                $content = array_map(function ($item) use ($key, $value) {
                    return str_replace(':' . $key . ':', $value, $item);
                }, $content);
            } else {
                $content = str_replace(':' . $key . ':', $value, $content);
            }
        }

        return $content;
    }

    public function disabledShippingMethods(): BelongsToMany
    {
        return $this->belongsToMany(ShippingMethod::class, 'dashed__shipping_method_disabled_product_groups', 'product_group_id', 'shipping_method_id');
    }
}
