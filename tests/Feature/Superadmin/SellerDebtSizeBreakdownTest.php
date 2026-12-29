<?php

namespace Tests\Feature\Superadmin;

use App\Models\Konveksi;
use App\Models\Period;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\Stock;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\StockOut;
use App\Models\StockOutItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SellerDebtSizeBreakdownTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Seller::resetSchemaCache();
        ProductVariant::resetSchemaCache();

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

    public function test_seller_debt_size_detail_matches_mutation_sisa_bon(): void
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $warehouse = Warehouse::create(['name' => 'Gudang A', 'code' => 'GDA']);
        $period = Period::create([
            'name' => 'Periode Test',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);
        $konveksi = Konveksi::create(['name' => 'Konveksi Berkah', 'phone' => '08123456789']);

        $seller = Seller::create(['seller_name' => 'Seller Test Size', 'is_active' => true]);

        $product = Product::create([
            'seller_id' => $seller->id,
            'konveksi_id' => $konveksi->id,
            'product_name' => 'Kaos Jersey Anak',
            'sku' => 'GVJS',
            'product_type' => 'single',
        ]);

        // TLK06: Masuk 1, Keluar 1 => 0 pcs, Rp 0
        $varTlk = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'TLK06-2XL',
            'size' => '2xl',
            'color' => 'Kombinasi',
            'price' => 32500,
        ]);
        // GVJS02: Masuk 0, Keluar 4 => -4 pcs, Rp -100.000 (even if stocks.qty = 0!)
        $varGvjs = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'GVJS02-2XL',
            'size' => '2XL',
            'color' => 'Kombinasi',
            'price' => 25000,
        ]);
        // Size M: Masuk 5, Keluar 2 => 3 pcs, Rp 90.000
        $varM = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'GVJS01-M',
            'size' => 'M',
            'color' => 'Hitam',
            'price' => 30000,
        ]);

        Stock::create(['warehouse_id' => $warehouse->id, 'product_variant_id' => $varTlk->id, 'qty' => 0]);
        Stock::create(['warehouse_id' => $warehouse->id, 'product_variant_id' => $varGvjs->id, 'qty' => 0]);
        Stock::create(['warehouse_id' => $warehouse->id, 'product_variant_id' => $varM->id, 'qty' => 3]);

        $stockIn = StockIn::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $user->id,
            'period_id' => $period->id,
            'invoice_number' => 'WHB/IN/TEST/001',
            'date' => '2026-12-10',
        ]);
        StockInItem::create([
            'stock_in_id' => $stockIn->id,
            'product_variant_id' => $varTlk->id,
            'konveksi_id' => $konveksi->id,
            'qty' => 1,
            'price' => 32500,
        ]);
        StockInItem::create([
            'stock_in_id' => $stockIn->id,
            'product_variant_id' => $varM->id,
            'konveksi_id' => $konveksi->id,
            'qty' => 5,
            'price' => 30000,
        ]);

        $stockOut = StockOut::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $user->id,
            'period_id' => $period->id,
            'date' => '2026-12-12',
        ]);
        StockOutItem::create([
            'stock_out_id' => $stockOut->id,
            'product_variant_id' => $varTlk->id,
            'konveksi_id' => $konveksi->id,
            'qty' => 1,
            'price' => 32500,
        ]);
        StockOutItem::create([
            'stock_out_id' => $stockOut->id,
            'product_variant_id' => $varGvjs->id,
            'konveksi_id' => $konveksi->id,
            'qty' => 4,
            'price' => 25000,
        ]);
        StockOutItem::create([
            'stock_out_id' => $stockOut->id,
            'product_variant_id' => $varM->id,
            'konveksi_id' => $konveksi->id,
            'qty' => 2,
            'price' => 30000,
        ]);

        $this->actingAs($user)
            ->get(route('superadmin.finance.seller-debt.show', $seller->getRouteKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Superadmin/Finance/SellerDebt/Show')
                ->missing('sizeBreakdown')
            );

        // Size M: in=5 (150k), out=2 (60k), sisa=3 (90k)
        // Size 2XL: in=1 (32.5k), out=5 (132.5k), sisa=-4 (-100k), physical_stock=0
        // Grand: in=6 (182.5k), out=7 (192.5k), sisa=-1 (-10k)
        $this->actingAs($user)
            ->get(route('superadmin.finance.seller-debt.size-detail', $seller->getRouteKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Superadmin/Finance/SellerDebt/SizeDetail')
                ->where('sizeBreakdownSummary.total_sizes', 2)
                ->where('sizeBreakdownSummary.total_skus', 3)
                ->where('sizeBreakdownSummary.total_in_qty', 6)
                ->where('sizeBreakdownSummary.total_out_qty', 7)
                ->where('sizeBreakdownSummary.total_stock', -1)
                ->where('sizeBreakdownSummary.total_debt', -10000)
                ->where('sizeBreakdown.0.size', 'M')
                ->where('sizeBreakdown.0.total_stock', 3)
                ->where('sizeBreakdown.0.total_debt', 90000)
                ->where('sizeBreakdown.1.size', '2XL')
                ->where('sizeBreakdown.1.in_qty', 1)
                ->where('sizeBreakdown.1.out_qty', 5)
                ->where('sizeBreakdown.1.total_stock', -4)
                ->where('sizeBreakdown.1.total_debt', -100000)
                ->where('sizeBreakdown.1.physical_stock', 0)
            );

        $this->actingAs($user)
            ->getJson(route('superadmin.finance.seller-debt.size-variant-transactions', [
                'seller' => $seller->getRouteKey(),
                'variant_id' => $varGvjs->id,
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'stock_ins')
            ->assertJsonCount(1, 'stock_outs')
            ->assertJsonPath('stock_outs.0.qty', 4)
            ->assertJsonPath('stock_outs.0.edit_url', "/superadmin/warehouse/stock-out/{$stockOut->id}/edit");
    }
}
