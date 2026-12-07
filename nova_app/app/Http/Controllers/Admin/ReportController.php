<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportExporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function index(Request $request): JsonResponse|Response
    {
        $data = [
            'reports' => array_map(
                fn (string $key, array $report): array => ['key' => $key, 'title' => $report['title'], 'description' => $report['description']],
                array_keys(ReportExporter::REPORTS),
                ReportExporter::REPORTS,
            ),
            'range' => ['from' => today()->subDays(29)->toDateString(), 'to' => today()->toDateString()],
        ];

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/Reports', $data);
    }

    public function download(Request $request, string $report, ReportExporter $exporter): BinaryFileResponse
    {
        abort_unless(array_key_exists($report, ReportExporter::REPORTS), 404);
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
        ], [
            'from.required' => 'Indica la fecha de inicio.',
            'from.date_format' => 'La fecha de inicio no es válida.',
            'to.required' => 'Indica la fecha de fin.',
            'to.date_format' => 'La fecha de fin no es válida.',
            'to.after_or_equal' => 'La fecha de fin debe ser igual o posterior al inicio.',
            'to.before_or_equal' => 'La fecha de fin no puede ser futura.',
        ]);
        $from = CarbonImmutable::parse($validated['from']);
        $to = CarbonImmutable::parse($validated['to']);
        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['to' => 'El periodo no puede superar un año.']);
        }

        return response()->download(
            $exporter->export($report, $from, $to),
            $exporter->filename($report, $from, $to),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        )->deleteFileAfterSend();
    }
}
