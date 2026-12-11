<?php

namespace Dashed\DashedEcommerceCore\Models;

use Exception;
use Carbon\Carbon;
use Dashed\DashedCore\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Dashed\DashedPages\Models\Page;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Facades\Cache;
use Dashed\DashedCore\Classes\Locales;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use LaraZeus\Quantity\Components\Quantity;
use Dashed\DashedCore\Models\Customsetting;
use Filament\Forms\Components\CheckboxList;
use Spatie\Activitylog\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Collection;
use Filament\Forms\Components\DateTimePicker;
use Illuminate\Database\Eloquent\SoftDeletes;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Dashed\DashedCore\Traits\HasDynamicRelation;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedCore\Models\Concerns\IsVisitable;
use Dashed\DashedEcommerceCore\Classes\VatDisplay;
use Dashed\DashedEcommerceCore\Classes\PriceEnding;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Dashed\DashedCore\Models\Concerns\HasSearchIndex;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Dashed\DashedCore\Models\Concerns\HasCustomBlocks;
use Dashed\DashedCore\Classes\Caching\CacheInvalidator;
use Dashed\DashedEcommerceCore\Jobs\SyncProductStockJob;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Dashed\DashedCore\Classes\QueryHelpers\TokenizedSearch;
use Dashed\DashedEcommerceCore\Jobs\UpdateProductInformationJob;
use Dashed\DashedEcommerceCore\Events\Products\ProductSavedEvent;
use Dashed\DashedEcommerceCore\Events\Products\ProductCreatedEvent;
use Dashed\DashedEcommerceCore\Events\Products\ProductUpdatedEvent;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Products\ShowProduct;

class Product extends Model
{
    use HasCustomBlocks;
    use HasDynamicRelation;
    use HasSearchIndex;
    use IsVisitable;
    use LogsActivity;
    use SoftDeletes;

    /**
     * Voorraad voor alles wat onbeperkt verkoopbaar is (geen voorraadbeheer,
     * of doorverkopen als het op is). Een getal en geen null, omdat
     * total_stock overal als aantal gelezen wordt.
     */
    public const UNLIMITED_STOCK = 1000;

    protected $table = 'dashed__products';

    public $translatable = [
        'name',
        'slug',
        'short_description',
        'description',
        'search_terms',
        'product_search_terms',
        'content',
        // 'images',
    ];

    public $resourceRelations = [
        'productExtras' => [
            'childRelations' => [
                'productExtraOptions',
            ],
        ],
    ];

    protected $with = [
        // 'parent',
        // 'bundleProducts',
    ];

