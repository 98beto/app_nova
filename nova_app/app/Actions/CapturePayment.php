<?php

namespace App\Actions;

use App\Enums\DeveloperPaymentStatus;
use App\Enums\EarningStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\Application;
use App\Models\DeveloperProfile;
use App\Models\Download;
use App\Models\Payment;
use App\Models\PromotionRedemption;
use App\Services\PayPal\PayPalClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Captures an approved PayPal order and fulfils it exactly once.
 */
class CapturePayment
{
    /** Store commission applied to every paid download. */
    public const float COMMISSION_RATE = 0.03;

    public function __construct(private PayPalClient $paypal) {}

    public function __invoke(Payment $payment): Payment
    {
        if ($payment->status === PaymentStatus::Completed) {
            return $payment;
        }
        if (! in_array($payment->status, [PaymentStatus::Created, PaymentStatus::Approved], true) || $payment->provider_order_id === null) {
            throw ValidationException::withMessages(['payment' => 'Este pago ya no se puede completar. Inicia un nuevo pago.']);
        }
        if ($this->alreadyFulfilled($payment)) {
            // Another order for the same item was captured first: never capture (charge) this one.
            $payment->update(['status' => PaymentStatus::Failed]);
            throw ValidationException::withMessages(['payment' => $payment->purpose === PaymentPurpose::DeveloperActivation
                ? 'Tu cuenta de desarrollador ya está activada. No se realizó ningún cargo.'
                : 'Ya tienes esta aplicación en tu biblioteca. No se realizó ningún cargo.']);
        }

        $result = $this->paypal->captureOrder($payment->provider_order_id);
        $body = $result['body'];
        $capture = Arr::get($body, 'purchase_units.0.payments.captures.0', []);
        $issue = Arr::get($body, 'details.0.issue');

        if ($result['successful'] && ($body['status'] ?? null) === 'COMPLETED' && ($capture['status'] ?? null) === 'COMPLETED') {
            if (! $this->matches($payment, $capture)) {
                $this->fail($payment, PaymentStatus::Failed, $body);
                throw ValidationException::withMessages(['payment' => 'PayPal devolvió un importe que no coincide con el pago. No se activó ningún cambio.']);
            }

            return $this->complete($payment, (string) $capture['id'], $body);
        }

        if ($issue === 'ORDER_NOT_APPROVED') {
            throw ValidationException::withMessages(['payment' => 'El pago aún no fue aprobado en PayPal.']);
        }
        if (in_array($capture['status'] ?? null, ['PENDING'], true)) {
            $payment->update(['status' => PaymentStatus::Approved, 'provider_response' => $body]);
            throw ValidationException::withMessages(['payment' => 'PayPal dejó el pago pendiente de confirmación.']);
        }

        $this->fail($payment, $issue === 'INSTRUMENT_DECLINED' || ($capture['status'] ?? null) === 'DECLINED' ? PaymentStatus::Denied : PaymentStatus::Failed, $body);
        throw ValidationException::withMessages(['payment' => 'PayPal rechazó el método de pago. Prueba con otra cuenta Sandbox.']);
    }

    /** @return array{store_commission: string, developer_net: string} */
    public static function breakdown(string $price): array
    {
        $commission = round((float) $price * self::COMMISSION_RATE, 2);

        return [
            'store_commission' => number_format($commission, 2, '.', ''),
            'developer_net' => number_format(round((float) $price - $commission, 2), 2, '.', ''),
        ];
    }

    private function alreadyFulfilled(Payment $payment): bool
    {
        if ($payment->purpose === PaymentPurpose::DeveloperActivation) {
            return DeveloperProfile::query()->where('user_id', $payment->user_id)
                ->where('payment_status', DeveloperPaymentStatus::Paid->value)->exists();
        }

        return Download::query()->where('user_id', $payment->user_id)
            ->where('application_id', $payment->application_id)->exists();
    }

    /** @param array<string, mixed> $capture */
    private function matches(Payment $payment, array $capture): bool
    {
        return Arr::get($capture, 'amount.currency_code') === $payment->currency
            && number_format((float) Arr::get($capture, 'amount.value', -1), 2, '.', '') === (string) $payment->amount
            && (string) Arr::get($capture, 'custom_id', $payment->id) === (string) $payment->id
            && is_string($capture['id'] ?? null);
    }

    /** @param array<string, mixed> $body */
    private function complete(Payment $payment, string $captureId, array $body): Payment
    {
        return DB::transaction(function () use ($payment, $captureId, $body): Payment {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === PaymentStatus::Completed) {
                return $payment;
            }
            $payment->update([
                'status' => PaymentStatus::Completed,
                'provider_capture_id' => $captureId,
                'provider_response' => $body,
                'paid_at' => now(),
            ]);

            if ($payment->purpose === PaymentPurpose::DeveloperActivation) {
                $profile = DeveloperProfile::query()->where('user_id', $payment->user_id)->lockForUpdate()->firstOrFail();
                $profile->update(['payment_status' => DeveloperPaymentStatus::Paid, 'activated_at' => now()]);

                return $payment;
            }

            $application = Application::query()->whereKey($payment->application_id)->lockForUpdate()->firstOrFail();
            $download = Download::query()->where('user_id', $payment->user_id)->where('application_id', $application->id)->lockForUpdate()->first();
            if ($download === null) {
                $download = Download::query()->create([
                    'user_id' => $payment->user_id,
                    'application_id' => $application->id,
                    'payment_id' => $payment->id,
                    'promotion_id' => $payment->promotion_id,
                    'downloaded_at' => now(),
                    'price_paid' => $payment->amount,
                    ...self::breakdown((string) $payment->amount),
                ]);
                $download->earning()->create([
                    'developer_id' => $application->developer_id,
                    'gross_amount' => $download->price_paid,
                    'commission_amount' => $download->store_commission,
                    'net_amount' => $download->developer_net,
                    'status' => EarningStatus::Available,
                    'available_at' => now(),
                ]);
                if ($payment->promotion_id !== null && (float) $payment->discount_amount > 0) {
                    PromotionRedemption::query()->create([
                        'promotion_id' => $payment->promotion_id,
                        'user_id' => $payment->user_id,
                        'download_id' => $download->id,
                        'discount_amount' => $payment->discount_amount,
                        'redeemed_at' => now(),
                    ]);
                }
            }

            return $payment;
        });
    }

    /** @param array<string, mixed> $body */
    private function fail(Payment $payment, PaymentStatus $status, array $body): void
    {
        DB::transaction(function () use ($payment, $status, $body): void {
            $payment->update(['status' => $status, 'provider_response' => $body]);
            if ($payment->purpose === PaymentPurpose::DeveloperActivation) {
                DeveloperProfile::query()->where('user_id', $payment->user_id)
                    ->where('payment_status', DeveloperPaymentStatus::Pending->value)
                    ->update(['payment_status' => DeveloperPaymentStatus::Failed->value]);
            }
        });
    }
}
