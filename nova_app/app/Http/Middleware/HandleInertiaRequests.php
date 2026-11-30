<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user() === null ? null : [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'avatar_url' => $request->user()->avatar_path === null
                        ? null
                        : Storage::disk('public')->url($request->user()->avatar_path),
                    'gender' => $request->user()->gender,
                    'birth_date' => $request->user()->birth_date->toDateString(),
                    'role' => $request->user()->role->value,
                    'status' => $request->user()->status->value,
                    'developer_profile' => $request->user()->developerProfile === null || $request->user()->role->value !== 'developer' ? null : [
                        'company_name' => $request->user()->developerProfile->company_name,
                        'payment_status' => $request->user()->developerProfile->payment_status->value,
                        'activated_at' => $request->user()->developerProfile->activated_at?->toISOString(),
                        'is_activated' => $request->user()->developerProfile->isActivated(),
                    ],
                ],
            ],
        ];
    }
}
