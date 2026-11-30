<?php

use App\Models\Application;
use App\Models\Category;
use App\Models\DeveloperProfile;
use App\Models\Download;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-29 12:00:00'));
});

function admin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

/** @return array<string, mixed> */
function adminPublicationPayload(): array
{
    return [
        'name' => 'AppNova Tips',
        'description' => 'Official tips.',
        'category_id' => Category::factory()->create()->id,
        'minimum_age' => 0,
        'price' => '0.00',
        'icon' => UploadedFile::fake()->image('icon.png'),
        'screenshots' => array_map(fn (int $position) => UploadedFile::fake()->image("screen-{$position}.png"), range(1, 4)),
    ];
}

function pendingApplication(array $attributes = []): Application
{
    $application = Application::factory()->published()->create(['status' => 'pending_review', 'published_at' => null, 'submitted_at' => now(), ...$attributes]);

    return $application->fresh();
}

test('admin panel endpoints are restricted to administrators', function (string $method, string $uri) {
    $application = pendingApplication();
    $uri = str_replace('{id}', (string) $application->id, $uri);

    $this->json($method, $uri)->assertUnauthorized();
    $this->actingAs(DeveloperProfile::factory()->paid()->create()->user)->json($method, $uri)->assertForbidden();
    expect($application->fresh()->status)->toBe('pending_review');
})->with([
    ['GET', '/api/v1/admin/dashboard'],
    ['GET', '/api/v1/admin/analytics'],
    ['GET', '/api/v1/admin/applications'],
    ['PUT', '/api/v1/admin/applications/{id}/status'],
    ['GET', '/api/v1/admin/users'],
]);

test('admin approves a pending application and it becomes visible in the store', function () {
    $application = pendingApplication();

    $this->actingAs(admin())->putJson("/api/v1/admin/applications/{$application->id}/status", ['decision' => 'approve'])
        ->assertOk()->assertJsonPath('application.status', 'approved')->assertJsonPath('application.rejection_reason', null);

    expect($application->fresh()->published_at)->not->toBeNull();
    expect($application->fresh()->reviewed_at)->not->toBeNull();
    $this->getJson("/api/v1/applications/{$application->id}")->assertOk();
});

test('approval requires the icon and four screenshots', function () {
    $application = pendingApplication(['icon_path' => null]);

    $this->actingAs(admin())->putJson("/api/v1/admin/applications/{$application->id}/status", ['decision' => 'approve'])
        ->assertUnprocessable()->assertJsonValidationErrors(['decision' => 'La aplicación necesita icono y cuatro capturas para aprobarse.']);
    expect($application->fresh()->status)->toBe('pending_review');
});

test('rejecting or unpublishing requires a reason that the developer can read', function () {
    $pending = pendingApplication();
    $published = Application::factory()->published()->create();
    $admin = admin();

    $this->actingAs($admin)->putJson("/api/v1/admin/applications/{$pending->id}/status", ['decision' => 'reject'])
        ->assertUnprocessable()->assertJsonValidationErrors(['reason' => 'El motivo es obligatorio al rechazar o despublicar.']);
    $this->putJson("/api/v1/admin/applications/{$pending->id}/status", ['decision' => 'reject', 'reason' => 'La imagen 3 contiene texto promocional.'])
        ->assertOk()->assertJsonPath('application.status', 'rejected');
    $this->putJson("/api/v1/admin/applications/{$published->id}/status", ['decision' => 'unpublish', 'reason' => 'Contenido no permitido.'])
        ->assertOk()->assertJsonPath('application.status', 'unpublished');

    $this->getJson("/api/v1/applications/{$published->id}")->assertNotFound();
    $this->actingAs($pending->developer->user)->getJson("/api/v1/developer/applications/{$pending->id}")
        ->assertOk()->assertJsonPath('application.rejection_reason', 'La imagen 3 contiene texto promocional.')->assertJsonPath('editable', true);
});

test('decisions that do not match the current status are refused', function (string $status, string $decision) {
    $application = Application::factory()->published()->create(['status' => $status, 'published_at' => $status === 'approved' ? now() : null]);

    $this->actingAs(admin())->putJson("/api/v1/admin/applications/{$application->id}/status", ['decision' => $decision, 'reason' => 'Motivo'])
        ->assertUnprocessable()->assertJsonValidationErrors('decision');
    expect($application->fresh()->status)->toBe($status);
})->with([['approved', 'approve'], ['approved', 'reject'], ['rejected', 'unpublish'], ['pending_review', 'unpublish']]);

test('a developer edits a rejected application and sends it back to review', function () {
    Storage::fake('public');
    $developer = DeveloperProfile::factory()->paid()->create();
    $application = pendingApplication(['developer_id' => $developer->id]);
    $application->update(['status' => 'rejected', 'rejection_reason' => 'Falta detalle.']);
    $oldScreens = $application->screenshots()->pluck('image_path')->all();

    $this->actingAs($developer->user)->putJson("/api/v1/developer/applications/{$application->id}", [
        'name' => 'Nombre corregido', 'description' => 'Descripción completa.', 'category_id' => $application->category_id,
        'minimum_age' => 7, 'price' => '1.99',
        'screenshots' => array_map(fn (int $position) => UploadedFile::fake()->image("new-{$position}.png"), range(1, 4)),
    ])->assertOk()->assertJsonPath('application.status', 'pending_review')->assertJsonPath('application.rejection_reason', null)
        ->assertJsonPath('application.name', 'Nombre corregido')->assertJsonPath('application.price', '1.99');

    expect($application->screenshots()->pluck('image_path')->all())->not->toEqual($oldScreens)->toHaveCount(4);
    Storage::disk('public')->assertCount('applications/screenshots', 4);
});

