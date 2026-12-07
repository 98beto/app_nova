<?php

namespace App\Models;

use Database\Factories\DownloadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $application_id
 * @property int|null $payment_id
 * @property int|null $promotion_id
 * @property Carbon $downloaded_at
 * @property numeric-string $price_paid
 * @property numeric-string $store_commission
 * @property numeric-string $developer_net
 * @property-read Application $application
 * @property-read Payment|null $payment
 * @property-read Promotion|null $promotion
 * @property-read PromotionRedemption|null $redemption
 */
#[Fillable(['user_id', 'application_id', 'payment_id', 'promotion_id', 'downloaded_at', 'price_paid', 'store_commission', 'developer_net'])]
class Download extends Model
{
    /** @use HasFactory<DownloadFactory> */
    use HasFactory;

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Promotion, $this> */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** @return HasOne<PromotionRedemption, $this> */
    public function redemption(): HasOne
    {
        return $this->hasOne(PromotionRedemption::class);
    }

    /** @return HasOne<DeveloperEarning, $this> */
    public function earning(): HasOne
    {
        return $this->hasOne(DeveloperEarning::class);
    }

    protected function casts(): array
    {
        return [
            'downloaded_at' => 'datetime',
            'price_paid' => 'decimal:2',
            'store_commission' => 'decimal:2',
            'developer_net' => 'decimal:2',
        ];
    }
}
