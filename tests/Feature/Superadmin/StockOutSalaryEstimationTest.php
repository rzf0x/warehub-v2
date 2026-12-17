<?php

namespace Tests\Feature\Superadmin;

use App\Models\Konveksi;
use App\Models\Period;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\StockOut;
use App\Models\StockOutItem;
use App\Models\StockOutSalaryEstimation;
use App\Models\Store;
use App\Models\Warehouse;
use Illuminate\Database\Migrations\Migration;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockOutSalaryEstimationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        StockOutSalaryEstimation::resetSchemaCache();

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

    public function test_salary_estimation_defaults_to_latest_active_period_and_calculates_assistant_salary_from_omset_penarikan(): void
    {
        $admin = $this->createAdminUser(['name' => 'Admin Finance']);
        $warehouse = Warehouse::create(['name' => 'Gudang Pusat', 'location' => 'Bandung']);
        $konveksi = Konveksi::create(['name' => 'Konveksi AA']);

        $oldActivePeriod = Period::create([
            'name' => 'Periode Oktober',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'is_public' => true,
        ]);

        $latestActivePeriod = Period::create([
            'name' => 'Periode Desember',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'is_public' => true,
        ]);

        $inactiveNewerPeriod = Period::create([
            'name' => 'Draft Januari',
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
            'is_public' => false,
        ]);

        $mitraA = Seller::create(['seller_name' => 'Mitra Alpha']);
        $mitraB = Seller::create(['seller_name' => 'Mitra Beta']);

        $storeShopeeA = Store::create([
            'seller_id' => $mitraA->id,
            'store_name' => 'Alpha Shopee',
            'marketplace' => 'shopee',
        ]);
        $storeTiktokA = Store::create([
            'seller_id' => $mitraA->id,
            'store_name' => 'Alpha TikTok',
            'marketplace' => 'tiktok',
        ]);

        $prodA = Product::create([
            'seller_id' => $mitraA->id,
            'konveksi_id' => $konveksi->id,
            'product_name' => 'Kemeja Alpha',
            'sku' => 'KMA',
            'product_type' => 'single',
        ]);
        $varA = ProductVariant::create([
            'product_id' => $prodA->id,
            'sku' => 'KMA-L',
            'size' => 'L',
            'color' => 'Hitam',
            'price' => 50000,
            'selling_price' => 100000,
        ]);

        $prodB = Product::create([
            'seller_id' => $mitraB->id,
            'konveksi_id' => $konveksi->id,
            'product_name' => 'Celana Beta',
            'sku' => 'CLB',
            'product_type' => 'single',
        ]);
        $varB = ProductVariant::create([
            'product_id' => $prodB->id,
            'sku' => 'CLB-XL',
            'size' => 'XL',
            'color' => 'Navy',
            'price' => 60000,
            'selling_price' => 120000,
        ]);

        // Old period transaction (should NOT be included in default active period view)
        $soOld = StockOut::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $admin->id,
            'store_id' => $storeShopeeA->id,
            'period_id' => $oldActivePeriod->id,
            'date' => '2026-10-15',
            'total_selling_price' => 500000,
            'bruto' => 600000,
            'gmv_ads' => 50000,
        ]);
        StockOutItem::create([
            'stock_out_id' => $soOld->id,
            'product_variant_id' => $varA->id,
            'qty' => 5,
            'price' => 50000,
            'selling_price' => 100000,
        ]);

        // Inactive newer period transaction (should NOT be default either)
        StockOut::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $admin->id,
            'store_id' => $storeShopeeA->id,
            'period_id' => $inactiveNewerPeriod->id,
            'date' => '2027-01-05',
            'total_selling_price' => 200000,
            'bruto' => 220000,
            'gmv_ads' => 0,
        ]);

        // Latest active period: Mitra A has 2 stores (Shopee + TikTok)
        // Store 1 (Shopee): Qty 10, HPP 500.000, Bruto 1.200.000, GMV 100.000, Penghasilan Bersih 1.000.000 => Untung Kotor 500.000
        $soA1 = StockOut::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $admin->id,
            'store_id' => $storeShopeeA->id,
            'period_id' => $latestActivePeriod->id,
            'date' => '2026-12-10',
            'total_selling_price' => 1000000,
            'bruto' => 1200000,
            'gmv_ads' => 100000,
        ]);
        StockOutItem::create([
            'stock_out_id' => $soA1->id,
            'product_variant_id' => $varA->id,
            'qty' => 10,
            'price' => 50000,
            'selling_price' => 100000,
        ]);

        // Store 2 (TikTok): Qty 20, HPP 1.000.000, Bruto 2.500.000, GMV 200.000, Penghasilan Bersih 2.000.000 => Untung Kotor 1.000.000
        $soA2 = StockOut::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $admin->id,
            'store_id' => $storeTiktokA->id,
            'period_id' => $latestActivePeriod->id,
            'date' => '2026-12-12',
            'total_selling_price' => 2000000,
            'bruto' => 2500000,
            'gmv_ads' => 200000,
        ]);
        StockOutItem::create([
            'stock_out_id' => $soA2->id,
            'product_variant_id' => $varA->id,
            'qty' => 20,
            'price' => 50000,
            'selling_price' => 100000,
        ]);
        // Total Mitra A:
        // Omset Penarikan (Penghasilan Bersih) = 3.000.000
        // HPP = 1.500.000
        // Est. Untung Kotor = 1.500.000

        // Direct sale without store for Mitra B (fallback seller from item):
        // Qty 5, HPP 300.000, Bruto 600.000, Penghasilan Bersih 500.000 => Untung Kotor 200.000
        $soB = StockOut::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $admin->id,
            'store_id' => null,
            'period_id' => $latestActivePeriod->id,
            'date' => '2026-12-14',
            'total_selling_price' => 500000,
            'bruto' => 600000,
            'gmv_ads' => 0,
        ]);
        StockOutItem::create([
            'stock_out_id' => $soB->id,
            'product_variant_id' => $varB->id,
            'qty' => 5,
            'price' => 60000,
            'selling_price' => 100000,
        ]);

        // 1. Default GET loads latest active period ($latestActivePeriod)
        $res = $this->actingAs($admin)
            ->get(route('superadmin.warehouse.stock-out.estimasi-gaji'));

        $res->assertOk();
        $res->assertInertia(fn (Assert $page) => $page
            ->component('Superadmin/Warehouse/StockOut/StockOutSalaryEstimation')
            ->where('filters.period_id', (string) $latestActivePeriod->id)
            ->where('metrics.total_mitra', 2)
            ->where('metrics.total_transactions', 3)
            ->where('metrics.total_qty', 35)
            ->where('metrics.total_hpp', 1800000)
            ->where('metrics.penghasilan_bersih', 3500000)
            ->where('metrics.est_untung_kotor', 1700000)
            ->where('metrics.est_profit_bersih', 1700000)
        );

        // 2. Save deductions for Mitra A & Mitra B:
        // Mitra A: Omset Penarikan = 3.000.000, Untung Kotor = 1.500.000
        //   - Penggunaan Iklan = 200.000
        //   - ATK Operasional = 50.000
        //   - Asisten = 5% dari Omset Penarikan (3.000.000) = 150.000 (NOT 5% of 1.500.000 = 75.000!)
        //   - Total Pengurang = 200.000 + 50.000 + 150.000 = 400.000
        //   - Est. Profit Bersih Mitra A = 1.500.000 - 400.000 = 1.100.000
        // Mitra B: Omset Penarikan = 500.000, Untung Kotor = 200.000
        //   - Penggunaan Iklan = 0, ATK = 20.000, Asisten = 2% x 500.000 = 10.000
        //   - Est. Profit Bersih Mitra B = 200.000 - 30.000 = 170.000
        $saveRes = $this->actingAs($admin)
            ->post(route('superadmin.warehouse.stock-out.estimasi-gaji.save'), [
                'period_id' => $latestActivePeriod->id,
                'entries' => [
                    [
                        'seller_key' => "seller:{$mitraA->id}",
                        'seller_id' => $mitraA->id,
                        'ads_expense' => 200000,
                        'operational_atk_expense' => 50000,
                        'assistant_percent' => 5,
                        'note' => 'Asisten Budi',
                    ],
                    [
                        'seller_key' => "seller:{$mitraB->id}",
                        'seller_id' => $mitraB->id,
                        'ads_expense' => 0,
                        'operational_atk_expense' => 20000,
                        'assistant_percent' => 2,
                        'note' => 'Asisten Sari',
                    ],
                ],
            ]);

        $saveRes->assertRedirect();
        $this->assertDatabaseHas('stock_out_salary_estimations', [
            'period_id' => $latestActivePeriod->id,
            'seller_id' => $mitraA->id,
            'seller_key' => "seller:{$mitraA->id}",
            'note' => 'Asisten Budi',
        ]);

        // 3. Reload GET and assert calculated values & persistence
        $afterRes = $this->actingAs($admin)
            ->get(route('superadmin.warehouse.stock-out.estimasi-gaji'));

        $afterRes->assertOk();
        $afterRes->assertInertia(fn (Assert $page) => $page
            ->where('mitraSummaries.0.seller_id', $mitraA->id)
            ->where('mitraSummaries.0.penghasilan_bersih', 3000000)
            ->where('mitraSummaries.0.est_untung_kotor', 1500000)
            ->where('mitraSummaries.0.ads_expense', 200000)
            ->where('mitraSummaries.0.operational_atk_expense', 50000)
            ->where('mitraSummaries.0.assistant_percent', 5)
            ->where('mitraSummaries.0.assistant_salary', 150000)
            ->where('mitraSummaries.0.total_deductions', 400000)
            ->where('mitraSummaries.0.est_profit_bersih', 1100000)
            ->where('mitraSummaries.0.is_saved', true)
            ->where('mitraSummaries.1.seller_id', $mitraB->id)
            ->where('mitraSummaries.1.assistant_salary', 10000)
            ->where('mitraSummaries.1.est_profit_bersih', 170000)
            ->where('metrics.total_ads_expense', 200000)
            ->where('metrics.total_atk_expense', 70000)
            ->where('metrics.total_assistant_salary', 160000)
            ->where('metrics.total_deductions', 430000)
            ->where('metrics.est_profit_bersih', 1270000)
        );
    }

    public function test_seller_role_cannot_access_salary_estimation_page(): void
    {
        $sellerUser = $this->createUserWithRole('seller');

        $this->actingAs($sellerUser)
            ->get(route('superadmin.warehouse.stock-out.estimasi-gaji'))
            ->assertForbidden();
    }
}