test('published applications cannot be edited by their developer', function () {
    $developer = DeveloperProfile::factory()->paid()->create();
    $application = Application::factory()->published()->create(['developer_id' => $developer->id]);

    $this->actingAs($developer->user)->putJson("/api/v1/developer/applications/{$application->id}", [
        'name' => 'Otro', 'description' => 'Otra.', 'category_id' => $application->category_id, 'minimum_age' => 0, 'price' => '0.00',
    ])->assertUnprocessable()->assertJsonValidationErrors('application');
    $this->actingAs(DeveloperProfile::factory()->paid()->create()->user)->putJson("/api/v1/developer/applications/{$application->id}", [
        'name' => 'Otro', 'description' => 'Otra.', 'category_id' => $application->category_id, 'minimum_age' => 0, 'price' => '0.00',
    ])->assertNotFound();
    expect($application->fresh()->name)->not->toBe('Otro');
});

test('admin publishes directly under the official AppNova profile', function () {
    Storage::fake('public');
    $admin = admin();

    $response = $this->actingAs($admin)->postJson('/api/v1/admin/applications', adminPublicationPayload())
        ->assertCreated()->assertJsonPath('application.status', 'approved')->assertJsonPath('developer.company_name', 'AppNova Oficial');

    $this->postJson('/api/v1/admin/applications', adminPublicationPayload())->assertCreated();
    expect(DeveloperProfile::query()->where('user_id', $admin->id)->count())->toBe(1);
    $this->getJson('/api/v1/applications/'.$response->json('application.id'))->assertOk();
});

test('moderation queue lists pending submissions with status counts', function () {
    $older = pendingApplication(['submitted_at' => now()->subDay()]);
    $newer = pendingApplication();
    Application::factory()->published()->create(['reviewed_at' => now()]);

    $this->actingAs(admin())->getJson('/api/v1/admin/applications')->assertOk()
        ->assertJsonPath('applications.data.0.id', $older->id)->assertJsonPath('applications.data.1.id', $newer->id)
        ->assertJsonPath('counts.pending_review', 2)->assertJsonPath('counts.approved', 1)->assertJsonPath('counts.approved_today', 1);
    $this->get(route('admin.applications.index', ['status' => 'approved']))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/Applications')->has('applications.data', 1));
});

test('dashboard and analytics aggregate downloads, revenue and audience segments', function () {
    $woman = User::factory()->create(['gender' => 'female', 'birth_date' => '2000-01-01']);
    $man = User::factory()->create(['gender' => 'male', 'birth_date' => '1980-01-01']);
    $paid = Application::factory()->published()->create(['price' => '5.00']);
    $free = Application::factory()->published()->create();
    Download::factory()->create(['user_id' => $woman->id, 'application_id' => $free->id, 'downloaded_at' => now()->subDays(2)]);
    Download::factory()->create(['user_id' => $man->id, 'application_id' => $free->id, 'downloaded_at' => now()->subDays(20)]);
    $payment = Payment::factory()->purchase($paid)->completed()->create(['user_id' => $woman->id]);
    Download::factory()->create(['user_id' => $woman->id, 'application_id' => $paid->id, 'payment_id' => $payment->id, 'price_paid' => '5.00', 'store_commission' => '0.15', 'developer_net' => '4.85']);

    $this->actingAs(admin())->getJson('/api/v1/admin/dashboard')->assertOk()
        ->assertJsonPath('kpis.downloads', 3)->assertJsonPath('kpis.revenue', '5.00')->assertJsonPath('kpis.store_income', '0.15')
        ->assertJsonPath('audience.female_share', 66.7)->assertJsonPath('audience.young_adult_share', 66.7)
        ->assertJsonPath('weekly_downloads.6', ['date' => '2026-11-29', 'total' => 1])
        ->assertJsonPath('top_downloaded.0.id', $free->id);

    $analytics = $this->getJson('/api/v1/admin/analytics')->assertOk()
        ->assertJsonPath('top_revenue.0.id', $paid->id)->assertJsonPath('top_revenue.0.gross_revenue', '5.00')
        ->assertJsonCount(1, 'top_revenue')->json();
    $female = collect($analytics['by_gender'])->firstWhere('key', 'female');
    $age = collect($analytics['by_age'])->firstWhere('key', '25_34');
    expect($female['downloads'])->toBe(2)->and($female['applications'])->toHaveCount(2);
    expect($age['downloads'])->toBe(2);
    expect(collect($analytics['by_age'])->firstWhere('key', '45_plus')['applications'][0]['application']['id'])->toBe($free->id);
});

test('admin suspends and reactivates users but never other administrators', function () {
    $user = User::factory()->create();
    $admin = admin();

    $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$user->id}", ['status' => 'suspended'])
        ->assertOk()->assertJsonPath('user.status', 'suspended');
    $this->getJson('/api/v1/admin/users?filter=suspended')->assertOk()->assertJsonPath('users.data.0.id', $user->id)
        ->assertJsonPath('counts.suspended', 1);
    $this->patchJson("/api/v1/admin/users/{$user->id}", ['status' => 'disabled'])->assertUnprocessable()->assertJsonValidationErrors('status');
    $this->patchJson('/api/v1/admin/users/'.admin()->id, ['status' => 'suspended'])->assertForbidden();

    $this->actingAs($user->fresh())->getJson('/api/v1/library')->assertForbidden();
});
