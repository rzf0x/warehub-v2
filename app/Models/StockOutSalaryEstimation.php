<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StockOutSalaryEstimation extends Model
{
    use HasFactory;

    /**
     * @var array<string, bool>
     */
    protected static array $hasTableCache = [];

    protected $fillable = [
        'period_id',
        'seller_id',
        'seller_key',
        'ads_expense',
        'operational_atk_expense',
        'assistant_percent',
        'note',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'ads_expense' => 'decimal:2',
            'operational_atk_expense' => 'decimal:2',
            'assistant_percent' => 'decimal:3',
        ];
    }

    public static function hasTableExists(): bool
    {
        $conn = 'default';
        try {
            $conn = DB::connection()->getName() ?? 'default';
            if (! array_key_exists($conn, static::$hasTableCache)) {
                static::$hasTableCache[$conn] = Schema::hasTable('stock_out_salary_estimations');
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

    public static function makeSellerKey(?int $sellerId): string
    {
        return $sellerId && $sellerId > 0 ? "seller:{$sellerId}" : 'unassigned';
    }

    /**
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    /**
     * @return BelongsTo<Seller, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
