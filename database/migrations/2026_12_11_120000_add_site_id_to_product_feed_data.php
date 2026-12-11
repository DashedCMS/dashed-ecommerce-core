<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    private const TABLE = 'dashed__product_feed_data';

    private const OLD_UNIQUE = 'dashed__product_feed_data_product_id_locale_unique';

    private const NEW_UNIQUE = 'product_feed_data_product_locale_site_unique';

    /**
     * Not atomic on MySQL (DDL commits implicitly), so every step checks its own
     * state and a failed run can simply be repeated. The new unique index goes in
     * before the old one is dropped: the foreign key on product_id needs an index
     * that starts with product_id at all times.
     */
    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if (! Schema::hasColumn(self::TABLE, 'site_id')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                // '' = de feedregel van het product zelf; gevuld = de variant voor die site.
                $table->string('site_id', 191)->default('');
            });
        }

        if (! Schema::hasIndex(self::TABLE, self::NEW_UNIQUE)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unique(['product_id', 'locale', 'site_id'], self::NEW_UNIQUE);
            });
        }

        if (Schema::hasIndex(self::TABLE, self::OLD_UNIQUE)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropUnique(self::OLD_UNIQUE);
            });
        }
    }

    public function down(): void
    {
    }
};
