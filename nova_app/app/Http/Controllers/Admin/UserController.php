<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AdminStatsQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request, AdminStatsQuery $query): JsonResponse|Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'filter' => ['nullable', Rule::in(['all', 'active', 'suspended', 'developers'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $data = $query->users($request, $filters);

        return $request->is('api/*') || $request->expectsJson() ? response()->json($data) : Inertia::render('admin/Users', $data);
    }

    public function update(Request $request, User $user): JsonResponse|RedirectResponse
    {
        abort_if($user->role === UserRole::Admin, 403, 'No puedes cambiar el estado de un administrador.');
        $validated = $request->validate(
            ['status' => ['required', Rule::in([UserStatus::Active->value, UserStatus::Suspended->value])]],
            ['status.required' => 'Selecciona un estado.', 'status.in' => 'Selecciona un estado válido.'],
        );
        DB::transaction(function () use ($user, $validated): void {
            $user->update(['status' => $validated['status']]);
            if ($validated['status'] === UserStatus::Suspended->value && config('session.driver') === 'database') {
                DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
        });

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['user' => (new UserResource($user->load('developerProfile')))->resolve($request)])
            : back();
    }
}
