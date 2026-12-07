<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\EarningStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PromotionAudience;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\DeveloperEarning;
use App\Models\Download;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Builds the administrator's Excel (.xlsx) reports for a date range.
 *
 * Every text value is written as a string cell, so names typed by users can never become formulas.
 */
class ReportExporter
{
    /** @var array<string, array{title: string, description: string, file: string}> */
    public const array REPORTS = [
        'finanzas' => ['title' => 'Resumen financiero', 'description' => 'Ingresos, comisiones, ganancias de desarrolladores y descuentos', 'file' => 'Finanzas'],
        'descargas' => ['title' => 'Descargas por aplicación', 'description' => 'Más descargadas, mayor recaudación, tendencia y volumen diario', 'file' => 'Descargas'],
        'usuarios' => ['title' => 'Usuarios registrados', 'description' => 'Altas, actividad y segmentación por género y edad', 'file' => 'Usuarios'],
        'moderacion' => ['title' => 'Moderación de apps', 'description' => 'Envíos, aprobaciones, rechazos y tiempos de revisión', 'file' => 'Moderacion'],
        'promociones' => ['title' => 'Promociones', 'description' => 'Audiencia, usos y descuentos otorgados', 'file' => 'Promociones'],
    ];

    /** @var array<string, string> */
    private const array APPLICATION_STATUS = [
        'draft' => 'Borrador', 'pending_review' => 'En revisión', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'unpublished' => 'Despublicada',
    ];

    private Style $header;

    private Style $money;

    private Style $text;

    public function __construct()
    {
        $this->header = (new Style)->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor('1F5EFF');
        $this->money = (new Style)->withFormat('#,##0.00');
        $this->text = new Style;
    }

    public function filename(string $report, CarbonInterface $from, CarbonInterface $to): string
    {
        return 'AppNova_'.self::REPORTS[$report]['file'].'_'.$from->toDateString().'_'.$to->toDateString().'.xlsx';
    }

    /** Writes the report to a temporary file and returns its path. */
    public function export(string $report, CarbonImmutable $from, CarbonImmutable $to): string
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();
        $path = tempnam(sys_get_temp_dir(), 'appnova-report-');
        if ($path === false) {
            throw new \RuntimeException('No se pudo crear el archivo temporal del reporte.');
        }
        $title = self::REPORTS[$report]['title'] ?? throw new \InvalidArgumentException("Unknown report {$report}");
        $writer = new Writer(new Options(properties: new Properties(
            title: "AppNova · {$title}", application: 'AppNova', creator: 'AppNova', lastModifiedBy: 'AppNova',
        )));
        $writer->openToFile($path);

        try {
            match ($report) {
                'finanzas' => $this->finance($writer, $from, $to),
                'descargas' => $this->downloads($writer, $from, $to),
                'usuarios' => $this->users($writer, $from, $to),
                'moderacion' => $this->moderation($writer, $from, $to),
                'promociones' => $this->promotions($writer, $from, $to),
            };
        } finally {
            $writer->close();
        }

