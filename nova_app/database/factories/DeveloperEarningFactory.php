<?php

namespace Database\Factories;

use App\Enums\EarningStatus;
use App\Models\DeveloperEarning;
use App\Models\DeveloperProfile;
use App\Models\Download;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeveloperEarning>
 */
class DeveloperEarningFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'developer_id' => DeveloperProfile::factory(),
            'download_id' => Download::factory(),
            'gross_amount' => '2.99',
            'commission_amount' => '0.09',
            'net_amount' => '2.90',
            'status' => EarningStatus::Available,
            'available_at' => now(),
            'paid_at' => null,
        ];
    }
}
