<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ModerateApplication;
use App\Actions\PublishApplication;
use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ModerateApplicationRequest;
use App\Http\Requests\PublishApplicationRequest;
use App\Models\Application;
use App\Services\AdminStatsQuery;
use App\Services\StoreQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApplicationController extends Controller
{
    public function index(Request $request, AdminStatsQuery $query): JsonResponse|Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ApplicationStatus::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $data = $query->moderation($request, $filters);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/Applications', $data);
    }

    public function show(Request $request, Application $application, AdminStatsQuery $query): JsonResponse|Response
    {
        $data = $query->moderationDetail($request, $application);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/ApplicationShow', $data);
    }

    public function create(Request $request, StoreQuery $query): JsonResponse|Response
    {
        $data = ['categories' => $query->categories()];

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/ApplicationCreate', $data);
    }

    public function store(PublishApplicationRequest $request, PublishApplication $publish, AdminStatsQuery $query): JsonResponse|RedirectResponse
    {
        $application = $publish($request->user(), $request->publicationData());

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json($query->moderationDetail($request, $application), 201)
            : redirect()->route('admin.applications.show', $application);
    }

    public function moderate(ModerateApplicationRequest $request, Application $application, ModerateApplication $moderate, AdminStatsQuery $query): JsonResponse|RedirectResponse
    {
        $application = $moderate($application, $request->validated('decision'), $request->validated('reason'));

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json($query->moderationDetail($request, $application))
            : redirect()->route('admin.applications.show', $application);
    }
}
