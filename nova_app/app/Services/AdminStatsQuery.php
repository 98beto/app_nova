<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\UserResource;
use App\Models\Application;
use App\Models\Download;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read models for the administrator panel: dashboard, analytics, moderation queue and users.
 */
class AdminStatsQuery
{
    /** @var array<string, string> */
    public const array GENDERS = [
        'female' => 'Mujeres',
        'male' => 'Hombres',
        'non_binary' => 'No binario',
        'prefer_not_to_say' => 'Prefiere no decirlo',
    ];

    /** @var array<string, string> */
    public const array AGE_RANGES = [
        'under_18' => 'Menores de 18',
        '18_24' => '18–24 años',
        '25_34' => '25–34 años',
        '35_44' => '35–44 años',
        '45_plus' => '45 años o más',
    ];

    /** Portable age bucket expression (PostgreSQL and SQLite) bound to the dates returned by ageBindings(). */
    private const string AGE_CASE = "CASE WHEN users.birth_date > ? THEN 'under_18' WHEN users.birth_date > ? THEN '18_24' WHEN users.birth_date > ? THEN '25_34' WHEN users.birth_date > ? THEN '35_44' ELSE '45_plus' END";

    public function __construct(private StoreQuery $store) {}

    /** @return array<string, mixed> */
    public function dashboard(Request $request): array
    {
        $downloads = Download::query()->count();
        $completed = Payment::query()->where('status', PaymentStatus::Completed->value);
        $weekStart = today()->subDays(6);
        $perDay = Download::query()->where('downloaded_at', '>=', $weekStart)
            ->selectRaw('DATE(downloaded_at) as day, COUNT(*) as total')->groupBy('day')->pluck('total', 'day');
        $female = Download::query()->whereHas('user', fn (Builder $user) => $user->where('gender', 'female'))->count();
        $young = Download::query()->whereHas('user', fn (Builder $user) => $user
            ->where('birth_date', '<=', today()->subYears(18)->toDateString())->where('birth_date', '>', today()->subYears(35)->toDateString()))->count();

        return [
            'kpis' => [
                'active_users' => User::query()->where('status', UserStatus::Active->value)->where('role', '<>', UserRole::Admin->value)->count(),
                'developers' => User::query()->where('role', UserRole::Developer->value)->count(),
                'applications' => Application::query()->count(),
                'published_applications' => Application::query()->visible()->count(),
                'pending_reviews' => Application::query()->where('status', ApplicationStatus::PendingReview->value)->count(),
                'downloads' => $downloads,
                'downloads_this_week' => (int) $perDay->sum(),
                'revenue' => $this->store->money((clone $completed)->sum('amount')),
                'store_income' => $this->store->money(
                    (float) Download::query()->sum('store_commission')
                    + (float) (clone $completed)->where('purpose', PaymentPurpose::DeveloperActivation->value)->sum('amount'),
                ),
                'currency' => $this->store->paypalConfig()['currency'],
            ],
            'weekly_downloads' => collect(range(0, 6))->map(function (int $offset) use ($weekStart, $perDay): array {
                $day = $weekStart->copy()->addDays($offset);

                return ['date' => $day->toDateString(), 'total' => (int) ($perDay[$day->toDateString()] ?? 0)];
            })->all(),
            'audience' => [
                'downloads' => $downloads,
                'female_share' => $downloads === 0 ? 0 : round($female * 100 / $downloads, 1),
                'young_adult_share' => $downloads === 0 ? 0 : round($young * 100 / $downloads, 1),
            ],
            'top_downloaded' => $this->resources($request, $this->store->applications(null)->orderByDesc('downloads_count')->orderByDesc('id')->limit(5)->get()),
        ];
    }

    /** @return array<string, mixed> */
    public function analytics(Request $request): array
    {
        $applications = fn () => $this->store->applications(null)->withSum('downloads as gross_revenue', 'price_paid');

        return [
            'top_downloaded' => $this->resources($request, $applications()->orderByDesc('downloads_count')->orderByDesc('id')->limit(10)->get()),
            'top_revenue' => $this->resources($request, $applications()->orderByDesc('gross_revenue')->orderByDesc('downloads_count')->orderByDesc('id')->limit(10)->get()
                ->filter(fn (Application $application): bool => (float) $application->getAttribute('gross_revenue') > 0)->values()),
            'trending' => $this->resources($request, $applications()->orderByDesc('trending_downloads_count')->orderByDesc('downloads_count')->orderByDesc('id')->limit(10)->get()
                ->filter(fn (Application $application): bool => $application->trending_downloads_count > 0)->values()),
            'by_gender' => $this->segments($request, 'gender'),
            'by_age' => $this->segments($request, 'age'),
        ];
    }

