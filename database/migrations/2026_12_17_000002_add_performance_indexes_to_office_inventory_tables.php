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
        if (Schema::hasTable('office_assets')) {
            Schema::table('office_assets', function (Blueprint $table) {
                if (! Schema::hasIndex('office_assets', 'oa_active_avail_idx')) {
                    $table->index(['is_active', 'available_qty'], 'oa_active_avail_idx');
                }
                if (! Schema::hasIndex('office_assets', 'oa_cat_cond_idx')) {
                    $table->index(['category', 'condition'], 'oa_cat_cond_idx');
                }
                if (! Schema::hasIndex('office_assets', 'oa_borrowed_damaged_idx')) {
                    $table->index(['borrowed_qty', 'damaged_lost_qty'], 'oa_borrowed_damaged_idx');
                }
            });
        }

        if (Schema::hasTable('office_asset_loans')) {
            Schema::table('office_asset_loans', function (Blueprint $table) {
                if (! Schema::hasIndex('office_asset_loans', 'oal_asset_status_idx')) {
                    $table->index(['office_asset_id', 'status'], 'oal_asset_status_idx');
                }
                if (! Schema::hasIndex('office_asset_loans', 'oal_seller_status_idx')) {
                    $table->index(['seller_id', 'status'], 'oal_seller_status_idx');
                }
                if (! Schema::hasIndex('office_asset_loans', 'oal_status_due_idx')) {
                    $table->index(['status', 'due_date'], 'oal_status_due_idx');
                }
                if (! Schema::hasIndex('office_asset_loans', 'oal_status_borrow_id_idx')) {
                    $table->index(['status', 'borrow_date', 'id'], 'oal_status_borrow_id_idx');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('office_asset_loans')) {
            Schema::table('office_asset_loans', function (Blueprint $table) {
                if (Schema::hasIndex('office_asset_loans', 'oal_asset_status_idx')) {
                    $table->dropIndex('oal_asset_status_idx');
                }
                if (Schema::hasIndex('office_asset_loans', 'oal_seller_status_idx')) {
                    $table->dropIndex('oal_seller_status_idx');
                }
                if (Schema::hasIndex('office_asset_loans', 'oal_status_due_idx')) {
                    $table->dropIndex('oal_status_due_idx');
                }
                if (Schema::hasIndex('office_asset_loans', 'oal_status_borrow_id_idx')) {
                    $table->dropIndex('oal_status_borrow_id_idx');
                }
            });
        }

        if (Schema::hasTable('office_assets')) {
            Schema::table('office_assets', function (Blueprint $table) {
                if (Schema::hasIndex('office_assets', 'oa_active_avail_idx')) {
                    $table->dropIndex('oa_active_avail_idx');
                }
                if (Schema::hasIndex('office_assets', 'oa_cat_cond_idx')) {
                    $table->dropIndex('oa_cat_cond_idx');
                }
                if (Schema::hasIndex('office_assets', 'oa_borrowed_damaged_idx')) {
                    $table->dropIndex('oa_borrowed_damaged_idx');
                }
            });
        }
    }
};
