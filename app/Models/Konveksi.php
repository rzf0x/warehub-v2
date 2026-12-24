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

    protected static ?string $phoneColumnCache = null;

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

    /**
     * Legacy MySQL schema uses `contact` while newer migration uses `phone`.
     */
    public static function getPhoneColumn(): string
    {
        if (static::$phoneColumnCache === null) {
            try {
                $columns = Schema::getColumnListing('konveksis');
                if (in_array('phone', $columns, true)) {
                    static::$phoneColumnCache = 'phone';
                } elseif (in_array('contact', $columns, true)) {
                    static::$phoneColumnCache = 'contact';
                } else {
                    static::$phoneColumnCache = 'phone';
                }
            } catch (\Throwable) {
                static::$phoneColumnCache = 'phone';
            }
        }

        return static::$phoneColumnCache;
    }

    public static function resetSchemaCache(): void
    {
        static::$hasIsActiveColumnCache = null;
        static::$phoneColumnCache = null;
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
        'contact',
        'address',
        'color',
    ];

    protected $appends = ['phone'];

    public function getPhoneAttribute(): ?string
    {
        return $this->attributes['phone'] ?? $this->attributes['contact'] ?? null;
    }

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