    /**
     * @param  array{status?: string|null, search?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function moderation(Request $request, array $filters): array
    {
        $status = $filters['status'] ?? ApplicationStatus::PendingReview->value;
        $query = $this->store->applications(null)->with('developer.user')->where('status', $status);
        if (($filters['search'] ?? '') !== '') {
            $term = '%'.mb_strtolower((string) $filters['search']).'%';
            $query->where(fn (Builder $query) => $query->whereRaw('LOWER(name) LIKE ?', [$term])
                ->orWhereHas('developer', fn (Builder $developer) => $developer->whereRaw('LOWER(company_name) LIKE ?', [$term])));
        }
        $status === ApplicationStatus::PendingReview->value ? $query->orderBy('submitted_at')->orderBy('id') : $query->orderByDesc('reviewed_at')->orderByDesc('id');
        $counts = Application::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'applications' => $this->store->applicationPage($query->paginate(12)->withQueryString(), $request),
            'counts' => [
                'pending_review' => (int) ($counts[ApplicationStatus::PendingReview->value] ?? 0),
                'approved' => (int) ($counts[ApplicationStatus::Approved->value] ?? 0),
                'rejected' => (int) ($counts[ApplicationStatus::Rejected->value] ?? 0),
                'unpublished' => (int) ($counts[ApplicationStatus::Unpublished->value] ?? 0),
                'approved_today' => Application::query()->where('status', ApplicationStatus::Approved->value)->where('reviewed_at', '>=', today())->count(),
            ],
            'filters' => ['status' => $status, 'search' => $filters['search'] ?? ''],
        ];
    }

    /** @return array<string, mixed> */
    public function moderationDetail(Request $request, Application $application): array
    {
        $application = $this->store->applications(null)->whereKey($application->id)->withSum('downloads as gross_revenue', 'price_paid')->firstOrFail();

        return [
            'application' => (new ApplicationResource($application))->resolve($request),
            'developer' => [
                'company_name' => $application->developer->company_name,
                'email' => $application->developer->user->email,
                'name' => $application->developer->user->name,
            ],
        ];
    }

