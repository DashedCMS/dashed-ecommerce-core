<?php

use Livewire\Livewire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Dashed\DashedEcommerceCore\Livewire\Frontend\ProductReviews\ProductReviews;
use Dashed\DashedEcommerceCore\Livewire\Frontend\ProductReviews\ProductQuestions;

uses(RefreshDatabase::class);

/**
 * "Meer laden" telt aan de serverkant op tot 200. Zonder slot zet een
 * bezoeker $limit vanuit de browser op een miljoen en haalt elke render de
 * hele tabel op: een goedkope manier om de database te belasten.
 */
it('laat het aantal beoordelingen niet vanuit de browser zetten', function () {
    Livewire::test(ProductReviews::class, ['product' => 1])
        ->set('limit', 1_000_000);
})->throws(CannotUpdateLockedPropertyException::class);

it('laat het aantal vragen niet vanuit de browser zetten', function () {
    Livewire::test(ProductQuestions::class, ['product' => 1])
        ->set('limit', 1_000_000);
})->throws(CannotUpdateLockedPropertyException::class);

it('laat meer laden gewoon werken', function () {
    Livewire::test(ProductReviews::class, ['product' => 1])
        ->call('loadMore')
        ->assertSet('limit', ProductReviews::PER_PAGE * 2);
});
