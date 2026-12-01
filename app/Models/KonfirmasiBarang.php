<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KonfirmasiBarang extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'konfirmasi_barang';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'tanggal',
        'period_id',
        'periode',
        'seller_id',
        'nama_seller',
        'store_id',
        'toko_seller',
        'stock_out_id',
        'barang_awal',
        'size_awal',
        'barang_awal_variant_id',
        'hpp_awal',
        'total_hpp_awal',
        'total_hpp_konfirmasi',
        'selisih_profit',
        'status',
        'applied_at',
        'applied_stock_out_id',
        'total_qty',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'total_qty' => 'integer',
            'hpp_awal' => 'decimal:2',
            'total_hpp_awal' => 'decimal:2',
            'total_hpp_konfirmasi' => 'decimal:2',
            'selisih_profit' => 'decimal:2',
            'applied_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(KonfirmasiBarangItem::class, 'konfirmasi_barang_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function stockOut(): BelongsTo
    {
        return $this->belongsTo(StockOut::class);
    }

    public function appliedStockOut(): BelongsTo
    {
        return $this->belongsTo(StockOut::class, 'applied_stock_out_id');
    }

    public function barangAwalVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'barang_awal_variant_id');
    }

    public function stockOutItems(): HasMany
    {
        return $this->hasMany(StockOutItem::class, 'konfirmasi_barang_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
