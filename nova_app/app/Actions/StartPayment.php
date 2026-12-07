<?php

namespace App\Actions;

use App\Enums\DeveloperPaymentStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\Download;
use App\Models\Payment;
use App\Models\User;
use App\Services\PayPal\PayPalClient;
use App\Services\PayPal\PayPalException;
use App\Services\PromotionPricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a local payment and its PayPal order. Amounts never come from the client.
 */
class StartPayment
{
    public function __construct(private PayPalClient $paypal, private PromotionPricing $pricing) {}

    public function activation(User $user): Payment
    {
        $profile = $user->developerProfile;
        abort_unless($user->role === UserRole::Developer && $profile !== null, 403);
        if ($profile->payment_status === DeveloperPaymentStatus::Paid) {
            throw ValidationException::withMessages(['payment' => 'Tu cuenta de desarrollador ya está activada.']);
        }
        $this->ensureConfigured();
        $payment = Payment::query()->create([
            'user_id' => $user->id,
            'purpose' => PaymentPurpose::DeveloperActivation,
            'amount' => number_format((float) config('services.paypal.developer_fee'), 2, '.', ''),
            'currency' => $this->paypal->currency(),
            'status' => PaymentStatus::Created,
        ]);

        return $this->order($payment, "Activación de desarrollador · {$profile->company_name}");
    }

    public function purchase(User $user, Application $application): Payment
    {
        $payment = DB::transaction(function () use ($user, $application): Payment {
            $application = Application::query()->visible()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ((float) $application->price === 0.0) {
                throw ValidationException::withMessages(['application' => 'Esta aplicación es gratuita; instálala directamente.']);
            }
            if ($application->developer_id === $user->developerProfile?->id) {
                throw ValidationException::withMessages(['application' => 'No puedes comprar tu propia aplicación.']);
            }
            if ($user->birth_date->diffInYears(today(), false) < $application->minimum_age) {
                throw ValidationException::withMessages(['application' => 'No cumples la edad mínima de esta aplicación.']);
            }
            if (Download::query()->where('user_id', $user->id)->where('application_id', $application->id)->exists()) {
                throw ValidationException::withMessages(['application' => 'Ya tienes esta aplicación en tu biblioteca.']);
            }
            $offer = $this->pricing->best($user, $application, lock: true);
            if ($offer !== null && (float) $offer['final_price'] === 0.0) {
                throw ValidationException::withMessages(['application' => 'Con tu promoción esta aplicación es gratis: descárgala directamente.']);
            }
            $this->ensureConfigured();

            return Payment::query()->create([
                'user_id' => $user->id,
                'application_id' => $application->id,
                'purpose' => PaymentPurpose::ApplicationPurchase,
                'amount' => $offer['final_price'] ?? $application->price,
                'promotion_id' => $offer['promotion']->id ?? null,
                'discount_amount' => $offer['discount'] ?? '0.00',
                'currency' => $this->paypal->currency(),
                'status' => PaymentStatus::Created,
            ]);
        });

        return $this->order($payment, "Compra de {$application->name} en AppNova");
    }

    private function order(Payment $payment, string $description): Payment
    {
        try {
            $payment->update(['provider_order_id' => $this->paypal->createOrder($payment, $description)]);
        } catch (PayPalException $exception) {
            $payment->update(['status' => PaymentStatus::Failed]);
            throw $exception;
        }

        return $payment;
    }

    private function ensureConfigured(): void
    {
        if (! $this->paypal->isConfigured()) {
            throw new PayPalException('PayPal Sandbox no está configurado en el servidor.');
        }
    }
}
