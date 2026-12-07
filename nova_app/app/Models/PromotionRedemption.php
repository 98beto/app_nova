<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $promotion_id
 * @property int $user_id
 * @property int $download_id
 * @property numeric-string $discount_amount
 * @property Carbon $redeemed_at
 * @property-read Promotion $promotion
 * @property-read User $user
 * @property-read Download $download
 */
#[Fillable(['promotion_id', 'user_id', 'download_id', 'discount_amount', 'redeemed_at'])]
class PromotionRedemption extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Promotion, $this> */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Download, $this> */
    public function download(): BelongsTo
    {
        return $this->belongsTo(Download::class);
    }

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
            'redeemed_at' => 'datetime',
        ];
    }
}
