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

class SellerActiveStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_seller_management_lists_all_and_toggles_active_status(): void
    {
        $user = User::factory()->create();
        $activeSeller = Seller::create(['seller_name' => 'Seller Aktif A', 'is_active' => true]);
        $inactiveSeller = Seller::create(['seller_name' => 'Seller Nonaktif B', 'is_active' => false]);

        $this->actingAs($user)
            ->get(route('superadmin.user-management.sellers.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Superadmin/UserManagement/Sellers/Index')
                ->has('sellers', 2)
                ->where('summary.total', 2)
                ->where('summary.active', 1)
                ->where('summary.inactive', 1)
            );

        // Toggle active -> inactive
        $this->actingAs($user)
            ->patch(route('superadmin.user-management.sellers.toggle-active', $activeSeller->getRouteKey()))
            ->assertRedirect();

        $this->assertFalse((bool) $activeSeller->fresh()->is_active);

        // Toggle inactive -> active
        $this->actingAs($user)
            ->patch(route('superadmin.user-management.sellers.toggle-active', $inactiveSeller->getRouteKey()))
            ->assertRedirect();

        $this->assertTrue((bool) $inactiveSeller->fresh()->is_active);
    }

    public function test_inactive_sellers_are_hidden_from_public_module_listings(): void
    {
        $user = User::factory()->create();
        $warehouse = Warehouse::create(['name' => 'Gudang Utama', 'location' => 'Bandung']);
        $period = Period::create([
            'name' => 'Periode Aktif',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'is_public' => true,
        ]);
        $konveksi = Konveksi::create(['name' => 'AA GYM']);

        $activeSeller = Seller::create(['seller_name' => 'Seller Aktif', 'is_active' => true]);
        $inactiveSeller = Seller::create(['seller_name' => 'Seller Nonaktif', 'is_active' => false]);

        // Stock In Create only shows active sellers
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.stock-in.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sellers', 1)
                ->where('sellers.0.id', $activeSeller->id)
            );

        // Stock In Index filter only shows active sellers
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.stock-in.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sellers', 1)
                ->where('sellers.0.id', $activeSeller->id)
            );

        // Products Index filter only shows active sellers
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sellers', 1)
                ->where('sellers.0.id', $activeSeller->id)
            );

        // Print SKU only shows active sellers
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.stocks.print-sku'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sellers', 1)
                ->where('sellers.0.id', $activeSeller->id)
            );

        // Seller Debt Index only shows active sellers
        $this->actingAs($user)
            ->get(route('superadmin.finance.seller-debt.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sellerDebts', 1)
                ->where('sellerDebts.0.id', $activeSeller->id)
            );

        // Historical Edit Stock In still preserves an already-attached inactive seller
        $product = Product::create([
            'seller_id' => $inactiveSeller->id,
            'konveksi_id' => $konveksi->id,
            'product_name' => 'Kaos Lama',
            'sku' => 'LAMA01',
            'product_type' => 'single',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'LAMA01-M',
            'size' => 'M',
            'color' => 'Hitam',
            'price' => 25000,
            'selling_price' => 50000,
        ]);
        $stockIn = StockIn::create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $user->id,
            'period_id' => $period->id,
            'invoice_number' => 'WHB/IN/20261209/1234',
            'date' => '2026-12-09',
        ]);
        StockInItem::create([
            'stock_in_id' => $stockIn->id,
            'product_variant_id' => $variant->id,
            'konveksi_id' => $konveksi->id,
            'qty' => 5,
            'price' => 25000,
        ]);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.stock-in.edit', $stockIn->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sellers', 2)
            );
    }
}
