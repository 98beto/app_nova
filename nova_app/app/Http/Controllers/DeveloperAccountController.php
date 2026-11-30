<?php

namespace App\Http\Controllers;

use App\Services\StoreQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeveloperAccountController extends Controller
{
    public function show(Request $request, StoreQuery $query): JsonResponse|Response
    {
        $data = $query->developerAccountPage($request);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('developer/Account', $data);
    }
}
