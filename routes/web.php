<?php

use App\Http\Controllers\Superadmin\DashboardController;
use App\Http\Controllers\Superadmin\PengadaanController;
use App\Http\Controllers\Superadmin\PermissionController;
use App\Http\Controllers\Superadmin\RoleController;
use App\Http\Controllers\Superadmin\SellerController;
use App\Http\Controllers\Superadmin\StoreController;
use App\Http\Controllers\Superadmin\UserController;
use App\Support\AccessRoles;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

use App\Http\Controllers\Superadmin\BrandController;
use App\Http\Controllers\Superadmin\CategoryController;
use App\Http\Controllers\Superadmin\KonveksiController;
use App\Http\Controllers\Superadmin\ManualGlobalProductController;
use App\Http\Controllers\Superadmin\MergerSkuController;
use App\Http\Controllers\Superadmin\PeriodController;
use App\Http\Controllers\Superadmin\ProductBundleController;
use App\Http\Controllers\Superadmin\ProductBySellerController;
use App\Http\Controllers\Superadmin\ProductController;
use App\Http\Controllers\Superadmin\VariantTemplateController;
use App\Http\Controllers\Superadmin\WarehouseController;

use App\Http\Controllers\Superadmin\KonfirmasiBarangController;
use App\Http\Controllers\Superadmin\OfficeAssetController;
use App\Http\Controllers\Superadmin\OfficeAssetLoanController;
use App\Http\Controllers\Superadmin\StockController;
use App\Http\Controllers\Superadmin\StockInController;
use App\Http\Controllers\Superadmin\StockOpnameController;
use App\Http\Controllers\Superadmin\StockOutController;
use App\Http\Controllers\Superadmin\StockOutSalaryEstimationController;
use App\Http\Controllers\Superadmin\TeamTaskController;

