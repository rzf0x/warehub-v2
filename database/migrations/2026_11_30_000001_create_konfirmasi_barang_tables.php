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
        if (! Schema::hasTable('konfirmasi_barang')) {
            Schema::create('konfirmasi_barang', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->date('tanggal')->index();
                $table->foreignId('period_id')->nullable()->constrained('periods')->nullOnDelete();
                $table->string('periode');
                $table->foreignId('seller_id')->nullable()->constrained('sellers')->nullOnDelete();
                $table->string('nama_seller');
                $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
                $table->string('toko_seller');
                $table->foreignId('stock_out_id')->nullable()->constrained('stock_outs')->nullOnDelete();
                $table->string('barang_awal');
                $table->string('size_awal', 50)->nullable();
                $table->unsignedInteger('total_qty')->default(0);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('konfirmasi_barang_items')) {
            Schema::create('konfirmasi_barang_items', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('konfirmasi_barang_id')
                    ->constrained('konfirmasi_barang')
                    ->cascadeOnDelete();
                $table->string('barang_konfirmasi');
                $table->string('size', 50)->nullable();
                $table->unsignedInteger('qty')->default(1);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('konfirmasi_barang_items');
        Schema::dropIfExists('konfirmasi_barang');
    }
};
