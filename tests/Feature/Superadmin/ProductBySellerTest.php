<?php

namespace Tests\Feature\Superadmin;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductBySellerTest extends TestCase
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

    public function test_index_lists_active_sellers_with_uuid_route_key(): void
    {
        $user = $this->createAdminUser();
        $seller = Seller::create(['seller_name' => 'Seller Alpha', 'is_active' => true]);

        $this->assertNotEmpty($seller->uuid);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Superadmin/Warehouse/Products/ProductBySeller')
                ->where('selectedSeller', null)
                ->where('products', null)
                ->has('sellers', 1)
                ->where('sellers.0.route_key', $seller->uuid)
                ->missing('sellers.0.id')
            );
    }

    public function test_show_uses_seller_uuid_and_lists_products_with_search(): void
    {
        $user = $this->createAdminUser();
        $seller = Seller::create(['seller_name' => 'Seller Beta', 'is_active' => true]);
        $otherSeller = Seller::create(['seller_name' => 'Seller Gamma', 'is_active' => true]);

        Product::create([
            'seller_id' => $seller->id,
            'product_name' => 'Kaos Polos Hitam',
            'sku' => 'KPH-001',
            'product_type' => 'single',
        ]);
        Product::create([
            'seller_id' => $seller->id,
            'product_name' => 'Celana Chino Cream',
            'sku' => 'CCC-002',
            'product_type' => 'single',
        ]);
        Product::create([
            'seller_id' => $otherSeller->id,
            'product_name' => 'Kaos Polos Lain',
            'sku' => 'KPL-003',
            'product_type' => 'single',
        ]);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Superadmin/Warehouse/Products/ProductBySeller')
                ->where('selectedSeller.route_key', $seller->uuid)
                ->has('products.data', 2)
            );

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid, 'search' => 'KPH-001']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Superadmin/Warehouse/Products/ProductBySeller')
                ->where('filters.search', 'KPH-001')
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'KPH-001')
            );
    }

    public function test_legacy_seller_id_query_redirects_to_clean_uuid_route(): void
    {
        $user = $this->createAdminUser();
        $seller = Seller::create(['seller_name' => 'Seller Legacy', 'is_active' => true]);

        $this->actingAs($user)
            ->get('/superadmin/warehouse/products/by-seller?seller_id='.$seller->id.'&search=kaos')
            ->assertRedirect(route('superadmin.warehouse.products.by-seller.show', [
                'seller' => $seller->uuid,
                'search' => 'kaos',
            ]));
    }

    public function test_numeric_seller_id_in_path_returns_404_to_prevent_enumeration(): void
    {
        $user = $this->createAdminUser();
        $seller = Seller::create(['seller_name' => 'Seller Numeric', 'is_active' => true]);

        $this->actingAs($user)
            ->get('/superadmin/warehouse/products/by-seller/'.$seller->id)
            ->assertNotFound();
    }

    public function test_inactive_seller_is_blocked(): void
    {
        $user = $this->createAdminUser();
        $inactive = Seller::create(['seller_name' => 'Seller Off', 'is_active' => false]);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $inactive->uuid]))
            ->assertNotFound();

        $this->actingAs($user)
            ->get('/superadmin/warehouse/products/by-seller?seller_id='.$inactive->id)
            ->assertRedirect(route('superadmin.warehouse.products.by-seller'));
    }

    public function test_non_admin_roles_are_forbidden(): void
    {
        $seller = Seller::create(['seller_name' => 'Seller X', 'is_active' => true]);

        foreach (['seller', 'pengadaan', 'investor', 'konveksi'] as $role) {
            $user = $this->createUserWithRole($role, ['email' => $role.'@example.com']);

            $this->actingAs($user)
                ->get(route('superadmin.warehouse.products.by-seller'))
                ->assertForbidden();

            $this->actingAs($user)
                ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid]))
                ->assertForbidden();
        }

        $noRole = User::factory()->create(['email' => 'norole@example.com']);
        $this->actingAs($noRole)
            ->get(route('superadmin.warehouse.products.by-seller'))
            ->assertForbidden();
    }

    public function test_show_does_not_leak_sensitive_seller_fields(): void
    {
        $user = $this->createAdminUser();
        $seller = Seller::create([
            'seller_name' => 'Seller Private',
            'is_active' => true,
            'phone' => '081234567890',
            'address' => 'Jl. Rahasia No. 1',
        ]);
        Product::create([
            'seller_id' => $seller->id,
            'product_name' => 'Kaos Rahasia',
            'sku' => 'KR-001',
            'product_type' => 'single',
        ]);

        $response = $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('products.data.0.seller', ['name' => 'Seller Private'])
                ->missing('selectedSeller.id')
                ->missing('sellers.0.id')
            );

        $content = $response->getContent();
        $this->assertStringNotContainsString('081234567890', $content);
        $this->assertStringNotContainsString('Jl. Rahasia No. 1', $content);
    }

    public function test_search_treats_like_wildcards_literally_and_validates_length(): void
    {
        $user = $this->createAdminUser();
        $seller = Seller::create(['seller_name' => 'Seller Wild', 'is_active' => true]);
        Product::create(['seller_id' => $seller->id, 'product_name' => 'Kaos 100% Cotton', 'sku' => 'K-100', 'product_type' => 'single']);
        Product::create(['seller_id' => $seller->id, 'product_name' => 'Kemeja Flanel', 'sku' => 'K-200', 'product_type' => 'single']);

        // "%" alone must not match everything
        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid, 'search' => '%']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'K-100')
            );

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid, 'search' => str_repeat('a', 101)]))
            ->assertSessionHasErrors('search');
    }

    public function test_partial_reload_skips_sellers_list(): void
    {
        $user = $this->createAdminUser();
        $seller = Seller::create(['seller_name' => 'Seller Partial', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sellers', 1)
                ->reloadOnly(['selectedSeller', 'products', 'filters'], fn ($reload) => $reload
                    ->missing('sellers')
                    ->has('products')
                )
            );
    }

    public function test_index_does_not_execute_duplicate_schema_queries(): void
    {
        $user = $this->createAdminUser();
        Seller::create(['seller_name' => 'Seller One', 'is_active' => true]);
        Seller::resetSchemaCache();
        ProductVariant::resetSchemaCache();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller'))
            ->assertOk();

        $queries = array_map(fn (array $q) => $q['query'], DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(
            count($queries),
            count(array_unique($queries)),
            'Expected no duplicate SQL queries on products/by-seller index.'
        );
    }

    public function test_show_does_not_execute_duplicate_queries_when_seller_and_products_share_brand(): void
    {
        $user = $this->createAdminUser();
        $brand = Brand::create(['name' => 'Brand Bersama']);
        $seller = Seller::create([
            'seller_name' => 'Seller Brand',
            'brand_id' => $brand->id,
            'is_active' => true,
        ]);
        Product::create([
            'seller_id' => $seller->id,
            'brand_id' => $brand->id,
            'product_name' => 'Kemeja Brand',
            'sku' => 'KB-01',
            'product_type' => 'single',
        ]);

        Seller::resetSchemaCache();
        ProductVariant::resetSchemaCache();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('selectedSeller.brand_name', 'Brand Bersama')
                ->where('products.data.0.brand.name', 'Brand Bersama')
            );

        $executed = array_map(
            fn (array $q) => $q['query'].' | '.json_encode($q['bindings']),
            DB::getQueryLog()
        );
        DB::disableQueryLog();

        $this->assertSame(
            count($executed),
            count(array_unique($executed)),
            'Expected zero duplicate SQL queries on products/by-seller/{seller}.'
        );
    }

    public function test_show_and_search_work_when_optional_variant_columns_are_missing(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $cols = array_values(array_intersect(['selling_price', 'barcode'], Schema::getColumnListing('product_variants')));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
        ProductVariant::resetSchemaCache();

        $user = $this->createAdminUser();
        $seller = Seller::create(['seller_name' => 'Seller Legacy Schema', 'is_active' => true]);
        $product = Product::create([
            'seller_id' => $seller->id,
            'product_name' => 'Jaket Parasut',
            'sku' => 'JP-01',
            'product_type' => 'single',
        ]);
        DB::table('product_variants')->insert([
            'product_id' => $product->id,
            'sku' => 'JP-01-XL',
            'size' => 'XL',
            'color' => 'Hitam',
            'price' => 85000,
        ]);

        $this->actingAs($user)
            ->get(route('superadmin.warehouse.products.by-seller.show', ['seller' => $seller->uuid, 'search' => 'JP-01-XL']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.variants.0.sku', 'JP-01-XL')
                ->where('products.data.0.variants.0.selling_price', null)
                ->where('products.data.0.variants.0.barcode', null)
            );
    }
}
