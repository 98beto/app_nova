<?php

namespace App\Models;

use App\Enums\PromotionAudience;
use App\Enums\PromotionDiscountType;
use Database\Factories\PromotionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $created_by
 * @property string $name
 * @property string|null $message
 * @property string $code
 * @property PromotionDiscountType $discount_type
 * @property numeric-string $discount_value
 * @property bool $all_applications
 * @property PromotionAudience $audience
 * @property array<string, mixed>|null $audience_rules
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int|null $max_redemptions
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property-read User $creator
 */
#[Fillable(['created_by', 'name', 'message', 'code', 'discount_type', 'discount_value', 'all_applications', 'audience', 'audience_rules', 'starts_at', 'ends_at', 'max_redemptions', 'is_active'])]
class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsToMany<Application, $this> */
    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class, 'promotion_applications');
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'promotion_users')->withPivot('assigned_at');
    }

    /** @return HasMany<PromotionRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PromotionRedemption::class);
    }

    /**
     * Active promotions inside their validity window.
     *
     * @param  Builder<Promotion>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->where('is_active', true)->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    public function isRunning(): bool
    {
        return $this->is_active && $this->starts_at->lte(now()) && $this->ends_at->gt(now());
    }

    /** Discount for one purchase at this price; never more than the price itself. */
    public function discountFor(string $price): string
    {
        $amount = $this->discount_type === PromotionDiscountType::Percentage
            ? round((float) $price * (float) $this->discount_value / 100, 2)
            : (float) $this->discount_value;

        return number_format(min($amount, (float) $price), 2, '.', '');
    }

    /** Short human label such as "20%" or "$1.50". */
    public function discountLabel(): string
    {
        return $this->discount_type === PromotionDiscountType::Percentage
            ? rtrim(rtrim((string) $this->discount_value, '0'), '.').'%'
            : '$'.$this->discount_value;
    }

    protected function casts(): array
    {
        return [
            'discount_type' => PromotionDiscountType::class,
            'discount_value' => 'decimal:2',
            'all_applications' => 'boolean',
            'audience' => PromotionAudience::class,
            'audience_rules' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_redemptions' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
