<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sellers', 'is_active')) {
            Schema::table('sellers', function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('seller_name')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sellers', 'is_active')) {
            Schema::table('sellers', function (Blueprint $table) {
                $table->dropIndex(['is_active']);
                $table->dropColumn('is_active');
            });
        }
    }
};
