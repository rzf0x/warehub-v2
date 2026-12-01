<?php

namespace Database\Seeders;

use App\Models\KonfirmasiBarang;
use App\Models\Period;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KonfirmasiBarangSeeder extends Seeder
{
    /**
     * Seed realistic sample data for konfirmasi_barang & konfirmasi_barang_items
     * using the active period, existing sellers, stores, and seller products.
     */
    public function run(): void
    {
        if (! Schema::hasTable('konfirmasi_barang') || ! Schema::hasTable('konfirmasi_barang_items')) {
            $this->command?->warn('Tabel konfirmasi_barang belum dimigrasi. Jalankan migrasi terlebih dahulu.');

            return;
        }

        $periodCols = array_fill_keys(Schema::getColumnListing('periods'), true);
        $periodSelect = ['id', 'name', 'start_date', 'end_date'];
        if (isset($periodCols['is_active'])) {
            $periodSelect[] = 'is_active';
        }
        if (isset($periodCols['is_public'])) {
            $periodSelect[] = 'is_public';
        }

        $periods = Period::select($periodSelect)->latest('id')->get();
        $activePeriod = $periods->first(function ($p) {
            return (bool) ($p->is_active ?? $p->is_public ?? false);
        }) ?? $periods->first();

        if (! $activePeriod) {
            $this->command?->warn('Belum ada data di tabel periods. Seeder dibatalkan.');

            return;
        }

        $sellers = Seller::query()
            ->with(['stores:id,seller_id,store_name'])
            ->whereHas('stores')
            ->orderBy('id')
            ->limit(4)
            ->get();

        if ($sellers->isEmpty()) {
            $this->command?->warn('Belum ada seller yang memiliki toko. Seeder dibatalkan.');

            return;
        }

        $userId = User::query()->value('id');
        $hasSizeAwal = Schema::hasColumn('konfirmasi_barang', 'size_awal');
        $fallbackSizes = ['M', 'L', 'XL', 'XXL'];
        $createdCount = 0;

        DB::transaction(function () use ($sellers, $activePeriod, $userId, $hasSizeAwal, $fallbackSizes, &$createdCount) {
            foreach ($sellers as $sellerIndex => $seller) {
                $store = $seller->stores->first();
                if (! $store) {
                    continue;
                }

                $products = Product::query()
                    ->where('seller_id', $seller->id)
                    ->with(['variants:id,product_id,sku,size'])
                    ->select('id', 'seller_id', 'product_name', 'sku')
                    ->limit(8)
                    ->get();

                $productLabels = $products->map(function (Product $p) {
                    $label = $p->sku ? "{$p->product_name} ({$p->sku})" : $p->product_name;
                    $sizes = $p->variants
                        ->pluck('size')
                        ->filter(fn ($s) => trim((string) $s) !== '')
                        ->unique()
                        ->values()
                        ->all();

                    return [
                        'label' => $label,
                        'sizes' => ! empty($sizes) ? $sizes : ['M', 'L', 'XL'],
                    ];
                })->values()->all();

                if (count($productLabels) < 3) {
                    $productLabels = [
                        ['label' => 'STG23 - Kaos Oversize Hitam', 'sizes' => ['M', 'L', 'XL']],
                        ['label' => 'STG22 - Kaos Oversize Putih', 'sizes' => ['M', 'L', 'XL']],
                        ['label' => 'STG24 - Kaos Oversize Navy', 'sizes' => ['L', 'XL', 'XXL']],
                        ['label' => 'STG25 - Kemeja Flanel Abu', 'sizes' => ['M', 'L', 'XL']],
                    ];
                }

                $baseDate = now()->subDays($sellerIndex);

                // Entri 1: 1 Barang Awal dengan 2 Barang Konfirmasi (contoh: STG23 -> STG22 & STG24)
                $awal1 = $productLabels[0];
                $konf1A = $productLabels[1 % count($productLabels)];
                $konf1B = $productLabels[2 % count($productLabels)];

                $entry1Items = [
                    [
                        'barang_konfirmasi' => $konf1A['label'],
                        'size' => $konf1A['sizes'][0] ?? $fallbackSizes[0],
                        'qty' => 2 + $sellerIndex,
                    ],
                    [
                        'barang_konfirmasi' => $konf1B['label'],
                        'size' => $konf1B['sizes'][1] ?? ($konf1B['sizes'][0] ?? $fallbackSizes[1]),
                        'qty' => 1 + $sellerIndex,
                    ],
                ];

                $this->createRecord(
                    tanggal: $baseDate->format('Y-m-d'),
                    period: $activePeriod,
                    seller: $seller,
                    storeId: (int) $store->id,
                    storeName: (string) $store->store_name,
                    barangAwal: $awal1['label'],
                    sizeAwal: $awal1['sizes'][0] ?? 'L',
                    items: $entry1Items,
                    userId: $userId,
                    hasSizeAwal: $hasSizeAwal,
                );
                $createdCount++;

                // Entri 2: Barang Awal yang sama dengan size awal berbeda -> dikonfirmasi ke produk lain
                $konf2A = $productLabels[3 % count($productLabels)];
                $entry2Items = [
                    [
                        'barang_konfirmasi' => $konf2A['label'],
                        'size' => $konf2A['sizes'][0] ?? $fallbackSizes[2],
                        'qty' => 3,
                    ],
                ];

                $this->createRecord(
                    tanggal: $baseDate->copy()->subDay()->format('Y-m-d'),
                    period: $activePeriod,
                    seller: $seller,
                    storeId: (int) $store->id,
                    storeName: (string) $store->store_name,
                    barangAwal: $awal1['label'],
                    sizeAwal: $awal1['sizes'][1] ?? 'XL',
                    items: $entry2Items,
                    userId: $userId,
                    hasSizeAwal: $hasSizeAwal,
                );
                $createdCount++;
            }
        });

        $this->command?->info("Berhasil seed {$createdCount} data Konfirmasi Barang untuk periode \"{$activePeriod->name}\".");
    }

    /**
     * @param  array<int, array{barang_konfirmasi: string, size: string|null, qty: int}>  $items
     */
    private function createRecord(
        string $tanggal,
        Period $period,
        Seller $seller,
        int $storeId,
        string $storeName,
        string $barangAwal,
        ?string $sizeAwal,
        array $items,
        mixed $userId,
        bool $hasSizeAwal,
    ): void {
        $totalQty = collect($items)->sum('qty');

        $payload = [
            'tanggal' => $tanggal,
            'period_id' => (int) $period->id,
            'periode' => (string) $period->name,
            'seller_id' => (int) $seller->id,
            'nama_seller' => (string) $seller->seller_name,
            'store_id' => $storeId,
            'toko_seller' => $storeName,
            'barang_awal' => $barangAwal,
            'total_qty' => $totalQty,
            'user_id' => $userId,
        ];

        if ($hasSizeAwal) {
            $payload['size_awal'] = $sizeAwal;
        }

        $kb = KonfirmasiBarang::create($payload);

        foreach ($items as $item) {
            $kb->items()->create([
                'barang_konfirmasi' => $item['barang_konfirmasi'],
                'size' => $item['size'],
                'qty' => $item['qty'],
            ]);
        }
    }
}
