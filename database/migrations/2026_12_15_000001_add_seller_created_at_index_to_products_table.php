<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'products_seller_id_created_at_index';

    public function up(): void
    {
        if (! Schema::hasTable('products') || Schema::hasIndex('products', self::INDEX)) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            // Speeds up "WHERE seller_id = ? ORDER BY created_at DESC" (Produk Per Seller & seller catalog)
            $table->index(['seller_id', 'created_at'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('products') || ! Schema::hasIndex('products', self::INDEX)) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }
};
