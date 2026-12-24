<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products') || ! Schema::hasColumn('products', 'product_type')) {
            return;
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `products` MODIFY `product_type` VARCHAR(50) NOT NULL DEFAULT 'single'");
        }
    }

    public function down(): void
    {
        // Intentionally left non-destructive to avoid truncating 'single'/'bundle' values.
    }
};
