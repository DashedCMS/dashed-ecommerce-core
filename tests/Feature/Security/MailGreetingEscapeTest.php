<?php

/**
 * De aanhef van de bestelmails zet de naam uit de checkout in een
 * {!! !!}-blok (de vertaling mag zelf HTML bevatten). Ongeescaped kan wie
 * bestelt HTML in een mail met de huisstijl van de winkel zetten, ook naar
 * een adres dat niet van hem is: een link "Betaal hier opnieuw" erin is
 * phishing vanaf het echte afzenderadres.
 */
it('escapet de klantnaam in de aanhef van de bestelmails', function () {
    $views = glob(__DIR__.'/../../../resources/views/emails/*.blade.php');
    expect($views)->not->toBeEmpty();

    $onveilig = [];
    foreach ($views as $view) {
        $bron = file_get_contents($view);
        // Alle {!! ... !!}-blokken met een vervanging uit de order.
        preg_match_all('/\{!!(.*?)!!\}/s', $bron, $blokken);
        foreach ($blokken[1] as $blok) {
            if (preg_match("/=>\s*\\\$order->(name|first_name|last_name|company_name)\b/", $blok)) {
                $onveilig[] = basename($view);
            }
        }
    }

    expect($onveilig)->toBe([]);
});