        return $path;
    }

    private function finance(Writer $writer, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $payments = Payment::query()->with(['user', 'application', 'promotion', 'download'])
            ->where('status', PaymentStatus::Completed->value)->whereBetween('paid_at', [$from, $to])->orderBy('paid_at')->orderBy('id')->get();
        $purchases = $payments->where('purpose', PaymentPurpose::ApplicationPurchase);
        $activations = $payments->where('purpose', PaymentPurpose::DeveloperActivation);
        $earnings = DeveloperEarning::query()->with('developer.user')->where('status', '<>', EarningStatus::Reversed->value)
            ->whereBetween('created_at', [$from, $to])->get();
        $commission = (float) $earnings->sum(fn (DeveloperEarning $earning): float => (float) $earning->commission_amount);
        $activationTotal = (float) $activations->sum(fn (Payment $payment): float => (float) $payment->amount);

        $this->sheet($writer, 'Resumen', ['Concepto', 'Valor'], [
            ['Periodo', $from->toDateString().' a '.$to->toDateString()],
            ['Ingresos totales cobrados', $this->amount($payments->sum(fn (Payment $payment): float => (float) $payment->amount))],
            ['Ventas de aplicaciones', $this->amount($purchases->sum(fn (Payment $payment): float => (float) $payment->amount))],
            ['Número de compras', $purchases->count()],
            ['Activaciones de desarrollador', $this->amount($activationTotal)],
            ['Número de activaciones', $activations->count()],
            ['Comisión de la tienda (3%)', $this->amount($commission)],
            ['Ingresos de la tienda (comisión + activaciones)', $this->amount($commission + $activationTotal)],
            ['Ganancias de desarrolladores', $this->amount($earnings->sum(fn (DeveloperEarning $earning): float => (float) $earning->net_amount))],
            ['Ganancias pendientes de pago', $this->amount($earnings->where('status', EarningStatus::Available)->sum(fn (DeveloperEarning $earning): float => (float) $earning->net_amount))],
            ['Descuentos por promociones', $this->amount($purchases->sum(fn (Payment $payment): float => (float) $payment->discount_amount))],
        ], [46, 26], first: true);

        $this->sheet($writer, 'Pagos', ['Fecha', 'ID', 'Usuario', 'Correo', 'Concepto', 'Aplicación', 'Precio', 'Descuento', 'Cobrado', 'Comisión tienda', 'Neto desarrollador', 'Promoción', 'Captura PayPal'],
            $payments->map(fn (Payment $payment): array => [
                $this->when($payment->paid_at),
                $payment->id,
                $payment->user->name,
                $payment->user->email,
                $payment->purpose === PaymentPurpose::DeveloperActivation ? 'Activación de desarrollador' : 'Compra de app',
                $payment->application?->name,
                $this->amount((float) $payment->amount + (float) $payment->discount_amount),
                $this->amount($payment->discount_amount),
                $this->amount($payment->amount),
                $payment->download === null ? null : $this->amount($payment->download->store_commission),
                $payment->download === null ? null : $this->amount($payment->download->developer_net),
                $payment->promotion?->name,
                $payment->provider_capture_id,
            ]), [18, 8, 24, 28, 26, 26, 12, 12, 12, 16, 18, 22, 24]);

        $this->sheet($writer, 'Desarrolladores', ['Empresa', 'Correo', 'Ventas', 'Bruto', 'Comisión', 'Neto', 'Pendiente de pago', 'Pagado'],
            $earnings->groupBy('developer_id')
                ->sortByDesc(fn (Collection $rows): float => (float) $rows->sum(fn (DeveloperEarning $earning): float => (float) $earning->gross_amount))
                ->map(fn (Collection $rows): array => [
                    $rows->first()->developer->company_name,
                    $rows->first()->developer->user->email,
                    $rows->count(),
                    $this->amount($rows->sum(fn (DeveloperEarning $earning): float => (float) $earning->gross_amount)),
                    $this->amount($rows->sum(fn (DeveloperEarning $earning): float => (float) $earning->commission_amount)),
                    $this->amount($rows->sum(fn (DeveloperEarning $earning): float => (float) $earning->net_amount)),
                    $this->amount($rows->where('status', EarningStatus::Available)->sum(fn (DeveloperEarning $earning): float => (float) $earning->net_amount)),
                    $this->amount($rows->where('status', EarningStatus::Paid)->sum(fn (DeveloperEarning $earning): float => (float) $earning->net_amount)),
                ])->values(), [28, 28, 10, 12, 12, 12, 18, 12]);
    }

    private function downloads(Writer $writer, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $trendFrom = $to->subDays(6)->startOfDay();
        $applications = Application::query()->with(['category', 'developer'])
            ->withCount([
                'downloads',
                'reviews',
                'downloads as period_downloads' => fn ($query) => $query->whereBetween('downloaded_at', [$from, $to]),
                'downloads as trend_downloads' => fn ($query) => $query->whereBetween('downloaded_at', [$trendFrom, $to]),
            ])
            ->withSum(['downloads as period_revenue' => fn ($query) => $query->whereBetween('downloaded_at', [$from, $to])], 'price_paid')
            ->withAvg('reviews', 'rating')
            ->get();
        $row = fn (Application $application, int $position): array => [
            $position,
            $application->name,
            $application->category->name,
            $application->developer->company_name,
            self::APPLICATION_STATUS[$application->status] ?? $application->status,
            $this->amount($application->price),
            (int) $application->getAttribute('period_downloads'),
            $this->amount($application->getAttribute('period_revenue') ?? 0),
            (int) $application->getAttribute('trend_downloads'),
            (int) $application->getAttribute('downloads_count'),
            $application->getAttribute('reviews_avg_rating') === null ? null : round((float) $application->getAttribute('reviews_avg_rating'), 2),
            (int) $application->getAttribute('reviews_count'),
        ];
        $headers = ['#', 'Aplicación', 'Categoría', 'Desarrollador', 'Estado', 'Precio', 'Descargas del periodo', 'Recaudación del periodo', 'Descargas últimos 7 días', 'Descargas totales', 'Calificación', 'Reseñas'];
        $widths = [6, 28, 18, 24, 14, 10, 20, 22, 22, 16, 12, 10];
        $ranked = fn (Collection $sorted): Collection => $sorted->values()->map(fn (Application $application, int $index): array => $row($application, $index + 1));

        $this->sheet($writer, 'Más descargadas', $headers, $ranked($applications->sortBy([
            fn (Application $a, Application $b): int => $b->getAttribute('period_downloads') <=> $a->getAttribute('period_downloads'),
            fn (Application $a, Application $b): int => $b->downloads_count <=> $a->downloads_count,
        ])), $widths, first: true);
        $this->sheet($writer, 'Mayor recaudación', $headers, $ranked($applications
            ->filter(fn (Application $application): bool => (float) $application->getAttribute('period_revenue') > 0)
            ->sortByDesc(fn (Application $application): float => (float) $application->getAttribute('period_revenue'))), $widths);
        $this->sheet($writer, 'Tendencia', $headers, $ranked($applications
            ->filter(fn (Application $application): bool => $application->getAttribute('trend_downloads') > 0)
            ->sortByDesc(fn (Application $application): int => (int) $application->getAttribute('trend_downloads'))), $widths);

        $daily = Download::query()->whereBetween('downloaded_at', [$from, $to])->get(['downloaded_at', 'price_paid'])
            ->groupBy(fn (Download $download): string => $download->downloaded_at->toDateString());
        $days = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $rows = $daily->get($day->toDateString(), collect());
            $days[] = [$day->toDateString(), $rows->count(), $this->amount($rows->sum(fn (Download $download): float => (float) $download->price_paid))];
        }
        $this->sheet($writer, 'Por día', ['Fecha', 'Descargas', 'Recaudación'], $days, [14, 12, 14]);
    }

    private function users(Writer $writer, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $users = User::query()->with('developerProfile')->withCount('downloads')
            ->withSum(['payments as spent' => fn ($query) => $query->where('status', PaymentStatus::Completed->value)], 'amount')
            ->where('role', '<>', UserRole::Admin->value)->whereBetween('created_at', [$from, $to])->orderBy('created_at')->orderBy('id')->get();
        $this->sheet($writer, 'Usuarios', ['ID', 'Nombre', 'Correo', 'Rol', 'Empresa', 'Estado', 'Género', 'Edad', 'Rango de edad', 'Registro', 'Descargas', 'Gasto total'],
            $users->map(fn (User $user): array => [
                $user->id,
                $user->name,
                $user->email,
                $user->role === UserRole::Developer ? 'Desarrollador' : 'Usuario',
                $user->developerProfile?->company_name,
                match ($user->status->value) {
                    'active' => 'Activo', 'suspended' => 'Suspendido', default => 'Deshabilitado'
                },
                AdminStatsQuery::GENDERS[$user->gender] ?? $user->gender,
                (int) $user->birth_date->diffInYears(today()),
                AdminStatsQuery::AGE_RANGES[$this->ageRange($user->birth_date)],
                $this->when($user->created_at),
                (int) $user->getAttribute('downloads_count'),
                $this->amount($user->getAttribute('spent') ?? 0),
            ]), [8, 24, 30, 14, 22, 14, 20, 8, 16, 18, 12, 12], first: true);

        $downloads = DB::table('downloads')->join('users', 'users.id', '=', 'downloads.user_id')
            ->join('applications', 'applications.id', '=', 'downloads.application_id')
            ->whereBetween('downloads.downloaded_at', [$from, $to])
            ->get(['users.gender', 'users.birth_date', 'applications.name', 'downloads.price_paid']);
        $registered = User::query()->where('role', '<>', UserRole::Admin->value)->whereBetween('created_at', [$from, $to])->get(['gender', 'birth_date']);

        foreach (['gender' => ['Por género', AdminStatsQuery::GENDERS], 'age' => ['Por edad', AdminStatsQuery::AGE_RANGES]] as $dimension => [$title, $labels]) {
            $segment = fn (\stdClass $row): string => $dimension === 'gender' ? (string) $row->gender : $this->ageRange(CarbonImmutable::parse((string) $row->birth_date));
            $grouped = $downloads->groupBy($segment);
            $this->sheet($writer, $title, ['Segmento', 'Altas del periodo', 'Descargas del periodo', 'Gasto del periodo', 'App más descargada', 'Descargas de esa app'],
                collect($labels)->map(function (string $label, string $key) use ($grouped, $registered, $dimension): array {
                    $rows = $grouped->get($key, collect());
                    $top = $rows->countBy('name')->sortDesc();

                    return [
                        $label,
                        $registered->filter(fn (User $user): bool => ($dimension === 'gender' ? $user->gender : $this->ageRange($user->birth_date)) === $key)->count(),
                        $rows->count(),
                        $this->amount($rows->sum(fn (\stdClass $row): float => (float) $row->price_paid)),
                        $top->keys()->first(),
                        $top->first(),
                    ];
                })->values(), [22, 18, 20, 18, 28, 20]);
        }
    }

    private function moderation(Writer $writer, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $applications = Application::query()->with(['category', 'developer.user'])
            ->where(fn ($query) => $query->whereBetween('submitted_at', [$from, $to])->orWhereBetween('reviewed_at', [$from, $to]))
            ->orderBy('submitted_at')->orderBy('id')->get();
        $reviewed = $applications->filter(fn (Application $application): bool => $application->reviewed_at !== null
            && $application->reviewed_at->between($from, $to) && $application->status !== ApplicationStatus::PendingReview->value);
        $hours = $reviewed->filter(fn (Application $application): bool => $application->submitted_at !== null)
            ->map(fn (Application $application): float => $this->hours($application));
        $count = fn (ApplicationStatus $status): int => $reviewed->where('status', $status->value)->count();

        $this->sheet($writer, 'Resumen', ['Concepto', 'Valor'], [
            ['Periodo', $from->toDateString().' a '.$to->toDateString()],
            ['Envíos recibidos', $applications->filter(fn (Application $application): bool => $application->submitted_at?->between($from, $to) ?? false)->count()],
            ['Aprobadas', $count(ApplicationStatus::Approved)],
            ['Rechazadas', $count(ApplicationStatus::Rejected)],
            ['Despublicadas', $count(ApplicationStatus::Unpublished)],
            ['Pendientes de revisión (hoy)', Application::query()->where('status', ApplicationStatus::PendingReview->value)->count()],
            ['Tiempo promedio de revisión (horas)', $hours->isEmpty() ? null : round((float) $hours->avg(), 2)],
        ], [40, 22], first: true);

        $this->sheet($writer, 'Aplicaciones', ['Aplicación', 'Desarrollador', 'Correo', 'Categoría', 'Estado', 'Enviada', 'Revisada', 'Horas de revisión', 'Motivo'],
            $applications->map(fn (Application $application): array => [
                $application->name,
                $application->developer->company_name,
                $application->developer->user->email,
                $application->category->name,
                self::APPLICATION_STATUS[$application->status] ?? $application->status,
                $this->when($application->submitted_at),
                $this->when($application->reviewed_at),
                $application->submitted_at !== null && $application->reviewed_at !== null ? round($this->hours($application), 2) : null,
                $application->rejection_reason,
            ]), [28, 24, 28, 18, 14, 18, 18, 16, 48]);
    }

    private function promotions(Writer $writer, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $promotions = Promotion::query()->with('applications')->withCount(['users', 'redemptions'])
            ->withCount(['redemptions as period_redemptions' => fn ($query) => $query->whereBetween('redeemed_at', [$from, $to])])
            ->withSum(['redemptions as period_discount' => fn ($query) => $query->whereBetween('redeemed_at', [$from, $to])], 'discount_amount')
            ->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)->orderBy('starts_at')->orderBy('id')->get();
        $audience = [PromotionAudience::Random->value => 'Aleatoria', PromotionAudience::Selected->value => 'Usuarios elegidos', PromotionAudience::Segment->value => 'Segmento'];

        $this->sheet($writer, 'Promociones', ['Nombre', 'Código', 'Descuento', 'Aplica a', 'Audiencia', 'Inicio', 'Fin', 'Estado', 'Usuarios asignados', 'Usos del periodo', 'Usos totales', 'Límite de usos', 'Descuento otorgado'],
            $promotions->map(fn (Promotion $promotion): array => [
                $promotion->name,
                $promotion->code,
                $promotion->discountLabel(),
                $promotion->all_applications ? 'Todas las apps de pago' : $promotion->applications->pluck('name')->join(', '),
                $audience[$promotion->audience->value],
                $this->when($promotion->starts_at),
                $this->when($promotion->ends_at),
                ! $promotion->is_active ? 'Desactivada' : ($promotion->isRunning() ? 'Vigente' : ($promotion->starts_at->isFuture() ? 'Programada' : 'Finalizada')),
                (int) $promotion->getAttribute('users_count'),
                (int) $promotion->getAttribute('period_redemptions'),
                (int) $promotion->getAttribute('redemptions_count'),
                $promotion->max_redemptions,
                $this->amount($promotion->getAttribute('period_discount') ?? 0),
            ]), [24, 22, 12, 36, 18, 18, 18, 14, 18, 16, 12, 14, 18], first: true);

        $redemptions = PromotionRedemption::query()->with(['promotion', 'user', 'download.application'])
            ->whereBetween('redeemed_at', [$from, $to])->orderBy('redeemed_at')->orderBy('id')->get();
        $this->sheet($writer, 'Canjes', ['Fecha', 'Promoción', 'Código', 'Usuario', 'Correo', 'Aplicación', 'Precio original', 'Descuento', 'Pagado'],
            $redemptions->map(fn (PromotionRedemption $redemption): array => [
                $this->when($redemption->redeemed_at),
                $redemption->promotion->name,
                $redemption->promotion->code,
                $redemption->user->name,
                $redemption->user->email,
                $redemption->download->application->name,
                $this->amount((float) $redemption->download->price_paid + (float) $redemption->discount_amount),
                $this->amount($redemption->discount_amount),
                $this->amount($redemption->download->price_paid),
            ]), [18, 24, 22, 24, 28, 26, 16, 12, 12]);
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     * @param  list<int>  $widths
     */
    private function sheet(Writer $writer, string $name, array $headers, iterable $rows, array $widths, bool $first = false): void
    {
        $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);
        foreach ($widths as $index => $width) {
            $sheet->setColumnWidth($width, $index + 1);
        }
        $writer->addRow($this->row($headers, $this->header));
        foreach ($rows as $row) {
            $writer->addRow($this->row($row));
        }
    }

    /** @param array<int, mixed> $values */
    private function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(function (mixed $value) use ($style): Cell {
            return match (true) {
                $value === null || $value === '' => new EmptyCell(null, $style ?? $this->text),
                $value instanceof ReportAmount => new NumericCell($value->value, $style ?? $this->money),
                is_int($value) || is_float($value) => new NumericCell($value, $style ?? $this->text),
                default => new StringCell(is_scalar($value) ? (string) $value : '', $style ?? $this->text),
            };
        }, array_values($values)));
    }

    private function amount(mixed $value): ReportAmount
    {
        return new ReportAmount(round((float) $value, 2));
    }

    private function when(?CarbonInterface $date): ?string
    {
        return $date?->format('Y-m-d H:i');
    }

    private function hours(Application $application): float
    {
        return $application->submitted_at === null || $application->reviewed_at === null
            ? 0.0
            : max(0, $application->submitted_at->diffInMinutes($application->reviewed_at)) / 60;
    }

    private function ageRange(CarbonInterface $birthDate): string
    {
        $age = (int) $birthDate->diffInYears(today());

        return match (true) {
            $age < 18 => 'under_18',
            $age < 25 => '18_24',
            $age < 35 => '25_34',
            $age < 45 => '35_44',
            default => '45_plus',
        };
    }
}