    /**
     * @param  array{search?: string|null, filter?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function users(Request $request, array $filters): array
    {
        $filter = $filters['filter'] ?? 'all';
        $query = User::query()->with('developerProfile')->withCount('downloads')->where('role', '<>', UserRole::Admin->value);
        if (($filters['search'] ?? '') !== '') {
            $search = (string) $filters['search'];
            $term = '%'.mb_strtolower($search).'%';
            $query->where(fn (Builder $query) => $query->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(email) LIKE ?', [$term])
                ->when(ctype_digit($search), fn (Builder $query) => $query->orWhere('id', (int) $search)));
        }
        match ($filter) {
            'active' => $query->where('status', UserStatus::Active->value),
            'suspended' => $query->where('status', UserStatus::Suspended->value),
            'developers' => $query->where('role', UserRole::Developer->value),
            default => null,
        };
        $users = $query->orderByDesc('id')->paginate(15)->withQueryString();
        $base = User::query()->where('role', '<>', UserRole::Admin->value);

        return [
            'users' => [
                'data' => $users->getCollection()->map(fn (User $user): array => (new UserResource($user))->resolve($request) + ['downloads_count' => (int) $user->getAttribute('downloads_count'), 'created_at' => $user->created_at?->toISOString()])->all(),
                'meta' => $this->store->meta($users),
            ],
            'counts' => [
                'all' => (clone $base)->count(),
                'active' => (clone $base)->where('status', UserStatus::Active->value)->count(),
                'suspended' => (clone $base)->where('status', UserStatus::Suspended->value)->count(),
                'developers' => (clone $base)->where('role', UserRole::Developer->value)->count(),
            ],
            'filters' => ['search' => $filters['search'] ?? '', 'filter' => $filter],
        ];
    }

    /** @return array<string, mixed> */
    public function promotions(Request $request): array
    {
        $promotions = Promotion::query()->with(['applications' => fn ($applications) => $applications->orderBy('name')])
            ->withCount(['users', 'redemptions'])->withSum('redemptions as discount_total', 'discount_amount')
            ->latest('id')->paginate(10)->withQueryString();
        $eligible = User::query()->where('status', UserStatus::Active->value)->whereIn('role', [UserRole::User->value, UserRole::Developer->value]);

        return [
            'promotions' => [
                'data' => array_values($promotions->getCollection()->map(fn (Promotion $promotion): array => $this->promotion($promotion))->all()),
                'meta' => $this->store->meta($promotions),
            ],
            'summary' => [
                'running' => Promotion::query()->running()->count(),
                'total' => Promotion::query()->count(),
                'redemptions' => PromotionRedemption::query()->count(),
                'discount_total' => $this->store->money(PromotionRedemption::query()->sum('discount_amount')),
            ],
            'options' => [
                'applications' => Application::query()->visible()->where('price', '>', 0)->orderBy('name')->limit(300)->get(['id', 'name', 'price'])
                    ->map(fn (Application $application): array => ['id' => $application->id, 'name' => $application->name, 'price' => (string) $application->price])->all(),
                'categories' => $this->store->categories(),
                'genders' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::GENDERS), self::GENDERS),
                'eligible_users' => $eligible->count(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function promotion(Promotion $promotion): array
    {
        $status = ! $promotion->is_active ? 'inactive' : ($promotion->starts_at->isFuture() ? 'scheduled' : ($promotion->ends_at->isPast() ? 'expired' : 'running'));

        return [
            'id' => $promotion->id,
            'name' => $promotion->name,
            'message' => $promotion->message,
            'code' => $promotion->code,
            'discount_type' => $promotion->discount_type->value,
            'discount_value' => (string) $promotion->discount_value,
            'discount_label' => $promotion->discountLabel(),
            'all_applications' => $promotion->all_applications,
            'applications' => $promotion->applications->map(fn (Application $application): array => ['id' => $application->id, 'name' => $application->name])->values()->all(),
            'audience' => $promotion->audience->value,
            'audience_rules' => $promotion->audience_rules,
            'starts_at' => $promotion->starts_at->toISOString(),
            'ends_at' => $promotion->ends_at->toISOString(),
            'max_redemptions' => $promotion->max_redemptions,
            'is_active' => $promotion->is_active,
            'status' => $status,
            'users_count' => (int) $promotion->getAttribute('users_count'),
            'redemptions_count' => (int) $promotion->getAttribute('redemptions_count'),
            'discount_total' => $this->store->money($promotion->getAttribute('discount_total') ?? 0),
        ];
    }

    /**
     * Top three applications per audience segment, ranked by downloads.
     *
     * @param  'gender'|'age'  $dimension
     * @return list<array<string, mixed>>
     */
    private function segments(Request $request, string $dimension): array
    {
        [$expression, $bindings, $labels] = $dimension === 'age'
            ? [self::AGE_CASE, $this->ageBindings(), self::AGE_RANGES]
            : ['users.gender', [], self::GENDERS];
        $rows = DB::table('downloads')->join('users', 'users.id', '=', 'downloads.user_id')
            ->selectRaw($expression.' as segment, downloads.application_id, COUNT(*) as total', $bindings)
            ->groupBy('segment', 'downloads.application_id')->get();
        $applications = $this->store->applications(null)->whereIn('id', $rows->pluck('application_id')->unique())->get()->keyBy('id');

        return array_values(collect($labels)->map(function (string $label, string $key) use ($rows, $applications, $request): array {
            /** @var Collection<int, object{segment: string, application_id: int, total: int}> $segment */
            $segment = $rows->where('segment', $key)->sortBy([['total', 'desc'], ['application_id', 'asc']]);

            return [
                'key' => $key,
                'label' => $label,
                'downloads' => (int) $segment->sum('total'),
                'applications' => $segment->take(3)->filter(fn (object $row): bool => isset($applications[$row->application_id]))
                    ->map(fn (object $row): array => [
                        'downloads' => (int) $row->total,
                        'application' => (new ApplicationResource($applications[$row->application_id]))->resolve($request),
                    ])->values()->all(),
            ];
        })->all());
    }

    /** @return list<string> */
    private function ageBindings(): array
    {
        return array_map(fn (int $years): string => today()->subYears($years)->toDateString(), [18, 25, 35, 45]);
    }

    /**
     * @param  Collection<int, Application>  $applications
     * @return list<array<string, mixed>>
     */
    private function resources(Request $request, Collection $applications): array
    {
        return array_values(ApplicationResource::collection($applications)->resolve($request));
    }
}
