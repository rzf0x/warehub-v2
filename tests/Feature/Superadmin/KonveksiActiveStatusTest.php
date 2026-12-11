<?php

namespace Tests\Feature\Superadmin;

use App\Models\Konveksi;
use App\Models\Period;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Migrations\Migration;
use Tests\TestCase;

class KonveksiActiveStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Konveksi::resetSchemaCache();
        Seller::resetSchemaCache();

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

    public function test_konveksi_management_lists_all_and_toggles_active_status(): void
    {
        $user = User::factory()->create();
        $activeKonveksi = Konveksi::create(['name' => 'AA GYM', 'is_active' => true]);
        $inactiveKonveksi = Konveksi::create(['name' => 'Parlan Lama', 'is_active' => false]);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.konveksis.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Superadmin/Warehouse/Master/KonveksiIndex')
                ->has('konveksis.data', 2)
                ->where('summary.total', 2)
                ->where('summary.active', 1)
                ->where('summary.inactive', 1)
            );

        // Toggle active -> inactive
        $this->actingAs($user)
            ->patch(route('superadmin.warehouse.konveksis.toggle-active', $activeKonveksi->id))
            ->assertRedirect();

        $this->assertFalse((bool) $activeKonveksi->fresh()->is_active);

        // Toggle inactive -> active
        $this->actingAs($user)
            ->patch(route('superadmin.warehouse.konveksis.toggle-active', $inactiveKonveksi->id))
            ->assertRedirect();

        $this->assertTrue((bool) $inactiveKonveksi->fresh()->is_active);
    }

    public function test_inactive_konveksis_are_hidden_from_public_module_listings(): void
    {
        $user = User::factory()->create();
        $warehouse = Warehouse::create(['name' => 'Gudang Utama', 'location' => 'Bandung']);
        $period = Period::create([
            'name' => 'Periode Aktif',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'is_public' => true,
        ]);
        $seller = Seller::create(['seller_name' => 'Seller Aktif', 'is_active' => true]);

        $activeKonveksi = Konveksi::create(['name' => 'AA GYM', 'is_active' => true]);
        $inactiveKonveksi = Konveksi::create(['name' => 'Parlan Nonaktif', 'is_active' => false]);

        // Stock In Create only shows active konveksis
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.stock-in.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('konveksis', 1)
                ->where('konveksis.0.id', $activeKonveksi->id)
                ->where('defaultKonveksiId', $activeKonveksi->id)
            );

        // Stock In Index filter only shows active konveksis
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.stock-in.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('konveksis', 1)
                ->where('konveksis.0.id', $activeKonveksi->id)
            );

        // Product Create only shows active konveksis
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('konveksis', 1)
                ->where('konveksis.0.id', $activeKonveksi->id)
            );

        // Konveksi Debt Index only shows active konveksis
        $this->actingAs($user)
            ->get(route('superadmin.finance.konveksi-debt.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('konveksiDebts', 1)
                ->where('konveksiDebts.0.id', $activeKonveksi->id)
            );

        // Hutang Konveksi Index only shows active konveksis
        $this->actingAs($user)
            ->get(route('superadmin.finance.hutang-konveksi.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('konveksiSummary', 1)
                ->where('konveksiSummary.0.id', $activeKonveksi->id)
            );

        // Historical Edit Stock In still preserves an already-attached inactive konveksi
        $product = Product::create([
            'seller_id' => $seller->id,
            'konveksi_id' => $inactiveKonveksi->id,
            'product_name' => 'Kaos Lama',
            'sku' => 'KL01',
            'product_type' => 'single',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'KL01-M',
            'size' => 'M',
            'color' => 'Hitam',
            'price' => 25000,
            'selling_price' => 50000,
        ]);
        $stockIn = StockIn::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $user->id,
            'period_id' => $period->id,
            'invoice_number' => 'WHB/IN/20261210/1111',
            'date' => '2026-12-10',
        ]);
        StockInItem::create([
            'stock_in_id' => $stockIn->id,
            'product_variant_id' => $variant->id,
            'konveksi_id' => $inactiveKonveksi->id,
            'qty' => 4,
            'price' => 25000,
        ]);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.stock-in.edit', $stockIn->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('konveksis', 2)
            );
    }
}
