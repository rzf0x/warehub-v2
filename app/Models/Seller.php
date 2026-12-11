<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Seller extends Model
{
    use HasFactory;

    protected static ?bool $hasUuidColumnCache = null;

    protected static ?bool $hasIsActiveColumnCache = null;

    public static function hasUuidColumn(): bool
    {
        if (static::$hasUuidColumnCache === null) {
            try {
                static::$hasUuidColumnCache = Schema::hasColumn('sellers', 'uuid');
            } catch (\Throwable) {
                static::$hasUuidColumnCache = true;
            }
        }

        return static::$hasUuidColumnCache;
    }

    public static function hasIsActiveColumn(): bool
    {
        if (static::$hasIsActiveColumnCache === null) {
            try {
                static::$hasIsActiveColumnCache = Schema::hasColumn('sellers', 'is_active');
            } catch (\Throwable) {
                static::$hasIsActiveColumnCache = false;
            }
        }

        return static::$hasIsActiveColumnCache;
    }

    public static function resetSchemaCache(): void
    {
        static::$hasUuidColumnCache = null;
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
        'uuid',
        'user_id',
        'brand_id',
        'seller_name',
        'is_active',
        'phone',
        'address',
        'stock_thresholds',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($seller) {
            if (static::hasUuidColumn() && empty($seller->uuid)) {
                $seller->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return static::hasUuidColumn() ? 'uuid' : 'id';
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if (static::hasUuidColumn()) {
            return $this->where('uuid', $value)
                ->orWhere('id', is_numeric($value) ? (int) $value : 0)
                ->firstOrFail();
        }

        return $this->where('id', is_numeric($value) ? (int) $value : 0)
            ->firstOrFail();
    }

    protected $appends = ['name'];

    public function getNameAttribute(): ?string
    {
        return $this->attributes['seller_name'] ?? null;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'stock_thresholds' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function pengadaans(): BelongsToMany
    {
        return $this->belongsToMany(Pengadaan::class, 'pengadaan_seller');
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function manualGlobalProducts(): HasMany
    {
        return $this->hasMany(ManualGlobalProduct::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function sellerDebtAdjustments(): HasMany
    {
        return $this->hasMany(SellerDebtAdjustment::class);
    }

    public function proofTransfers(): HasMany
    {
        return $this->hasMany(ProofTransfer::class);
    }
}