Route::redirect('/', '/login')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('superadmin')->name('superadmin.')->middleware(AccessRoles::middleware(AccessRoles::ADMIN))->group(function () {
        // Dashboard Superadmin
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/maintenance-preview', fn() => response()->view('errors.503', [], 503))->name('maintenance.preview');

        // Team To-Do & Smart Reminder
        Route::prefix('tasks')->name('tasks.')->group(function () {
            Route::get('/badge', [TeamTaskController::class, 'badge'])->name('badge');
            Route::get('/quick', [TeamTaskController::class, 'quickIndex'])->name('quick');
            Route::post('/quick', [TeamTaskController::class, 'quickStore'])->name('quick.store');
            Route::patch('/{task}/quick-status', [TeamTaskController::class, 'quickUpdateStatus'])->name('quick.status');
            Route::delete('/{task}/quick', [TeamTaskController::class, 'quickDestroy'])->name('quick.destroy');

            Route::get('/', [TeamTaskController::class, 'index'])->name('index');
            Route::post('/', [TeamTaskController::class, 'store'])->name('store');
            Route::post('/seed-template', [TeamTaskController::class, 'seedTemplate'])->name('seed-template');
            Route::post('/clear-done', [TeamTaskController::class, 'clearDone'])->name('clear-done');
            Route::put('/{task}', [TeamTaskController::class, 'update'])->name('update');
            Route::patch('/{task}/status', [TeamTaskController::class, 'updateStatus'])->name('status');
            Route::delete('/{task}', [TeamTaskController::class, 'destroy'])->name('destroy');
        });

        // User Management Routes
        Route::prefix('user-management')->name('user-management.')->group(function () {
            // Users
            Route::get('/users/pdf', [UserController::class, 'exportPdf'])->name('users.pdf');
            Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
            Route::resource('users', UserController::class);

            // Roles & Permissions
            Route::put('/roles/{role}/permissions', [RoleController::class, 'syncPermissions'])->name('roles.sync-permissions');
            Route::resource('roles', RoleController::class);
            Route::resource('permissions', PermissionController::class)->only(['index', 'store', 'destroy']);

            // Sellers (Aktif / Nonaktif)
            Route::get('/sellers', [SellerController::class, 'index'])->name('sellers.index');
            Route::put('/sellers/{seller}', [SellerController::class, 'update'])->name('sellers.update');
            Route::patch('/sellers/{seller}/toggle-active', [SellerController::class, 'toggleActive'])->name('sellers.toggle-active');

            // Stores
            Route::resource('stores', StoreController::class);

            // Tim Pengadaan
            Route::resource('pengadaan', PengadaanController::class);
        });

        // FASE 2 & 3: Warehouse Master, Catalog & Mutations
        Route::prefix('warehouse')->name('warehouse.')->group(function () {
            // Master Data
            Route::resource('warehouses', WarehouseController::class)->except(['create', 'edit', 'show']);
            Route::resource('categories', CategoryController::class)->except(['create', 'edit', 'show']);
            Route::resource('brands', BrandController::class)->except(['create', 'edit', 'show']);
            Route::resource('periods', PeriodController::class)->except(['create', 'edit', 'show']);
            Route::get('periods/{period}/stock-in', [PeriodController::class, 'stockIn'])->name('periods.stock-in');
            Route::get('periods/{period}/stock-out', [PeriodController::class, 'stockOut'])->name('periods.stock-out');
            Route::patch('konveksis/{konveksi}/toggle-active', [KonveksiController::class, 'toggleActive'])->name('konveksis.toggle-active');
            Route::resource('konveksis', KonveksiController::class)->except(['create', 'edit', 'show']);

            // Katalog Produk & Bundle
            Route::get('products/pdf', [ProductController::class, 'exportPdf'])->name('products.pdf');
            Route::get('products/bundle/create', [ProductBundleController::class, 'create'])->name('products.bundle.create');
            Route::post('products/bundle', [ProductBundleController::class, 'store'])->name('products.bundle.store');
            Route::get('products/by-seller', [ProductBySellerController::class, 'index'])->name('products.by-seller');
            Route::get('products/by-seller/{seller}', [ProductBySellerController::class, 'show'])->whereUuid('seller')->name('products.by-seller.show');
            Route::resource('products', ProductController::class);

            // Template Varian Massal
            Route::get('bulk-variant', [VariantTemplateController::class, 'index'])->name('bulk-variant.index');
            Route::post('bulk-variant', [VariantTemplateController::class, 'store'])->name('bulk-variant.store');
            Route::delete('bulk-variant/{template}', [VariantTemplateController::class, 'destroy'])->name('bulk-variant.destroy');

            // Pemetaan SKU
            Route::resource('mapping/manual-global', ManualGlobalProductController::class)->except(['create', 'edit', 'show'])->names('mapping.manual-global');

            // FASE 3: Inventory Mutations
            // Stock In
            Route::get('stock-in/detail-per-periode', [StockInController::class, 'detailPerPeriode'])->name('stock-in.detail-per-periode');
            Route::get('stock-in/bulk-edit-faktur', [StockInController::class, 'bulkEditFaktur'])->name('stock-in.bulk-edit-faktur');
            Route::post('stock-in/bulk-edit-faktur', [StockInController::class, 'bulkUpdateFaktur'])->name('stock-in.bulk-update-faktur');
            Route::get('stock-in/seller-products', [StockInController::class, 'getSellerProducts'])->name('stock-in.seller-products');
            Route::get('stock-in/search-variants', [StockInController::class, 'searchVariants'])->name('stock-in.search-variants');
            Route::get('stock-in/report/pdf', [StockInController::class, 'exportReport'])->name('stock-in.report.pdf');
            Route::get('stock-in/{stockIn}/pdf', [StockInController::class, 'streamSuratJalan'])->name('stock-in.pdf');
            Route::resource('stock-in', StockInController::class);

            // Stock Out
            Route::get('stock-out/summary/pdf', [StockOutController::class, 'exportSummary'])->name('stock-out.summary.pdf');
            Route::get('stock-out/baju-celana', [StockOutController::class, 'bajuCelana'])->name('stock-out.baju-celana');
            Route::get('stock-out/chart', [StockOutController::class, 'chart'])->name('stock-out.chart');
            Route::get('stock-out/settlement', [StockOutController::class, 'settlement'])->name('stock-out.settlement');
            Route::get('stock-out/estimasi-gaji', [StockOutSalaryEstimationController::class, 'index'])->name('stock-out.estimasi-gaji');
            Route::post('stock-out/estimasi-gaji', [StockOutSalaryEstimationController::class, 'save'])->name('stock-out.estimasi-gaji.save');
            Route::get('stock-out/seller-detail/{seller}', [StockOutController::class, 'sellerDetail'])->name('stock-out.seller-detail');
            Route::get('stock-out/search-variants', [StockOutController::class, 'searchVariants'])->name('stock-out.search-variants');
            Route::get('stock-out/{stockOut}/pdf', [StockOutController::class, 'streamSuratJalan'])->name('stock-out.pdf');
            Route::post('stock-out/process-orders', [StockOutController::class, 'processOrders'])->name('stock-out.process-orders');
            Route::post('stock-out/import-chunked', [StockOutController::class, 'processOrders'])->name('stock-out.import-chunked');
            Route::post('stock-out/quick-create-products', [StockOutController::class, 'quickCreateProducts'])->name('stock-out.quick-create-products');
            Route::post('stock-out/quick-adjust-stock', [StockOutController::class, 'quickAdjustStock'])->name('stock-out.quick-adjust-stock');
            Route::post('stock-out/quick-adjust-stock-bulk', [StockOutController::class, 'quickAdjustStockBulk'])->name('stock-out.quick-adjust-stock-bulk');
            Route::post('stock-out/save-init', [StockOutController::class, 'initChunkedSave'])->name('stock-out.save-init');
            Route::post('stock-out/save-chunk', [StockOutController::class, 'appendChunkedSave'])->name('stock-out.save-chunk');
            Route::post('stock-out/save-commit', [StockOutController::class, 'commitChunkedSave'])->name('stock-out.save-commit');
            Route::post('stock-out/save-abort', [StockOutController::class, 'abortChunkedSave'])->name('stock-out.save-abort');
            Route::resource('stock-out', StockOutController::class);

            // Stock Opname
            Route::get('stock-opname/{stockOpname}/pdf', [StockOpnameController::class, 'streamReport'])->name('stock-opname.pdf');
            Route::resource('stock-opname', StockOpnameController::class)->except(['edit', 'update', 'show']);

            // Konfirmasi Barang
            Route::get('konfirmasi-barang/seller-products', [KonfirmasiBarangController::class, 'getSellerProducts'])->name('konfirmasi-barang.seller-products');
            Route::get('konfirmasi-barang/create', [KonfirmasiBarangController::class, 'create'])->name('konfirmasi-barang.create');
            Route::get('konfirmasi-barang/{konfirmasiBarang}/items', [KonfirmasiBarangController::class, 'items'])->name('konfirmasi-barang.items');
            Route::get('konfirmasi-barang/{konfirmasiBarang}/candidates', [KonfirmasiBarangController::class, 'candidates'])->name('konfirmasi-barang.candidates');
            Route::post('konfirmasi-barang/{konfirmasiBarang}/apply', [KonfirmasiBarangController::class, 'apply'])->name('konfirmasi-barang.apply');
            Route::post('konfirmasi-barang/{konfirmasiBarang}/rollback', [KonfirmasiBarangController::class, 'rollback'])->name('konfirmasi-barang.rollback');
            Route::get('konfirmasi-barang/{konfirmasiBarang}/edit', [KonfirmasiBarangController::class, 'edit'])->name('konfirmasi-barang.edit');
            Route::get('konfirmasi-barang', [KonfirmasiBarangController::class, 'index'])->name('konfirmasi-barang.index');
            Route::post('konfirmasi-barang', [KonfirmasiBarangController::class, 'store'])->name('konfirmasi-barang.store');
            Route::put('konfirmasi-barang/{konfirmasiBarang}', [KonfirmasiBarangController::class, 'update'])->name('konfirmasi-barang.update');
            Route::delete('konfirmasi-barang/{konfirmasiBarang}', [KonfirmasiBarangController::class, 'destroy'])->name('konfirmasi-barang.destroy');

            // Realtime Stocks & Logs
            Route::get('stocks/print-sku', [StockController::class, 'printSku'])->name('stocks.print-sku');
            Route::post('stocks/print-sku/update-qty', [StockController::class, 'updatePrintSkuQty'])->name('stocks.print-sku.update-qty');
            Route::match(['get', 'post'], 'stocks/print-sku/pdf', [StockController::class, 'exportPrintSkuPdf'])->name('stocks.print-sku.pdf');
            Route::get('stocks/reconciliation', [StockController::class, 'reconciliation'])->name('stocks.reconciliation');
            Route::get('stocks/reconciliation/export-csv', [StockController::class, 'exportReconciliationCsv'])->name('stocks.reconciliation.export-csv');
            Route::get('stocks/reconciliation/export-pdf', [StockController::class, 'exportReconciliationPdf'])->name('stocks.reconciliation.export-pdf');
            Route::get('stocks/reconciliation/template-csv', [StockController::class, 'downloadOpnameTemplateCsv'])->name('stocks.reconciliation.template-csv');
            Route::post('stocks/reconciliation/reset-zero', [StockController::class, 'resetSellerStockToZero'])->name('stocks.reconciliation.reset-zero');
            Route::post('stocks/reconciliation/apply-opname', [StockController::class, 'applySellerOpname'])->name('stocks.reconciliation.apply-opname');
            Route::get('stocks/logs', [StockController::class, 'logs'])->name('stocks.logs');
            Route::get('stocks', [StockController::class, 'index'])->name('stocks.index');
        });

        // Inventaris Kantor & Peminjaman Seller
        Route::prefix('office-inventory')->name('office-inventory.')->group(function () {
            Route::get('assets', [OfficeAssetController::class, 'index'])->name('assets.index');
            Route::post('assets', [OfficeAssetController::class, 'store'])->name('assets.store');
            Route::match(['put', 'post'], 'assets/{asset}', [OfficeAssetController::class, 'update'])->name('assets.update');
            Route::post('assets/{asset}/restore-damaged', [OfficeAssetController::class, 'restoreDamaged'])->name('assets.restore-damaged');
            Route::delete('assets/{asset}', [OfficeAssetController::class, 'destroy'])->name('assets.destroy');

            Route::get('loans', [OfficeAssetLoanController::class, 'index'])->name('loans.index');
            Route::post('loans', [OfficeAssetLoanController::class, 'store'])->name('loans.store');
            Route::post('loans/{loan}/return', [OfficeAssetLoanController::class, 'returnLoan'])->name('loans.return');
            Route::get('loans/{loan}/pdf', [OfficeAssetLoanController::class, 'streamBeritaAcaraPdf'])->name('loans.pdf');
            Route::delete('loans/{loan}', [OfficeAssetLoanController::class, 'destroy'])->name('loans.destroy');
        });

        // FASE 5: Finance & Reports
        Route::prefix('finance')->name('finance.')->group(function () {
            // Seller Debt
            Route::get('seller-debt', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'index'])->name('seller-debt.index');
            Route::get('seller-debt/chart', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'chart'])->name('seller-debt.chart');
            Route::get('seller-debt/konveksi-simulation', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'konveksiSimulation'])->name('seller-debt.konveksi-simulation');
            Route::get('seller-debt/konveksi-report', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'konveksiReportPage'])->name('seller-debt.konveksi-report');
            Route::get('seller-debt/konveksi-pdf', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'exportAllKonveksiPdf'])->name('seller-debt.konveksi-pdf');
            Route::post('seller-debt/adjustment', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'storeAdjustment'])->name('seller-debt.adjustment.store');
            Route::delete('seller-debt/adjustment/{adjustment}', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'destroyAdjustment'])->name('seller-debt.adjustment.destroy');
            Route::get('seller-debt/{seller}', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'show'])->name('seller-debt.show');
            Route::get('seller-debt/{seller}/konveksi', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'konveksiDetail'])->name('seller-debt.konveksi-detail');
            Route::get('seller-debt/{seller}/sizes', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'sizeDetail'])->name('seller-debt.size-detail');
            Route::get('seller-debt/{seller}/sizes/variant-transactions', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'sizeVariantTransactions'])->name('seller-debt.size-variant-transactions');
            Route::get('seller-debt/{seller}/pdf', [\App\Http\Controllers\Superadmin\SellerDebtController::class, 'exportPdf'])->name('seller-debt.pdf');

            // Tagihan Konveksi
            Route::get('konveksi-debt', [\App\Http\Controllers\Superadmin\KonveksiDebtController::class, 'index'])->name('konveksi-debt.index');
            Route::get('konveksi-debt/{konveksi}', [\App\Http\Controllers\Superadmin\KonveksiDebtController::class, 'show'])->name('konveksi-debt.show');
            Route::post('konveksi-debt/{konveksi}/payment', [\App\Http\Controllers\Superadmin\KonveksiDebtController::class, 'storePayment'])->name('konveksi-debt.payment.store');
            Route::delete('konveksi-debt/payment/{payment}', [\App\Http\Controllers\Superadmin\KonveksiDebtController::class, 'destroyPayment'])->name('konveksi-debt.payment.destroy');

            // Hutang Konveksi (Ringkasan Hutang Seller & HPP per Konveksi)
            Route::get('hutang-konveksi', [\App\Http\Controllers\Superadmin\WarehouseKonveksiDebtController::class, 'index'])->name('hutang-konveksi.index');
            Route::get('hutang-konveksi/{konveksi}', [\App\Http\Controllers\Superadmin\WarehouseKonveksiDebtController::class, 'show'])->name('hutang-konveksi.show');

            // Laporan Penghasilan Seller
            Route::get('seller-income-report', [\App\Http\Controllers\Superadmin\SellerIncomeReportController::class, 'index'])->name('seller-income-report.index');
            Route::get('seller-income-report/pdf', [\App\Http\Controllers\Superadmin\SellerIncomeReportController::class, 'exportPdf'])->name('seller-income-report.pdf');

            // Laporan Keuntungan Per-Periode
            Route::get('profit-report', [\App\Http\Controllers\Superadmin\ProfitReportController::class, 'index'])->name('profit-report.index');
            Route::get('profit-report/pdf', [\App\Http\Controllers\Superadmin\ProfitReportController::class, 'exportPdf'])->name('profit-report.pdf');

            // Bukti Transfer
            Route::put('proof-transfers/{proofTransfer}/status', [\App\Http\Controllers\Superadmin\ProofTransferController::class, 'updateStatus'])->name('proof-transfers.update-status');
            Route::resource('proof-transfers', \App\Http\Controllers\Superadmin\ProofTransferController::class)->except(['create', 'edit', 'show']);
        });

        // FASE 5: Settings, Data Cleaning & Tools
        Route::prefix('settings')->name('settings.')->group(function () {
            // Data Cleaning Shopee Engine
            Route::get('cleaning-data', [\App\Http\Controllers\Superadmin\CleaningDataShopeeController::class, 'index'])->name('cleaning-data');
            Route::post('cleaning-data/process', [\App\Http\Controllers\Superadmin\CleaningDataShopeeController::class, 'process'])->name('cleaning-data.process');

            // Data Cleaning TikTok Shop Engine
            Route::get('cleaning-data-tiktok', [\App\Http\Controllers\Superadmin\CleaningDataTiktokController::class, 'index'])->name('cleaning-data-tiktok');
            Route::post('cleaning-data-tiktok/process', [\App\Http\Controllers\Superadmin\CleaningDataTiktokController::class, 'process'])->name('cleaning-data-tiktok.process');

            // Database Backup
            Route::get('database-backup', [\App\Http\Controllers\Superadmin\SettingsController::class, 'databaseBackup'])->name('database-backup.index');
            Route::get('database-backup/download', [\App\Http\Controllers\Superadmin\SettingsController::class, 'downloadBackup'])->name('database-backup.download');

            // App Settings
            Route::get('app-settings', [\App\Http\Controllers\Superadmin\SettingsController::class, 'appSettings'])->name('app-settings.index');
            Route::post('app-settings', [\App\Http\Controllers\Superadmin\SettingsController::class, 'updateAppSettings'])->name('app-settings.update');

            // Deep Clean
            Route::get('deep-clean', [\App\Http\Controllers\Superadmin\SettingsController::class, 'deepClean'])->name('deep-clean.index');
            Route::post('deep-clean/execute', [\App\Http\Controllers\Superadmin\SettingsController::class, 'executeDeepClean'])->name('deep-clean.execute');

            // Wiki Guide
            Route::get('wiki-guide', [\App\Http\Controllers\Superadmin\SettingsController::class, 'wikiGuide'])->name('wiki-guide.index');

            // Changelog
            Route::get('changelog', [\App\Http\Controllers\Superadmin\SettingsController::class, 'changelog'])->name('changelog.index');
        });
    });

    // PORTAL SELLER / MITRA MOBILE WEB VIEW
    Route::prefix('seller')->name('seller.')->middleware(AccessRoles::middleware(AccessRoles::SELLER_PORTAL))->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Seller\DashboardController::class, 'index'])->name('dashboard');

        // Store Management
        Route::resource('stores', \App\Http\Controllers\Seller\StoreController::class)->except(['create', 'edit', 'show']);

        // FASE 2: Product Catalog & Realtime Stock Monitor
        Route::get('products', [\App\Http\Controllers\Seller\ProductController::class, 'index'])->name('products.index');
        Route::get('stocks', [\App\Http\Controllers\Seller\StockController::class, 'index'])->name('stocks.index');
        Route::get('stocks/product/{product}', [\App\Http\Controllers\Seller\StockDetailController::class, 'showProduct'])->name('stocks.product-detail');

        // FASE 3: Mobile Purchase Orders (PO) Wizard & Invoice PDF
        Route::get('purchase-orders/{purchaseOrder}/pdf', [\App\Http\Controllers\Seller\PurchaseOrderController::class, 'pdf'])->name('purchase-orders.pdf');
        Route::resource('purchase-orders', \App\Http\Controllers\Seller\PurchaseOrderController::class)->except(['show']);

        // FASE 4: Mobile Sales Analytics & Ranking Best Seller
        Route::get('sales', [\App\Http\Controllers\Seller\SalesController::class, 'index'])->name('sales.index');
        Route::get('sales/top-products', [\App\Http\Controllers\Seller\TopProductsController::class, 'index'])->name('sales.top-products');

        // FASE 5: Transparansi Hutang Modal & Mobile Camera Receipt Upload
        Route::get('debt', [\App\Http\Controllers\Seller\DebtController::class, 'index'])->name('debt.index');
        Route::get('debt/settlement', [\App\Http\Controllers\Seller\SettlementController::class, 'create'])->name('debt.settlement.create');
        Route::post('debt/settlement', [\App\Http\Controllers\Seller\SettlementController::class, 'store'])->name('debt.settlement.store');
    });
});

require __DIR__.'/settings.php';

Route::fallback(function () {
    return Inertia::render('Error', ['status' => 404])
        ->toResponse(request())
        ->setStatusCode(404);
});
