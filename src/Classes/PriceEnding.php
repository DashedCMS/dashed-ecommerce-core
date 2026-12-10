<?php

namespace Dashed\DashedEcommerceCore\Classes;

use Dashed\DashedCore\Classes\Sites;
use Dashed\DashedCore\Models\Customsetting;

/**
 * Rounds a discounted price up to a fixed ending, for example x,95.
 *
 * Only used for global discounts, and only when the site sets
 * `global_discount_round_up_to_ending` (for example 0.95). Without that
 * setting prices are not touched.
 */
class PriceEnding
{
    public const SETTING = 'global_discount_round_up_to_ending';

    /** The configured ending (0 < ending < 1) or null when rounding is off. */
    public static function configured(?string $siteId = null): ?float
    {
        $value = Customsetting::get(self::SETTING, $siteId ?? Sites::getActive());

        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $ending = (float) $value;

        return $ending > 0 && $ending < 1 ? $ending : null;
    }

    /**
     * Smallest price >= $price whose decimals equal $ending (44.99 with 0.95 gives 45.95).
     * A result that would reach or pass $ceiling (the undiscounted price) is not used:
     * the discounted price is then returned unchanged.
     */
    public static function roundUp(float $price, float $ending, float $ceiling): float
    {
        if ($ending <= 0 || $ending >= 1) {
            return $price;
        }

        $rounded = round(ceil(round($price - $ending, 6)) + $ending, 2);

        return $rounded < $ceiling ? $rounded : $price;
    }
}
