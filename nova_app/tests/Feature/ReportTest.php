<?php

use App\Actions\CapturePayment;
use App\Enums\EarningStatus;
use App\Models\Application;
use App\Models\DeveloperProfile;
use App\Models\Download;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-06 12:00:00'));
});

/** Builds a small store: one discounted sale, one activation, free downloads and moderation decisions. */
function reportStore(): array
{
    $developer = DeveloperProfile::factory()->paid()->create(['company_name' => 'Nova Labs']);
    Payment::factory()->completed()->create(['user_id' => $developer->user_id, 'amount' => '25.00', 'paid_at' => now()->subDays(3)]);
    $paid = Application::factory()->published()->create([
        'developer_id' => $developer->id, 'name' => '=HYPERLINK("http://evil.test","clic")', 'price' => '4.99', 'minimum_age' => 0,
        'submitted_at' => now()->subDays(5), 'reviewed_at' => now()->subDays(5)->addHours(6),
    ]);
    $free = Application::factory()->published()->create(['developer_id' => $developer->id, 'name' => 'Libre', 'price' => '0.00']);
    $buyer = User::factory()->create(['name' => 'Sofía', 'gender' => 'female', 'birth_date' => '1995-04-10']);
    $promotion = Promotion::factory()->create(['name' => 'Semana Productiva', 'code' => 'SEMANA-ABC123']);
    $promotion->users()->attach($buyer->id, ['assigned_at' => now()->subDays(2)]);
    $payment = Payment::factory()->purchase($paid)->completed()->create([
        'user_id' => $buyer->id, 'amount' => '3.99', 'discount_amount' => '1.00', 'promotion_id' => $promotion->id, 'paid_at' => now()->subDays(2),
    ]);
    $sale = Download::query()->create([
        'user_id' => $buyer->id, 'application_id' => $paid->id, 'payment_id' => $payment->id, 'promotion_id' => $promotion->id,
        'downloaded_at' => now()->subDays(2), 'price_paid' => '3.99', ...CapturePayment::breakdown('3.99'),
    ]);
    $sale->earning()->create([
        'developer_id' => $developer->id, 'gross_amount' => '3.99', 'commission_amount' => '0.12', 'net_amount' => '3.87',
        'status' => EarningStatus::Available, 'available_at' => now()->subDays(2),
    ]);
    PromotionRedemption::query()->create(['promotion_id' => $promotion->id, 'user_id' => $buyer->id, 'download_id' => $sale->id, 'discount_amount' => '1.00', 'redeemed_at' => now()->subDays(2)]);
    foreach (User::factory()->count(3)->create(['gender' => 'male', 'birth_date' => '2001-02-02']) as $user) {
        Download::factory()->create(['user_id' => $user->id, 'application_id' => $free->id, 'downloaded_at' => now()->subDay()]);
    }
    Application::factory()->published()->create(['status' => 'rejected', 'published_at' => null, 'name' => 'Rechazada', 'rejection_reason' => 'Capturas borrosas.', 'submitted_at' => now()->subDays(3), 'reviewed_at' => now()->subDays(1)]);
    Application::factory()->create(['status' => 'pending_review', 'name' => 'En cola', 'submitted_at' => now()->subDay()]);

    return compact('developer', 'paid', 'free', 'buyer', 'promotion');
}

/** @return array<string, list<list<mixed>>> */
function workbook(TestResponse $response): array
{
    $reader = new Reader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $sheets[$sheet->getName()] = [];
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }
    $reader->close();

    return $sheets;
}

/** @param list<list<mixed>> $rows */
function reportValue(array $rows, string $label): mixed
{
    return collect($rows)->firstWhere(0, $label)[1] ?? null;
}

test('every report downloads as an Excel workbook named after the report and period', function (string $report, array $sheetNames) {
    reportStore();

    $response = $this->actingAs(User::factory()->admin()->create())->get("/admin/reports/{$report}?from=2026-11-07&to=2026-12-06")->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    expect($response->headers->get('Content-Disposition'))->toContain('AppNova_')->toContain('_2026-11-07_2026-12-06.xlsx');
    expect(array_keys(workbook($response)))->toBe($sheetNames);
})->with([
    ['finanzas', ['Resumen', 'Pagos', 'Desarrolladores']],
    ['descargas', ['Más descargadas', 'Mayor recaudación', 'Tendencia', 'Por día']],
    ['usuarios', ['Usuarios', 'Por género', 'Por edad']],
    ['moderacion', ['Resumen', 'Aplicaciones']],
    ['promociones', ['Promociones', 'Canjes']],
]);

