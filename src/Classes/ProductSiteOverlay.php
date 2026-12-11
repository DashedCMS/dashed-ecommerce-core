<?php

namespace Dashed\DashedEcommerceCore\Classes;

use Illuminate\Support\Facades\DB;
use Dashed\DashedCore\Classes\Sites;
use Illuminate\Support\Facades\Cache;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedEcommerceCore\Models\DiscountCode;

/**
 * Prijs, actieprijs, voorraad en zichtbaarheid per site (dashed__product_site).
 *
 * Een product blijft een record. Bij een gewoon front-endverzoek legt deze
 * klasse de waarden van de actieve site over de attributen van het geladen
 * model heen (retrieved-hook), zodat alle bestaande code die $product->price,
 * ->current_price, ->stock of ->in_stock leest de site-waarde ziet.
 *
 * Wat NIET gebeurt: het basisrecord wordt nooit met die site-waarden
 * overschreven. Product::getDirty() laat de overlay-sleutels weg en Product::save()
 * schrijft een gewijzigde voorraad naar de siterij (persistStock). Een product
 * zonder siterij, een verzoek in het beheer, de console en een site zonder
 * rijen krijgen geen overlay: alles gedraagt zich dan als voorheen.
 */
class ProductSiteOverlay
{
    public const PRICE_KEYS = ['price', 'new_price', 'current_price', 'discount_price'];

    public const STOCK_KEYS = ['stock', 'total_stock', 'in_stock', 'reserved_stock'];

    public const CACHE_KEY = 'dashed:product-site:v1';

    /** @var array{rows: array<string, array<int, array<string, mixed>>>, groups: array<int, bool>}|null */
    protected static ?array $memo = null;

    /** @var array<int, DiscountCode>|null */
    protected static ?array $globalDiscounts = null;

    protected static bool $forced = false;

    /** Zet de overlay ook aan buiten een gewoon front-endverzoek (de kassa). */
    public static function forceForRequest(bool $force): void
    {
        static::$forced = $force;
    }

