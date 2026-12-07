<?php

namespace App\Http\Controllers\Admin;

use App\Actions\CreatePromotion;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePromotionRequest;
use App\Models\Promotion;
use App\Services\AdminStatsQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PromotionController extends Controller
{
    public function index(Request $request, AdminStatsQuery $query): JsonResponse|Response
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $data = $query->promotions($request);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/Promotions', $data);
    }

    public function store(StorePromotionRequest $request, CreatePromotion $create, AdminStatsQuery $query): JsonResponse|RedirectResponse
    {
        $promotion = $create($request->user(), $request->validated());

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['promotion' => $query->promotion($promotion->loadCount(['users', 'redemptions'])->load('applications'))] + $query->promotions($request), 201)
            : redirect()->route('admin.promotions.index');
    }

    public function update(Request $request, Promotion $promotion, AdminStatsQuery $query): JsonResponse|RedirectResponse
    {
        $validated = $request->validate(
            ['is_active' => ['required', 'boolean']],
            ['is_active.required' => 'Indica si la promoción queda activa.'],
        );
        $promotion->update(['is_active' => $validated['is_active']]);

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['promotion' => $query->promotion($promotion->loadCount(['users', 'redemptions'])->loadSum('redemptions as discount_total', 'discount_amount')->load('applications'))])
            : back();
    }
}
