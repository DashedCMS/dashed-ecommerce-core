<?php

namespace Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Pages;

use Illuminate\Support\Str;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Dashed\DashedCore\Classes\Sites;
use Dashed\DashedCore\Classes\Locales;
use Filament\Resources\Pages\EditRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use Dashed\DashedCore\Filament\Actions\AnalyzeSeoAction;
use Dashed\DashedEcommerceCore\Classes\ProductCategories;
use Dashed\DashedEcommerceCore\Models\ProductCharacteristic;
use Dashed\DashedEcommerceCore\Models\ProductCharacteristics;
use Dashed\DashedCore\Filament\Concerns\HasEditableCMSActions;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource;
use Dashed\DashedEcommerceCore\Filament\Widgets\Product\ProductOpenOrdersWidget;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Concerns\GuardsPriceChanges;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Concerns\ChecksProductCompleteness;

class EditProduct extends EditRecord
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesPageLabels;
    use HasEditableCMSActions;
    use \Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Concerns\AddsNewImages;
    use GuardsPriceChanges;
    use ChecksProductCompleteness;

    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Bewerk product';

    protected function getFooterWidgets(): array
    {
        return [
            ProductOpenOrdersWidget::class,
        ];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    public function mount($record): void
    {
        $thisRecord = $this->resolveRecord($record);
        //        foreach (Locales::getLocales() as $locale) {
        //            if (! $thisRecord->images) {
        //                $images = $thisRecord->getTranslation('images', $locale['id']);
        //                if (! $images) {
        //                    if (! is_array($images)) {
        //                        $thisRecord->setTranslation('images', $locale['id'], []);
        //                        $thisRecord->save();
        //                    }
        //                }
        //            }
        //        }

        parent::mount($record);
    }

    protected function beforeSave(): void
    {
        $this->guardPublication();
        $this->guardPrice();
    }

    protected function afterSave(): void
    {
        \Dashed\DashedEcommerceCore\Filament\Support\ProductSiteForm::save($this->record, $this->siteOverridesToSave ?? []);
        $this->reportCompleteness();
    }

    protected function confirmGuardedSave(): void
    {
        $this->save();
    }

    protected array $siteOverridesToSave = [];

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->siteOverridesToSave = (array) ($data['site_overrides'] ?? []);
        unset($data['site_overrides']);
        $data['site_ids'] = $data['site_ids'] ?? [Sites::getFirstSite()['id']];

        $selectedProductCategories = ProductCategories::getFromIdsWithParents($this->record->productCategories()->pluck('product_category_id'));

        $this->record->productCategories()->sync($selectedProductCategories);

        $productFilters = $this->record->productGroup->activeProductFilters;

        foreach ($productFilters as $productFilter) {
            foreach ($productFilter->productFilterOptions as $productFilterOption) {
                unset($data["product_filter_{$productFilter->id}_option_{$productFilterOption->id}"]);
            }
        }

        //        $productCharacteristics = ProductCharacteristics::get();
        //        foreach ($productCharacteristics as $productCharacteristic) {
        //            if (isset($data["product_characteristic_{$productCharacteristic->id}_{$this->activeLocale}"])) {
        //                $thisProductCharacteristic = ProductCharacteristic::where('product_id', $this->record->id)->where('product_characteristic_id', $productCharacteristic->id)->first();
        //                if (! $thisProductCharacteristic) {
        //                    $thisProductCharacteristic = new ProductCharacteristic();
        //                    $thisProductCharacteristic->product_id = $this->record->id;
        //                    $thisProductCharacteristic->product_characteristic_id = $productCharacteristic->id;
        //                }
        //                $thisProductCharacteristic->setTranslation('value', $this->activeLocale, $data["product_characteristic_{$productCharacteristic->id}_{$this->activeLocale}"]);
        //                $thisProductCharacteristic->save();
        //                dump($data["product_characteristic_{$productCharacteristic->id}_{$this->activeLocale}"]);
        //                unset($data["product_characteristic_$productCharacteristic->id"]);
        //            } else {
        //                $thisProductCharacteristic = ProductCharacteristic::where('product_id', $this->record->id)->where('product_characteristic_id', $productCharacteristic->id)->first();
        //                if ($thisProductCharacteristic) {
        //                    dump('empty');
        //                    $thisProductCharacteristic->setTranslation('value', $this->activeLocale, null);
        //                    $thisProductCharacteristic->save();
        //                }
        //            }
        //        }

        //        foreach ($data as $key => $dataItem) {
        //            if (str($key)->contains('product_characteristic_')) {
        //                unset($data[$key]);
        //            }
        //        }
        //        unset($data['productCharacteristics']);
        unset($data['productExtras']);

        foreach ($this->addNewImages((array) ($data['new_images'] ?? [])) as $imageId) {
            $data['images'][] = $imageId;
        }

        unset($data['new_images']);

        return $data;
    }

    public function mutateFormDataBeforeFill($data): array
    {
        $data['site_overrides'] = \Dashed\DashedEcommerceCore\Filament\Support\ProductSiteForm::load($this->record);
        $this->record->load(['productGroup.activeProductFilters.productFilterOptions', 'productFilters', 'productCharacteristics']);

        $activeFilters = $this->record->productGroup->activeProductFilters;
        $existingFilterKeys = $this->record->productFilters
            ->map(fn ($pf) => $pf->id.'_'.$pf->pivot->product_filter_option_id)
            ->flip()
            ->all();

        foreach ($activeFilters as $productFilter) {
            foreach ($productFilter->productFilterOptions as $productFilterOption) {
                $key = "product_filter_{$productFilter->id}_option_{$productFilterOption->id}";
                $data[$key] = isset($existingFilterKeys[$productFilter->id.'_'.$productFilterOption->id]);
            }
        }

        $productCharacteristics = ProductCharacteristics::get();
        $existingCharacteristics = $this->record->productCharacteristics->keyBy('product_characteristic_id');

        foreach (Locales::getLocales() as $locale) {
            foreach ($productCharacteristics as $productCharacteristic) {
                $existing = $existingCharacteristics->get($productCharacteristic->id);
                $data["product_characteristic_{$productCharacteristic->id}_{$locale['id']}"] = $existing?->getTranslation('value', $locale['id']);
            }
        }

        return $data;
    }

    public function getBreadcrumbs(): array
    {
        $breadcrumbs = parent::getBreadcrumbs();
        $breadcrumbs = array_merge([route('filament.dashed.resources.product-groups.edit', [$this->record->productGroup->id]) => "{$this->record->productGroup->name}"], $breadcrumbs);
        $breadcrumbs = array_merge([route('filament.dashed.resources.products.index') => 'Producten'], $breadcrumbs);

        return $breadcrumbs;
    }

    protected function getActions(): array
    {
        $buttons = [];

        $buttons[] = self::viewAction();

        if ($this->record->type != 'variable' || $this->record->parent_id) {
            $buttons[] = Action::make('Dupliceer')
                ->action('duplicateProduct')
                ->color('warning');
        }

        if (class_exists(AnalyzeSeoAction::class)) {
            $buttons[] = AnalyzeSeoAction::make();
        }
        $buttons[] = self::translateAction();

        if (class_exists(\Dashed\DashedCore\Filament\Actions\ScheduleChangeAction::class)) {
            $buttons[] = \Dashed\DashedCore\Filament\Actions\ScheduleChangeAction::make();
        }

        $buttons[] = LocaleSwitcher::make();
        $buttons[] = DeleteAction::make();

        return $buttons;
    }

    public function duplicateProduct()
    {
        $newProduct = \Dashed\DashedEcommerceCore\Classes\ProductDuplicator::duplicate($this->record);

        return redirect(route('filament.dashed.resources.products.edit', [$newProduct]));
    }
}
