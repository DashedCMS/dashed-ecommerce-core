<?php

namespace Dashed\DashedEcommerceCore\Filament\Support;

use Illuminate\Support\Facades\DB;
use Dashed\DashedCore\Classes\Sites;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedEcommerceCore\Models\ProductSite;

/**
 * Het blok "Per site" op een product: zichtbaarheid, prijs, actieprijs en
 * voorraad per site, plus de keuze of dit product eigen voorraad per site
 * heeft. Leeg betekent: de waarde van het product zelf. Alleen zichtbaar bij
 * meer dan één site.
 */
class ProductSiteForm
{
    public static function section(): Section
    {
        return Section::make(__('Per site'))
            ->columnSpanFull()
            ->collapsed()
            ->hidden(fn ($record) => ! $record || Sites::getAmountOfSites() < 2)
            ->description(__('Laat een veld leeg om de waarde van het product zelf te gebruiken.'))
            ->schema([
                Select::make('stock_per_site')
                    ->label(__('Voorraad per site'))
                    ->options(['' => __('Overnemen van de productgroep'), '1' => __('Eigen voorraad per site'), '0' => __('Eén gedeelde voorraad')])
                    ->default('')
                    ->selectablePlaceholder(false)
                    ->formatStateUsing(fn ($state) => $state === null ? '' : (string) (int) $state)
                    ->dehydrateStateUsing(fn ($state) => $state === '' || $state === null ? null : (bool) $state),
                Repeater::make('site_overrides')
                    ->label(__('Sites'))
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->columns(5)
                    ->schema([
                        TextInput::make('site_name')->label(__('Site'))->disabled()->dehydrated(false),
                        Select::make('public')->label(__('Openbaar'))
                            ->options(['' => __('Overnemen'), '1' => __('Ja'), '0' => __('Nee')])
                            ->selectablePlaceholder(false),
                        TextInput::make('price')->label(__('Prijs'))->numeric()->prefix('€'),
                        TextInput::make('new_price')->label(__('Actieprijs'))->numeric()->prefix('€'),
                        TextInput::make('stock')->label(__('Voorraad'))->numeric()
                            ->helperText(__('Alleen bij eigen voorraad per site.')),
                    ]),
            ]);
    }

    /** @return list<array<string, mixed>> */
    public static function load(Product $product): array
    {
        $rows = ProductSite::query()->where('product_id', $product->getKey())->get()->keyBy('site_id');

        return collect(Sites::getSites())->map(function ($site) use ($rows) {
            $row = $rows->get((string) $site['id']);

            return [
                'site_id' => (string) $site['id'],
                'site_name' => $site['name'],
                'public' => $row?->public === null ? '' : ($row->public ? '1' : '0'),
                'price' => $row?->price,
                'new_price' => $row?->new_price,
                'stock' => $row?->stock_data['stock'] ?? null,
            ];
        })->values()->all();
    }

    /** @param  list<array<string, mixed>>  $rows */
    public static function save(Product $product, array $rows): void
    {
        foreach ($rows as $row) {
            $siteId = (string) ($row['site_id'] ?? '');
            if ($siteId === '') {
                continue;
            }

            $existing = ProductSite::query()->where('product_id', $product->getKey())->where('site_id', $siteId)->first();
            $public = ($row['public'] ?? '') === '' ? null : (bool) $row['public'];
            $price = ($row['price'] ?? '') === '' ? null : $row['price'];
            $newPrice = ($row['new_price'] ?? '') === '' ? null : $row['new_price'];
            $stockData = $existing?->stock_data;

            if (($row['stock'] ?? '') !== '' && $row['stock'] !== null) {
                $stock = (int) $row['stock'];
                $stockData = array_merge($stockData ?? ['reserved_stock' => 0], ['stock' => $stock, 'total_stock' => max(0, $stock), 'in_stock' => $stock > 0 ? 1 : 0]);
            }

            if ($public === null && $price === null && $newPrice === null && $stockData === null) {
                $existing?->delete();

                continue;
            }

            ProductSite::query()->updateOrCreate(
                ['product_id' => $product->getKey(), 'site_id' => $siteId],
                ['public' => $public, 'price' => $price, 'new_price' => $newPrice, 'stock_data' => $stockData],
            );
        }

        DB::afterCommit(fn () => \Dashed\DashedEcommerceCore\Classes\ProductSiteOverlay::flush());
    }
}
