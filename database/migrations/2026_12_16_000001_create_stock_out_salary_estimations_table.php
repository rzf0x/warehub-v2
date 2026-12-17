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
        if (! Schema::hasTable('stock_out_salary_estimations')) {
            Schema::create('stock_out_salary_estimations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('period_id')->constrained('periods')->cascadeOnDelete();
                $table->foreignId('seller_id')->nullable()->constrained('sellers')->nullOnDelete();
                $table->string('seller_key', 64);
                $table->decimal('ads_expense', 15, 2)->default(0);
                $table->decimal('operational_atk_expense', 15, 2)->default(0);
                $table->decimal('assistant_percent', 6, 3)->default(0);
                $table->string('note', 255)->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['period_id', 'seller_key'], 'so_salary_est_period_seller_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_out_salary_estimations');
    }
};
