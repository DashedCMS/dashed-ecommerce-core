<?php

declare(strict_types=1);

namespace Dashed\DashedEcommerceCore\Support\Orders;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Model;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Models\OrderLog;
use Dashed\DashedEcommerceCore\Models\OrderProduct;
use Dashed\DashedEcommerceCore\Models\OrderTrackAndTrace;

/**
 * Een teller die ophoogt bij elke wijziging aan orders: de order zelf, een
 * orderregel, een orderlog (inpakken, notitie, statuswissel), track & trace en
 * verzendlabels (Veloyd/MyParcel). Schermen met openstaande bestellingen (app,
 * CMS, tv) vragen alleen deze teller op en herladen pas als hij veranderd is.
 * Zo werken ze binnen enkele seconden bij zonder telkens de zware lijst te laden.
 *
 * Ophogen gebeurt pas na de commit, anders kan een scherm de nieuwe teller zien
 * terwijl de wijziging nog niet in de database staat (en daarna niet meer herladen).
 */
final class OrderChanges
{
    public const CACHE_KEY = 'dashed:order-changes';

    /** @var list<class-string<Model>> */
    private const MODELS = [
        Order::class,
        OrderProduct::class,
        OrderLog::class,
        OrderTrackAndTrace::class,
        '\Dashed\DashedEcommerceVeloyd\Models\VeloydOrder',
        '\Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder',
    ];

    public static function register(): void
    {
        foreach (self::MODELS as $model) {
            if (! class_exists($model)) {
                continue;
            }

            $model::saved(function (Model $record): void {
                if ($record->wasRecentlyCreated || $record->wasChanged()) {
                    self::bump();
                }
            });
            $model::deleted(fn () => self::bump());
        }
    }

    public static function bump(): void
    {
        rescue(function (): void {
            DB::afterCommit(function (): void {
                rescue(function (): void {
                    // Start op de huidige tijd in ms: na een cache:clear (deploy) komt
                    // de teller nooit terug op een waarde die een scherm al kende.
                    if (! Cache::add(self::CACHE_KEY, (int) floor(microtime(true) * 1000), now()->addWeek())) {
                        Cache::increment(self::CACHE_KEY);
                    }
                }, null, false);
            });
        }, null, false);
    }

    public static function version(): int
    {
        return (int) rescue(fn () => Cache::get(self::CACHE_KEY, 0), 0, false);
    }
}
