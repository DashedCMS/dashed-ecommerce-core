<?php

namespace Dashed\DashedEcommerceCore\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Cache;
use Dashed\DashedCore\Classes\Locales;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Dashed\DashedEcommerceCore\Models\ProductCategory;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;

// Unique until processing: every product save dispatches this job, one waiting copy is enough.
class UpdateProductCategoriesInformationJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 5;
    public $timeout = 1200;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Ids only and one category at a time: holding every category with its loaded relations ran out of memory.
        $locales = array_keys(Locales::getLocalesArray());
        $ids = ProductCategory::query()->pluck('id');

        foreach ($ids as $id) {
            foreach ($locales as $locale) {
                \Dashed\DashedEcommerceCore\Classes\UrlCacheKeys::forget('product-category-url-' . $id . '-' . $locale);
            }
            Cache::forget('product-category-childs-' . $id);
            Cache::forget('product-category-first-childs-' . $id);
            Cache::forget('products-for-show-products-' . $id);
        }

        // Warm the cache
        foreach ($ids as $id) {
            $productCategory = ProductCategory::find($id);
            if (! $productCategory) {
                continue;
            }
            foreach ($locales as $locale) {
                $productCategory->getUrl($locale);
            }
            $productCategory->getChilds();
            $productCategory->getFirstChilds();
            unset($productCategory);
        }
    }
}
