<?php

namespace App\Models;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $application_id
 * @property PaymentPurpose $purpose
 * @property string $provider
 * @property string|null $provider_order_id
 * @property string|null $provider_capture_id
 * @property numeric-string $amount
 * @property string $currency
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $provider_response
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read Application|null $application
 * @property-read Download|null $download
 */
#[Fillable(['user_id', 'application_id', 'purpose', 'provider', 'provider_order_id', 'provider_capture_id', 'amount', 'currency', 'status', 'provider_response', 'paid_at'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return HasOne<Download, $this> */
    public function download(): HasOne
    {
        return $this->hasOne(Download::class);
    }

    protected function casts(): array
    {
        return [
            'purpose' => PaymentPurpose::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'provider_response' => 'array',
            'paid_at' => 'datetime',
        ];
    }
}
