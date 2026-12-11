<?php

namespace Dashed\DashedEcommerceCore\Middleware;

use Closure;
use Illuminate\Http\Request;
use Dashed\DashedCore\Classes\Sites;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedEcommerceCore\Classes\ProductSiteOverlay;

/**
 * De kassa verkoopt voor één site: die uit Instellingen, POS ("Site van de
 * kassa"), anders de site van het domein waarop hij open staat. Producten,
 * prijzen, voorraad, betaalmethodes en bestellingen volgen die site. De
 * kassaroutes draaien buiten het paneel, dus de site-overlay van producten
 * wordt hier expliciet aangezet.
 */
class UsePosSite
{
    public static function configuredSite(): ?string
    {
        $first = Sites::getFirstSite()['id'] ?? null;
        $site = (string) Customsetting::get('pos_site_id', $first, '');

        return $site !== '' && Sites::exists($site) ? $site : null;
    }

    public function handle(Request $request, Closure $next)
    {
        $site = static::configuredSite();

        Sites::forceActive($site);
        ProductSiteOverlay::forceForRequest(true);

        try {
            return $next($request);
        } finally {
            Sites::forceActive(null);
            ProductSiteOverlay::forceForRequest(false);
        }
    }
}
