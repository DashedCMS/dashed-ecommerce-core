<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('dashed__product_feed_data') || Schema::hasColumn('dashed__product_feed_data', 'site_id')) {
            return;
        }

        Schema::table('dashed__product_feed_data', function (Blueprint $table) {
            // '' = de feedregel van het product zelf; gevuld = de variant voor die site.
            $table->string('site_id', 191)->default('');
        });

        Schema::table('dashed__product_feed_data', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'locale']);
            $table->unique(['product_id', 'locale', 'site_id'], 'product_feed_data_product_locale_site_unique');
        });
    }

    public function down(): void
    {
    }
};
