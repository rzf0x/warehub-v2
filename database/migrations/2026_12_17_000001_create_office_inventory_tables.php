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
        if (! Schema::hasTable('office_assets')) {
            Schema::create('office_assets', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('asset_code', 50)->unique();
                $table->string('name');
                $table->string('category', 100)->default('Lainnya')->index();
                $table->string('brand_model', 150)->nullable();
                $table->string('serial_number', 150)->nullable();
                $table->unsignedInteger('total_qty')->default(1);
                $table->unsignedInteger('available_qty')->default(1);
                $table->unsignedInteger('borrowed_qty')->default(0);
                $table->unsignedInteger('damaged_lost_qty')->default(0);
                $table->decimal('purchase_price', 15, 2)->default(0);
                $table->string('condition', 30)->default('baik');
                $table->string('location', 150)->nullable();
                $table->string('photo_path')->nullable();
                $table->text('note')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('office_asset_loans')) {
            Schema::create('office_asset_loans', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('loan_code', 60)->unique();
                $table->foreignId('office_asset_id')->constrained('office_assets')->cascadeOnDelete();
                $table->foreignId('seller_id')->constrained('sellers')->cascadeOnDelete();
                $table->string('borrower_pic', 150)->nullable();
                $table->string('borrower_phone', 50)->nullable();
                $table->unsignedInteger('qty')->default(1);
                $table->unsignedInteger('returned_qty')->default(0);
                $table->date('borrow_date')->index();
                $table->date('due_date')->nullable()->index();
                $table->date('return_date')->nullable();
                $table->string('status', 30)->default('borrowed')->index();
                $table->string('condition_out', 30)->default('baik');
                $table->string('condition_in', 30)->nullable();
                $table->string('purpose', 255)->nullable();
                $table->string('handover_photo_path')->nullable();
                $table->string('return_photo_path')->nullable();
                $table->text('note')->nullable();
                $table->text('return_note')->nullable();
                $table->foreignId('handed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('office_asset_loans');
        Schema::dropIfExists('office_assets');
    }
};
