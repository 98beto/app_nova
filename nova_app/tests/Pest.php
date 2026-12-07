<?php

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/** @param array<string, mixed>|(Closure(): array<string, mixed>)|null $capture */
function fakePayPal(array|Closure|null $capture = null, int $captureStatus = 201): void
{
    Http::preventStrayRequests();
    Http::fake([
        'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'sandbox-token', 'expires_in' => 3600]),
        'https://api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'ORDER-123', 'status' => 'CREATED'], 201),
        'https://api-m.sandbox.paypal.com/v2/checkout/orders/*/capture' => fn () => Http::response($capture instanceof Closure ? $capture() : ($capture ?? []), $captureStatus),
    ]);
}

/** @return array<string, mixed> */
function completedCapture(Payment $payment, ?string $value = null, string $status = 'COMPLETED'): array
{
    return [
        'id' => $payment->provider_order_id,
        'status' => 'COMPLETED',
        'purchase_units' => [['payments' => ['captures' => [[
            'id' => 'CAPTURE-'.$payment->id,
            'status' => $status,
            'custom_id' => (string) $payment->id,
            'amount' => ['currency_code' => 'USD', 'value' => $value ?? (string) $payment->amount],
        ]]]]],
    ];
}
