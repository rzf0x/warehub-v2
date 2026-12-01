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
        if (Schema::hasTable('konfirmasi_barang')) {
            Schema::table('konfirmasi_barang', function (Blueprint $table) {
                if (! Schema::hasColumn('konfirmasi_barang', 'barang_awal_variant_id')) {
                    $table->unsignedBigInteger('barang_awal_variant_id')->nullable()->after('size_awal')->index();
                }
                if (! Schema::hasColumn('konfirmasi_barang', 'hpp_awal')) {
                    $table->decimal('hpp_awal', 15, 2)->default(0)->after('barang_awal_variant_id');
                }
                if (! Schema::hasColumn('konfirmasi_barang', 'total_hpp_awal')) {
                    $table->decimal('total_hpp_awal', 15, 2)->default(0)->after('hpp_awal');
                }
                if (! Schema::hasColumn('konfirmasi_barang', 'total_hpp_konfirmasi')) {
                    $table->decimal('total_hpp_konfirmasi', 15, 2)->default(0)->after('total_hpp_awal');
                }
                if (! Schema::hasColumn('konfirmasi_barang', 'selisih_profit')) {
                    $table->decimal('selisih_profit', 15, 2)->default(0)->after('total_hpp_konfirmasi');
                }
                if (! Schema::hasColumn('konfirmasi_barang', 'status')) {
                    $table->string('status', 30)->default('draft')->after('selisih_profit')->index();
                }
                if (! Schema::hasColumn('konfirmasi_barang', 'applied_at')) {
                    $table->timestamp('applied_at')->nullable()->after('status');
                }
                if (! Schema::hasColumn('konfirmasi_barang', 'applied_stock_out_id')) {
                    $table->unsignedBigInteger('applied_stock_out_id')->nullable()->after('applied_at')->index();
                }
            });
        }

        if (Schema::hasTable('konfirmasi_barang_items')) {
            Schema::table('konfirmasi_barang_items', function (Blueprint $table) {
                if (! Schema::hasColumn('konfirmasi_barang_items', 'product_variant_id')) {
                    $table->unsignedBigInteger('product_variant_id')->nullable()->after('konfirmasi_barang_id')->index();
                }
                if (! Schema::hasColumn('konfirmasi_barang_items', 'hpp')) {
                    $table->decimal('hpp', 15, 2)->default(0)->after('qty');
                }
                if (! Schema::hasColumn('konfirmasi_barang_items', 'subtotal_hpp')) {
                    $table->decimal('subtotal_hpp', 15, 2)->default(0)->after('hpp');
                }
            });
        }

        if (Schema::hasTable('stock_out_items')) {
            Schema::table('stock_out_items', function (Blueprint $table) {
                if (! Schema::hasColumn('stock_out_items', 'konfirmasi_barang_id')) {
                    $table->uuid('konfirmasi_barang_id')->nullable()->after('konveksi_id')->index();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('stock_out_items') && Schema::hasColumn('stock_out_items', 'konfirmasi_barang_id')) {
            Schema::table('stock_out_items', function (Blueprint $table) {
                $table->dropColumn('konfirmasi_barang_id');
            });
        }

        if (Schema::hasTable('konfirmasi_barang_items')) {
            Schema::table('konfirmasi_barang_items', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['product_variant_id', 'hpp', 'subtotal_hpp'],
                    fn ($col) => Schema::hasColumn('konfirmasi_barang_items', $col)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('konfirmasi_barang')) {
            Schema::table('konfirmasi_barang', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    [
                        'barang_awal_variant_id',
                        'hpp_awal',
                        'total_hpp_awal',
                        'total_hpp_konfirmasi',
                        'selisih_profit',
                        'status',
                        'applied_at',
                        'applied_stock_out_id',
                    ],
                    fn ($col) => Schema::hasColumn('konfirmasi_barang', $col)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
