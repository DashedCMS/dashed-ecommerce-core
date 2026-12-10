<?php

declare(strict_types=1);

use Dashed\DashedCore\Classes\Sites;
use Dashed\DashedPages\Models\Page;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedEcommerceCore\Models\ProductGroup;
use Dashed\DashedEcommerceCore\Resources\ProductFeedResource;

function feedLinkOverviewPage(): void
{
    $page = Page::create([
        'name' => ['en' => 'Producten'],
        'slug' => ['en' => 'producten'],
        'site_ids' => [Sites::getActive()],
        'content' => ['en' => []],
    ]);

    Customsetting::set('product_overview_page_id', $page->id, Sites::getActive());
}

function feedLinkGroup(bool $onlyShowParent): array
{
    $group = ProductGroup::create([
        'name' => ['en' => 'Vlecht'],
        'slug' => ['en' => 'waxinelichthouder-vlecht'],
        'short_description' => ['en' => ''],
        'description' => ['en' => ''],
        'content' => ['en' => ''],
        'search_terms' => ['en' => ''],
        'site_ids' => ['default'],
    ]);
    $group->forceFill(['only_show_parent_product' => $onlyShowParent ? 1 : 0])->save();

    $variants = collect(['brons', 'goud'])->map(fn (string $kleur) => Product::withoutEvents(fn () => Product::create([
        'product_group_id' => $group->id,
        'name' => ['en' => 'Vlecht ' . $kleur],
        'slug' => ['en' => 'waxinelichthouder-vlecht-' . $kleur],
        'site_ids' => ['default'],
        'current_price' => 19.95,
        'price' => 19.95,
        'vat_rate' => 21,
    ])));

    return [$group->fresh(), $variants];
}

it('geeft in de feed elke variant van een only_show_parent_product-groep zijn eigen link', function () {
    feedLinkOverviewPage();
    [$group, $variants] = feedLinkGroup(true);

    $links = $variants->map(fn (Product $product) => (new ProductFeedResource($product->fresh()))->toArray(null)['link']);

    expect($links[0])->toBe(url('/producten/waxinelichthouder-vlecht-brons'))
        ->and($links[1])->toBe(url('/producten/waxinelichthouder-vlecht-goud'))
        ->and($links[0])->not->toBe($links[1]);
});

it('laat de website zelf bij de groep uitkomen en alleen de feed de eigen variant-url gebruiken', function () {
    feedLinkOverviewPage();
    [$group, $variants] = feedLinkGroup(true);
    $variant = $variants[0]->fresh();

    expect($variant->getUrl())->toBe($group->getUrl())
        ->and($variant->getUrl())->not->toContain('vlecht-brons')
        ->and((new ProductFeedResource($variant))->toArray(null)['link'])->toContain('vlecht-brons');
});

it('houdt de feedlink van een groep zonder only_show_parent_product ongewijzigd', function () {
    feedLinkOverviewPage();
    [, $variants] = feedLinkGroup(false);
    $variant = $variants[0]->fresh();

    expect((new ProductFeedResource($variant))->toArray(null)['link'])->toBe($variant->getUrl());
});
