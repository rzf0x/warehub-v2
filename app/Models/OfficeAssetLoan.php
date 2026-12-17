<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OfficeAssetLoan extends Model
{
    use HasFactory;

    /**
     * @var array<string, bool>
     */
    protected static array $hasTableCache = [];

    protected $fillable = [
        'uuid',
        'loan_code',
        'office_asset_id',
        'seller_id',
        'borrower_pic',
        'borrower_phone',
        'qty',
        'returned_qty',
        'borrow_date',
        'due_date',
        'return_date',
        'status',
        'condition_out',
        'condition_in',
        'purpose',
        'handover_photo_path',
        'return_photo_path',
        'note',
        'return_note',
        'handed_by',
        'received_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'returned_qty' => 'integer',
            'borrow_date' => 'date',
            'due_date' => 'date',
            'return_date' => 'date',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $loan) {
            if (empty($loan->uuid)) {
                $loan->uuid = (string) Str::uuid();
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
                static::$hasTableCache[$conn] = Schema::hasTable('office_asset_loans');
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

    public static function generateNextLoanCode(?string $dateStr = null): string
    {
        $ym = $dateStr ? date('Ym', strtotime($dateStr)) : now()->format('Ym');
        $prefix = "BA-INV-{$ym}-";

        if (! static::hasTableExists()) {
            return $prefix.'0001';
        }

        $latestCode = static::where('loan_code', 'like', "{$prefix}%")
            ->orderByDesc('loan_code')
            ->value('loan_code');

        $seq = 1;
        if (is_string($latestCode) && str_starts_with($latestCode, $prefix)) {
            $suffix = substr($latestCode, strlen($prefix));
            if (ctype_digit($suffix)) {
                $seq = (int) $suffix + 1;
            }
        }

        do {
            $code = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $exists = static::where('loan_code', $code)->exists();
            $seq++;
        } while ($exists);

        return $code;
    }

    public function remainingQty(): int
    {
        return max(0, (int) $this->qty - (int) $this->returned_qty);
    }

    public function isActiveLoan(): bool
    {
        return in_array($this->status, ['borrowed', 'partial_returned'], true) && $this->remainingQty() > 0;
    }

    public function isOverdue(): bool
    {
        if (! $this->isActiveLoan() || ! $this->due_date) {
            return false;
        }

        return $this->due_date->lt(now()->startOfDay());
    }

    /**
     * @return BelongsTo<OfficeAsset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(OfficeAsset::class, 'office_asset_id');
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
    public function handedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
