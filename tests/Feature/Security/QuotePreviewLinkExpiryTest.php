<?php

use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Dashed\DashedEcommerceCore\Services\Quotes\QuotePdf;

uses(RefreshDatabase::class);

/**
 * De voorbeeldlink opent ook een concept, zonder ingelogde beheerder. Een
 * link zonder vervaldatum die in een browsergeschiedenis, een doorgestuurde
 * mail of een chat belandt, opent dat concept dan voor altijd. De beheerder
 * zelf merkt er niets van: ingelogd mag hij ook zonder handtekening.
 */
it('laat de voorbeeldlink van een concept na een dag verlopen', function () {
    $offerte = offOfferte(['title' => 'Concept met prijzen']);
    offRegel($offerte);

    $link = $offerte->previewUrl();

    expect($link)->toContain('expires=');
    $this->get($link)->assertOk();

    $this->travel(25)->hours();

    $this->get($link)->assertNotFound();
});

it('laat de voorbeeld-PDF-link na een dag verlopen', function () {
    Storage::fake('dashed');
    $offerte = offOfferte();
    offRegel($offerte);
    Storage::disk('dashed')->put(QuotePdf::previewPath($offerte), '%PDF-1.4');

    $link = QuotePdf::previewDownloadUrl($offerte);

    expect($link)->toContain('expires=');
    $this->get($link)->assertOk();

    $this->travel(25)->hours();

    $this->get($link)->assertForbidden();
});
