<?php

namespace Tests\Feature\Superadmin;

use App\Models\Konveksi;
use App\Models\Period;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\StockOut;
use App\Models\StockOutItem;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Migrations\Migration;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WarehouseKonveksiDebtTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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

    private function seedFixtures(): array
    {
        $user = User::factory()->create();
        $warehouse = Warehouse::create(['name' => 'Gudang Bandung', 'location' => 'Bandung']);
        $period = Period::create([
            'name' => 'Desember 2026',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'is_public' => true,
        ]);

        $konveksiA = Konveksi::create(['name' => 'Konveksi Maju', 'phone' => '08123456789']);
        $konveksiB = Konveksi::create(['name' => 'Konveksi Sejahtera', 'phone' => '08987654321']);

        $sellerUserA = User::factory()->create(['email' => 'alpha@example.com']);
        $sellerA = Seller::create(['user_id' => $sellerUserA->id, 'seller_name' => 'Mitra Alpha']);

        $sellerUserB = User::factory()->create(['email' => 'beta@example.com']);
        $sellerB = Seller::create(['user_id' => $sellerUserB->id, 'seller_name' => 'Mitra Beta']);

        $storeA = Store::create(['seller_id' => $sellerA->id, 'store_name' => 'Toko Alpha']);

        $productA = Product::create([
            'seller_id' => $sellerA->id,
            'konveksi_id' => $konveksiA->id,
            'product_name' => 'Kaos Polos A',
            'sku' => 'KPA',
            'product_type' => 'single',
        ]);

        $variantA = ProductVariant::create([
            'product_id' => $productA->id,
            'sku' => 'KPA-L',
            'size' => 'L',
            'color' => 'Hitam',
            'price' => 30000,
            'selling_price' => 60000,
        ]);

        $productB = Product::create([
            'seller_id' => $sellerB->id,
            'konveksi_id' => $konveksiB->id,
            'product_name' => 'Hoodie B',
            'sku' => 'HDB',
            'product_type' => 'single',
        ]);

        $variantB = ProductVariant::create([
            'product_id' => $productB->id,
            'sku' => 'HDB-XL',
            'size' => 'XL',
            'color' => 'Navy',
            'price' => 50000,
            'selling_price' => 100000,
        ]);

        // Stock In:
        // - Seller A / Konveksi A: 10 * 30.000 = 300.000 (price 0 -> fallback to pv.price = 30.000, konveksi_id null -> fallback to product.konveksi_id)
        // - Seller B / Konveksi B: 4 * 50.000 = 200.000
        $stockIn = StockIn::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $user->id,
            'period_id' => $period->id,
            'invoice_number' => 'SI-001',
            'date' => '2026-12-01',
        ]);

        StockInItem::create([
            'stock_in_id' => $stockIn->id,
            'product_variant_id' => $variantA->id,
            'konveksi_id' => null,
            'qty' => 10,
            'price' => 0,
        ]);

        StockInItem::create([
            'stock_in_id' => $stockIn->id,
            'product_variant_id' => $variantB->id,
            'konveksi_id' => $konveksiB->id,
            'qty' => 4,
            'price' => 50000,
        ]);

        // Stock Out:
        // - Seller A / Konveksi A: 2 * 30.000 = 60.000 -> Net Seller A = 240.000, Net Konveksi A = 240.000
        // - Seller B / Konveksi B: 4 * 50.000 = 200.000 -> Net Seller B = 0, Net Konveksi B = 0
        $stockOut = StockOut::create([
            'warehouse_id' => $warehouse->id,
            'store_id' => $storeA->id,
            'user_id' => $user->id,
            'period_id' => $period->id,
            'date' => '2026-12-02',
        ]);

        StockOutItem::create([
            'stock_out_id' => $stockOut->id,
            'product_variant_id' => $variantA->id,
            'konveksi_id' => null,
            'qty' => 2,
            'price' => 30000,
            'selling_price' => 60000,
        ]);

        StockOutItem::create([
            'stock_out_id' => $stockOut->id,
            'product_variant_id' => $variantB->id,
            'konveksi_id' => $konveksiB->id,
            'qty' => 4,
            'price' => 50000,
            'selling_price' => 100000,
        ]);

        return compact('user', 'konveksiA', 'konveksiB', 'sellerA', 'sellerB');
    }

    public function test_index_renders_seller_ranking_and_konveksi_hpp_summary(): void
    {
        $f = $this->seedFixtures();

        $response = $this->actingAs($f['user'])
            ->get('/superadmin/finance/hutang-konveksi');

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Superadmin/Finance/HutangKonveksi/Index')
                ->where('stats.total_piutang', 240000)
                ->where('stats.active_sellers_count', 1)
                ->where('stats.total_sellers_count', 2)
                ->where('stats.active_konveksi_count', 1)
                ->has('sellerRanking', 2)
                ->where('sellerRanking.0.seller_name', 'Mitra Alpha')
                ->where('sellerRanking.0.email', 'alpha@example.com')
                ->where('sellerRanking.0.total_debt', 240000)
                ->where('sellerRanking.1.seller_name', 'Mitra Beta')
                ->where('sellerRanking.1.total_debt', 0)
                ->has('konveksiSummary', 2)
                ->where('konveksiSummary.0.name', 'Konveksi Maju')
                ->where('konveksiSummary.0.total_debt', 240000)
                ->where('konveksiSummary.1.name', 'Konveksi Sejahtera')
                ->where('konveksiSummary.1.total_debt', 0)
            );
    }

    public function test_show_renders_konveksi_detail_with_seller_breakdown_and_transactions(): void
    {
        $f = $this->seedFixtures();

        $response = $this->actingAs($f['user'])
            ->get('/superadmin/finance/hutang-konveksi/' . $f['konveksiA']->id);

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Superadmin/Finance/HutangKonveksi/Show')
                ->where('konveksi.name', 'Konveksi Maju')
                ->where('stats.total_in_qty', 10)
                ->where('stats.total_in_value', 300000)
                ->where('stats.total_out_qty', 2)
                ->where('stats.total_out_value', 60000)
                ->where('stats.sisa_qty', 8)
                ->where('stats.net_debt', 240000)
                ->where('stats.active_sellers_count', 1)
                ->has('sellerBreakdown', 1)
                ->where('sellerBreakdown.0.seller_name', 'Mitra Alpha')
                ->where('sellerBreakdown.0.total_debt', 240000)
                ->has('stockInItems.data', 1)
                ->has('stockOutItems.data', 1)
            );
    }
}
