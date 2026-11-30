<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminStatsQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, AdminStatsQuery $query): JsonResponse|Response
    {
        $data = $query->dashboard($request);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/Dashboard', $data);
    }

    public function analytics(Request $request, AdminStatsQuery $query): JsonResponse|Response
    {
        $data = $query->analytics($request);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/Analytics', $data);
    }
}
