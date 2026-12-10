<?php

namespace Dashed\DashedEcommerceCore\Resources;

use Dashed\DashedEcommerceCore\Models\Product;
use Illuminate\Http\Resources\Json\JsonResource;
use Dashed\DashedTranslations\Models\Translation;
use Dashed\DashedEcommerceCore\Classes\BolTitleTemplate;
use Dashed\DashedEcommerceCore\Classes\ProductFeedAttributes;

/**
 * @mixin \Dashed\DashedEcommerceCore\Models\Product
 */
class ProductFeedResource extends JsonResource
{
    public function toArray($request): array
    {
        /** @var Product $product */
        $product = $this->resource;

        $categories = $product->productCategories?->pluck('name')->values()->all() ?? [];

        $filters = ProductFeedAttributes::activeFilters(
            $product,
            $product->productGroup?->simpleFilters() ?? []
        );

        $images = $product->originalImagesToShow;
        if (empty($images) && $product->productGroup) {
            $images = $product->productGroup->originalImagesToShow ?? [];
        }
        $imageLink = $images[0] ?? null;

        $stock = $product->total_stock;
        $availability = $product->in_stock;

        if ($stock === null || $availability === null) {
            $stock = $product->directSellableStock();
            $availability = $stock > 0;
        }

        $description = null;
        $shortDescription = null;

        if (str(cms()->convertToHtml($product->description))->stripTags()->toString()) {
            $description = $product->replaceContentVariables($product->description, $filters);
        } elseif ($product->productGroup?->description) {
            $description = $product->productGroup->replaceContentVariables(
                $product->productGroup->description,
                $filters,
                $product
            );
        }

        if ($product->short_description) {
            $shortDescription = $product->replaceContentVariables($product->short_description, $filters);
        } elseif ($product->productGroup?->short_description) {
            $shortDescription = $product->productGroup->replaceContentVariables(
                $product->productGroup->short_description,
                $filters,
                $product
            );
        }

        $attributes = ProductFeedAttributes::forProduct($product, $filters);

        $array = [
            'id' => $product->id,
            'product_group_id' => $product->product_group_id ?? ($product->productGroup->id ?? null),
            'product_group_title' => $product->productGroup ? $product->productGroup->name : $product->name,
            'title' => $product->name,
            // Een feed wijst elke variant naar zijn eigen pagina. getUrl() zonder
            // forceOwnUrl geeft bij een groep met only_show_parent_product de
            // URL van de groep: dat is voor de website bedoeld, maar zou in
            // Google, Meta en Bol tientallen varianten onder één link zetten.
            'link' => url($product->getUrl(null, true)),
            'price' => $product->currentPrice,
            'sale_price' => $product->discountPrice,
            'availability' => (bool)$availability,
            'stock' => $stock,
            'direct_sellable_stock' => $product->directSellableStock(true),
            'description' => $description,
            'short_description' => $shortDescription,
            'ean' => $product->ean,
            'sku' => $product->sku,
            'image_link' => $imageLink,
            'images' => $images,
            'first_category' => $categories[0] ?? null,
            'categories' => $categories,
            'width' => $product->width,
            'height' => $product->height,
            'length' => $product->length,
            'weight' => $product->weight,
            'filters_title' => collect($attributes)
                ->map(function ($attribute) {

                    return $attribute;
                })
                ->filter()
                ->implode(Translation::get(
                    'missing-product-variation-option-divider',
                    'missing-product-variations',
                    ' | '
                )),

            // nieuw:
            'attributes' => $attributes,
        ];

        $array['bol_price'] = $product->bol_price;
        $array['bol_old_price'] = $product->bol_old_price;
        $array['bol_title'] = '';
        if (isset($product->contentBlocks['bol-product-title'])) {
            $array['bol_title'] = $product->contentBlocks['bol-product-title'];
        } elseif (isset($product->productGroup->contentBlocks['bol-product-title'])) {
            $array['bol_title'] = $product->productGroup->contentBlocks['bol-product-title'];
        }

        if ($array['bol_title']) {
            $array['bol_title'] = BolTitleTemplate::render((string) $array['bol_title'], $attributes);
        }

        $array['bol_description'] = self::bolDescription($description);

        // Velden van andere pakketten (bijvoorbeeld de Bol-levertijd uit
        // dashed-ecommerce-bol), zonder dat ec-core die pakketten hoeft te kennen.
        foreach (ecommerce()->builder('productFeedFields') as $key => $value) {
            $array[$key] = is_callable($value) ? $value($product) : $value;
        }

        $array = array_merge($array, $attributes);

        if (! empty($images)) {
            foreach (array_values(array_slice($images, 1)) as $idx => $url) {
                $array['image_link_' . ($idx + 2)] = $url;
            }
        }

        return $array;
    }

    public static function bolDescription($html): string
    {
        if (! $html) {
            return '';
        }

        // Decode html entities
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Nieuwe regels altijd omzetten naar <br>
        $html = str_replace(["\r\n", "\r", "\n"], '<br>', $html);

        // Alle headings omzetten naar h3
        $html = preg_replace('/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]>/is', '<h3>$1</h3>', $html);

        // Alleen deze tags toestaan
        $html = strip_tags($html, '<b><strong><p><ul><li><br>');

        // Lege paragrafen verwijderen
        $html = preg_replace('/<p>\s*(<br>\s*)*<\/p>/i', '', $html);

        // Lege li's verwijderen
        $html = preg_replace('/<li>\s*(<br>\s*)*<\/li>/i', '', $html);

        // Meerdere <br>'s achter elkaar beperken
        $html = preg_replace('/(?:<br>\s*){3,}/i', '<br><br>', $html);

        // Witruimte opschonen
        $html = preg_replace('/[ \t]+/', ' ', $html);
        $html = preg_replace('/>\s+</', '><', $html);

        return trim($html);
    }
}
