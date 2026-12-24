<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Konveksi;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Seller;
use App\Models\VariantTemplate;
use App\Services\VariantPricePropagationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function __construct(
        protected VariantPricePropagationService $pricePropagationService
    ) {}

    public function index(Request $request)
    {
        $search = $request->input('search');
        $sellerId = $request->input('seller_id');
        $brandId = $request->input('brand_id');

        $hasBarcodeColumn = ProductVariant::hasColumn('barcode');

        $products = Product::query()
            ->with(['seller', 'brand', 'category', 'konveksi', 'variants'])
            ->when($search, function ($query, $s) use ($hasBarcodeColumn) {
                $query->where(function ($sub) use ($s, $hasBarcodeColumn) {
                    $sub->where('product_name', 'like', "%{$s}%")
                        ->orWhere('sku', 'like', "%{$s}%")
                        ->orWhereHas('variants', function ($vq) use ($s, $hasBarcodeColumn) {
                            $vq->where('sku', 'like', "%{$s}%");
                            if ($hasBarcodeColumn) {
                                $vq->orWhere('barcode', 'like', "%{$s}%");
                            }
                        });
                });
            })
            ->when($sellerId, fn($q) => $q->where('seller_id', $sellerId))
            ->when($brandId, fn($q) => $q->where('brand_id', $brandId))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $sellers = Seller::active()->select('id', 'seller_name as name')->get();
        $brands = Brand::select('id', 'name')->get();

        return Inertia::render('Superadmin/Warehouse/Products/Index', [
            'products' => $products,
            'sellers' => $sellers,
            'brands' => $brands,
            'filters' => [
                'search' => $search,
                'seller_id' => $sellerId,
                'brand_id' => $brandId,
            ],
        ]);
    }

    public function create(Request $request)
    {
        $variantTemplates = (Schema::hasTable('variant_templates') && Schema::hasTable('variant_template_items'))
            ? VariantTemplate::with('items')->get()
            : collect();

        return Inertia::render('Superadmin/Warehouse/Products/ProductForm', [
            'product' => null,
            'sellers' => Seller::active()->select('id', 'seller_name')->get(),
            'brands' => Brand::select('id', 'name')->get(),
            'categories' => Category::select('id', 'name')->get(),
            'konveksis' => Konveksi::active()->select('id', 'name')->get(),
            'variantTemplates' => $variantTemplates,
            'prefill' => [
                'sku' => $request->query('sku', ''),
                'product_name' => $request->query('name', ''),
                'seller_id' => $request->query('seller_id', ''),
                'sizes' => $request->query('sizes', ''),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $hasSellingPrice = ProductVariant::hasColumn('selling_price');
        $hasBarcode = ProductVariant::hasColumn('barcode');

        $validated = $this->validateProductPayload($request, $hasSellingPrice, $hasBarcode);

        DB::transaction(function () use ($validated, $hasSellingPrice, $hasBarcode) {
            $product = Product::create([
                'seller_id' => $validated['seller_id'],
                'brand_id' => $validated['brand_id'] ?? null,
                'category_id' => $validated['category_id'] ?? null,
                'konveksi_id' => $validated['konveksi_id'] ?? null,
                'product_name' => $validated['product_name'],
                'sku' => $validated['sku'],
                'product_type' => $validated['product_type'],
            ]);

            foreach ($validated['variants'] as $vData) {
                $payload = [
                    'product_id' => $product->id,
                    'sku' => $vData['sku'],
                    'size' => $vData['size'],
                    'color' => $vData['color'],
                    'price' => $vData['price'],
                ];

                if ($hasSellingPrice) {
                    $payload['selling_price'] = $vData['selling_price'] ?? 0;
                }

                if ($hasBarcode) {
                    $payload['barcode'] = $vData['barcode'] ?? null;
                }

                ProductVariant::create($payload);
            }
        });

        return redirect()->route('superadmin.warehouse.products.index')->with('success', 'Product berhasil di tambahkan');
    }

    public function edit(Product $product)
    {
        $product->load(['variants']);

        $editSellers = Seller::query()
            ->when(Seller::hasIsActiveColumn(), function ($q) use ($product) {
                $q->where('is_active', true)
                    ->when($product->seller_id, fn ($sub) => $sub->orWhere('id', $product->seller_id));
            })
            ->select('id', 'seller_name')
            ->get();

        $editKonveksis = Konveksi::query()
            ->when(Konveksi::hasIsActiveColumn(), function ($q) use ($product) {
                $q->where('is_active', true)
                    ->when($product->konveksi_id, fn ($sub) => $sub->orWhere('id', $product->konveksi_id));
            })
            ->select('id', 'name')
            ->get();

        return Inertia::render('Superadmin/Warehouse/Products/ProductForm', [
            'product' => $product,
            'sellers' => $editSellers,
            'brands' => Brand::select('id', 'name')->get(),
            'categories' => Category::select('id', 'name')->get(),
            'konveksis' => $editKonveksis,
            'variantTemplates' => VariantTemplate::with('items')->get(),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $hasSellingPrice = ProductVariant::hasColumn('selling_price');
        $hasBarcode = ProductVariant::hasColumn('barcode');

        $validated = $this->validateProductPayload($request, $hasSellingPrice, $hasBarcode, $product);

        DB::transaction(function () use ($product, $validated, $hasSellingPrice, $hasBarcode) {
            $product->update([
                'seller_id' => $validated['seller_id'],
                'brand_id' => $validated['brand_id'] ?? null,
                'category_id' => $validated['category_id'] ?? null,
                'konveksi_id' => $validated['konveksi_id'] ?? null,
                'product_name' => $validated['product_name'],
                'sku' => $validated['sku'],
                'product_type' => $validated['product_type'],
            ]);

            $existingIds = $product->variants()->pluck('id')->toArray();
            $keptIds = [];

            foreach ($validated['variants'] as $vData) {
                $payload = [
                    'sku' => $vData['sku'],
                    'size' => $vData['size'],
                    'color' => $vData['color'],
                    'price' => $vData['price'],
                ];

                if ($hasSellingPrice) {
                    $payload['selling_price'] = $vData['selling_price'] ?? 0;
                }

                if ($hasBarcode) {
                    $payload['barcode'] = $vData['barcode'] ?? null;
                }

                if (!empty($vData['id'])) {
                    $variant = ProductVariant::find($vData['id']);
                    if ($variant) {
                        $oldPrice = (float) $variant->price;
                        $oldSellingPrice = $hasSellingPrice ? (float) ($variant->selling_price ?? 0) : 0.0;

                        $variant->update($payload);

                        $this->pricePropagationService->propagatePriceChange($variant, $oldPrice, $oldSellingPrice);
                        $keptIds[] = $variant->id;
                    }
                } else {
                    $newVariant = ProductVariant::create([
                        'product_id' => $product->id,
                        ...$payload,
                    ]);
                    $keptIds[] = $newVariant->id;
                }
            }

            // Remove deleted variants
            $toDelete = array_diff($existingIds, $keptIds);
            if (!empty($toDelete)) {
                ProductVariant::whereIn('id', $toDelete)->delete();
            }
        });

        return redirect()->route('superadmin.warehouse.products.index')->with('success', 'Produk & Varian berhasil diperbarui.');
    }

    public function destroy(Product $product)
    {
        DB::transaction(function () use ($product) {
            $product->variants()->delete();
            $product->delete();
        });

        return redirect()->back()->with('success', 'Produk berhasil dihapus.');
    }

    /**
     * Validate product payload with Indonesian messages and seller-scoped duplicate checks.
     *
     * @return array<string, mixed>
     */
    protected function validateProductPayload(
        Request $request,
        bool $hasSellingPrice,
        bool $hasBarcode,
        ?Product $ignoreProduct = null
    ): array {
        $messages = [
            'seller_id.required' => 'Seller (Mitra) wajib dipilih.',
            'seller_id.exists' => 'Seller (Mitra) yang dipilih tidak ditemukan.',
            'brand_id.exists' => 'Brand yang dipilih tidak ditemukan.',
            'category_id.exists' => 'Kategori yang dipilih tidak ditemukan.',
            'konveksi_id.exists' => 'Vendor Konveksi yang dipilih tidak ditemukan.',
            'product_name.required' => 'Nama Produk wajib diisi.',
            'product_name.max' => 'Nama Produk maksimal 255 karakter.',
            'sku.required' => 'SKU Master Parent wajib diisi.',
            'sku.max' => 'SKU Master Parent maksimal 100 karakter.',
            'product_type.required' => 'Tipe Produk wajib diisi.',
            'product_type.in' => 'Tipe Produk tidak valid.',
            'variants.required' => 'Minimal harus ada 1 varian produk.',
            'variants.min' => 'Minimal harus ada 1 varian produk.',
            'variants.*.sku.required' => 'SKU Varian wajib diisi.',
            'variants.*.sku.max' => 'SKU Varian maksimal 100 karakter.',
            'variants.*.sku.distinct' => 'SKU Varian tidak boleh duplikat di dalam form.',
            'variants.*.size.required' => 'Ukuran (Size) varian wajib diisi.',
            'variants.*.color.required' => 'Warna (Color) varian wajib diisi.',
            'variants.*.price.required' => 'HPP Modal varian wajib diisi.',
            'variants.*.price.numeric' => 'HPP Modal varian harus berupa angka.',
            'variants.*.price.min' => 'HPP Modal varian tidak boleh negatif.',
            'variants.*.selling_price.required' => 'Harga Jual varian wajib diisi.',
            'variants.*.selling_price.numeric' => 'Harga Jual varian harus berupa angka.',
            'variants.*.selling_price.min' => 'Harga Jual varian tidak boleh negatif.',
        ];

        $attributes = [];
        $rawVariants = $request->input('variants', []);
        if (is_array($rawVariants)) {
            foreach ($rawVariants as $idx => $row) {
                $rowNo = $idx + 1;
                $attributes["variants.{$idx}.sku"] = "SKU Varian (Baris #{$rowNo})";
                $attributes["variants.{$idx}.size"] = "Ukuran Varian (Baris #{$rowNo})";
                $attributes["variants.{$idx}.color"] = "Warna Varian (Baris #{$rowNo})";
                $attributes["variants.{$idx}.price"] = "HPP Modal Varian (Baris #{$rowNo})";
                $attributes["variants.{$idx}.selling_price"] = "Harga Jual Varian (Baris #{$rowNo})";
                $attributes["variants.{$idx}.barcode"] = "Barcode Varian (Baris #{$rowNo})";
            }
        }

        $rules = [
            'seller_id' => ['required', 'exists:sellers,id'],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'konveksi_id' => ['nullable', 'exists:konveksis,id'],
            'product_name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100'],
            'product_type' => ['required', 'string', 'in:single,bundle,personal,global'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.sku' => ['required', 'string', 'max:100', 'distinct'],
            'variants.*.size' => ['required', 'string', 'max:50'],
            'variants.*.color' => ['required', 'string', 'max:50'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.selling_price' => [$hasSellingPrice ? 'required' : 'nullable', 'numeric', 'min:0'],
            'variants.*.barcode' => ['nullable', 'string', 'max:100'],
        ];

        if ($ignoreProduct) {
            $rules['variants.*.id'] = ['nullable', 'integer', 'exists:product_variants,id'];
        }

        $validated = $request->validate($rules, $messages, $attributes);

        $customErrors = [];

        // Check master SKU uniqueness with clear context (product + seller/mitra)
        $existingSkuProduct = Product::with('seller:id,seller_name')
            ->whereRaw('LOWER(sku) = ?', [mb_strtolower(trim($validated['sku']))])
            ->when($ignoreProduct, fn ($q) => $q->where('id', '!=', $ignoreProduct->id))
            ->first();

        if ($existingSkuProduct) {
            $sellerName = $existingSkuProduct->seller?->seller_name ?? 'Mitra #'.$existingSkuProduct->seller_id;
            $customErrors['sku'] = "SKU Master \"{$validated['sku']}\" sudah terdaftar pada produk \"{$existingSkuProduct->product_name}\" (Mitra: {$sellerName}). Gunakan SKU Master lain.";
        }

        // Check product name uniqueness per seller/mitra
        $existingNameProduct = Product::query()
            ->where('seller_id', $validated['seller_id'])
            ->whereRaw('LOWER(product_name) = ?', [mb_strtolower(trim($validated['product_name']))])
            ->when($ignoreProduct, fn ($q) => $q->where('id', '!=', $ignoreProduct->id))
            ->first();

        if ($existingNameProduct) {
            $customErrors['product_name'] = "Nama Produk \"{$validated['product_name']}\" sudah ada untuk mitra ini (SKU: {$existingNameProduct->sku}). Pastikan nama produk unik per mitra.";
        }

        // Check variant SKU uniqueness in form & database with exact row number
        $seenVariantSkus = [];
        $normalizedSkus = [];
        foreach ($validated['variants'] as $idx => $vData) {
            $norm = mb_strtolower(trim((string) $vData['sku']));
            if (isset($seenVariantSkus[$norm])) {
                $firstRow = $seenVariantSkus[$norm] + 1;
                $currentRow = $idx + 1;
                $customErrors["variants.{$idx}.sku"] = "SKU Varian \"{$vData['sku']}\" pada Baris #{$currentRow} duplikat dengan Baris #{$firstRow}.";
            } else {
                $seenVariantSkus[$norm] = $idx;
                $normalizedSkus[] = $norm;
            }
        }

        if (! empty($normalizedSkus)) {
            $existingVariants = ProductVariant::with(['product:id,seller_id,product_name', 'product.seller:id,seller_name'])
                ->whereIn(DB::raw('LOWER(sku)'), array_unique($normalizedSkus))
                ->get()
                ->keyBy(fn (ProductVariant $v) => mb_strtolower(trim((string) $v->sku)));

            foreach ($validated['variants'] as $idx => $vData) {
                $key = "variants.{$idx}.sku";
                if (isset($customErrors[$key])) {
                    continue;
                }

                $norm = mb_strtolower(trim((string) $vData['sku']));
                $existingVariant = $existingVariants->get($norm);
                if (! $existingVariant) {
                    continue;
                }

                $currentVariantId = isset($vData['id']) ? (int) $vData['id'] : null;
                if ($currentVariantId && $existingVariant->id === $currentVariantId) {
                    continue;
                }

                $rowNo = $idx + 1;
                $ownerProduct = $existingVariant->product?->product_name ?? 'Produk tidak diketahui';
                $ownerSeller = $existingVariant->product?->seller?->seller_name ?? 'Mitra lain';
                $customErrors[$key] = "SKU Varian \"{$vData['sku']}\" pada Baris #{$rowNo} sudah dipakai oleh produk \"{$ownerProduct}\" (Mitra: {$ownerSeller}).";
            }
        }

        if (! empty($customErrors)) {
            throw ValidationException::withMessages($customErrors);
        }

        return $validated;
    }

    public function exportPdf(Request $request)
    {
        $products = Product::with(['seller', 'brand', 'category', 'konveksi', 'variants'])->get();
        $pdf = Pdf::loadView('pdf.products', compact('products'));

        return $pdf->stream('Katalog_Produk_Warehub_v2.pdf');
    }
}