    protected $casts = [
        'site_ids' => 'array',
        'gs1_excluded' => 'boolean',
        'exclude_from_discounts' => 'boolean',
        'is_giftcard_product' => 'boolean',
        'is_digital' => 'boolean',
        'images' => 'array',
        'copyable_to_childs' => 'array',
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'limit_purchases_whole_group' => 'boolean',
        'limit_purchases_previous_orders' => 'boolean',
        'limit_purchases_match_on' => 'array',
        'limit_purchases_since' => 'datetime',
        'expected_in_stock_date' => 'datetime',
        'low_stock_alerted_at' => 'datetime',
        'automation_stock_zero_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Optional hook that receives the finished breadcrumbs (Home first) and
     * the product, and returns the crumbs to use. Both the visible
     * breadcrumbs and the BreadcrumbList schema read breadcrumbs(), so one
     * hook changes both. Null keeps the default behaviour.
     *
     * @var null|callable(array<int, array{name: string, url: string}>, Product): array
     */
    protected static $breadcrumbsModifier = null;

    /**
     * Let a project adjust the breadcrumbs of a product, for example to skip
     * the product group crumb so a variant points to its category.
     */
    public static function modifyBreadcrumbsUsing(?callable $callback): void
    {
        static::$breadcrumbsModifier = $callback;
    }

    /**
     * De overlay van de actieve site (zie ProductSiteOverlay); null zonder.
     *
     * @var array{site: string, backup: array<string, mixed>, stock: bool}|null
     */
    public ?array $siteOverlay = null;

    protected static function booted()
    {
        static::retrieved(fn ($product) => \Dashed\DashedEcommerceCore\Classes\ProductSiteOverlay::applyForRequest($product));

        static::saving(function ($product) {
            if ($product->stock_source_product_id) {
                // Prevent self-reference
                if ($product->stock_source_product_id === $product->id) {
                    $product->stock_source_product_id = null;

                    return;
                }

                $sourceProduct = Product::find($product->stock_source_product_id);

                // Prevent using a receiver as a source (no chains)
                if ($sourceProduct && $sourceProduct->stock_source_product_id) {
                    $product->stock_source_product_id = null;

                    return;
                }

                // Prevent a source from becoming a receiver
                if ($product->exists && Product::where('stock_source_product_id', $product->id)->exists()) {
                    $product->stock_source_product_id = null;

                    return;
                }
            }
        });

        static::created(function ($product) {
            ProductCreatedEvent::dispatch($product);

            // Marker voor StockRuleScanner: een product dat al bij aanmaak op
            // 0 staat (bv. pre-order/nog nooit bevoorraad) telt ook als een
            // 0-episode-start. Zonder dit zou `wasChanged('stock')` in de
            // saved-hook hieronder de allereerste heraanvulling (0 -> N) nooit
            // zien — wasChanged() is bij een INSERT altijd false, want
            // syncChanges() draait alleen in performUpdate(), niet
            // performInsert() — en backCandidates() zou dat product dan voor
            // altijd missen (filtert op automation_stock_zero_at niet null).
            // Let op: `$product->stock` (property-access) NIET gebruiken hier
            // — als 'stock' niet expliciet in de create-payload zat (kolom-
            // default), staat het nog niet in $product->attributes en botst
            // Eloquent's __get met de gelijknamige stock()-methode elders in
            // dit model ("must return a relationship instance"). Daarom de
            // net geïnsertte waarde rechtstreeks opvragen.
            $insertedStock = (int) (static::whereKey($product->getKey())->value('stock') ?? 0);
            if ($insertedStock === 0) {
                static::whereKey($product->getKey())->update([
                    'automation_stock_zero_at' => now(),
                ]);
            }
        });

        static::updated(function ($product) {
            ProductUpdatedEvent::dispatch($product);
        });

        static::saved(function ($product) {
            // Marker voor StockRuleScanner's stock.low/stock.back dedup+reset:
            // uit de run-historie alleen is niet af te leiden of dit product
            // ooit op 0 heeft gestaan (er wordt nergens een voorraad-historie
            // bijgehouden), dus leggen we de 0-episode hier vast op het
            // moment dat hij écht overgaat. Query-builder update (geen
            // ->save()) zodat dit geen nieuwe model-events triggert. Moet
            // vóór removeInvalidImages() draaien: die roept intern
            // saveQuietly() aan, wat (ongeacht of er iets te updaten viel)
            // altijd syncOriginal() aanroept en zo getOriginal('stock') hier
            // verderop al zou laten samenvallen met de nieuwe waarde.
            if ($product->wasChanged('stock')) {
                $originalStock = (int) $product->getOriginal('stock');
                $currentStock = (int) $product->stock;

                if ($currentStock === 0 && $originalStock !== 0) {
                    static::whereKey($product->getKey())->update([
                        'automation_stock_zero_at' => now(),
                    ]);
                }
            }

            if (! $product->is_bundle) {
                $product->bundleProducts()->detach();
            }

            // removeInvalidImages() kan opslaan en wist dan de wijzigingen.
            $stockChanged = $product->wasChanged('stock');

            $product->removeInvalidImages();

            ProductSavedEvent::dispatch($product);

            // BUG-007: product_group_id is nullable (een losstaand product
            // zonder groep); zonder deze guard crasht elke save van zo'n
            // product op UpdateProductInformationJob's niet-nullable
            // ProductGroup-argument, bijvoorbeeld bij de voorraadafboeking
            // van een handmatige bestelling.
            if ($product->productGroup) {
                UpdateProductInformationJob::dispatch($product->productGroup)->onQueue('ecommerce')->afterCommit();
            }

            // Sync stock to linked products when stock changes
            if ($stockChanged && $product->stockSyncGroup()) {
                SyncProductStockJob::dispatch($product)->onQueue('ecommerce')->afterCommit();
            }

            static::bumpSearchbarCacheVersion();

            // Purge the response-cache so updated price/stock is never served stale.
            // Stock mutations via Product::save() (e.g. SyncProductStockJob) are also
            // covered here — no separate stock-listener is needed.
            if (class_exists(CacheInvalidator::class)) {
                CacheInvalidator::forModel($product);
            }
        });

        static::deleting(function ($product) {
            $product->productCategories()->detach();
            $product->productFilters()->detach();
            $product->shippingClasses()->detach();

            // Decouple stock sync receivers when source is deleted
            Product::where('stock_source_product_id', $product->id)
                ->update(['stock_source_product_id' => null]);
        });

        static::deleted(function ($product) {
            // BUG-007, zie de saved-hook hierboven.
            if ($product->productGroup) {
                UpdateProductInformationJob::dispatch($product->productGroup)->onQueue('ecommerce')->afterCommit();
            }
            static::bumpSearchbarCacheVersion();

            if (class_exists(CacheInvalidator::class)) {
                CacheInvalidator::forModel($product);
            }
        });
    }

    public static function searchbarCacheVersion(): int
    {
        return (int) Cache::rememberForever('searchbar.cache.version', fn () => 1);
    }

    public static function bumpSearchbarCacheVersion(): void
    {
        $cache = Cache::getStore();
        if (method_exists($cache, 'increment') && Cache::has('searchbar.cache.version')) {
            Cache::increment('searchbar.cache.version');
        } else {
            Cache::forever('searchbar.cache.version', static::searchbarCacheVersion() + 1);
        }
    }

    public function productFilters()
    {
        return $this->belongsToMany(ProductFilter::class, 'dashed__product_filter')
            ->orderBy('created_at')
            ->withPivot(['product_filter_option_id']);
    }

    public function ecommerceActionLogs(): HasMany
    {
        return $this->hasMany(EcommerceActionLog::class);
    }

    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class, 'product_id');
    }

    /**
     * Bouwt de gedenormaliseerde zoekindex voor dit product.
     * Tekstvelden komen uit de eigen translatables; de productgroep-tekst
     * wordt toegevoegd zodat zoeken op groepsnaam het product vindt.
     * SKU, EAN en artikelcode worden als exacte keywords geïndexeerd.
     */
    public function toSearchIndexArray(string $locale): array
    {
        $parts = [];

        foreach ($this->getSearchIndexAttributes() as $attribute) {
            $parts[] = $this->normalizeSearchText($this->getTranslation($attribute, $locale, false));
        }

        // Productgroep-tekst meenemen zodat zoeken op groepsnaam het product vindt.
        $group = $this->productGroup;
        if ($group) {
            foreach ($group->getTranslatableAttributes() as $attribute) {
                if (method_exists($group, $attribute)) {
                    continue;
                }
                $parts[] = $this->normalizeSearchText($group->getTranslation($attribute, $locale, false));
            }
        }

        $keywords = collect([$this->sku, $this->ean, $this->article_code])
            ->filter()
            ->map(fn ($code) => mb_strtolower((string) $code))
            ->implode(' ');

        return [
            'text' => trim(implode(' ', array_filter($parts))),
            'keywords' => $keywords,
        ];
    }

    /**
     * Zoeken + relevance score, zonder "lekkende" ORs die je prijsfilters slopen.
     *
     * Het woord-voor-woord matchen zelf zit in TokenizedSearch, zodat elke plek
     * in het CMS waar je producten zoekt hetzelfde doet. Hier staat alleen wat
     * eigen is aan een product: de prijsfilters, de exacte streepjescode-match
     * en het meezoeken in de productgroep.
     */
    public function scopeSearch($query, ?string $search = null)
    {
        $minPrice = request('min-price');
        $maxPrice = request('max-price');
        $search = request('search', $search);

        if ($minPrice !== null) {
            $query->where('price', '>=', $minPrice);
        }
        if ($maxPrice !== null) {
            $query->where('price', '<=', $maxPrice);
        }

        $columns = TokenizedSearch::translatableColumns($this);

        return TokenizedSearch::apply(
            $query,
            $search,
            $columns,
            exactColumns: ['sku', 'ean', 'article_code'],
            relations: ['productGroup' => $columns],
        );
    }

    public function scopeSearchOld($query, ?string $search = null)
    {
        $minPrice = request()->get('min-price') ? request()->get('min-price') : null;
        $maxPrice = request()->get('max-price') ? request()->get('max-price') : null;

        $search = request()->get('search') ?: $search;

        if ($minPrice) {
            $query->where('price', '>=', $minPrice);
        }
        if ($maxPrice) {
            $query->where('price', '<=', $maxPrice);
        }

        $query->where(function ($query) use ($search) {
            $loop = 1;
            foreach (self::getTranslatableAttributes() as $attribute) {
                if (! method_exists($this, $attribute)) {
                    if ($loop == 1) {
                        $query->whereRaw('LOWER(`'.$attribute.'`) LIKE ? ', ['%'.trim(strtolower($search)).'%']);
                    } else {
                        $query->orWhereRaw('LOWER(`'.$attribute.'`) LIKE ? ', ['%'.trim(strtolower($search)).'%']);
                    }
                    $loop++;
                }
            }
            $query->orWhere('sku', $search)
                ->orWhere('ean', $search)
                ->orWhere('article_code', $search);
        });
    }

    /**
     * Met een site-overlay zijn prijs, voorraad en zichtbaarheid van een
     * andere waarde dan het basisrecord: die mogen daar nooit naartoe.
     */
    public function getDirty()
    {
        $dirty = parent::getDirty();

        if ($this->siteOverlay) {
            foreach (array_keys($this->siteOverlay['backup']) as $key) {
                unset($dirty[$key]);
            }
        }

        return $dirty;
    }

    public function save(array $options = [])
    {
        \Dashed\DashedEcommerceCore\Classes\ProductSiteOverlay::persistStock($this);

        return parent::save($options);
    }

    /** Laat dit product de waarden van een andere site zien (bijvoorbeeld de site van een bestelling). */
    public function useSite(string $siteId): static
    {
        \Dashed\DashedEcommerceCore\Classes\ProductSiteOverlay::apply($this, $siteId);

        return $this;
    }

    public function scopePublicForSite($query, ?string $siteId = null)
    {
        $siteId = $siteId ?? (string) Sites::getActive();

        if (! \Dashed\DashedEcommerceCore\Classes\ProductSiteOverlay::any()) {
            return $query->where($this->getTable() . '.public', 1);
        }

        $table = $this->getTable();
        $hidden = fn ($q) => $q->select(DB::raw(1))->from('dashed__product_site')
            ->whereColumn('dashed__product_site.product_id', $table . '.id')
            ->where('dashed__product_site.site_id', $siteId)
            ->where('dashed__product_site.public', 0);
        $shown = fn ($q) => $q->select(DB::raw(1))->from('dashed__product_site')
            ->whereColumn('dashed__product_site.product_id', $table . '.id')
            ->where('dashed__product_site.site_id', $siteId)
            ->where('dashed__product_site.public', 1);

        return $query->where(fn ($q) => $q
            ->where(fn ($a) => $a->where($table . '.public', 1)->whereNotExists($hidden))
            ->orWhereExists($shown));
    }

    public function scopePublic($query)
    {
        $query->where('public', 1);
    }

    public function scopeIndexable($query)
    {
        $query->where('indexable', 1);
    }

    public function scopeIsNotBundle($query)
    {
        $query->where('is_bundle', 0);
    }

    public function scopeIsBundle($query)
    {
        $query->where('is_bundle', 1);
    }

    public function scopePublicShowable($query, bool $overridePublic = false)
    {
        $query
            ->publicForSite()
            ->thisSite();

        return $query;
    }

    public function scopePublicShowableWithIndex($query, bool $overridePublic = false)
    {
        $query
            ->publicForSite()
            ->thisSite()
            ->indexable();

        return $query;
    }

    public function scopeHandOrderShowable($query)
    {
    }

    public function scopeAvailableForShoppingFeed($query)
    {
        $query->where('ean', '!=', null);
    }

    /**
     * Products without an EAN: covers both NULL and the empty string '', because
     * some code paths historically stored '' instead of NULL. Used by the GS1
     * export and EAN import so blank-string EANs are not silently missed.
     */
    public function scopeWithoutEan($query)
    {
        $query->where(function ($query) {
            $query->whereNull('ean')->orWhere('ean', '');
        });
    }

    /**
     * Producten die een GS1-code nodig hebben: publiek, geen bundel, geen EAN.
     * Verwijderde producten vallen er via SoftDeletes al buiten.
     */
    /**
     * Producten die een GS1-code mogen krijgen: geen EAN, openbaar, geen
     * bundel, en niet zelf of via hun productgroep uitgesloten.
     */
    public function scopeNeedsGs1Code($query)
    {
        $query->withoutEan()
            ->where('public', true)
            ->where('is_bundle', false)
            ->where('gs1_excluded', false)
            ->whereDoesntHave('productGroup', fn ($group) => $group->where('gs1_excluded', true));
    }

    /**
     * Producten zonder EAN die met de hand van GS1 zijn uitgesloten (vinkje op het product).
     * Uitsluiting via de productgroep valt hier buiten: die zet je op de groep terug.
     */
    public function scopeGs1ExcludedByHand($query)
    {
        $query->withoutEan()
            ->where('public', true)
            ->where('is_bundle', false)
            ->where('gs1_excluded', true);
    }

    public function breadcrumbs()
    {
        $breadcrumbs = [
            [
                'name' => $this->name,
                'url' => $this->getUrl(),
            ],
        ];

        if ($this->productGroup->products->count() > 1) {
            $breadcrumbs[] = [
                'name' => $this->productGroup->name,
                'url' => $this->productGroup->getUrl(),
            ];
        }

        $productCategory = $this->productCategories()->first();

        // Check if has child, to make sure all categories show in breadcrumbs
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

        $breadcrumbs = array_reverse($breadcrumbs);

        if (static::$breadcrumbsModifier) {
            $breadcrumbs = array_values((array) call_user_func(static::$breadcrumbsModifier, $breadcrumbs, $this));
        }

        return $breadcrumbs;
    }

    /**
     * currentPrice / discountPrice geven ex-BTW terug wanneer de ingelogde
     * user `show_prices_ex_vat = true` heeft. Berekeningen (cart, checkout,
     * factuur) moeten daarom NIET via deze accessors lopen maar via
     * priceForUser() / getRawOriginal('discount_price') zodat ze altijd de
     * incl-prijs zien.
     */
    public function getCurrentPriceAttribute()
    {
        $incl = $this->priceForUser();
        if ($incl === null) {
            return null;
        }

        $user = auth()->check() ? auth()->user() : null;
        if (! empty($user?->show_prices_ex_vat)) {
            return VatDisplay::exFromIncl((float) $incl, (int) ($this->vat_rate ?? 21));
        }

        return $incl;
    }

    public function getDiscountPriceAttribute(): ?float
    {
        $incl = $this->getRawOriginal('discount_price');
        if (! ($incl > 0)) {
            return null;
        }

        $user = auth()->check() ? auth()->user() : null;
        if (! empty($user?->show_prices_ex_vat)) {
            return VatDisplay::exFromIncl((float) $incl, (int) ($this->vat_rate ?? 21));
        }

        return (float) $incl;
    }

    /**
     * @deprecated Use firstImage attribute instead.
     */
    public function getFirstImageUrlAttribute()
    {
        throw new Exception('This method is deprecated. Use the firstImage attribute instead.');
    }

    public function getFirstImageAttribute(): ?string
    {
        if (is_array($this->images) && count($this->images)) {
            return $this->images[0] ?? null;
        } elseif ($this->productGroup && is_array($this->productGroup->images) && count($this->productGroup->images)) {
            return $this->productGroup->images[0] ?? null;
        }

        return null;
    }

    /**
     * @deprecated You can now use the normal images array.
     */
    public function getAllImagesAttribute()
    {
        throw new Exception('This method is deprecated. Use the images attribute instead.');
    }

    /**
     * @deprecated Use the imagesExceptFirst attribute instead.
     */
    public function getAllImagesExceptFirstAttribute()
    {
        throw new Exception('This method is deprecated. Use the imagesExceptFirst attribute instead.');
    }

    public function getImagesExceptFirstAttribute(): array
    {
        $images = $this->images ?: [];
        if (count($images)) {
            unset($images[0]);
        }

        return $images;
    }

    /**
     * Een variant van een groep die alleen als groep getoond wordt (`only_show_parent_product`) wijst met zijn
     * canonical naar de groep: de variantpagina blijft bereikbaar (feeds, oude links), maar telt niet als eigen
     * pagina. Gebruikt door dashed-core voor canonical, hreflang en sitemap. Null = de pagina zelf.
     */
    public function canonicalUrl(?string $locale = null): ?string
    {
        if (! $this->productGroup || ! $this->productGroup->only_show_parent_product) {
            return null;
        }

        $url = (string) $this->productGroup->getUrl($locale ?: app()->getLocale());

        return $url === '' ? null : $url;
    }

    public function getUrl($locale = null, $forceOwnUrl = false)
    {
        if (! $locale) {
            $locale = app()->getLocale();
        }

        return Cache::remember(\Dashed\DashedEcommerceCore\Classes\UrlCacheKeys::scoped('product-'.$this->id.'-url-'.$locale.'-force-'.($forceOwnUrl ? 'yes' : 'no')), 60 * 5, function () use ($locale, $forceOwnUrl) {
            if ($this->productGroup && $this->productGroup->only_show_parent_product && ! $forceOwnUrl) {
                return $this->productGroup->getUrl($locale);
            } else {
                $overviewPage = Product::getOverviewPage();
                if (! $overviewPage) {
                    // Zonder overzichtspagina is er geen productadres; de root
                    // van de site is dan het eerlijkste antwoord, en geen
                    // letterlijke tekst die als href of in de sitemap belandt.
                    // Een pad en geen absolute URL: een mail of de sitemap
                    // zet hem zelf af tegen de juiste site-URL, en een
                    // absolute URL van het huidige verzoek zou daar winnen.
                    return $locale != config('app.locale') ? '/' . $locale . '/' : '/';
                }

                // De overzichtspagina geeft haar pad al met de taalprefix van
                // $locale. Niet nog eens door localizeUrl(): die zette de taal
                // van het huidige verzoek ervoor (/de/en/producten/…), en via
                // de cache kreeg elke volgende aanvraag die waarde mee.
                return url($overviewPage->getUrl($locale).'/'.$this->getTranslation('slug', $locale));
            }
        });
    }

    public function getStatusAttribute()
    {
        return (bool) $this->public;
    }

    /**
     * FIX: reserved stock moet quantity SUM zijn (niet count rows)
     */
    public function calculateReservedStock(): void
    {
        $pendingOrderIds = Order::whereIn('status', ['pending'])->pluck('id');

        $syncGroup = $this->stockSyncGroup();

        if ($syncGroup) {
            $groupProductIds = $syncGroup->pluck('id');

            $reservedStock = (int) OrderProduct::whereIn('product_id', $groupProductIds)
                ->whereIn('order_id', $pendingOrderIds)
                ->where('skip_stock', 0)
                ->sum('quantity');

            foreach ($syncGroup as $groupProduct) {
                $groupProduct->reserved_stock = $reservedStock;
                $groupProduct->saveQuietly();
            }
        } else {
            // Een regel die de voorraad niet afboekt, reserveert hem ook niet.
            $this->reserved_stock = (int) OrderProduct::where('product_id', $this->id)
                ->whereIn('order_id', $pendingOrderIds)
                ->where('skip_stock', 0)
                ->sum('quantity');

            $this->saveQuietly();
        }
    }

    public function reservedStock(): ?int
    {
        return $this->reserved_stock;
    }

    /**
     * Aantal betaalde bestellingen met fulfillment-status 'unhandled' (niet
     * afgehandeld) waar dit product in zit. Alleen 'unhandled' telt als
     * openstaande bestelling — orders die al in behandeling/ingepakt/verzonden
     * zijn tellen niet mee. Gelijk aan de ProductOpenOrdersWidget-definitie.
     */
    public function openOrdersCount(): int
    {
        return Order::query()
            ->whereIn('status', ['paid', 'partially_paid'])
            ->where('fulfillment_status', 'unhandled')
            ->whereHas('orderProducts', fn ($query) => $query->where('product_id', $this->id))
            ->count();
    }

    public function inCartStock(): int
    {
        return (int) \Dashed\DashedEcommerceCore\Models\CartItem::where('product_id', $this->id)->sum('quantity');
    }

    public function stock(): ?int
    {
        return $this->total_stock - $this->reservedStock();
    }

    public function calculateStock()
    {
        $stock = 0;

        if ($this->is_bundle) {
            $minStock = self::UNLIMITED_STOCK;
            foreach ($this->bundleProducts as $bundleProduct) {
                if ($bundleProduct->stock() < $minStock) {
                    $minStock = $bundleProduct->stock();
                }
            }

            $stock = $minStock;
        } elseif ($this->use_stock) {
            if ($this->outOfStockSellable()) {
                $stock = self::UNLIMITED_STOCK;
            } else {
                $stock = $this->stock;
            }
        } else {
            if ($this->stock_status == 'in_stock') {
                $stock = self::UNLIMITED_STOCK;
            } else {
                $stock = 0;
            }
        }

        if ($stock > 0) {
            foreach ($this->productFilters()->where('use_stock', 1)->get() as $productFilter) {
                $productFilterOption = ProductFilterOption::find($productFilter->pivot->product_filter_option_id);
                if (! $productFilterOption->in_stock) {
                    $stock = 0;
                }
            }
        }

        $this->total_stock = $stock;
        $this->saveQuietly();
        $this->calculateInStock();
        $this->calculateReservedStock();
    }

    public function calculatePrices(): void
    {
        // 1) Base price bepalen
        $currentPrice = ($this->is_bundle && $this->use_bundle_product_price)
            ? $this->bundleProducts()->sum('price')
            : $this->price;

        $this->current_price = $currentPrice;

        // 2) Discount price bepalen
        $discountPrice = null;

        if ($this->is_bundle && $this->use_bundle_product_price) {
            $discountPrice = $this->bundleProducts()->sum('new_price');
        } elseif ($this->new_price) {
            $discountPrice = $this->new_price;
        }

        $this->discount_price = $discountPrice;

        // 3) Global discounts
        $discountFromGlobalDiscounts = 0;

        foreach (DiscountCode::isGlobalDiscount()->get() as $discountCode) {
            if ($discountCode->isValidForProduct($this)) {
                $discountFromGlobalDiscounts += $discountCode->type === 'percentage'
                    ? ($currentPrice / 100 * $discountCode->discount_percentage)
                    : $discountCode->discount_amount;
            }
        }

        if ($discountFromGlobalDiscounts > 0) {
            $this->discount_price = $currentPrice;
            $this->current_price = $currentPrice - $discountFromGlobalDiscounts;

            if (($ending = PriceEnding::configured()) !== null) {
                $this->current_price = PriceEnding::roundUp((float) $this->current_price, $ending, (float) $currentPrice);
            }
        }

        if ($this->current_price < 0) {
            $this->current_price = 0.01;
        }

        $this->saveQuietly();

        // 4) Pivot prijzen in BULK updaten (1 query)
        // Persoonlijke prijzen rekenen vanaf de prijs zonder globale korting:
        // een klant met eigen korting (B2B) krijgt die korting, niet ook nog
        // een actiekorting erbovenop.
        $base = max(0.01, (float) $currentPrice);

        DB::table('dashed__product_user')
            ->where('product_id', $this->id)
            ->whereIn('user_id', function ($q) {
                $q->select('id')
                    ->from('users')
                    ->where('has_custom_pricing', 1);
            })
            ->update([
                'price' => DB::raw("
                GREATEST(
                    0.01,
                    {$base}
                    - COALESCE(discount_price, 0)
                    - (
                        CASE
                            WHEN discount_price IS NULL AND discount_percentage IS NOT NULL
                            THEN ({$base} * (discount_percentage / 100))
                            ELSE 0
                        END
                    )
                )
            "),
            ]);

        // De regel hierboven leest current_price via de accessor, en die onthoudt
        // de oude prijs op deze instance. Zonder dit schrijft dezelfde job de
        // oude prijs nog in de feed.
        $this->priceForUserMemo = [];
    }

    public function hasDirectSellableStock(): bool
    {
        if ($this->is_bundle) {
            $allBundleProductsDirectSellable = true;

            foreach ($this->bundleProducts as $bundleProduct) {
                if (! $bundleProduct->hasDirectSellableStock()) {
                    $allBundleProductsDirectSellable = false;
                }
            }

            if ($allBundleProductsDirectSellable) {
                return true;
            }
        } else {
            if ($this->directSellableStock() > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * FIX: unreachable return verwijderd + logisch strak.
     */
    public function directSellableStock($skipReservedStock = false)
    {
        if ($this->use_stock) {
            $reserved = $skipReservedStock ? 0 : $this->reservedStock();

            return (int) $this->stock - (int) $reserved;
        }

        return $this->stock_status == 'in_stock' ? self::UNLIMITED_STOCK : 0;
    }

    public function inStock(): bool
    {
        return $this->in_stock ?: false;
    }

    public function calculateInStock(): void
    {
        $inStock = false;

        if ($this->is_bundle) {
            $allBundleProductsInStock = true;

            foreach ($this->bundleProducts as $bundleProduct) {
                if (! $bundleProduct->inStock()) {
                    $allBundleProductsInStock = false;
                }
            }

            $inStock = $allBundleProductsInStock;
        } else {
            $inStock = $this->stock() > 0;
        }

        $this->in_stock = $inStock;
        $this->saveQuietly();
    }

    public function calculateTotalPurchases(): void
    {
        $purchases = $this->purchases;

        $this->total_purchases = $purchases;
        $this->saveQuietly();
    }

    public function calculateDeliveryTime(): void
    {
        if ($this->is_bundle) {
            $deliveryDays = 0;
            $deliveryDate = null;

            foreach ($this->bundleProducts as $bundleProduct) {
                if ($bundleProduct->inStock() && ! $bundleProduct->hasDirectSellableStock()) {
                    if ($bundleProduct->expectedDeliveryInDays() > $deliveryDays) {
                        $deliveryDays = $bundleProduct->expectedDeliveryInDays();
                    }
                    if ($bundleProduct->expectedInStockDate() && (! $deliveryDate || $bundleProduct->expectedInStockDate() > $deliveryDate)) {
                        $deliveryDate = $bundleProduct->expectedInStockDate();
                    }
                }
            }

            if ($deliveryDays && $deliveryDate && $deliveryDate <= now()->addDays($deliveryDays)) {
                $this->expected_delivery_in_days = $deliveryDays;
                $this->expected_in_stock_date = null;
            } elseif ($deliveryDays && $deliveryDate && $deliveryDate > now()->addDays($deliveryDays)) {
                $this->expected_in_stock_date = $deliveryDate;
                $this->expected_delivery_in_days = null;
            } elseif ($deliveryDays) {
                $this->expected_delivery_in_days = $deliveryDays;
                $this->expected_in_stock_date = null;
            } elseif ($deliveryDate) {
                $this->expected_in_stock_date = $deliveryDate;
                $this->expected_delivery_in_days = null;
            } else {
                $this->expected_in_stock_date = null;
                $this->expected_delivery_in_days = null;
            }
            $this->saveQuietly();
        }
    }

    public function outOfStockSellable(): bool
    {
        if (! $this->use_stock) {
            if ($this->stock_status == 'out_of_stock') {
                return false;
            }
        }

        if (! $this->out_of_stock_sellable) {
            return false;
        }

        if ((Customsetting::get('product_out_of_stock_sellable_date_should_be_valid', Sites::getActive(), 1) && ! $this->expectedInStockDateValid()) && ! $this->expectedDeliveryInDays()) {
            return false;
        }

        return true;
    }

    public function isPreorderable()
    {
        return $this->inStock() && ! $this->hasDirectSellableStock() && $this->use_stock;
    }

    /**
     * Het aantal van `$requestedQty` dat NIET direct uit voorraad geleverd kan
     * worden en dus nabesteld wordt. Alleen > 0 voor verkoopbare backorder-
     * producten (`use_stock` + `outOfStockSellable()`). Gebruikt de rauwe
     * on-hand `stock`-kolom, net als de bestaande checkout-pre-order-check,
     * zodat gereserveerde voorraad niet dubbel wordt geteld.
     *
     * Bundles worden overgeslagen: hun voorraad is afgeleid van de losse
     * bundleProducts, die elders (checkout) per component worden beoordeeld.
     */
    public function backorderedQuantity(int $requestedQty): int
    {
        if ($this->is_bundle) {
            return 0;
        }

        if (! $this->use_stock || ! $this->outOfStockSellable()) {
            return 0;
        }

        $available = max(0, (int) $this->directSellableStock());

        return max(0, $requestedQty - $available);
    }

    public function expectedInStockDate()
    {
        return $this->expected_in_stock_date ? $this->expected_in_stock_date->format('d-m-Y') : null;
    }

    /**
     * FIX: null-safe
     */
    public function expectedInStockDateValid()
    {
        if (! $this->expected_in_stock_date) {
            return false;
        }

        return $this->expected_in_stock_date >= now();
    }

    public function expectedInStockDateInWeeks(): float
    {
        $expectedInStockDate = self::expectedInStockDate();
        if (! $expectedInStockDate || Carbon::parse($expectedInStockDate) < now()) {
            return 0;
        }

        $diffInWeeks = floor(now()->subDay()->diffInWeeks(Carbon::parse($expectedInStockDate)));
        if ($diffInWeeks < 0) {
            $diffInWeeks = 0;
        }

        return $diffInWeeks;
    }

    public function expectedDeliveryInDays(): int
    {
        $expectedDeliveryInDays = $this->expected_delivery_in_days ?: 0;

        return $expectedDeliveryInDays;
    }

    /**
     * Resolves the pre-order ship-by date snapshot to store on the
     * OrderProduct row at order time. Prefers the absolute
     * `expected_in_stock_date`; falls back to converting the relative
     * `expected_delivery_in_days` to `now() + days`. Returns null when
     * neither is configured.
     */
    public function resolvePreOrderRestockedDate(): ?Carbon
    {
        if ($this->expected_in_stock_date) {
            return Carbon::parse($this->expected_in_stock_date);
        }

        if ($this->expected_delivery_in_days) {
            return now()->startOfDay()->addDays((int) $this->expected_delivery_in_days);
        }

        return null;
    }

    public function purchasable()
    {
        if ($this->inStock() || $this->outOfStockSellable()) {
            return true;
        }

        return false;
    }

    public function parent()
    {
        return $this->belongsTo(ProductGroup::class, 'product_group_id')
            ->withTrashed();
    }

    public function stockSource()
    {
        return $this->belongsTo(Product::class, 'stock_source_product_id');
    }

    public function stockSyncedProducts()
    {
        return $this->hasMany(Product::class, 'stock_source_product_id');
    }

    /**
     * Get all products in this product's stock sync group (source + all receivers).
     * Returns null if product is not part of a sync group.
     */
    public function stockSyncGroup(): ?Collection
    {
        $sourceProduct = $this->getStockSourceProduct();

        if (! $sourceProduct) {
            return null;
        }

        $receivers = Product::where('stock_source_product_id', $sourceProduct->id)->get();

        if ($receivers->isEmpty() && ! $this->stock_source_product_id) {
            return null;
        }

        return $receivers->prepend($sourceProduct)->unique('id');
    }

    /**
     * Get the source product for this sync group.
     * If this product IS the source, returns itself.
     * If this product has no sync group, returns null.
     */
    public function getStockSourceProduct(): ?Product
    {
        if ($this->stock_source_product_id) {
            return $this->stockSource;
        }

        if ($this->stockSyncedProducts()->exists()) {
            return $this;
        }

        return null;
    }

    public function productCategories()
    {
        return $this->belongsToMany(ProductCategory::class, 'dashed__product_category');
    }

    public function suggestedProducts()
    {
        return $this->belongsToMany(Product::class, 'dashed__product_suggested_product', 'product_id', 'suggested_product_id');
    }

    public function suggestedProductGroups(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductGroup::class,
            'dashed__product_suggested_product_group',
            'product_id',
            'suggested_product_group_id',
        );
    }

    public function crossSellProducts()
    {
        return $this->belongsToMany(Product::class, 'dashed__product_crosssell_product', 'product_id', 'crosssell_product_id');
    }

    public function crossSellProductGroups(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductGroup::class,
            'dashed__product_crosssell_product_group',
            'product_id',
            'crosssell_product_group_id',
        );
    }

    public function shippingClasses()
    {
        return $this->belongsToMany(ShippingClass::class, 'dashed__product_shipping_class');
    }

    public function tabs()
    {
        return $this->belongsToMany(ProductTab::class, 'dashed__product_tab_product', 'product_id', 'tab_id')
            ->orderBy('order');
    }

    public function globalTabs()
    {
        return $this->belongsToMany(ProductTab::class, 'dashed__product_tab_product', 'product_id', 'tab_id')
            ->where('global', 1);
    }

    public function ownTabs()
    {
        return $this->belongsToMany(ProductTab::class, 'dashed__product_tab_product', 'product_id', 'tab_id')
            ->where('global', 0);
    }

    public function faqs()
    {
        return $this->belongsToMany(ProductFaq::class, 'dashed__product_faq_product', 'product_id', 'faq_id')
            ->orderBy('order');
    }

    public function globalFaqs()
    {
        return $this->belongsToMany(ProductFaq::class, 'dashed__product_faq_product', 'product_id', 'faq_id')
            ->where('global', 1);
    }

    public function ownFaqs()
    {
        return $this->belongsToMany(ProductFaq::class, 'dashed__product_faq_product', 'product_id', 'faq_id')
            ->where('global', 0);
    }

    public function productCharacteristics()
    {
        return $this->hasMany(ProductCharacteristic::class);
    }

    /**
     * FIX: relation name casing en consistent eager load
     */
    /**
     * Of er een verplichte extra aan het product hangt (bijv. de tekst op een
     * wenskaart). Zo'n product kan niet met één klik vanuit een suggestie in
     * de winkelwagen, want dan ontbreekt de keuze.
     */
    public function hasRequiredExtras(): bool
    {
        return (bool) $this->allProductExtras()?->contains(fn (ProductExtra $extra) => (bool) $extra->required);
    }

    public function allProductExtras(): ?Collection
    {
        $productExtraIds = [];

        $productExtraIds = array_merge($productExtraIds, $this->productExtras->pluck('id')->toArray());
        $productExtraIds = array_merge($productExtraIds, $this->globalProductExtras->pluck('id')->toArray());

        foreach ($this->productCategories as $productCategory) {
            $productExtraIds = array_merge($productExtraIds, $productCategory->globalProductExtras->pluck('id')->toArray());
        }

        if ($this->productGroup) {
            $productExtraIds = array_merge($productExtraIds, $this->productGroup->productExtras->pluck('id')->toArray());
            $productExtraIds = array_merge($productExtraIds, $this->productGroup->globalProductExtras->pluck('id')->toArray());
        }

        $productExtraIds = array_values(array_unique($productExtraIds));

        return ProductExtra::withoutExcludedFor(ProductExtra::whereIn('id', $productExtraIds)
            ->orderBy('order')
            ->with(['productExtraOptions'])
            ->get(), $this);
    }

    public function allProductTabs(): ?Collection
    {
        $productTabIds = [];

        $productTabIds = array_merge($productTabIds, $this->tabs->pluck('id')->toArray());
        $productTabIds = array_merge($productTabIds, $this->globalTabs->pluck('id')->toArray());

        foreach ($this->productCategories as $productCategory) {
            $productTabIds = array_merge($productTabIds, $productCategory->globalTabs->pluck('id')->toArray());
        }

        if ($this->productGroup) {
            $productTabIds = array_merge($productTabIds, $this->productGroup->tabs->pluck('id')->toArray());
            $productTabIds = array_merge($productTabIds, $this->productGroup->globalTabs->pluck('id')->toArray());
        }

        return ProductTab::withoutExcludedFor(ProductTab::whereIn('id', $productTabIds)
            ->orderBy('order')
            ->get(), $this);
    }

    public function allProductFaqs(): ?Collection
    {
        $productFaqIds = [];

        $productFaqIds = array_merge($productFaqIds, $this->faqs->pluck('id')->toArray() ?? []);
        $productFaqIds = array_merge($productFaqIds, $this->globalFaqs->pluck('id')->toArray() ?? []);

        foreach ($this->productCategories as $productCategory) {
            $productFaqIds = array_merge($productFaqIds, $productCategory->globalFaqs->pluck('id')->toArray() ?? []);
        }

        return ProductFaq::withoutExcludedFor(ProductFaq::whereIn('id', $productFaqIds)
            ->orderBy('order')
            ->get(), $this);
    }

    /**
     * Build a Google-rich-results-ready FAQPage JSON-LD string for this
     * product in the given locale (or the active locale by default).
     * Returns null when there are no FAQs — the caller is expected to skip
     * emitting the <script> tag in that case.
     */
    public function buildFaqJsonLd(?string $locale = null): ?string
    {
        $locale = $locale ?: app()->getLocale();

        $faqs = $this->allProductFaqs();
        if ($faqs === null || $faqs->isEmpty()) {
            return null;
        }

        $mainEntity = [];
        foreach ($faqs as $faqGroup) {
            try {
                $questions = $faqGroup->getTranslation('questions', $locale, false);
            } catch (\Throwable) {
                $questions = $faqGroup->questions;
            }

            if (! is_array($questions)) {
                continue;
            }

            foreach ($questions as $faq) {
                if (! is_array($faq)) {
                    continue;
                }

                $rawQuestion = $faq['question'] ?? '';
                $rawAnswer = $faq['answer'] ?? '';

                $question = is_string($rawQuestion) ? trim($rawQuestion) : '';

                if (is_array($rawAnswer)) {
                    $answerHtml = cms()->convertToHtml($rawAnswer);
                } elseif (is_string($rawAnswer)) {
                    $answerHtml = $rawAnswer;
                } else {
                    $answerHtml = '';
                }

                $answer = trim(strip_tags($answerHtml));

                if ($question === '' || $answer === '') {
                    continue;
                }

                $mainEntity[] = [
                    '@type' => 'Question',
                    'name' => $question,
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $answer,
                    ],
                ];
            }
        }

        if ($mainEntity === []) {
            return null;
        }

        return json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $mainEntity,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function productExtras(): HasMany
    {
        return $this->hasMany(ProductExtra::class)
            ->orderBy('order')
            ->with(['productExtraOptions']);
    }

    public function globalProductExtras(): BelongsToMany
    {
        return $this->belongsToMany(ProductExtra::class, 'dashed__product_extra_product', 'product_id', 'product_extra_id')
            ->where('global', 1)
            ->orderBy('order')
            ->with(['productExtraOptions']);
    }

    public function bundleProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'dashed__product_bundle_products', 'product_id', 'bundle_product_id');
    }

    public function productGroup(): BelongsTo
    {
        return $this->belongsTo(ProductGroup::class)
            ->withTrashed();
    }

    /**
     * Krijgt dit product nooit korting? Staat aan op het product zelf of op
     * zijn productgroep. Geldt voor kortingscodes, globale kortingen en
     * staffelkorting; een cadeaubon is betaalmiddel en blijft bruikbaar.
     * Een te verkopen cadeaubon krijgt zelf nooit korting.
     */
    public function isExcludedFromDiscounts(): bool
    {
        return (bool) $this->exclude_from_discounts
            || (bool) $this->productGroup?->exclude_from_discounts
            || $this->isGiftcardProduct();
    }

    /**
     * Is dit product een te verkopen cadeaubon? Staat aan op het product zelf
     * of op zijn productgroep.
     */
    public function isGiftcardProduct(): bool
    {
        return (bool) $this->is_giftcard_product
            || (bool) $this->productGroup?->is_giftcard_product;
    }

    /**
     * Digitaal product: geen verzending nodig. Product of productgroep.
     */
    public function isDigital(): bool
    {
        return (bool) $this->is_digital
            || (bool) $this->productGroup?->is_digital;
    }

    /** Per taal: namen en waarden van filters en kenmerken zijn vertaald. */
    public static function showableCharacteristicsCacheKey(int $id, ?string $locale = null): string
    {
        return 'product-showable-characteristics-'.$id.'-'.($locale ?? app()->getLocale());
    }

    public static function forgetShowableCharacteristics(int $id): void
    {
        Cache::forget('product-showable-characteristics-'.$id);
        foreach (array_keys(Locales::getLocalesArray()) as $locale) {
            Cache::forget(self::showableCharacteristicsCacheKey($id, $locale));
        }
    }

    public function showableCharacteristics($withoutIds = [])
    {
        return Cache::rememberForever(self::showableCharacteristicsCacheKey($this->id), function () use ($withoutIds) {
            $characteristics = [];

            $activeFilters = $this->productGroup->activeProductFilters;

            foreach ($activeFilters as $activeFilter) {
                $value = '';
                foreach ($activeFilter->productFilterOptions as $option) {
                    if ($this->productFilters()->where('product_filter_option_id', $option->id)->exists()) {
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

            if ($this->weight) {
                $characteristics[] = [
                    'name' => Translation::get('weight', 'characteristics', 'Gewicht'),
                    'value' => Translation::get('weight-in-kg', 'characteristics', ':weight: kg', 'text', [
                        'weight' => $this->weight,
                    ]),
                ];
            }

            if ($this->width) {
                $characteristics[] = [
                    'name' => Translation::get('width', 'characteristics', 'Breedte'),
                    'value' => Translation::get('width-in-cm', 'characteristics', ':width: CM', 'text', [
                        'width' => $this->width,
                    ]),
                ];
            }

            if ($this->length) {
                $characteristics[] = [
                    'name' => Translation::get('length', 'characteristics', 'Lengte'),
                    'value' => Translation::get('length-in-cm', 'characteristics', ':length: CM', 'text', [
                        'length' => $this->length,
                    ]),
                ];
            }

            if ($this->height) {
                $characteristics[] = [
                    'name' => Translation::get('height', 'characteristics', 'Hoogte'),
                    'value' => Translation::get('height-in-cm', 'characteristics', ':height: CM', 'text', [
                        'height' => $this->height,
                    ]),
                ];
            }

            if ($this->sku) {
                $characteristics[] = [
                    'name' => Translation::get('sku', 'characteristics', 'SKU'),
                    'value' => $this->sku,
                ];
            }

            if ($this->ean) {
                $characteristics[] = [
                    'name' => Translation::get('ean', 'characteristics', 'EAN'),
                    'value' => $this->ean,
                ];
            }

            return $characteristics;
        });
    }

    public function allCharacteristics($withoutIds = [])
    {
        $characteristics = [];

        // Alles uit relaties die één keer laden, niet een query per optie en
        // per kenmerk: de Channable-feed en de afnemersfeeds roepen dit per
        // product aan, en bij een catalogus van een paar duizend producten
        // liep dat op tot honderdduizenden queries per feed.
        $chosenOptionIds = $this->productFilters
            ->pluck('pivot.product_filter_option_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $activeFilters = $this->productGroup->activeProductFilters;

        foreach ($activeFilters as $activeFilter) {
            $value = '';
            foreach ($activeFilter->productFilterOptions as $option) {
                if (in_array((int) $option->id, $chosenOptionIds, true)) {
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

    public function getCharacteristicById(int|array $id): array
    {
        if (is_array($id)) {
            $productCharacteristic = $this->productCharacteristics()->whereIn('product_characteristic_id', $id)->get();
            $productCharacteristics = [];
            foreach ($productCharacteristic as $pCharacteristic) {
                $productCharacteristics[] = [
                    'name' => $pCharacteristic->productCharacteristic->name,
                    'value' => $pCharacteristic->value,
                ];
            }

            return $productCharacteristics;
        } else {
            $productCharacteristic = $this->productCharacteristics->where('product_characteristic_id', $id)->first();
            if ($productCharacteristic) {
                return [
                    'name' => $productCharacteristic->productCharacteristic->name,
                    'value' => $productCharacteristic->value,
                ];
            }
        }

        return [];
    }

    public function getSuggestedProducts(int $limit = 4, bool $random = true, $includeFromProductGroup = false): Collection
    {
        if ($includeFromProductGroup) {
            $suggestedProductIds = array_merge(
                $this->suggestedProducts->pluck('id')->toArray(),
                $this->productGroup?->suggestedProducts->pluck('id')->toArray() ?? []
            );
        } else {
            $suggestedProductIds = $this->suggestedProducts->pluck('id')->toArray();
        }

        $suggestedProductIds = array_filter($suggestedProductIds, fn ($id) => $id !== $this->id);
        $suggestedProductIds = array_values(array_unique($suggestedProductIds));

        $remaining = $limit - count($suggestedProductIds);

        if ($remaining > 0) {
            $categoryModel = new ProductCategory();
            $categoryTable = $categoryModel->getTable();

            $categoryIds = $this->productCategories()
                ->pluck($categoryTable.'.id')
                ->toArray();

            if (! empty($categoryIds)) {
                $sameCategoryIds = Product::thisSite()
                    ->publicShowableWithIndex()
                    ->where('id', '!=', $this->id)
                    ->whereNotIn('id', $suggestedProductIds)
                    ->whereHas('productCategories', function ($q) use ($categoryIds, $categoryTable) {
                        $q->whereIn($categoryTable.'.id', $categoryIds);
                    })
                    ->inRandomOrder()
                    ->limit($remaining)
                    ->pluck('id')
                    ->toArray();

                $suggestedProductIds = array_values(array_unique(array_merge($suggestedProductIds, $sameCategoryIds)));
                $remaining = $limit - count($suggestedProductIds);
            }
        }

        if ($remaining > 0) {
            $randomProductIds = Product::thisSite()
                ->publicShowableWithIndex()
                ->where('id', '!=', $this->id)
                ->whereNotIn('id', $suggestedProductIds)
                ->inRandomOrder()
                ->limit($remaining)
                ->pluck('id')
                ->toArray();

            $suggestedProductIds = array_values(array_unique(array_merge($suggestedProductIds, $randomProductIds)));
        }

        $productsQuery = Product::thisSite()
            ->publicShowable()
            ->whereIn('id', $suggestedProductIds);

        if ($random) {
            $productsQuery->inRandomOrder();
        }

        return $productsQuery->limit($limit)->get();
    }

    public function getCrossSellProducts(bool $includeFromProductGroup = false, bool $removeIfAlreadyInCart = false): Collection
    {
        if ($includeFromProductGroup) {
            $crossSellProductsIds = array_merge($this->crossSellProducts->pluck('id')->toArray(), $this->productGroup->crossSellProducts->pluck('id')->toArray());
        } else {
            $crossSellProductsIds = $this->crossSellProducts->pluck('id')->toArray();
        }

        if ($removeIfAlreadyInCart) {
            foreach (cartHelper()->getCartItems() as $cartItem) {
                if ($cartItem->model && in_array($cartItem->model->id, $crossSellProductsIds)) {
                    $crossSellProductsIds = array_diff($crossSellProductsIds, [$cartItem->model->id]);
                }
            }
        }

        $products = Product::thisSite()->publicShowable()->whereIn('id', $crossSellProductsIds);

        return $products->get();
    }

    public function getCrossSellProductGroups(bool $includeFromProductGroup = false): Collection
    {
        if ($includeFromProductGroup && $this->productGroup) {
            $groupIds = array_merge(
                $this->crossSellProductGroups->pluck('id')->toArray(),
                $this->productGroup->crossSellProductGroups->pluck('id')->toArray(),
            );
        } else {
            $groupIds = $this->crossSellProductGroups->pluck('id')->toArray();
        }

        return ProductGroup::whereIn('id', array_unique($groupIds))
            ->with('products')
            ->get();
    }

    public function getSuggestedProductGroups(bool $includeFromProductGroup = false): Collection
    {
        if ($includeFromProductGroup && $this->productGroup) {
            $groupIds = array_merge(
                $this->suggestedProductGroups->pluck('id')->toArray(),
                $this->productGroup->suggestedProductGroups->pluck('id')->toArray(),
            );
        } else {
            $groupIds = $this->suggestedProductGroups->pluck('id')->toArray();
        }

        return ProductGroup::whereIn('id', array_unique($groupIds))
            ->with('products')
            ->get();
    }

    public static function getShoppingCartItemPrice($cartItem, string|DiscountCode|null $discountCode = null): float
    {
        // We ondersteunen hier alleen een DiscountCode object; strings negeren
        if (is_string($discountCode)) {
            $discountCode = null;
        }

        // 1) Normalize input (stdClass/array/model) naar object
        if (is_array($cartItem)) {
            $cartItem = (object) $cartItem;
        }

        // 2) Options normalizen (kan JSON string zijn in DB)
        $rawOptions = $cartItem->options ?? [];
        if (is_string($rawOptions)) {
            $decoded = json_decode($rawOptions, true);
            $rawOptions = is_array($decoded) ? $decoded : [];
        } elseif ($rawOptions instanceof \Illuminate\Support\Collection) {
            $rawOptions = $rawOptions->toArray();
        } elseif (is_object($rawOptions) && ! is_array($rawOptions)) {
            $rawOptions = (array) $rawOptions;
        }

        $options = (array) ($rawOptions['options'] ?? []);

        // 3) Qty bepalen
        $itemQty = (int) ($cartItem->qty ?? $cartItem->quantity ?? 1);
        $itemQty = max(1, $itemQty);

        // 4) Model bepalen (DB cart heeft vaak geen ->model zoals CartItem)
        $model = $cartItem->model ?? null;

        // Mogelijke product id velden vanuit DB cart
        $productId =
            $cartItem->product_id
            ?? $cartItem->model_id
            ?? ($model->id ?? null)
            ?? null;

        // Als model ontbreekt maar we hebben productId: lazy load
        if (! $model && $productId && is_numeric($productId)) {
            $model = Product::with(['volumeDiscounts', 'productCategories'])->find((int) $productId);
        }

        // 5) Custom item detectie (DB cart kan customProduct/isCustomPrice/singlePrice opslaan)
        $isCustom =
            (! $model)
            || (($rawOptions['customProduct'] ?? false) === true)
            || (($rawOptions['isCustomPrice'] ?? false) === true);

        // 6) Base unit price bepalen
        // - custom: singlePrice of fallback op cartItem->price
        // - normaal: model->priceForUser() (altijd incl, ook bij show_prices_ex_vat).
        $baseUnitPrice = $isCustom
            ? (float) ($rawOptions['singlePrice'] ?? $cartItem->single_price ?? $cartItem->price ?? 0)
            : (float) ($model?->priceForUser() ?? 0);

        $price = $baseUnitPrice * $itemQty;

        // 7) Caches om DB hits te beperken
        // Per-call cache (NIET static): process-static cache lekt stale modellen
        // tussen losse carts in queue-workers en tussen tests met hergebruikte ids.
        $productExtraOptionCache = []; // [id => ProductExtraOption|null]
        $productExtraCache = [];       // [id => ProductExtra|null]

        // 8) Extras verwerken
        foreach ($options as $productExtraOptionId => $productExtraOption) {
            $optionId = null;
            $extraId = null;

            // product-extra-X vs "normale" option id
            if (! str($productExtraOptionId)->contains('product-extra-')) {
                $optionId = $productExtraOptionId;
            } else {
                $extraId = str($productExtraOptionId)->explode('-')->last();
            }

            // 8a) ProductExtraOption (option id)
            if ($optionId !== null) {
                if (! is_numeric($optionId)) {
                    continue;
                }

                $optionId = (int) $optionId;
                if ($optionId <= 0) {
                    continue;
                }

                // quantity op optie niveau (als je dat opslaat)
                $optionQty = (int) (($productExtraOption['quantity'] ?? null) ?? $itemQty);
                $optionQty = max(1, $optionQty);

                if (! array_key_exists($optionId, $productExtraOptionCache)) {
                    $productExtraOptionCache[$optionId] = ProductExtraOption::with('productExtra')->find($optionId);
                }

                $thisProductExtraOption = $productExtraOptionCache[$optionId];

                if ($thisProductExtraOption) {
                    $extraPrice = (float) $thisProductExtraOption->priceForUser();
                    $productExtraBasePrice = (float) ($thisProductExtraOption->productExtra?->priceForUser() ?? 0);

                    if ($thisProductExtraOption->calculate_only_1_quantity) {
                        // 1x op hele cart item
                        $price += $extraPrice;
                        $price += $productExtraBasePrice;
                    } else {
                        // per qty
                        $price += $extraPrice * $optionQty;
                        $price += $productExtraBasePrice * $optionQty;
                    }
                }
            }

            // 8b) Losse ProductExtra base price via product-extra-X key
            if ($extraId !== null) {
                if (! is_numeric($extraId)) {
                    continue;
                }

                $productExtraId = (int) $extraId;
                if ($productExtraId <= 0) {
                    continue;
                }

                if (! array_key_exists($productExtraId, $productExtraCache)) {
                    $productExtraCache[$productExtraId] = ProductExtra::find($productExtraId);
                }

                $thisProductExtra = $productExtraCache[$productExtraId];

                if ($thisProductExtra) {
                    // extras zijn per cart item qty
                    $price += (float) ($thisProductExtra->price ?? 0) * $itemQty;
                }
            }
        }

        // 9) Volume discounts (alleen als er een model is en de klant geen eigen prijs heeft).
        // De kassa geeft de klant van de bon mee (priceUserId); anders de ingelogde gebruiker.
        $priceUser = isset($rawOptions['priceUserId']) && is_numeric($rawOptions['priceUserId'])
            ? User::find((int) $rawOptions['priceUserId'])
            : null;

        if ($model && method_exists($model, 'volumeDiscounts') && ! $model->hasCustomPriceForUser($priceUser) && ! $model->isExcludedFromDiscounts()) {
            // Totaal over alle varianten in de wagen, gezet door CartHelper::syncVolumeDiscounts()
            $groupQty = isset($rawOptions['volumeDiscountQuantity'])
                ? max($itemQty, (int) $rawOptions['volumeDiscountQuantity'])
                : null;

            $volumeDiscount = ProductGroupVolumeDiscount::bestFor($model->volumeDiscounts, $itemQty, $groupQty);

            if ($volumeDiscount) {
                $price = $volumeDiscount->getLinePrice($price, $itemQty, $groupQty);
            }
        }

        // 10) Percentage discount code (zelfde logica als je had)
        if ($discountCode instanceof DiscountCode && $discountCode->type === 'percentage') {
            $discountValidForProduct = false;

            if ($model) {
                $discountValidForProduct = $discountCode->appliesToProduct($model);
            } else {
                // Custom items: alleen geldig als discount niet beperkt is tot categories/products
                $discountValidForProduct = $discountCode->valid_for !== 'categories'
                    && $discountCode->valid_for !== 'products';
            }

            if ($discountValidForProduct && $itemQty > 0) {
                $unitPrice = $price / $itemQty;
                $unitPrice = round($unitPrice * (100 - $discountCode->discount_percentage) / 100, 2);
                $price = $unitPrice * $itemQty;
            }

            if ($price < 0) {
                $price = 0.01;
            }
        }

        return (float) $price;
    }

    public static function getShoppingCartItemPrices($cartItem, ?DiscountCode $discountCode = null): array
    {
        $basePrice = self::getShoppingCartItemPrice($cartItem, null);

        if (! $discountCode || $discountCode->type !== 'percentage') {
            return [
                'with_discount' => $basePrice,
                'without_discount' => $basePrice,
            ];
        }

        $discounted = self::getShoppingCartItemPrice($cartItem, $discountCode);

        return [
            'with_discount' => $discounted,
            'without_discount' => $basePrice,
        ];
    }

    public static function stockFilamentSchema(): array
    {
        return [
            Select::make('stock_source_product_id')
                ->label(__('Voorraad synchroniseren vanaf product'))
                ->helperText(__('Kies een product om de voorraad van dit product mee te synchroniseren'))
                ->searchable()
                ->getSearchResultsUsing(function (string $query, $record) {
                    return Product::search($query)
                        ->when($record, fn ($q) => $q->where('id', '!=', $record->id))
                        ->whereNull('stock_source_product_id')
                        ->limit(50)
                        ->pluck('name', 'id');
                })
                ->getOptionLabelUsing(fn ($value): ?string => Product::find($value)?->name)
                ->reactive()
                ->afterStateUpdated(function ($state, $record, Set $set) {
                    if ($state && $record) {
                        $source = Product::find($state);
                        if ($source) {
                            $set('stock', $source->stock);
                            $set('use_stock', $source->use_stock);
                            $set('stock_status', $source->stock_status);
                            $set('out_of_stock_sellable', $source->out_of_stock_sellable);
                        }
                    }
                }),
            Placeholder::make('stock_sync_source_info')
                ->label('')
                ->content(fn ($record) => $record && $record->stock_source_product_id
                    ? 'Voorraad wordt gesynchroniseerd vanaf: '.($record->stockSource?->name ?? 'Onbekend product')
                    : '')
                ->visible(fn ($record) => $record && $record->stock_source_product_id),
            Placeholder::make('stock_sync_receivers_info')
                ->label('')
                ->content(function ($record) {
                    if (! $record || ! $record->stockSyncedProducts()->exists()) {
                        return '';
                    }

                    $receivers = $record->stockSyncedProducts->pluck('name')->join(', ');

                    return 'Dit product is voorraadbron voor: '.$receivers;
                })
                ->visible(fn ($record) => $record && $record->stockSyncedProducts()->exists()),
            Toggle::make('use_stock')
                ->label(__('Voorraad bijhouden'))
                ->reactive()
                ->disabled(fn ($record) => $record && $record->stock_source_product_id),
            Toggle::make('limit_purchases_per_customer')
                ->label(__('Dit product mag maar een x aantal keer per bestelling gekocht worden'))
                ->reactive(),
            Toggle::make('out_of_stock_sellable')
                ->label(__('Product doorverkopen wanneer niet meer op voorraad (pre-orders)'))
                ->reactive()
                ->disabled(fn ($record) => $record && $record->stock_source_product_id)
                ->hidden(fn (Get $get) => ! $get('use_stock')),
            Toggle::make('low_stock_notification')
                ->label(__('Ik wil een melding krijgen als dit product laag op voorraad raakt'))
                ->reactive()
                ->hidden(fn (Get $get) => ! $get('use_stock')),
            Quantity::make('stock')
                ->type('number')
                ->label(__('Hoeveel heb je van dit product op voorraad'))
                ->helperText(fn ($record) => $record ? __(':gereserveerd gereserveerd - :inWinkelwagen in winkelwagen', ['gereserveerd' => $record->reservedStock(), 'inWinkelwagen' => $record->inCartStock()]) : '')
                ->maxValue(100000)
                ->required()
                ->numeric()
                ->disabled(fn ($record) => $record && $record->stock_source_product_id)
                ->hidden(fn (Get $get) => ! $get('use_stock')),
            DatePicker::make('expected_in_stock_date')
                ->label(__('Wanneer komt dit product weer op voorraad'))
                ->reactive()
                ->helperText(__('Gebruik 1 van deze 2 opties'))
                ->required(fn (Get $get) => ! $get('expected_delivery_in_days'))
                ->hidden(fn (Get $get) => ! $get('use_stock') || ! $get('out_of_stock_sellable')),
            Quantity::make('expected_delivery_in_days')
                ->label(__('Levering in dagen'))
                ->helperText(__('Hoeveel dagen duurt het voordat dit product geleverd kan worden?'))
                ->reactive()
                ->numeric()
                ->minValue(1)
                ->maxValue(1000)
                ->required(fn (Get $get) => ! $get('expected_in_stock_date') && $get('out_of_stock_sellable')),
            Quantity::make('low_stock_notification_limit')
                ->label(__('Lage voorraad melding'))
                ->helperText(__('Als de voorraad van dit product onder onderstaand nummer komt, krijg je een melding'))
                ->type('number')
                ->reactive()
                ->required()
                ->minValue(1)
                ->maxValue(100000)
                ->default(1)
                ->numeric()
                ->hidden(fn (Get $get) => ! $get('use_stock') || ! $get('low_stock_notification')),
            Select::make('stock_status')
                ->label(__('Is dit product op voorraad'))
                ->options([
                    'in_stock' => __('Op voorraad'),
                    'out_of_stock' => __('Uitverkocht'),
                ])
                ->default('in_stock')
                ->required()
                ->disabled(fn ($record) => $record && $record->stock_source_product_id)
                ->hidden(fn (Get $get) => $get('use_stock')),
            Quantity::make('limit_purchases_per_customer_limit')
                ->type('number')
                ->label(__('Hoeveel mag dit product gekocht worden per bestelling'))
                ->minValue(1)
                ->maxValue(100000)
                ->default(1)
                ->required()
                ->numeric()
                ->hidden(fn (Get $get) => ! $get('limit_purchases_per_customer')),
            Toggle::make('limit_purchases_whole_group')
                ->label(__('Limiet geldt voor alle varianten samen'))
                ->helperText(__('Bijv. maat M en L van dezelfde box tellen samen. Zet dit (met dezelfde limiet) aan op alle varianten van de groep.'))
                ->hidden(fn (Get $get) => ! $get('limit_purchases_per_customer')),
            Toggle::make('limit_purchases_previous_orders')
                ->label(__('Ook eerdere bestellingen van dezelfde klant meetellen'))
                ->helperText(__('Dan geldt het aantal hierboven per klant, over alle betaalde bestellingen samen. Handig voor acties als "1 per klant".'))
                ->reactive()
                ->hidden(fn (Get $get) => ! $get('limit_purchases_per_customer')),
            CheckboxList::make('limit_purchases_match_on')
                ->label(__('Herken dezelfde klant aan'))
                ->options([
                    'email' => __('E-mailadres'),
                    'address' => __('Afleveradres (postcode + huisnummer)'),
                    'ip' => __('IP-adres'),
                ])
                ->helperText(__('Eén overeenkomst is genoeg om een eerdere bestelling mee te tellen. Let op: met IP-adres kunnen ook huisgenoten of collega\'s op hetzelfde netwerk geweigerd worden.'))
                ->default(['email'])
                ->required(fn (Get $get) => $get('limit_purchases_per_customer') && $get('limit_purchases_previous_orders'))
                ->hidden(fn (Get $get) => ! $get('limit_purchases_per_customer') || ! $get('limit_purchases_previous_orders')),
            DateTimePicker::make('limit_purchases_since')
                ->label(__('Alleen bestellingen meetellen vanaf'))
                ->helperText(__('Leeg laten om alle eerdere bestellingen mee te tellen.'))
                ->hidden(fn (Get $get) => ! $get('limit_purchases_per_customer') || ! $get('limit_purchases_previous_orders')),
            Select::make('fulfillment_provider')
                ->label(__('Door wie wordt dit product verstuurd?'))
                ->helperText(__('Laat leeg voor eigen fulfillment'))
                ->options(function () {
                    $options = [];

                    foreach (ecommerce()->builder('fulfillmentProviders') as $key => $provider) {
                        $options[$key] = $provider['name'];
                    }
                    foreach (FulfillmentCompany::all() as $fulfillmentCompany) {
                        $options[$fulfillmentCompany->id] = $fulfillmentCompany->name;
                    }

                    return $options;
                }),
        ];
    }

    public static function canHaveParent(): bool
    {
        return false;
    }

    public static function returnForRoute(): array
    {
        return [
            'livewireComponent' => cms()->class('showProduct') ?: ShowProduct::class,
        ];
    }

    public function volumeDiscounts(): BelongsToMany
    {
        return $this->belongsToMany(ProductGroupVolumeDiscount::class, 'dashed__product_group_volume_discount_product', 'product_id', 'product_group_volume_discount_id')
            ->orderBy('min_quantity');
    }

    /**
     * Request-scoped memoization. De prijsberekening is duur en wordt in
     * lijsten tientallen keren per instance opgevraagd. Memo is per-instance
     * en per (user, fillFromProduct); niet gedeeld tussen requests.
     */
    private array $priceForUserMemo = [];

    public function flushPriceMemo(): void
    {
        $this->priceForUserMemo = [];
    }

    public function priceForUser(?User $user = null, bool $fillFromProduct = true)
    {
        $key = ($user?->id ?? 'guest') . ':' . ($fillFromProduct ? '1' : '0');

        if (array_key_exists($key, $this->priceForUserMemo)) {
            return $this->priceForUserMemo[$key];
        }

        $result = $this->priceForUserUncached($user, $fillFromProduct);

        return $this->priceForUserMemo[$key] = $result;
    }

    private function priceForUserUncached(?User $user = null, bool $fillFromProduct = true)
    {
        if (! $user && auth()->check()) {
            $user = auth()->user();
        }

        // Een prijsgroep is leidend: zit de gebruiker in een groep, dan geldt
        // de groepsprijs en niet een (eventueel achtergebleven) persoonlijke
        // product_user-prijs.
        if ($user && $user->price_group_id) {
            $groupPrice = $this->resolveGroupProductPrice((int) $user->price_group_id);

            if ($groupPrice !== null) {
                return $groupPrice;
            }
        }

        if ($user && $user->has_custom_pricing) {
            $override = DB::table('dashed__product_user')
                ->where('user_id', $user->id)
                ->where('product_id', $this->id)
                ->value('price');

            if ($override !== null) {
                return $override;
            }
        }

        return $fillFromProduct ? $this->getRawOriginal('current_price') : null;
    }

    protected function resolveGroupProductPrice(int $priceGroupId): ?float
    {
        $row = DB::table('dashed__product_price_group')
            ->where('price_group_id', $priceGroupId)
            ->where('product_id', $this->id)
            ->first();

        if (! $row) {
            return null;
        }

        if ($row->price !== null) {
            return (float) $row->price;
        }

        // Vanaf de prijs zonder globale korting, zodat de groepskorting niet
        // stapelt met een actiekorting (Black Friday e.d.).
        $base = $this->priceWithoutGlobalDiscounts();

        if ($row->discount_price !== null) {
            return max(0.01, $base - (float) $row->discount_price);
        }

        if ($row->discount_percentage !== null) {
            return max(0.01, $base - ($base * ((float) $row->discount_percentage / 100)));
        }

        return null;
    }

    /**
     * De verkoopprijs vóór globale kortingen (zoals calculatePrices() hem als
     * basis neemt). current_price bevat de globale korting al.
     */
    public function priceWithoutGlobalDiscounts(): float
    {
        if ($this->is_bundle && $this->use_bundle_product_price) {
            return (float) $this->bundleProducts()->sum('price');
        }

        if ($this->price !== null) {
            return (float) $this->price;
        }

        return (float) $this->getRawOriginal('current_price');
    }

    public function displayPriceForUser(?User $user = null, ?float $overrideAmount = null): array
    {
        if (! $user && auth()->check()) {
            $user = auth()->user();
        }

        $inclAmount = (float) ($overrideAmount ?? $this->priceForUser($user));
        $vatRate = (int) ($this->vat_rate ?? 21);
        $exVat = ! empty($user?->show_prices_ex_vat)
            || ! empty($user?->priceGroup?->show_prices_ex_vat);
        $mode = $exVat ? 'ex' : 'incl';

        return VatDisplay::formatLinePrice($inclAmount, $vatRate, $mode);
    }

    public function hasCustomPriceForUser(?User $user = null): bool
    {
        if (! $user && auth()->check()) {
            $user = auth()->user();
        }

        if (! $user) {
            return false;
        }

        // Een prijsgroepprijs is ook een eigen prijs: daar komt geen staffelkorting bovenop.
        if ($user->price_group_id && $this->resolveGroupProductPrice((int) $user->price_group_id) !== null) {
            return true;
        }

        if (! $user->has_custom_pricing) {
            return false;
        }

        return DB::table('dashed__product_user')
            ->where('user_id', $user->id)
            ->where('product_id', $this->id)
            ->exists();
    }

    public function discountPriceForUser(?User $user = null): ?float
    {
        if (! $user && auth()->check()) {
            $user = auth()->user();
        }

        return $this->getRawOriginal('discount_price');
    }

    public function showProductGroup(): bool
    {
        return $this->productGroup->only_show_parent_product ?? false;
    }

    public function fulfillmentCompany(): BelongsTo
    {
        return $this->belongsTo(FulfillmentCompany::class, 'fulfillment_provider');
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

        if ($this->is_bundle && Customsetting::get('product_bundle_show_bundle_product_images', Sites::getActive(), 0)) {
            foreach ($this->bundleProducts as $bundleProduct) {
                $images = array_merge($images, $bundleProduct->imagesToShow);
            }
        }

        if (is_array($this->productGroup->images) && count($this->productGroup->images)) {
            foreach ($this->productGroup->images as $image) {
                if (! in_array($image, $images)) {
                    $images[] = $image;
                }
            }
        }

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

    public function replaceContentVariables(null|array|string $content, array $filters = []): ?string
    {
        if (is_array($content)) {
            $content = cms()->convertToHtml($content);
        }

        $variables = [
            'name' => $this->name,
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
                    return str_replace(':'.$key.':', $value, $item);
                }, $content);
            } else {
                $content = str_replace(':'.$key.':', $value, $content);
            }
        }

        return $content;
    }

    public function disabledShippingMethods(): BelongsToMany
    {
        return $this->belongsToMany(ShippingMethod::class, 'dashed__shipping_method_disabled_products', 'product_id', 'shipping_method_id');
    }

    /**
     * Activity-log integration: emits a row per edit so the Filament
     * LastEditedColumn can surface "who changed this when".
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['*'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Latest activity-log entry. Eager-load via
     * `with('latestActivity.causer')` to avoid N+1 on list pages.
     */
    public function latestActivity(): MorphOne
    {
        return $this->morphOne(Activity::class, 'subject')
            ->latestOfMany('created_at');
    }
}
