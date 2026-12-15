<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProductBySellerController extends Controller
{
    private const PER_PAGE = 12;

    private const LIKE_ESCAPE = '!';

    public function index(Request $request): RedirectResponse|Response
    {
        // Backward compatibility: redirect legacy ?seller_id=... URL to clean UUID route
        if ($request->filled('seller_id')) {
            $filters = $this->validatedFilters($request);
            $seller = $this->findActiveSellerByLegacyKey((string) $request->input('seller_id'));

            if ($seller) {
                $uuid = $this->ensureSellerUuid($seller);
                if ($uuid !== '') {
                    return redirect()->route(
                        'superadmin.warehouse.products.by-seller.show',
                        array_filter(['seller' => $uuid, ...$filters], fn ($v) => $v !== null && $v !== ''),
                    );
                }
            }

            return redirect()->route('superadmin.warehouse.products.by-seller');
        }

        return Inertia::render('Superadmin/Warehouse/Products/ProductBySeller', [
            'sellers' => fn () => $this->getActiveSellers(),
            'selectedSeller' => null,
            'products' => null,
            'filters' => ['search' => ''],
        ]);
    }

    public function show(Request $request, Seller $seller): Response
    {
        // Inactive sellers are blocked from the catalog view
        abort_if(Seller::hasIsActiveColumn() && ! $seller->is_active, 404);

        $filters = $this->validatedFilters($request);
        $search = $filters['search'];

        $sellerName = $seller->seller_name ?? $seller->name;

        $variantColumns = ProductVariant::availableColumns([
            'id',
            'product_id',
            'sku',
            'size',
            'color',
            'price',
            'selling_price',
            'barcode',
        ]);
        $hasBarcode = ProductVariant::hasColumn('barcode');

        $products = Product::query()
            ->select(['id', 'seller_id', 'brand_id', 'category_id', 'konveksi_id', 'product_name', 'sku', 'product_type', 'created_at'])
            ->with([
                'category:id,name',
                'konveksi:id,name',
                'variants' => fn ($q) => $q
                    ->select($variantColumns)
                    ->orderBy('id'),
            ])
            ->where('seller_id', $seller->id)
            ->when($search !== null && $search !== '', function ($q) use ($search, $hasBarcode) {
                $term = '%'.$this->escapeLike($search).'%';
                $escape = "ESCAPE '".self::LIKE_ESCAPE."'";

                $q->where(function ($sub) use ($term, $escape, $hasBarcode) {
                    $sub->whereRaw("product_name LIKE ? {$escape}", [$term])
                        ->orWhereRaw("sku LIKE ? {$escape}", [$term])
                        ->orWhereHas('variants', function ($vq) use ($term, $escape, $hasBarcode) {
                            $vq->where(function ($inner) use ($term, $escape, $hasBarcode) {
                                $inner->whereRaw("sku LIKE ? {$escape}", [$term]);
                                if ($hasBarcode) {
                                    $inner->orWhereRaw("barcode LIKE ? {$escape}", [$term]);
                                }
                            });
                        });
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Batch-load unique brand names once for both the seller header and paginated products
        $brandIds = $products->getCollection()
            ->pluck('brand_id')
            ->push($seller->brand_id)
            ->filter()
            ->unique()
            ->values();

        $brandNames = $brandIds->isNotEmpty()
            ? Brand::query()->whereIn('id', $brandIds)->pluck('name', 'id')
            : collect();

        $products = $products->through(function (Product $p) use ($sellerName, $brandNames) {
            $brandName = $p->brand_id ? $brandNames->get($p->brand_id) : null;

            return [
                'id' => $p->id,
                'product_name' => $p->product_name,
                'sku' => $p->sku,
                'product_type' => $p->product_type,
                'created_at' => $p->created_at?->toISOString(),
                // All products here belong to the same seller: no extra query, no sensitive seller fields
                'seller' => ['name' => $sellerName],
                'brand' => $brandName !== null ? ['name' => $brandName] : null,
                'category' => $p->category ? ['name' => $p->category->name] : null,
                'konveksi' => $p->konveksi ? ['name' => $p->konveksi->name] : null,
                'variants' => $p->variants->map(function (ProductVariant $v) {
                    $attrs = $v->getAttributes();

                    return [
                        'id' => $v->id,
                        'sku' => $v->sku,
                        'size' => $v->size,
                        'color' => $v->color,
                        'price' => $v->price,
                        'selling_price' => array_key_exists('selling_price', $attrs) ? $v->selling_price : null,
                        'barcode' => array_key_exists('barcode', $attrs) ? $v->barcode : null,
                    ];
                })->values()->all(),
            ];
        });

        return Inertia::render('Superadmin/Warehouse/Products/ProductBySeller', [
            // Closure = only evaluated on full visits; partial reloads (search/paginate) skip this query
            'sellers' => fn () => $this->getActiveSellers(),
            'selectedSeller' => [
                'route_key' => (string) $seller->uuid,
                'name' => $sellerName,
                'brand_name' => $seller->brand_id ? $brandNames->get($seller->brand_id) : null,
            ],
            'products' => $products,
            'filters' => ['search' => $search ?? ''],
        ]);
    }

    /**
     * @return array{search: ?string, page: ?int}
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = isset($validated['search']) ? trim((string) $validated['search']) : null;

        return [
            'search' => $search === '' ? null : $search,
            'page' => isset($validated['page']) ? (int) $validated['page'] : null,
        ];
    }

    private function escapeLike(string $value): string
    {
        $e = self::LIKE_ESCAPE;

        return str_replace([$e, '%', '_'], [$e.$e, $e.'%', $e.'_'], $value);
    }

    private function findActiveSellerByLegacyKey(string $key): ?Seller
    {
        $query = Seller::query()->active()->select(['id', 'uuid']);

        if (ctype_digit($key)) {
            return $query->whereKey((int) $key)->first();
        }

        return Seller::hasUuidColumn() ? $query->where('uuid', $key)->first() : null;
    }

    /**
     * @return array<int, array{route_key: string, name: ?string, brand_name: mixed, products_count: int}>
     */
    private function getActiveSellers(): array
    {
        return Seller::active()
            ->leftJoin('brands', 'brands.id', '=', 'sellers.brand_id')
            ->select([
                'sellers.id',
                'sellers.uuid',
                'sellers.seller_name',
                'brands.name as brand_name',
            ])
            ->withCount('products')
            ->orderBy('sellers.seller_name')
            ->get()
            ->map(fn (Seller $s) => [
                'route_key' => $this->ensureSellerUuid($s),
                'name' => $s->seller_name,
                'brand_name' => $s->getAttribute('brand_name'),
                'products_count' => (int) ($s->products_count ?? 0),
            ])
            ->values()
            ->all();
    }

    private function ensureSellerUuid(Seller $seller): string
    {
        if (! empty($seller->uuid)) {
            return (string) $seller->uuid;
        }

        if (Seller::hasUuidColumn() && $seller->id) {
            $uuid = (string) Str::uuid();
            Seller::query()->whereKey($seller->id)->update(['uuid' => $uuid]);
            $seller->uuid = $uuid;

            return $uuid;
        }

        return (string) $seller->id;
    }
}
