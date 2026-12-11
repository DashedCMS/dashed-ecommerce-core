<?php

use Dashed\DashedCore\Classes\Sites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Migrations\Migration;

/**
 * Deze instellingen werden zonder siteId opgeslagen en stonden dus op de
 * eerste site; ze zijn nu per site in te stellen. Zonder kopie zou elke andere
 * site bij het bijwerken terugvallen op de standaardwaarde. Een site die de
 * sleutel al heeft blijft ongemoeid.
 */
return new class () extends Migration {
    private const KEYS = [
        'return_page_id',
        'returns_schema_return_fees',
        'returns_auto_accept_enabled',
        'returns_auto_accept_max_days',
        'returns_auto_accept_excluded_category_ids',
        'returns_auto_accept_excluded_order_origins',
        'returns_auto_accept_max_amount',
        'returns_refund_days',
        'returns_charge_shipping_below_threshold',
        'returns_charge_shipping_from',
        'abandoned_cart_emails_enabled',
        'abandoned_cart_email1_delay_hours',
        'abandoned_cart_email1_subject',
        'abandoned_cart_email2_delay_hours',
        'abandoned_cart_email2_subject',
        'abandoned_cart_email3_enabled',
        'abandoned_cart_email3_delay_hours',
        'abandoned_cart_email3_subject',
        'abandoned_cart_email3_incentive_type',
        'abandoned_cart_email3_incentive_value',
        'abandoned_cart_email3_valid_days',
        'print_queue.auto_print_on_new_order',
        'print_queue.auto_print_label_on_generated',
        'print_queue.label_sync_interval_minutes',
        'apis',
        'attribution_tracking_enabled',
        'attribution_show_on_invoice',
        'order_handled_flow_review_url',
        'order_flow_max_sends_per_run',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('dashed__custom_settings')) {
            return;
        }

        $columns = Schema::getColumnListing('dashed__custom_settings');
        $siteIds = collect(Sites::getSites())->pluck('id')->map(fn ($id) => (string) $id)->values();

        if ($siteIds->count() < 2 || ! in_array('site_id', $columns, true)) {
            return;
        }

        foreach (self::KEYS as $key) {
            $rows = DB::table('dashed__custom_settings')->where('name', $key)->get();

            if ($rows->isEmpty()) {
                continue;
            }

            // De bron is de eerste site die de sleutel heeft; dat is in de praktijk de eerste site.
            $sourceSiteId = $siteIds->first(fn ($id) => $rows->contains(fn ($row) => (string) $row->site_id === $id));

            if ($sourceSiteId === null) {
                continue;
            }

            $sourceRows = $rows->filter(fn ($row) => (string) $row->site_id === $sourceSiteId);

            foreach ($siteIds as $siteId) {
                if ($siteId === $sourceSiteId || $rows->contains(fn ($row) => (string) $row->site_id === $siteId)) {
                    continue;
                }

                foreach ($sourceRows as $row) {
                    $copy = (array) $row;
                    unset($copy['id']);
                    $copy['site_id'] = $siteId;
                    $copy['created_at'] = now();
                    $copy['updated_at'] = now();

                    DB::table('dashed__custom_settings')->insert(array_intersect_key($copy, array_flip($columns)));
                }
            }
        }

        // De instellingen zijn gecachet per site en taal.
        foreach ($siteIds as $siteId) {
            \Dashed\DashedCore\Models\Customsetting::flushFor($siteId, null);
        }
    }

    public function down(): void
    {
        // Gekopieerde waarden zijn niet van de eigen waarden te onderscheiden.
    }
};
