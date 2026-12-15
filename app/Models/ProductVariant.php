<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class ProductVariant extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>|null
     */
    protected static ?array $columnsCache = null;

    /**
     * @return array<int, string>
     */
    public static function getTableColumns(): array
    {
        if (static::$columnsCache === null) {
            try {
                static::$columnsCache = Schema::getColumnListing('product_variants');
            } catch (\Throwable) {
                static::$columnsCache = ['id', 'product_id', 'sku', 'size', 'color', 'price'];
            }
        }

        return static::$columnsCache;
    }

    public static function hasColumn(string $column): bool
    {
        return in_array($column, static::getTableColumns(), true);
    }

    /**
     * Filter desired column names against actual table schema.
     *
     * @param  array<int, string>  $desired
     * @return array<int, string>
     */
    public static function availableColumns(array $desired): array
    {
        $existing = static::getTableColumns();
        if ($existing === []) {
            return ['*'];
        }

        return array_values(array_intersect($desired, $existing));
    }

    public static function resetSchemaCache(): void
    {
        static::$columnsCache = null;
    }

    protected $fillable = [
        'product_id',
        'sku',
        'size',
        'color',
        'price',
        'selling_price',
        'barcode',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'selling_price' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function bundleAsBundle(): HasMany
    {
        return $this->hasMany(BundleItem::class, 'bundle_variant_id');
    }

    public function bundleAsComponent(): HasMany
    {
        return $this->hasMany(BundleItem::class, 'component_variant_id');
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function stockInItems(): HasMany
    {
        return $this->hasMany(StockInItem::class);
    }

    public function stockOutItems(): HasMany
    {
        return $this->hasMany(StockOutItem::class);
    }

    public function stockOpnameItems(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function stockLogs(): HasMany
    {
        return $this->hasMany(StockLog::class);
    }
}
