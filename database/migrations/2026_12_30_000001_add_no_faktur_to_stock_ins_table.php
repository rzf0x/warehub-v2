<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_ins') && ! Schema::hasColumn('stock_ins', 'no_faktur')) {
            Schema::table('stock_ins', function (Blueprint $table) {
                $table->string('no_faktur', 100)->nullable()->default(null)->after('invoice_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_ins') && Schema::hasColumn('stock_ins', 'no_faktur')) {
            Schema::table('stock_ins', function (Blueprint $table) {
                $table->dropColumn('no_faktur');
            });
        }
    }
};
