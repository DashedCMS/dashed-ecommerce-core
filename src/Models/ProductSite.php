<?php

namespace Dashed\DashedEcommerceCore\Models;

use Illuminate\Database\Eloquent\Model;
use Dashed\DashedEcommerceCore\Classes\ProductSiteOverlay;

/**
 * Wat een product op één site anders doet dan op het product zelf: zichtbaar
 * of niet, een eigen prijs en actieprijs, en een eigen voorraad. Een lege
 * waarde betekent: de waarde van het product. Zie ProductSiteOverlay.
 */
class ProductSite extends Model
{
    protected $table = 'dashed__product_site';

    protected $guarded = [];

    protected $casts = [
        'public' => 'boolean',
        'price' => 'decimal:2',
        'new_price' => 'decimal:2',
        'stock_data' => 'array',
    ];

    protected static function booted(): void
    {
        $refresh = function (ProductSite $row) {
            ProductSiteOverlay::flush();

            // De feed (Channable, afnemers) leest dashed__product_feed_data.
            $groupId = Product::withTrashed()->whereKey($row->product_id)->value('product_group_id');
            $group = $groupId ? ProductGroup::find($groupId) : null;

            if ($group) {
                \Dashed\DashedEcommerceCore\Jobs\UpdateProductInformationJob::dispatch($group, false)->onQueue('ecommerce');
            }
        };

        static::saved($refresh);
        static::deleted($refresh);
    }
}
