<?php

namespace App\Models;

use App\Enums\EarningStatus;
use Database\Factories\DeveloperEarningFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $developer_id
 * @property int $download_id
 * @property numeric-string $gross_amount
 * @property numeric-string $commission_amount
 * @property numeric-string $net_amount
 * @property EarningStatus $status
 * @property Carbon|null $available_at
 * @property Carbon|null $paid_at
 * @property-read Download $download
 */
#[Fillable(['developer_id', 'download_id', 'gross_amount', 'commission_amount', 'net_amount', 'status', 'available_at', 'paid_at'])]
class DeveloperEarning extends Model
{
    /** @use HasFactory<DeveloperEarningFactory> */
    use HasFactory;

    /** @return BelongsTo<DeveloperProfile, $this> */
    public function developer(): BelongsTo
    {
        return $this->belongsTo(DeveloperProfile::class, 'developer_id');
    }

    /** @return BelongsTo<Download, $this> */
    public function download(): BelongsTo
    {
        return $this->belongsTo(Download::class);
    }

    protected function casts(): array
    {
        return [
            'status' => EarningStatus::class,
            'gross_amount' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'available_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }
}
