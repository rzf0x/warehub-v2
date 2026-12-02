<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_outs') && !Schema::hasColumn('stock_outs', 'gmv_ads')) {
            Schema::table('stock_outs', function (Blueprint $table) {
                $table->decimal('gmv_ads', 15, 2)->default(0)->after('bruto');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_outs') && Schema::hasColumn('stock_outs', 'gmv_ads')) {
            Schema::table('stock_outs', function (Blueprint $table) {
                $table->dropColumn('gmv_ads');
            });
        }
    }
};
