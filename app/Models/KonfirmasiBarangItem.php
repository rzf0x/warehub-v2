<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KonfirmasiBarangItem extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'konfirmasi_barang_items';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'konfirmasi_barang_id',
        'product_variant_id',
        'barang_konfirmasi',
        'size',
        'qty',
        'hpp',
        'subtotal_hpp',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'hpp' => 'decimal:2',
            'subtotal_hpp' => 'decimal:2',
        ];
    }

    public function konfirmasiBarang(): BelongsTo
    {
        return $this->belongsTo(KonfirmasiBarang::class, 'konfirmasi_barang_id');
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
