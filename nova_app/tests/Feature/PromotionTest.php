<?php

use App\Models\Application;
use App\Models\Category;
use App\Models\DeveloperProfile;
use App\Models\Download;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06 12:00:00'));
    config([
        'services.paypal.client_id' => 'sandbox-client',
        'services.paypal.client_secret' => 'sandbox-secret',
        'services.paypal.currency' => 'USD',
    ]);
});

function promotionAdmin(): User
{
    return User::factory()->admin()->create();
}

function shopper(array $attributes = []): User
{
    return User::factory()->create(['birth_date' => '1995-04-10', ...$attributes]);
}

function paidApp(string $price = '4.99', array $attributes = []): Application
{
    return Application::factory()->published()->create(['price' => $price, 'minimum_age' => 0, ...$attributes])->fresh();
}

function assignedPromotion(User|array $users, array $attributes = [], array $applications = []): Promotion
{
    $promotion = Promotion::factory()->create(['all_applications' => $applications === [], ...$attributes]);
    $promotion->users()->attach(collect(is_array($users) ? $users : [$users])->mapWithKeys(fn (User $user) => [$user->id => ['assigned_at' => now()]])->all());
    $promotion->applications()->attach(collect($applications)->map(fn (Application $application) => $application->id)->all());

    return $promotion;
}

/** @return array<string, mixed> */
function promotionPayload(array $overrides = []): array
{
    return [
        'name' => 'Semana Productiva',
        'message' => '20% de descuento en apps seleccionadas',
        'discount_type' => 'percentage',
        'discount_value' => '20',
        'starts_at' => '2026-12-06 00:00:00',
        'ends_at' => '2026-12-13 23:59:00',
        'max_redemptions' => null,
        'all_applications' => true,
        'audience' => 'selected',
        'user_ids' => [],
        ...$overrides,
    ];
}

test('promotion and report endpoints are restricted to administrators', function (string $method, string $uri) {
    $promotion = Promotion::factory()->create();
    $uri = str_replace('{id}', (string) $promotion->id, $uri);

    $this->json($method, $uri)->assertUnauthorized();
    $this->actingAs(DeveloperProfile::factory()->paid()->create()->user)->json($method, $uri)->assertForbidden();
    $this->actingAs(shopper())->json($method, $uri)->assertForbidden();
    expect($promotion->fresh()->is_active)->toBeTrue();
})->with([
    ['GET', '/api/v1/admin/promotions'],
    ['POST', '/api/v1/admin/promotions'],
    ['PATCH', '/api/v1/admin/promotions/{id}'],
    ['GET', '/api/v1/admin/reports'],
    ['GET', '/api/v1/admin/reports/finanzas?from=2026-12-01&to=2026-12-06'],
]);

test('admin creates a promotion for selected users and specific paid apps', function () {
    [$ana, $leo] = [shopper(), shopper()];
    $first = paidApp();
    $second = paidApp('2.99');

    $this->actingAs(promotionAdmin())->postJson('/api/v1/admin/promotions', promotionPayload([
        'all_applications' => false,
        'application_ids' => [$first->id, $second->id],
        'user_ids' => [$ana->id, $leo->id],
        'max_redemptions' => 50,
    ]))->assertCreated()
        ->assertJsonPath('promotion.name', 'Semana Productiva')
        ->assertJsonPath('promotion.discount_label', '20%')
        ->assertJsonPath('promotion.users_count', 2)
        ->assertJsonPath('promotion.status', 'running')
        ->assertJsonPath('promotion.audience', 'selected')
        ->assertJsonCount(2, 'promotion.applications')
        ->assertJsonPath('summary.running', 1);

    $promotion = Promotion::query()->sole();
    expect($promotion->code)->toMatch('/^SEMANAPRODUC-[A-Z0-9]{6}$/');
    expect($promotion->users()->pluck('users.id')->sort()->values()->all())->toBe([$ana->id, $leo->id]);
    expect($promotion->applications()->pluck('applications.id')->sort()->values()->all())->toBe([$first->id, $second->id]);
    expect($promotion->max_redemptions)->toBe(50);
});

