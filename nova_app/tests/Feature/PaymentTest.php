<?php

use App\Models\Application;
use App\Models\DeveloperProfile;
use App\Models\Download;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-29 12:00:00'));
    config([
        'services.paypal.client_id' => 'sandbox-client',
        'services.paypal.client_secret' => 'sandbox-secret',
        'services.paypal.currency' => 'USD',
        'services.paypal.developer_fee' => '25.00',
    ]);
});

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

test('a pending developer starts an activation order with the server-side fee', function () {
    fakePayPal();
    $developer = DeveloperProfile::factory()->create();

    $this->actingAs($developer->user)->postJson('/api/v1/developer/activation', ['amount' => '0.01'])
        ->assertCreated()->assertJsonPath('payment.purpose', 'developer_activation')
        ->assertJsonPath('payment.amount', '25.00')->assertJsonPath('payment.provider_order_id', 'ORDER-123');

    $this->assertDatabaseHas('payments', ['user_id' => $developer->user_id, 'amount' => 25.00, 'currency' => 'USD', 'status' => 'created', 'application_id' => null]);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/v2/checkout/orders')
        && $request['purchase_units'][0]['amount'] === ['currency_code' => 'USD', 'value' => '25.00']);
});

test('capturing a completed activation activates the developer once', function () {
    $developer = DeveloperProfile::factory()->failed()->create();
    $payment = Payment::factory()->create(['user_id' => $developer->user_id]);
    fakePayPal(completedCapture($payment));

    $this->actingAs($developer->user)->postJson("/api/v1/payments/{$payment->id}/capture")->assertOk()
        ->assertJsonPath('payment.status', 'completed')->assertJsonPath('account.is_activated', true);
    $this->postJson("/api/v1/payments/{$payment->id}/capture")->assertOk()->assertJsonPath('payment.status', 'completed');

    expect($developer->fresh()->payment_status->value)->toBe('paid');
    expect($developer->fresh()->activated_at)->not->toBeNull();
    expect($payment->fresh()->provider_capture_id)->toBe("CAPTURE-{$payment->id}");
    Http::assertSentCount(2);
});

test('an activated developer cannot pay the activation again', function () {
    fakePayPal();
    $developer = DeveloperProfile::factory()->paid()->create();

    $this->actingAs($developer->user)->postJson('/api/v1/developer/activation')
        ->assertUnprocessable()->assertJsonValidationErrors(['payment' => 'Tu cuenta de desarrollador ya está activada.']);
    $this->assertDatabaseCount('payments', 0);
});

