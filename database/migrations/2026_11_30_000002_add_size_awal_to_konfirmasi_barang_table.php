<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('konfirmasi_barang') && ! Schema::hasColumn('konfirmasi_barang', 'size_awal')) {
            Schema::table('konfirmasi_barang', function (Blueprint $table) {
                $table->string('size_awal', 50)->nullable()->after('barang_awal');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('konfirmasi_barang') && Schema::hasColumn('konfirmasi_barang', 'size_awal')) {
            Schema::table('konfirmasi_barang', function (Blueprint $table) {
                $table->dropColumn('size_awal');
            });
        }
    }
};
