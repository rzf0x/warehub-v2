<?php

namespace Tests\Feature\Superadmin;

use App\Models\OfficeAsset;
use App\Models\OfficeAssetLoan;
use App\Models\Seller;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfficeInventoryLoanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        OfficeAsset::resetSchemaCache();
        OfficeAssetLoan::resetSchemaCache();

        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);

        foreach ($files as $file) {
            if (basename($file) === '2026_01_01_000031_add_prices_to_variant_template_items_table.php') {
                continue;
            }

            $migration = require $file;
            if ($migration instanceof Migration) {
                $migration->up();
            }
        }
    }

    public function test_office_asset_lifecycle_loan_partial_return_problem_restore_and_pdf(): void
    {
        $admin = $this->createAdminUser(['name' => 'Admin Kantor']);
        $seller = Seller::create([
            'seller_name' => 'Mitra Studio Satu',
            'phone' => '081234567890',
        ]);

        // 1. Create Office Asset (5 units @ 8.000.000)
        $createRes = $this->actingAs($admin)->post(route('superadmin.office-inventory.assets.store'), [
            'asset_code' => '', // should auto-generate INV-0001
            'name' => 'iPhone 13 Live Streaming',
            'category' => 'HP / Gadget',
            'brand_model' => 'Apple iPhone 13 128GB',
            'serial_number' => 'SN-IP13-001',
            'total_qty' => 5,
            'purchase_price' => 8000000,
            'condition' => 'baik',
            'location' => 'Lemari Studio Lt. 2',
            'note' => 'Lengkap charger original',
        ]);

        $createRes->assertRedirect();

        $asset = OfficeAsset::firstOrFail();
        $this->assertSame('INV-0001', $asset->asset_code);
        $this->assertSame(5, $asset->total_qty);
        $this->assertSame(5, $asset->available_qty);
        $this->assertSame(0, $asset->borrowed_qty);

        // 2. Reject borrowing more than available stock (6 > 5)
        $overLoanRes = $this->actingAs($admin)->post(route('superadmin.office-inventory.loans.store'), [
            'office_asset_id' => $asset->id,
            'seller_id' => $seller->id,
            'qty' => 6,
            'borrow_date' => '2026-12-10',
            'condition_out' => 'baik',
        ]);
        $overLoanRes->assertSessionHasErrors('qty');

        // 3. Valid Loan: Seller borrows 3 units (due yesterday -> overdue!)
        $loanRes = $this->actingAs($admin)->post(route('superadmin.office-inventory.loans.store'), [
            'office_asset_id' => $asset->id,
            'seller_id' => $seller->id,
            'borrower_pic' => 'Rudi Live Host',
            'borrower_phone' => '081299998888',
            'qty' => 3,
            'borrow_date' => '2026-12-01',
            'due_date' => '2026-12-10',
            'condition_out' => 'baik',
            'purpose' => 'Live TikTok Shop Mitra',
        ]);
        $loanRes->assertRedirect();

        $asset->refresh();
        $this->assertSame(2, $asset->available_qty);
        $this->assertSame(3, $asset->borrowed_qty);

        $loan = OfficeAssetLoan::firstOrFail();
        $this->assertSame('borrowed', $loan->status);
        $this->assertTrue($loan->isOverdue());

        // Cannot delete asset while actively borrowed
        $this->actingAs($admin)
            ->delete(route('superadmin.office-inventory.assets.destroy', $asset->uuid))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('office_assets', ['id' => $asset->id]);

        // 4. Verify Assets Index search by borrower seller name & Loans Index paginated props
        $assetsRes = $this->actingAs($admin)->get(route('superadmin.office-inventory.assets.index', [
            'search' => 'Mitra Studio Satu',
        ]));
        $assetsRes->assertOk();
        $assetsRes->assertInertia(fn (Assert $page) => $page
            ->component('Superadmin/OfficeInventory/AssetsIndex')
            ->where('metrics.total_units', 5)
            ->where('metrics.available_units', 2)
            ->where('metrics.borrowed_units', 3)
            ->where('assets.total', 1)
            ->where('assets.data.0.asset_code', 'INV-0001')
        );

        // Verify Loans Index page & Per-Seller Holdings ("Siapa Pegang Apa")
        $indexRes = $this->actingAs($admin)->get(route('superadmin.office-inventory.loans.index'));
        $indexRes->assertOk();
        $indexRes->assertInertia(fn (Assert $page) => $page
            ->component('Superadmin/OfficeInventory/LoansIndex')
            ->where('metrics.active_borrowed_units', 3)
            ->where('metrics.active_borrower_sellers', 1)
            ->where('metrics.overdue_loans', 1)
            ->where('metrics.active_asset_value', 24000000)
            ->where('sellerHoldings.0.seller_id', $seller->id)
            ->where('sellerHoldings.0.total_held_units', 3)
            ->where('loans.total', 1)
            ->where('loans.data.0.is_overdue', true)
        );

        // 5. Partial Return: Seller returns 2 units in 'baik' condition
        $partialRes = $this->actingAs($admin)->post(
            route('superadmin.office-inventory.loans.return', $loan->uuid),
            [
                'return_qty' => 2,
                'return_date' => '2026-12-15',
                'condition_in' => 'baik',
                'return_note' => '2 unit kembali mulus',
            ]
        );
        $partialRes->assertRedirect();

        $loan->refresh();
        $asset->refresh();
        $this->assertSame('partial_returned', $loan->status);
        $this->assertSame(2, $loan->returned_qty);
        $this->assertSame(1, $loan->remainingQty());
        $this->assertSame(4, $asset->available_qty);
        $this->assertSame(1, $asset->borrowed_qty);

        // 6. Final Return: Remaining 1 unit comes back 'rusak_berat'
        $finalRes = $this->actingAs($admin)->post(
            route('superadmin.office-inventory.loans.return', $loan->uuid),
            [
                'return_qty' => 1,
                'return_date' => '2026-12-17',
                'condition_in' => 'rusak_berat',
                'return_note' => 'LCD pecah sedang diservis',
            ]
        );
        $finalRes->assertRedirect();

        $loan->refresh();
        $asset->refresh();
        $this->assertSame('problem', $loan->status);
        $this->assertSame(3, $loan->returned_qty);
        $this->assertSame(0, $asset->borrowed_qty);
        $this->assertSame(4, $asset->available_qty);
        $this->assertSame(1, $asset->damaged_lost_qty);

        // 7. Restore repaired unit back to office available stock
        $restoreRes = $this->actingAs($admin)->post(
            route('superadmin.office-inventory.assets.restore-damaged', $asset->uuid),
            ['restore_qty' => 1]
        );
        $restoreRes->assertRedirect();

        $asset->refresh();
        $this->assertSame(5, $asset->available_qty);
        $this->assertSame(0, $asset->damaged_lost_qty);

        // 8. Stream Berita Acara PDF
        $pdfRes = $this->actingAs($admin)->get(
            route('superadmin.office-inventory.loans.pdf', $loan->uuid)
        );
        $pdfRes->assertOk();

        // 9. Strict check: ZERO duplicate SQL queries on both /loans and /assets (even when handed_by == received_by == 1)
        $anotherLoan = OfficeAssetLoan::create([
            'loan_code' => 'BA-INV-202612-0099',
            'office_asset_id' => $asset->id,
            'seller_id' => $seller->id,
            'qty' => 1,
            'returned_qty' => 0,
            'borrow_date' => '2026-12-16',
            'status' => 'borrowed',
            'condition_out' => 'baik',
            'handed_by' => $admin->id,
            'received_by' => $admin->id,
        ]);
        $this->assertNotNull($anotherLoan->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('superadmin.office-inventory.loans.index'))->assertOk();
        $loanQueries = array_map(
            fn (array $q) => $q['query'].'|'.json_encode($q['bindings']),
            DB::getQueryLog()
        );
        $this->assertSame(
            count($loanQueries),
            count(array_unique($loanQueries)),
            'Expected 0 duplicate SQL queries on /office-inventory/loans, got: '.implode("\n", $loanQueries)
        );

        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('superadmin.office-inventory.assets.index'))->assertOk();
        $assetQueries = array_map(
            fn (array $q) => $q['query'].'|'.json_encode($q['bindings']),
            DB::getQueryLog()
        );
        $this->assertSame(
            count($assetQueries),
            count(array_unique($assetQueries)),
            'Expected 0 duplicate SQL queries on /office-inventory/assets, got: '.implode("\n", $assetQueries)
        );
        DB::disableQueryLog();
    }

    public function test_seller_role_cannot_access_office_inventory_routes(): void
    {
        $sellerUser = $this->createUserWithRole('seller');

        $this->actingAs($sellerUser)
            ->get(route('superadmin.office-inventory.assets.index'))
            ->assertForbidden();

        $this->actingAs($sellerUser)
            ->get(route('superadmin.office-inventory.loans.index'))
            ->assertForbidden();
    }
}