test('a declined activation capture marks the payment denied and the profile failed', function () {
    $developer = DeveloperProfile::factory()->create();
    $payment = Payment::factory()->create(['user_id' => $developer->user_id]);
    fakePayPal(['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'INSTRUMENT_DECLINED']]], 422);

    $this->actingAs($developer->user)->postJson("/api/v1/payments/{$payment->id}/capture")
        ->assertUnprocessable()->assertJsonValidationErrors(['payment' => 'PayPal rechazó el método de pago. Prueba con otra cuenta Sandbox.']);

    expect($payment->fresh()->status->value)->toBe('denied');
    expect($developer->fresh()->payment_status->value)->toBe('failed');
});

test('an order that is not approved yet keeps the payment open', function () {
    $developer = DeveloperProfile::factory()->create();
    $payment = Payment::factory()->create(['user_id' => $developer->user_id]);
    fakePayPal(['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'ORDER_NOT_APPROVED']]], 422);

    $this->actingAs($developer->user)->postJson("/api/v1/payments/{$payment->id}/capture")
        ->assertUnprocessable()->assertJsonValidationErrors(['payment' => 'El pago aún no fue aprobado en PayPal.']);

    expect($payment->fresh()->status->value)->toBe('created');
    expect($developer->fresh()->payment_status->value)->toBe('pending');
});

test('purchasing a paid application creates the download, commission and developer earning', function () {
    $application = Application::factory()->published()->create(['price' => '4.99']);
    $buyer = User::factory()->create();
    fakePayPal(fn () => completedCapture(Payment::query()->latest('id')->firstOrFail()));

    $paymentId = $this->actingAs($buyer)->postJson("/api/v1/applications/{$application->id}/purchase", ['amount' => '0.01'])
        ->assertCreated()->assertJsonPath('payment.amount', '4.99')->assertJsonPath('payment.application.id', $application->id)
        ->json('payment.id');
    $payment = Payment::query()->findOrFail($paymentId);

    $this->postJson("/api/v1/payments/{$payment->id}/capture")->assertOk()
        ->assertJsonPath('payment.status', 'completed')->assertJsonPath('application.installed', true);

    $this->assertDatabaseHas('downloads', ['user_id' => $buyer->id, 'application_id' => $application->id, 'payment_id' => $payment->id, 'price_paid' => 4.99, 'store_commission' => 0.15, 'developer_net' => 4.84]);
    $this->assertDatabaseHas('developer_earnings', ['developer_id' => $application->developer_id, 'gross_amount' => 4.99, 'commission_amount' => 0.15, 'net_amount' => 4.84, 'status' => 'available']);
    $this->getJson('/api/v1/purchases')->assertOk()->assertJsonPath('summary.total_spent', '4.99')
        ->assertJsonPath('summary.purchases_count', 1)->assertJsonPath('payments.data.0.application.name', $application->name);
    $this->getJson('/api/v1/library')->assertJsonPath('library.data.0.price_paid', '4.99')
        ->assertJsonPath('library.data.0.is_purchase', true)->assertJsonPath('summary.total_spent', '4.99');
});

test('a capture whose amount does not match the payment changes nothing', function () {
    $application = Application::factory()->published()->create(['price' => '4.99']);
    $buyer = User::factory()->create();
    $payment = Payment::factory()->purchase($application)->create(['user_id' => $buyer->id]);
    fakePayPal(completedCapture($payment, '0.01'));

    $this->actingAs($buyer)->postJson("/api/v1/payments/{$payment->id}/capture")
        ->assertUnprocessable()->assertJsonValidationErrors('payment');

    expect($payment->fresh()->status->value)->toBe('failed');
    $this->assertDatabaseCount('downloads', 0);
    $this->assertDatabaseCount('developer_earnings', 0);
});

test('purchase orders are refused for free, owned, own or age-restricted applications', function (string $case) {
    fakePayPal();
    $buyer = User::factory()->create(['birth_date' => '2016-01-01']);
    $application = match ($case) {
        'free' => Application::factory()->published()->create(),
        'age' => Application::factory()->published()->create(['price' => '1.00', 'minimum_age' => 16]),
        default => Application::factory()->published()->create(['price' => '1.00']),
    };
    if ($case === 'owned') {
        Download::factory()->create(['user_id' => $buyer->id, 'application_id' => $application->id]);
    }
    if ($case === 'own') {
        $buyer = $application->developer->user;
    }

    $this->actingAs($buyer)->postJson("/api/v1/applications/{$application->id}/purchase")
        ->assertUnprocessable()->assertJsonValidationErrors('application');
    $this->assertDatabaseCount('payments', 0);
})->with(['free', 'owned', 'own', 'age']);

test('a second open order for an item already fulfilled is never captured', function () {
    Http::preventStrayRequests();
    Http::fake();
    $buyer = User::factory()->create(['birth_date' => '1990-01-01']);
    $application = Application::factory()->published()->create(['price' => '2.99']);
    $first = Payment::factory()->purchase($application)->completed()->create(['user_id' => $buyer->id]);
    Download::factory()->create(['user_id' => $buyer->id, 'application_id' => $application->id, 'payment_id' => $first->id, 'price_paid' => '2.99', 'store_commission' => '0.09', 'developer_net' => '2.90']);
    $second = Payment::factory()->purchase($application)->create(['user_id' => $buyer->id, 'provider_order_id' => 'ORDER-SECOND']);
    $developer = DeveloperProfile::factory()->paid()->create();
    $activation = Payment::factory()->create(['user_id' => $developer->user_id, 'provider_order_id' => 'ORDER-ACTIVATION']);

    $this->actingAs($buyer)->postJson("/api/v1/payments/{$second->id}/capture")
        ->assertUnprocessable()->assertJsonValidationErrors(['payment' => 'Ya tienes esta aplicación en tu biblioteca. No se realizó ningún cargo.']);
    $this->actingAs($developer->user)->postJson("/api/v1/payments/{$activation->id}/capture")
        ->assertUnprocessable()->assertJsonValidationErrors(['payment' => 'Tu cuenta de desarrollador ya está activada. No se realizó ningún cargo.']);

    expect($second->fresh()->status->value)->toBe('failed')->and($activation->fresh()->status->value)->toBe('failed');
    expect(Download::query()->count())->toBe(1);
    Http::assertNothingSent();
});

test('a payment can only be captured by its owner', function () {
    $payment = Payment::factory()->create();
    fakePayPal();

    $this->actingAs(User::factory()->create())->postJson("/api/v1/payments/{$payment->id}/capture")->assertNotFound();
    Http::assertNothingSent();
});

test('payments report a clear error when PayPal is not configured', function () {
    config(['services.paypal.client_id' => null]);
    Http::preventStrayRequests();
    $developer = DeveloperProfile::factory()->create();

    $this->actingAs($developer->user)->postJson('/api/v1/developer/activation')
        ->assertServiceUnavailable()->assertJsonPath('message', 'PayPal Sandbox no está configurado en el servidor.');
    $this->getJson('/api/v1/payments/config')->assertOk()->assertJsonPath('paypal.configured', false)->assertJsonPath('paypal.client_id', null);
    $this->assertDatabaseCount('payments', 0);
});

test('developer account and revenue pages expose the activation state and earnings', function () {
    $developer = DeveloperProfile::factory()->paid()->create();
    $application = Application::factory()->published()->create(['developer_id' => $developer->id, 'price' => '10.00']);
    $payment = Payment::factory()->purchase($application)->completed()->create();
    $download = Download::factory()->create(['user_id' => $payment->user_id, 'application_id' => $application->id, 'payment_id' => $payment->id, 'price_paid' => '10.00', 'store_commission' => '0.30', 'developer_net' => '9.70']);
    $download->earning()->create(['developer_id' => $developer->id, 'gross_amount' => '10.00', 'commission_amount' => '0.30', 'net_amount' => '9.70', 'status' => 'available', 'available_at' => now()]);

    $this->actingAs($developer->user)->getJson('/api/v1/developer/applications')->assertOk()
        ->assertJsonPath('summary.gross_revenue', '10.00')->assertJsonPath('summary.commission', '0.30')
        ->assertJsonPath('summary.net_revenue', '9.70')->assertJsonPath('applications.data.0.gross_revenue', '10.00')
        ->assertJsonPath('monthly_revenue.5', ['month' => '2026-11', 'gross' => '10.00', 'net' => '9.70']);
    $this->get(route('developer.account'))->assertInertia(fn (AssertableInertia $page) => $page->component('developer/Account')
        ->where('account.is_activated', true)->where('fee.amount', '25.00')->where('paypal.client_id', 'sandbox-client'));
});
