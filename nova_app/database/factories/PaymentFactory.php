<?php

namespace Database\Factories;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'application_id' => null,
            'purpose' => PaymentPurpose::DeveloperActivation,
            'provider' => 'paypal',
            'provider_order_id' => 'ORDER-'.Str::upper(Str::random(12)),
            'provider_capture_id' => null,
            'amount' => '25.00',
            'currency' => 'USD',
            'status' => PaymentStatus::Created,
            'provider_response' => null,
            'paid_at' => null,
        ];
    }

    public function purchase(Application $application): static
    {
        return $this->state(fn (): array => [
            'application_id' => $application->id,
            'purpose' => PaymentPurpose::ApplicationPurchase,
            'amount' => $application->price,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentStatus::Completed,
            'provider_capture_id' => 'CAPTURE-'.Str::upper(Str::random(12)),
            'paid_at' => now(),
        ]);
    }
}