test('a random audience assigns the requested share of active non-admin accounts only', function () {
    $eligible = User::factory()->count(8)->create();
    $eligible->push(DeveloperProfile::factory()->paid()->create()->user, DeveloperProfile::factory()->create()->user);
    User::factory()->suspended()->count(3)->create();
    $admin = promotionAdmin();

    $this->actingAs($admin)->postJson('/api/v1/admin/promotions', promotionPayload(['audience' => 'random', 'percentage' => 30]))
        ->assertCreated()->assertJsonPath('promotion.users_count', 3)
        ->assertJsonPath('promotion.audience_rules', ['percentage' => 30, 'eligible' => 10]);

    $assigned = Promotion::query()->sole()->users()->pluck('users.id');
    expect($assigned)->toHaveCount(3);
    expect($assigned->diff($eligible->pluck('id')))->toBeEmpty();
    expect($assigned)->not->toContain($admin->id);
});

test('a segment audience filters by gender, age range and downloaded category', function () {
    $games = Category::factory()->create();
    $game = Application::factory()->published()->create(['category_id' => $games->id]);
    $match = shopper(['gender' => 'female', 'birth_date' => '2000-01-01']);
    Download::factory()->create(['user_id' => $match->id, 'application_id' => $game->id]);
    $tooOld = shopper(['gender' => 'female', 'birth_date' => '1970-01-01']);
    Download::factory()->create(['user_id' => $tooOld->id, 'application_id' => $game->id]);
    $otherGender = shopper(['gender' => 'male', 'birth_date' => '2000-01-01']);
    Download::factory()->create(['user_id' => $otherGender->id, 'application_id' => $game->id]);
    shopper(['gender' => 'female', 'birth_date' => '2000-01-01']);

    $this->actingAs(promotionAdmin())->postJson('/api/v1/admin/promotions', promotionPayload([
        'audience' => 'segment', 'gender' => 'female', 'age_min' => 18, 'age_max' => 34, 'category_id' => $games->id,
    ]))->assertCreated()->assertJsonPath('promotion.users_count', 1);

    expect(Promotion::query()->sole()->users()->pluck('users.id')->all())->toBe([$match->id]);
});

test('promotion validation explains every invalid field in Spanish', function (array $overrides, string $field, string $message) {
    paidApp();
    $free = Application::factory()->published()->create(['price' => '0.00']);
    $overrides = array_map(fn ($value) => $value === 'FREE_APP' ? [$free->id] : $value, $overrides);

    $this->actingAs(promotionAdmin())->postJson('/api/v1/admin/promotions', promotionPayload(['user_ids' => [shopper()->id], ...$overrides]))
        ->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    expect(Promotion::query()->count())->toBe(0);
})->with([
    'percentage over 100' => [['discount_value' => '120'], 'discount_value', 'El porcentaje no puede superar el 100%.'],
    'zero discount' => [['discount_value' => '0'], 'discount_value', 'El descuento debe ser mayor que cero.'],
    'ends before start' => [['ends_at' => '2026-12-05 00:00:00'], 'ends_at', 'La fecha de fin debe ser posterior al inicio y a hoy.'],
    'no apps chosen' => [['all_applications' => false], 'application_ids', 'Elige al menos una aplicación o aplica la promoción a todas.'],
    'free app chosen' => [['all_applications' => false, 'application_ids' => 'FREE_APP'], 'application_ids', 'Solo puedes elegir aplicaciones de pago publicadas.'],
    'no users chosen' => [['user_ids' => []], 'user_ids', 'Elige al menos un usuario.'],
    'random without share' => [['audience' => 'random'], 'percentage', 'Indica el porcentaje de usuarios.'],
    'inverted ages' => [['audience' => 'segment', 'age_min' => 40, 'age_max' => 20], 'age_max', 'La edad máxima debe ser mayor o igual a la mínima.'],
]);

test('selected users must be active customers and an empty segment is rejected', function () {
    $admin = promotionAdmin();

    $this->actingAs($admin)->postJson('/api/v1/admin/promotions', promotionPayload(['user_ids' => [User::factory()->suspended()->create()->id]]))
        ->assertUnprocessable()->assertJsonValidationErrors(['user_ids' => 'Algunos usuarios no existen, están suspendidos o son administradores.']);
    $this->actingAs($admin)->postJson('/api/v1/admin/promotions', promotionPayload(['user_ids' => [$admin->id]]))
        ->assertUnprocessable()->assertJsonValidationErrors(['user_ids']);
    $this->actingAs($admin)->postJson('/api/v1/admin/promotions', promotionPayload(['audience' => 'segment', 'gender' => 'non_binary']))
        ->assertUnprocessable()->assertJsonValidationErrors(['audience' => 'Ningún usuario activo cumple con la audiencia elegida.']);
    expect(Promotion::query()->count())->toBe(0);
});

