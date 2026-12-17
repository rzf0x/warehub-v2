<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OfficeAsset extends Model
{
    use HasFactory;

    /**
     * @var array<string, bool>
     */
    protected static array $hasTableCache = [];

    protected $fillable = [
        'uuid',
        'asset_code',
        'name',
        'category',
        'brand_model',
        'serial_number',
        'total_qty',
        'available_qty',
        'borrowed_qty',
        'damaged_lost_qty',
        'purchase_price',
        'condition',
        'location',
        'photo_path',
        'note',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'total_qty' => 'integer',
            'available_qty' => 'integer',
            'borrowed_qty' => 'integer',
            'damaged_lost_qty' => 'integer',
            'purchase_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $asset) {
            if (empty($asset->uuid)) {
                $asset->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public static function hasTableExists(): bool
    {
        try {
            $conn = DB::connection()->getName() ?? 'default';
            if (! array_key_exists($conn, static::$hasTableCache)) {
                static::$hasTableCache[$conn] = Schema::hasTable('office_assets');
            }

            return static::$hasTableCache[$conn];
        } catch (\Throwable) {
            return false;
        }
    }

    public static function resetSchemaCache(): void
    {
        static::$hasTableCache = [];
    }

    public static function generateNextCode(): string
    {
        $lastId = static::hasTableExists() ? ((int) static::max('id') + 1) : 1;

        do {
            $code = 'INV-'.str_pad((string) $lastId, 4, '0', STR_PAD_LEFT);
            $exists = static::hasTableExists() && static::where('asset_code', $code)->exists();
            $lastId++;
        } while ($exists);

        return $code;
    }

    /**
     * @return HasMany<OfficeAssetLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(OfficeAssetLoan::class, 'office_asset_id');
    }

    /**
     * @return HasMany<OfficeAssetLoan, $this>
     */
    public function activeLoans(): HasMany
    {
        return $this->hasMany(OfficeAssetLoan::class, 'office_asset_id')
            ->whereIn('status', ['borrowed', 'partial_returned']);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
