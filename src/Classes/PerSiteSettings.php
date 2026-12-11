<?php

namespace Dashed\DashedEcommerceCore\Classes;

use Closure;
use Filament\Schemas\Components\Tabs;
use Dashed\DashedCore\Classes\Sites;
use Filament\Schemas\Components\Tabs\Tab;
use Dashed\DashedCore\Models\Customsetting;

/**
 * Hulp voor instellingenpagina's met een tab per site: veldnamen krijgen het
 * suffix `_{siteId}`, lezen en schrijven gaat altijd met een expliciete site.
 *
 * `$fields` is een lijst `veldnaam => [instellingssleutel, standaardwaarde]`
 * bij laden en `veldnaam => [instellingssleutel, ?Closure $cast]` bij opslaan.
 * De veldnaam is los van de sleutel omdat een punt in een veldnaam door
 * Filament als geneste staat wordt gelezen (`print_queue.x`).
 */
class PerSiteSettings
{
    public static function field(string $name, string $siteId): string
    {
        return "{$name}_{$siteId}";
    }

    /**
     * @param  array<string, array{0: string, 1?: mixed}>  $fields
     * @return array<string, mixed>
     */
    public static function load(array $fields, ?array $sites = null): array
    {
        $data = [];

        foreach ($sites ?? Sites::getSites() as $site) {
            foreach ($fields as $name => $definition) {
                $data[self::field($name, $site['id'])] = Customsetting::get($definition[0], $site['id'], $definition[1] ?? null);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, array{0: string, 1?: Closure|null}>  $fields
     */
    public static function persist(array $state, array $fields, ?array $sites = null): void
    {
        foreach ($sites ?? Sites::getSites() as $site) {
            foreach ($fields as $name => $definition) {
                $value = $state[self::field($name, $site['id'])] ?? null;
                $cast = $definition[1] ?? null;

                Customsetting::set($definition[0], $cast ? $cast($value) : $value, $site['id']);
            }
        }
    }

    /**
     * @param  Closure(array): array  $schemaForSite  krijgt de site, geeft de componenten van die tab
     */
    public static function tabs(Closure $schemaForSite, ?array $sites = null): Tabs
    {
        $tabs = [];

        foreach ($sites ?? Sites::getSites() as $site) {
            $tabs[] = Tab::make($site['id'])
                ->label(ucfirst($site['name']))
                ->schema($schemaForSite($site))
                ->columns(['default' => 1, 'lg' => 2]);
        }

        return Tabs::make('Sites')->tabs($tabs)->columnSpanFull();
    }
}
