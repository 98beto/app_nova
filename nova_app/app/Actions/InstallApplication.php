<?php

namespace App\Actions;

use App\Models\Application;
use App\Models\Download;
use App\Models\PromotionRedemption;
use App\Models\User;
use App\Services\PromotionPricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstallApplication
{
    public function __construct(private PromotionPricing $pricing) {}

    public function __invoke(User $user, Application $application): Download
    {
        return DB::transaction(function () use ($user, $application): Download {
            $application = Application::query()->visible()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ($user->birth_date->diffInYears(today(), false) < $application->minimum_age) {
                throw ValidationException::withMessages(['application' => 'No cumples la edad mínima de esta aplicación.']);
            }
            $existing = Download::query()->where('user_id', $user->id)->where('application_id', $application->id)->first();
            if ($existing !== null) {
                return $existing;
            }
            if ((float) $application->price === 0.0) {
                return Download::query()->create(['user_id' => $user->id, 'application_id' => $application->id, 'downloaded_at' => now()]);
            }

            // A paid app is only installed without PayPal when a promotion covers its whole price.
            $offer = $this->pricing->best($user, $application, lock: true);
            if ($offer === null || (float) $offer['final_price'] !== 0.0) {
                throw ValidationException::withMessages(['application' => 'Esta aplicación es de pago. Cómprala con PayPal para añadirla a tu biblioteca.']);
            }
            $download = Download::query()->create([
                'user_id' => $user->id,
                'application_id' => $application->id,
                'promotion_id' => $offer['promotion']->id,
                'downloaded_at' => now(),
            ]);
            PromotionRedemption::query()->create([
                'promotion_id' => $offer['promotion']->id,
                'user_id' => $user->id,
                'download_id' => $download->id,
                'discount_amount' => $offer['discount'],
                'redeemed_at' => now(),
            ]);

            return $download;
        });
    }
}
