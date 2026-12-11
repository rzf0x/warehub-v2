<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Konveksi extends Model
{
    use HasFactory;

    protected static ?bool $hasIsActiveColumnCache = null;

    public static function hasIsActiveColumn(): bool
    {
        if (static::$hasIsActiveColumnCache === null) {
            try {
                static::$hasIsActiveColumnCache = Schema::hasColumn('konveksis', 'is_active');
            } catch (\Throwable) {
                static::$hasIsActiveColumnCache = false;
            }
        }

        return static::$hasIsActiveColumnCache;
    }

    public static function resetSchemaCache(): void
    {
        static::$hasIsActiveColumnCache = null;
    }

    public function scopeActive($query)
    {
        if (static::hasIsActiveColumn()) {
            $query->where($this->getTable() . '.is_active', true);
        }

        return $query;
    }

    protected $fillable = [
        'user_id',
        'name',
        'is_active',
        'phone',
        'address',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function stockInItems(): HasMany
    {
        return $this->hasMany(StockInItem::class);
    }

    public function stockOutItems(): HasMany
    {
        return $this->hasMany(StockOutItem::class);
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(KonveksiPayment::class);
    }
}
