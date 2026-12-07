<?php

namespace App\Http\Controllers;

use App\Actions\CapturePayment;
use App\Actions\StartPayment;
use App\Enums\PaymentPurpose;
use App\Http\Resources\PaymentResource;
use App\Models\Application;
use App\Models\Payment;
use App\Services\StoreQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function config(StoreQuery $query): JsonResponse
    {
        return response()->json(['paypal' => $query->paypalConfig()]);
    }

    public function activation(Request $request, StartPayment $start): JsonResponse
    {
        $payment = $start->activation($request->user());

        return response()->json(['payment' => (new PaymentResource($payment))->resolve($request)], 201);
    }

    public function purchase(Request $request, Application $application, StartPayment $start): JsonResponse
    {
        $payment = $start->purchase($request->user(), $application);

        return response()->json(['payment' => (new PaymentResource($payment->load(['application.category', 'promotion'])))->resolve($request)], 201);
    }

    public function capture(Request $request, Payment $payment, CapturePayment $capture, StoreQuery $query): JsonResponse
    {
        abort_unless($payment->user_id === $request->user()->id, 404);
        $payment = $capture($payment)->load(['application.category', 'promotion']);
        $data = ['payment' => (new PaymentResource($payment))->resolve($request)];

        return response()->json($data + ($payment->purpose === PaymentPurpose::DeveloperActivation
            ? $query->developerAccountPage($request)
            : $query->detail($request, $payment->application)));
    }

    public function index(Request $request, StoreQuery $query): JsonResponse|Response
    {
        $request->validate(['purchases_page' => ['sometimes', 'integer', 'min:1']]);
        $data = $query->purchases($request);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('purchases/Index', $data);
    }
}
