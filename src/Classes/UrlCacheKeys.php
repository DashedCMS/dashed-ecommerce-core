<?php

namespace Dashed\DashedEcommerceCore\Classes;

use Illuminate\Support\Facades\Cache;

/**
 * Sleutels voor caches met een product- of categorie-URL erin. Zo'n URL is
 * een pad op het domein van de taal zelf en een absolute URL op een ander
 * domein, en buiten een verzoek altijd absoluut. Het domein hoort dus in de
 * sleutel, anders bepaalt wie de cache het eerst vult wat de rest krijgt.
 * Leegmaken loopt hier ook langs, zodat sleutel en forget() niet uiteen lopen.
 */
class UrlCacheKeys
{
    public static function scoped(string $base): string
    {
        if (! method_exists(\Dashed\DashedCore\Classes\LocaleUrl::class, 'cacheScope')) {
            return $base;
        }

        return $base . '-' . \Dashed\DashedCore\Classes\LocaleUrl::cacheScope();
    }

    public static function forget(string $base): void
    {
        Cache::forget($base);
        Cache::forget($base . '-cli');

        $hosts = class_exists(\Dashed\DashedCore\Classes\SiteDomains::class)
            ? array_keys(\Dashed\DashedCore\Classes\SiteDomains::all())
            : [];
        $hosts[] = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        if (app()->bound('request') && ! app()->runningInConsole()) {
            $hosts[] = request()->getHost();
        }

        foreach (array_unique(array_filter($hosts)) as $host) {
            Cache::forget($base . '-' . $host);
        }
    }
}