test('only assigned users see the best running promotion on the application detail', function () {
    $user = shopper();
    $app = paidApp('10.00');
    assignedPromotion($user, ['name' => 'Pequeña']);
    assignedPromotion($user, ['name' => 'Fija'], [$app])->update(['discount_type' => 'fixed', 'discount_value' => '3.00']);
    assignedPromotion($user, ['name' => 'Vencida', 'discount_value' => '90', 'ends_at' => now()->subMinute()]);
    assignedPromotion($user, ['name' => 'Inactiva', 'discount_value' => '90', 'is_active' => false]);
    assignedPromotion($user, ['name' => 'Futura', 'discount_value' => '90', 'starts_at' => now()->addDay()]);
    assignedPromotion($user, ['name' => 'Otra app', 'discount_value' => '90'], [paidApp()]);
    assignedPromotion(shopper(), ['name' => 'Ajena', 'discount_value' => '90']);

    $this->actingAs($user)->getJson("/api/v1/applications/{$app->id}")->assertOk()
        ->assertJsonPath('promotion.name', 'Fija')
        ->assertJsonPath('promotion.price', '10.00')
        ->assertJsonPath('promotion.discount', '3.00')
        ->assertJsonPath('promotion.final_price', '7.00')
        ->assertJsonPath('promotion.discount_label', '$3.00');
    $this->actingAs(shopper())->getJson("/api/v1/applications/{$app->id}")->assertOk()->assertJsonPath('promotion', null);
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/applications/{$app->id}")->assertOk()->assertJsonPath('promotion', null);
});

test('a discounted purchase charges the reduced price and records the redemption on capture', function () {
    $user = shopper();
    $app = paidApp('4.99');
    $promotion = assignedPromotion($user, ['discount_value' => '20']);
    fakePayPal(fn () => completedCapture(Payment::query()->sole()));

    $this->actingAs($user)->postJson("/api/v1/applications/{$app->id}/purchase", ['amount' => '0.01'])
        ->assertCreated()->assertJsonPath('payment.amount', '3.99')->assertJsonPath('payment.discount_amount', '1.00')
        ->assertJsonPath('payment.promotion.name', $promotion->name);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/v2/checkout/orders')
        && $request['purchase_units'][0]['amount']['value'] === '3.99');

    $payment = Payment::query()->sole();
    $this->postJson("/api/v1/payments/{$payment->id}/capture")->assertOk()
        ->assertJsonPath('payment.status', 'completed')->assertJsonPath('application.installed', true)->assertJsonPath('promotion', null);

    $download = Download::query()->sole();
    expect($download->only(['promotion_id', 'price_paid', 'store_commission', 'developer_net']))->toBe([
        'promotion_id' => $promotion->id, 'price_paid' => '3.99', 'store_commission' => '0.12', 'developer_net' => '3.87',
    ]);
    expect($download->earning->net_amount)->toBe('3.87');
    expect(PromotionRedemption::query()->sole()->only(['promotion_id', 'user_id', 'download_id', 'discount_amount']))->toBe([
        'promotion_id' => $promotion->id, 'user_id' => $user->id, 'download_id' => $download->id, 'discount_amount' => '1.00',
    ]);
});

