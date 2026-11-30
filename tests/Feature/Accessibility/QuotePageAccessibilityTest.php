<?php

use Livewire\Livewire;
use Illuminate\Support\Facades\View;
use Dashed\DashedEcommerceCore\Models\Quote;
use Dashed\DashedEcommerceCore\DashedEcommerceCoreServiceProvider;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Quotes\QuotePage;

if (! class_exists('Translation')) {
    class_alias(\Dashed\DashedTranslations\Models\Translation::class, 'Translation');
}

beforeEach(function () {
    // Altijd de views van dit pakket renderen, ook als een andere kopie van
    // het pakket de namespace registreerde.
    $views = dirname((new ReflectionClass(DashedEcommerceCoreServiceProvider::class))->getFileName(), 2).'/resources/views';
    View::prependNamespace('dashed-ecommerce-core', $views);
});

function a11yOfferte(): Quote
{
    $offerte = Quote::create([
        'email' => 'klant@example.test',
        'first_name' => 'Olga',
        'last_name' => 'Offerte',
        'title' => 'Maatwerk',
        'locale' => 'nl',
        'valid_until' => now()->addDays(14),
        'status' => Quote::STATUS_SENT,
        'sent_at' => now(),
    ]);
    $offerte->lines()->create(['name' => 'Regel', 'quantity' => 1, 'unit_price' => 100, 'vat_rate' => 21, 'sort_order' => 1]);

    return $offerte;
}

it('koppelt naam, handtekening en akkoordvinkje aan hun label', function () {
    $html = Livewire::test(QuotePage::class, ['hash' => a11yOfferte()->hash])->html();

    expect($html)
        ->toContain('for="dq-accept-name"')
        ->toContain('id="dq-accept-name"')
        ->toContain('autocomplete="name"')
        ->toContain('role="group" aria-labelledby="dq-signature-label"')
        ->toContain('role="img"')
        ->toContain('role="status"')
        ->toContain('id="dq-accept-agreed"')
        ->toContain('aria-controls="dq-reject-panel"')
        ->toContain('aria-expanded="false"');
});

it('markeert foute velden en koppelt de foutmelding eraan', function () {
    $html = Livewire::test(QuotePage::class, ['hash' => a11yOfferte()->hash])
        ->call('accept')
        ->assertHasErrors(['acceptName', 'acceptAgreed', 'signature'])
        ->html();

    expect($html)
        ->toContain('aria-invalid="true" aria-describedby="dq-accept-name-error"')
        ->toContain('id="dq-accept-name-error"')
        ->toContain('aria-describedby="dq-accept-agreed-error"')
        ->toContain('id="dq-signature-error"')
        ->toContain('dq-signature-hint dq-signature-error')
        ->toContain('data-dq-invalid');
});

it('biedt de getypte handtekening alleen aan als de instelling aan staat', function () {
    $hash = a11yOfferte()->hash;

    expect(Livewire::test(QuotePage::class, ['hash' => $hash])->html())->not->toContain('@click="typeName()"');

    config(['dashed-ecommerce-core.quotes.typed_signature' => true]);

    expect(Livewire::test(QuotePage::class, ['hash' => $hash])->html())
        ->toContain('@click="typeName()"')
        ->toContain('Gebruik mijn getypte naam als handtekening');
});

it('geeft een gesloten offerte zonder titel toch een h1', function () {
    $view = dirname((new ReflectionClass(DashedEcommerceCoreServiceProvider::class))->getFileName(), 2).'/resources/views/quotes/closed.blade.php';
    $bron = file_get_contents($view);

    expect($bron)->toContain('<h1 class="dq-eyebrow">');
});
