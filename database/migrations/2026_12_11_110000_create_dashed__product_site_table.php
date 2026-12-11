<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('dashed__product_site')) {
            Schema::create('dashed__product_site', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('site_id', 191);
                // null = de waarde van het product zelf.
                $table->boolean('public')->nullable();
                $table->decimal('price', 12, 2)->nullable();
                $table->decimal('new_price', 12, 2)->nullable();
                // Voorraad van deze site: stock, total_stock, in_stock en reserved_stock.
                $table->json('stock_data')->nullable();
                $table->timestamps();

                $table->unique(['product_id', 'site_id']);
                $table->index('site_id');
            });
        }

        foreach (['dashed__products', 'dashed__product_groups'] as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'stock_per_site')) {
                Schema::table($name, function (Blueprint $table) {
                    // null = erven (product van groep, groep: uit); true/false = eigen keuze.
                    $table->boolean('stock_per_site')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dashed__product_site');
    }
};
