<?php

namespace Database\Factories;

use App\Enums\PromotionAudience;
use App\Enums\PromotionDiscountType;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => User::factory()->state(['role' => 'admin']),
            'name' => 'Promoción '.fake()->word(),
            'message' => '20% de descuento en apps seleccionadas',
            'code' => 'PROMO-'.Str::upper(Str::random(8)),
            'discount_type' => PromotionDiscountType::Percentage,
            'discount_value' => '20.00',
            'all_applications' => true,
            'audience' => PromotionAudience::Selected,
            'audience_rules' => null,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(30),
            'max_redemptions' => null,
            'is_active' => true,
        ];
    }

    public function fixed(string $amount): static
    {
        return $this->state(fn (): array => ['discount_type' => PromotionDiscountType::Fixed, 'discount_value' => $amount]);
    }

    public function percentage(string $value): static
    {
        return $this->state(fn (): array => ['discount_type' => PromotionDiscountType::Percentage, 'discount_value' => $value]);
    }
}