test('a promotion that covers the whole price installs the app without PayPal', function () {
    Http::preventStrayRequests();
    $user = shopper();
    $app = paidApp('2.99');
    $promotion = assignedPromotion($user, ['discount_value' => '100']);

    $this->actingAs($user)->getJson("/api/v1/applications/{$app->id}")->assertJsonPath('promotion.final_price', '0.00');
    $this->postJson("/api/v1/applications/{$app->id}/purchase")
        ->assertUnprocessable()->assertJsonValidationErrors(['application' => 'Con tu promoción esta aplicación es gratis: descárgala directamente.']);
    $this->postJson("/api/v1/applications/{$app->id}/downloads")->assertOk()->assertJsonPath('application.installed', true);
    $this->postJson("/api/v1/applications/{$app->id}/downloads")->assertOk();

    expect(Payment::query()->count())->toBe(0);
    expect(Download::query()->sole()->only(['promotion_id', 'price_paid', 'payment_id']))->toBe(['promotion_id' => $promotion->id, 'price_paid' => '0.00', 'payment_id' => null]);
    expect(PromotionRedemption::query()->sole()->discount_amount)->toBe('2.99');
    $this->actingAs(shopper())->postJson("/api/v1/applications/{$app->id}/downloads")
        ->assertUnprocessable()->assertJsonValidationErrors(['application' => 'Esta aplicación es de pago. Cómprala con PayPal para añadirla a tu biblioteca.']);
});

test('the redemption limit and deactivation stop a promotion from applying', function () {
    [$first, $second] = [shopper(), shopper()];
    $promotion = assignedPromotion([$first, $second], ['discount_value' => '100', 'max_redemptions' => 1]);
    $app = paidApp();

    $this->actingAs($first)->postJson("/api/v1/applications/{$app->id}/downloads")->assertOk();
    $this->actingAs($second)->getJson("/api/v1/applications/{$app->id}")->assertJsonPath('promotion', null);
    $this->actingAs($second)->postJson("/api/v1/applications/{$app->id}/downloads")->assertUnprocessable();

    $promotion->update(['max_redemptions' => null]);
    $this->actingAs(promotionAdmin())->patchJson("/api/v1/admin/promotions/{$promotion->id}", ['is_active' => false])
        ->assertOk()->assertJsonPath('promotion.status', 'inactive')->assertJsonPath('promotion.redemptions_count', 1)
        ->assertJsonPath('promotion.discount_total', '4.99');
    $this->actingAs($second)->getJson("/api/v1/applications/{$app->id}")->assertJsonPath('promotion', null);
});

test('the user history lists available and redeemed promotions with the money saved', function () {
    $user = shopper();
    $app = paidApp('2.99');
    $used = assignedPromotion($user, ['name' => 'Regalo', 'discount_value' => '100']);
    assignedPromotion($user, ['name' => 'Disponible', 'message' => '10% en apps de foto', 'discount_value' => '10'], [paidApp('1.99', ['name' => 'Foto Pro'])]);
    assignedPromotion($user, ['name' => 'Vencida', 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDay()]);
    $this->actingAs($user)->postJson("/api/v1/applications/{$app->id}/downloads")->assertOk();
    $used->update(['is_active' => false]);

    $this->getJson('/api/v1/profile')->assertOk()
        ->assertJsonPath('summary.total_saved', '2.99')
        ->assertJsonPath('summary.total_spent', '0.00')
        ->assertJsonCount(1, 'promotions.available')
        ->assertJsonPath('promotions.available.0.name', 'Disponible')
        ->assertJsonPath('promotions.available.0.discount_label', '10%')
        ->assertJsonPath('promotions.available.0.applications.0.name', 'Foto Pro')
        ->assertJsonPath('promotions.redeemed.0.promotion', 'Regalo')
        ->assertJsonPath('promotions.redeemed.0.discount_amount', '2.99')
        ->assertJsonPath('promotions.redeemed.0.application.id', $app->id);
    $this->getJson('/api/v1/purchases')->assertOk()->assertJsonPath('summary.total_saved', '2.99');
    $this->getJson('/api/v1/library')->assertOk()
        ->assertJsonPath('library.data.0.promotion', ['name' => 'Regalo', 'discount_amount' => '2.99']);
});

test('admin promotions and reports pages render through Inertia', function () {
    $admin = promotionAdmin();
    assignedPromotion(shopper());
    paidApp();

    $this->actingAs($admin)->get('/admin/promotions')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/Promotions')->has('promotions.data', 1)->where('summary.running', 1)
        ->has('options.applications', 1)->where('options.eligible_users', 2)->has('options.genders', 4));
    $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/Reports')->has('reports', 5)->where('range', ['from' => '2026-11-07', 'to' => '2026-12-06']));
    $this->actingAs($admin)->post('/admin/promotions', promotionPayload(['user_ids' => [shopper()->id]]))->assertRedirect('/admin/promotions');
    expect(Promotion::query()->count())->toBe(2);
});
