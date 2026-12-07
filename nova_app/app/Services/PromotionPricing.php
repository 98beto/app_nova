<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves the best running promotion assigned to a user for a paid application.
 * Prices are always computed here, on the server.
 */
class PromotionPricing
{
    /**
     * @return array{promotion: Promotion, price: string, discount: string, final_price: string}|null
     */
    public function best(?User $user, Application $application, bool $lock = false): ?array
    {
        $price = number_format((float) $application->price, 2, '.', '');
        if ($user === null || (float) $price <= 0) {
            return null;
        }

        $query = Promotion::query()->running()
            ->whereHas('users', fn (Builder $users) => $users->whereKey($user->id))
            ->where(fn (Builder $scope) => $scope->where('all_applications', true)
                ->orWhereHas('applications', fn (Builder $applications) => $applications->whereKey($application->id)))
            ->orderBy('id');
        if ($lock) {
            // Serialises redemptions of the same promotion so max_redemptions holds.
            $query->lockForUpdate();
        }

        $best = null;
        foreach ($query->get() as $promotion) {
            if ($promotion->max_redemptions !== null && $promotion->redemptions()->count() >= $promotion->max_redemptions) {
                continue;
            }
            $discount = $promotion->discountFor($price);
            if ((float) $discount > 0 && ($best === null || (float) $discount > (float) $best['discount'])) {
                $best = [
                    'promotion' => $promotion,
                    'price' => $price,
                    'discount' => $discount,
                    'final_price' => number_format(round((float) $price - (float) $discount, 2), 2, '.', ''),
                ];
            }
        }

        return $best;
    }

    /**
     * Public shape of the user's best offer for the application detail page.
     *
     * @return array{id: int, name: string, message: string|null, discount_label: string, price: string, discount: string, final_price: string, ends_at: string}|null
     */
    public function offer(?User $user, Application $application): ?array
    {
        $best = $this->best($user, $application);

        return $best === null ? null : [
            'id' => $best['promotion']->id,
            'name' => $best['promotion']->name,
            'message' => $best['promotion']->message,
            'discount_label' => $best['promotion']->discountLabel(),
            'price' => $best['price'],
            'discount' => $best['discount'],
            'final_price' => $best['final_price'],
            'ends_at' => $best['promotion']->ends_at->toISOString(),
        ];
    }
}