test('the financial report adds up sales, activations, commission, earnings and discounts', function () {
    reportStore();

    $sheets = workbook($this->actingAs(User::factory()->admin()->create())->getJson('/api/v1/admin/reports/finanzas?from=2026-11-07&to=2026-12-06')->assertOk());

    $summary = $sheets['Resumen'];
    expect(reportValue($summary, 'Ingresos totales cobrados'))->toEqual(28.99);
    expect(reportValue($summary, 'Ventas de aplicaciones'))->toEqual(3.99);
    expect(reportValue($summary, 'Número de compras'))->toEqual(1);
    expect(reportValue($summary, 'Activaciones de desarrollador'))->toEqual(25.0);
    expect(reportValue($summary, 'Comisión de la tienda (3%)'))->toEqual(0.12);
    expect(reportValue($summary, 'Ingresos de la tienda (comisión + activaciones)'))->toEqual(25.12);
    expect(reportValue($summary, 'Ganancias de desarrolladores'))->toEqual(3.87);
    expect(reportValue($summary, 'Ganancias pendientes de pago'))->toEqual(3.87);
    expect(reportValue($summary, 'Descuentos por promociones'))->toEqual(1.0);
    expect($sheets['Pagos'])->toHaveCount(3);
    expect($sheets['Pagos'][2])->toMatchArray([2 => 'Sofía', 4 => 'Compra de app', 6 => 4.99, 7 => 1.0, 8 => 3.99, 9 => 0.12, 10 => 3.87, 11 => 'Semana Productiva']);
    expect($sheets['Desarrolladores'][1])->toMatchArray([0 => 'Nova Labs', 2 => 1, 3 => 3.99, 5 => 3.87, 6 => 3.87, 7 => 0.0]);
});

test('text typed by users is written as plain text, never as a spreadsheet formula', function () {
    reportStore();

    $response = $this->actingAs(User::factory()->admin()->create())->get('/admin/reports/finanzas?from=2026-11-07&to=2026-12-06')->assertOk();
    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $xml = implode('', array_map(fn (int $index) => (string) $zip->getFromIndex($index), range(0, $zip->numFiles - 1)));
    $zip->close();

    expect($xml)->not->toContain('<f>');
    expect(workbook($response)['Pagos'][2][5])->toBe('=HYPERLINK("http://evil.test","clic")');
});

test('download, user, moderation and promotion reports reflect the period activity', function () {
    reportStore();
    $admin = User::factory()->admin()->create();
    $range = '?from=2026-11-07&to=2026-12-06';

    $downloads = workbook($this->actingAs($admin)->get("/admin/reports/descargas{$range}"));
    expect($downloads['Más descargadas'][1])->toMatchArray([0 => 1, 1 => 'Libre', 6 => 3, 8 => 3]);
    expect($downloads['Mayor recaudación'])->toHaveCount(2);
    expect($downloads['Mayor recaudación'][1])->toMatchArray([1 => '=HYPERLINK("http://evil.test","clic")', 7 => 3.99]);
    expect($downloads['Por día'])->toHaveCount(31);
    expect(collect($downloads['Por día'])->firstWhere(0, '2026-12-05'))->toEqual(['2026-12-05', 3, 0]);

    $users = workbook($this->actingAs($admin)->get("/admin/reports/usuarios{$range}"));
    expect(collect($users['Usuarios'])->pluck(1))->toContain('Sofía');
    expect(collect($users['Por género'])->firstWhere(0, 'Hombres'))->toMatchArray([2 => 3, 4 => 'Libre', 5 => 3]);
    expect(collect($users['Por edad'])->firstWhere(0, '25–34 años'))->toMatchArray([2 => 4, 3 => 3.99, 4 => 'Libre']);

    $moderation = workbook($this->actingAs($admin)->get("/admin/reports/moderacion{$range}"));
    expect(reportValue($moderation['Resumen'], 'Aprobadas'))->toEqual(1);
    expect(reportValue($moderation['Resumen'], 'Rechazadas'))->toEqual(1);
    expect(reportValue($moderation['Resumen'], 'Pendientes de revisión (hoy)'))->toEqual(1);
    expect(reportValue($moderation['Resumen'], 'Tiempo promedio de revisión (horas)'))->toEqual(27.0);
    expect(collect($moderation['Aplicaciones'])->firstWhere(0, 'Rechazada'))->toMatchArray([4 => 'Rechazada', 7 => 48.0, 8 => 'Capturas borrosas.']);

    $promotions = workbook($this->actingAs($admin)->get("/admin/reports/promociones{$range}"));
    expect($promotions['Promociones'][1])->toMatchArray([0 => 'Semana Productiva', 1 => 'SEMANA-ABC123', 2 => '20%', 7 => 'Vigente', 8 => 1, 9 => 1, 12 => 1.0]);
    expect($promotions['Canjes'][1])->toMatchArray([1 => 'Semana Productiva', 3 => 'Sofía', 6 => 4.99, 7 => 1.0, 8 => 3.99]);
});

test('report periods are validated and unknown reports do not exist', function (string $query, ?string $field) {
    $response = $this->actingAs(User::factory()->admin()->create())->getJson("/api/v1/admin/reports/{$query}");

    $field === null ? $response->assertNotFound() : $response->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'inverted range' => ['finanzas?from=2026-12-06&to=2026-12-01', 'to'],
    'future end' => ['finanzas?from=2026-12-01&to=2026-12-07', 'to'],
    'more than a year' => ['finanzas?from=2025-01-01&to=2026-12-06', 'to'],
    'bad date' => ['finanzas?from=01/12/2026&to=2026-12-06', 'from'],
    'unknown report' => ['nomina?from=2026-12-01&to=2026-12-06', null],
]);
