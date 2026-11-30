<?php

namespace App\Services\PayPal;

use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Minimal PayPal REST client (Orders v2). Amounts always come from the server-side Payment.
 */
class PayPalClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.paypal.client_id')) && filled(config('services.paypal.client_secret'));
    }

    public function clientId(): ?string
    {
        return $this->isConfigured() ? (string) config('services.paypal.client_id') : null;
    }

    public function currency(): string
    {
        return (string) config('services.paypal.currency', 'USD');
    }

    /** Creates a CAPTURE order for the payment and returns the PayPal order ID. */
    public function createOrder(Payment $payment, string $description): string
    {
        $response = $this->send(fn (PendingRequest $request): Response => $request
            ->withHeaders(['PayPal-Request-Id' => "appnova-order-{$payment->id}"])
            ->post('/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => "payment-{$payment->id}",
                    'custom_id' => (string) $payment->id,
                    'description' => mb_substr($description, 0, 127),
                    'amount' => ['currency_code' => $payment->currency, 'value' => (string) $payment->amount],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'brand_name' => (string) config('app.name', 'AppNova'),
                    'shipping_preference' => 'NO_SHIPPING',
                    'user_action' => 'PAY_NOW',
                ]]],
            ]));

        $orderId = $response->json('id');
        if (! $response->successful() || ! is_string($orderId) || $orderId === '') {
            throw new PayPalException('PayPal no pudo crear la orden de pago.');
        }

        return $orderId;
    }

    /**
     * Captures an approved order. Business failures (declined, not approved) are returned, not thrown.
     *
     * @return array{successful: bool, status: int, body: array<string, mixed>}
     */
    public function captureOrder(string $orderId): array
    {
        $response = $this->send(fn (PendingRequest $request): Response => $request
            ->withHeaders(['PayPal-Request-Id' => "appnova-capture-{$orderId}"])
            ->withBody('{}', 'application/json')
            ->post('/v2/checkout/orders/'.rawurlencode($orderId).'/capture'));

        if ($response->serverError()) {
            throw new PayPalException('PayPal no está disponible en este momento. Inténtalo de nuevo.');
        }

        return ['successful' => $response->successful(), 'status' => $response->status(), 'body' => (array) $response->json()];
    }

    /** @param callable(PendingRequest): Response $callback */
    private function send(callable $callback): Response
    {
        if (! $this->isConfigured()) {
            throw new PayPalException('PayPal Sandbox no está configurado en el servidor.');
        }

        try {
            $response = $callback(Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(20)->withToken($this->accessToken()));
            if ($response->status() === 401) {
                Cache::forget($this->tokenCacheKey());
                $response = $callback(Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(20)->withToken($this->accessToken()));
            }

            return $response;
        } catch (ConnectionException) {
            throw new PayPalException('No se pudo conectar con PayPal. Inténtalo de nuevo.');
        }
    }

    private function accessToken(): string
    {
        $token = Cache::get($this->tokenCacheKey());
        if (is_string($token) && $token !== '') {
            return $token;
        }

        $response = Http::baseUrl($this->baseUrl())->acceptJson()->asForm()->timeout(20)
            ->withBasicAuth((string) config('services.paypal.client_id'), (string) config('services.paypal.client_secret'))
            ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new PayPalException('Las credenciales de PayPal Sandbox no son válidas.');
        }

        Cache::put($this->tokenCacheKey(), $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    private function baseUrl(): string
    {
        return config('services.paypal.environment') === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private function tokenCacheKey(): string
    {
        return 'paypal.access_token.'.sha1((string) config('services.paypal.client_id'));
    }
}