    public static function flush(): void
    {
        static::$memo = null;
        static::$globalDiscounts = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
        }
    }

    /** @return array{rows: array<string, array<int, array<string, mixed>>>, groups: array<int, bool>} */
    protected static function data(): array
    {
        if (static::$memo !== null) {
            return static::$memo;
        }

        try {
            $data = Cache::remember(self::CACHE_KEY, 600, function () {
                $rows = [];
                foreach (DB::table('dashed__product_site')->get() as $row) {
                    $rows[(string) $row->site_id][(int) $row->product_id] = [
                        'public' => $row->public === null ? null : (bool) $row->public,
                        'price' => $row->price === null ? null : (float) $row->price,
                        'new_price' => $row->new_price === null ? null : (float) $row->new_price,
                        'stock_data' => $row->stock_data ? json_decode($row->stock_data, true) : null,
                    ];
                }

                return [
                    'rows' => $rows,
                    'groups' => DB::table('dashed__product_groups')->whereNotNull('stock_per_site')->pluck('stock_per_site', 'id')->map(fn ($v) => (bool) $v)->all(),
                ];
            });
        } catch (\Throwable) {
            // Tabel of kolom bestaat nog niet (voor de migratie).
            $data = ['rows' => [], 'groups' => []];
        }

        return static::$memo = $data;
    }

    /** Is er voor welke site dan ook iets ingesteld? Zo niet, dan doet alles hier niets. */
    public static function any(): bool
    {
        $data = static::data();

        return $data['rows'] !== [] || in_array(true, $data['groups'], true);
    }

    /** Een front-endverzoek: geen console, geen beheer. */
    public static function appliesToThisRequest(): bool
    {
        if (! static::any()) {
            return false;
        }

        if (static::$forced) {
            return true;
        }

        if (app()->runningInConsole()) {
            return false;
        }

        try {
            if (\Filament\Facades\Filament::getCurrentPanel() !== null || cms()->isCMSRoute()) {
                return false;
            }
        } catch (\Throwable) {
        }

        return true;
    }

    /** Wijkt dit product op deze site af van het basisrecord (zichtbaarheid, prijs, voorraad)? */
    public static function hasOverrides(int $productId, string $siteId): bool
    {
        $row = static::rowFor($productId, $siteId);

        return $row !== null && ($row['public'] !== null || $row['price'] !== null || $row['new_price'] !== null || $row['stock_data'] !== null);
    }

    public static function stockPerSite(Product $product): bool
    {
        if ($product->getAttribute('stock_per_site') !== null) {
            return (bool) $product->getAttribute('stock_per_site');
        }

        $groupId = $product->getAttribute('product_group_id');

        return $groupId ? (static::data()['groups'][(int) $groupId] ?? false) : false;
    }

    public static function rowFor(int $productId, string $siteId): ?array
    {
        return static::data()['rows'][$siteId][$productId] ?? null;
    }

    /** Op elk geladen product bij een front-endverzoek. */
    public static function applyForRequest(Product $product): void
    {
        if (! static::appliesToThisRequest()) {
            return;
        }

        $siteId = (string) Sites::getActive();

        if ($siteId !== '') {
            static::apply($product, $siteId);
        }
    }

    /**
     * Legt de waarden van $siteId over het product. Eerst wordt een eerdere
     * overlay teruggedraaid, zodat dit ook voor een ander dan het verzoek-site
     * kan (bijvoorbeeld de site van een bestelling in een webhook).
     */
    public static function apply(Product $product, string $siteId): void
    {
        static::restore($product);
        $product->flushPriceMemo();

        $perSiteStock = static::stockPerSite($product);
        $row = static::rowFor((int) $product->getKey(), $siteId);

        if ($row === null && ! $perSiteStock) {
            return;
        }

        $backup = [];
        $set = function (string $key, mixed $value) use ($product, &$backup) {
            $backup[$key] ??= $product->getRawOriginal($key);
            $product->setAttribute($key, $value);
        };

        if ($row !== null && $row['public'] !== null) {
            $set('public', $row['public'] ? 1 : 0);
        }

        $priceOverridden = $row !== null && $row['price'] !== null
            && ! ($product->getAttribute('is_bundle') && $product->getAttribute('use_bundle_product_price'));

        if ($priceOverridden) {
            $set('price', $row['price']);
            $set('new_price', $row['new_price']);

            foreach (static::computePrices($product) as $key => $value) {
                $set($key, $value);
            }
        }

        if ($perSiteStock) {
            $stockData = $row['stock_data'] ?? null;
            $values = $stockData ?: ['stock' => 0, 'total_stock' => 0, 'in_stock' => 0, 'reserved_stock' => 0];

            foreach (self::STOCK_KEYS as $key) {
                $set($key, $values[$key] ?? ($key === 'in_stock' ? 0 : 0));
            }
        }

        // De overlay is geen wijziging: zonder dit staat elk attribuut als vuil.
        $product->syncOriginalAttributes(array_keys($backup));

        $product->flushPriceMemo();
        $product->siteOverlay = [
            'site' => $siteId,
            'backup' => $backup,
            'stock' => $perSiteStock,
        ];
    }

    /** Zet de basiswaarden terug en haalt de overlay weg. */
    public static function restore(Product $product): void
    {
        if (! $product->siteOverlay) {
            return;
        }

        foreach ($product->siteOverlay['backup'] as $key => $value) {
            $product->setRawAttributes(array_merge($product->getAttributes(), [$key => $value]), false);
        }

        $product->syncOriginalAttributes(array_keys($product->siteOverlay['backup']));
        $product->siteOverlay = null;
    }

    /**
     * Schrijft een gewijzigde voorraad weg naar de siterij in plaats van naar
     * het product. Aangeroepen vanuit Product::save().
     */
    public static function persistStock(Product $product): void
    {
        $overlay = $product->siteOverlay;

        if (! $overlay || ! $overlay['stock'] || ! $product->exists) {
            return;
        }

        $changed = [];
        foreach (self::STOCK_KEYS as $key) {
            if ((string) $product->getAttribute($key) !== (string) ($product->getOriginal($key) ?? '')) {
                $changed[$key] = $product->getAttribute($key);
            }
        }

        if ($changed === []) {
            return;
        }

        $row = DB::table('dashed__product_site')->where('product_id', $product->getKey())->where('site_id', $overlay['site'])->first();
        $data = $row && $row->stock_data ? (json_decode($row->stock_data, true) ?: []) : [];

        foreach (self::STOCK_KEYS as $key) {
            $data[$key] = $changed[$key] ?? ($data[$key] ?? $product->getAttribute($key));
        }

        DB::table('dashed__product_site')->updateOrInsert(
            ['product_id' => $product->getKey(), 'site_id' => $overlay['site']],
            ['stock_data' => json_encode($data), 'updated_at' => now(), 'created_at' => $row->created_at ?? now()],
        );

        $product->syncOriginalAttributes(array_keys($changed));
        static::flush();
    }

    /**
     * Prijs en actieprijs zoals Product::calculatePrices() ze berekent, maar in
     * het geheugen: geen opslag en geen update van de persoonlijke prijzen.
     *
     * @return array{current_price: float|int|string|null, discount_price: float|int|string|null}
     */
    protected static function computePrices(Product $product): array
    {
        $currentPrice = $product->getAttribute('price');
        $discountPrice = $product->getAttribute('new_price') ?: null;
        $final = $currentPrice;

        $discountFromGlobal = 0;
        foreach (static::globalDiscounts() as $discountCode) {
            if ($discountCode->isValidForProduct($product)) {
                $discountFromGlobal += $discountCode->type === 'percentage'
                    ? ($currentPrice / 100 * $discountCode->discount_percentage)
                    : $discountCode->discount_amount;
            }
        }

        if ($discountFromGlobal > 0) {
            $discountPrice = $currentPrice;
            $final = $currentPrice - $discountFromGlobal;

            if (($ending = PriceEnding::configured()) !== null) {
                $final = PriceEnding::roundUp((float) $final, $ending, (float) $currentPrice);
            }
        }

        if ($final < 0) {
            $final = 0.01;
        }

        return ['current_price' => $final, 'discount_price' => $discountPrice];
    }

    /** @return iterable<int, DiscountCode> */
    protected static function globalDiscounts(): iterable
    {
        return static::$globalDiscounts ??= DiscountCode::isGlobalDiscount()->get()->all();
    }
}
