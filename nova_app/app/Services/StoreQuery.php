<?php

namespace App\Services;

use App\Actions\CapturePayment;
use App\Enums\ApplicationStatus;
use App\Enums\EarningStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ReviewResource;
use App\Http\Resources\UserResource;
use App\Models\Application;
use App\Models\Category;
use App\Models\DeveloperEarning;
use App\Models\DeveloperProfile;
use App\Models\Download;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\Review;
use App\Models\User;
use App\Services\PayPal\PayPalClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class StoreQuery
{
    public function __construct(private PayPalClient $paypal, private PromotionPricing $pricing) {}

    /** @return Builder<Application> */
    public function applications(?User $user): Builder
    {
        $userId = $user->id ?? 0;

        return Application::query()->with(['category', 'developer', 'screenshots'])
            ->withCount(['downloads', 'reviews', 'downloads as trending_downloads_count' => fn (Builder $query) => $query->where('downloaded_at', '>=', now()->subDays(7))->where('downloaded_at', '<=', now())])
            ->withAvg('reviews', 'rating')
            ->withExists(['downloads as installed' => fn (Builder $query) => $query->where('user_id', $userId)]);
    }

    /** @return Builder<Review> */
    public function reviews(?User $user): Builder
    {
        $userId = $user->id ?? 0;

        return Review::query()->with('user')->withCount('likes')
            ->withExists(['likes as liked' => fn (Builder $query) => $query->where('users.id', $userId)]);
    }

    /** @return array<int, array<string, mixed>> */
    public function categories(): array
    {
        return Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'description'])->toArray();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function catalogue(Request $request, array $filters): array
    {
        $query = $this->applications($request->user())->visible();
        if (($filters['search'] ?? '') !== '') {
            $term = '%'.mb_strtolower($filters['search']).'%';
            $query->where(fn (Builder $query) => $query->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(description) LIKE ?', [$term]));
        }
        if (($filters['category'] ?? '') !== '') {
            $query->whereHas('category', fn (Builder $query) => $query->where('slug', $filters['category']));
        }
        if (isset($filters['free'])) {
            $query->where('price', filter_var($filters['free'], FILTER_VALIDATE_BOOLEAN) ? '=' : '>', 0);
        }
        match ($filters['sort'] ?? 'newest') {
            'rating' => $query->orderByRaw('COALESCE((select AVG(rating) from reviews where reviews.application_id = applications.id), 0) DESC'),
            'downloads' => $query->orderByDesc('downloads_count'),
            'trending' => $query->orderByDesc('trending_downloads_count'),
            default => $query->orderByDesc('published_at'),
        };

        $data = [
            'applications' => $this->applicationPage($query->orderByDesc('id')->paginate(12)->withQueryString(), $request),
            'categories' => $this->categories(),
            'filters' => ['search' => $filters['search'] ?? '', 'category' => $filters['category'] ?? null, 'free' => isset($filters['free']) ? filter_var($filters['free'], FILTER_VALIDATE_BOOLEAN) : null, 'sort' => $filters['sort'] ?? 'newest'],
        ];
        if (($filters['search'] ?? '') === '' && ($filters['category'] ?? '') === '' && ! isset($filters['free']) && ($filters['sort'] ?? 'newest') === 'newest') {
            $data['popular'] = ApplicationResource::collection($this->applications($request->user())->visible()->orderByDesc('downloads_count')->orderByDesc('id')->limit(4)->get())->resolve($request);
            $data['trending'] = ApplicationResource::collection($this->applications($request->user())->visible()->orderByDesc('trending_downloads_count')->orderByDesc('id')->limit(4)->get())->resolve($request);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function detail(Request $request, Application $application): array
    {
        $userId = $request->user()->id ?? 0;
        $application = $this->applications($request->user())->visible()->whereKey($application->id)->firstOrFail();
        $reviews = $this->reviews($request->user())->where('application_id', $application->id)->orderByDesc('id')->paginate(10, ['*'], 'reviews_page');

        return [
            'application' => (new ApplicationResource($application))->resolve($request),
            'reviews' => ['data' => ReviewResource::collection($reviews->getCollection())->resolve($request), 'meta' => $this->meta($reviews)],
            'own_review' => ($own = $this->reviews($request->user())->where('application_id', $application->id)->where('user_id', $userId)->first()) === null ? null : (new ReviewResource($own))->resolve($request),
            'similar' => ApplicationResource::collection($this->applications($request->user())->visible()->where('category_id', $application->category_id)->whereKeyNot($application->id)->latest('published_at')->orderByDesc('id')->limit(4)->get())->resolve($request),
            'paypal' => $this->paypalConfig(),
            'promotion' => $application->installed ? null : $this->pricing->offer($request->user(), $application),
            'same_developer' => ApplicationResource::collection($this->applications($request->user())->visible()->where('developer_id', $application->developer_id)->whereKeyNot($application->id)->latest('published_at')->orderByDesc('id')->limit(4)->get())->resolve($request),
        ];
    }

    /** @return array<string, mixed> */
    public function developer(Request $request): array
    {
        $profile = $request->user()?->developerProfile;
        $developerId = $profile->id ?? 0;
        $query = $this->applications($request->user())->where('developer_id', $developerId)
            ->withSum('downloads as gross_revenue', 'price_paid')->withSum('downloads as net_revenue', 'developer_net');
        $ids = Application::query()->where('developer_id', $developerId)->select('id');
        $earnings = DeveloperEarning::query()->where('developer_id', $developerId)->where('status', '<>', EarningStatus::Reversed->value);

        return [
            'applications' => $this->applicationPage($query->orderByDesc('id')->paginate(12), $request),
            'categories' => $this->categories(),
            'account' => $this->developerAccount($profile),
            'summary' => [
                'applications_count' => Application::query()->where('developer_id', $developerId)->count(),
                'published_count' => Application::query()->visible()->where('developer_id', $developerId)->count(),
                'pending_count' => Application::query()->where('developer_id', $developerId)->where('status', ApplicationStatus::PendingReview->value)->count(),
                'downloads_count' => Download::query()->whereIn('application_id', $ids)->count(),
                'reviews_count' => Review::query()->whereIn('application_id', $ids)->count(),
                'average_rating' => ($rating = Review::query()->whereIn('application_id', $ids)->avg('rating')) === null ? null : round((float) $rating, 2),
                'gross_revenue' => $this->money((clone $earnings)->sum('gross_amount')),
                'commission' => $this->money((clone $earnings)->sum('commission_amount')),
                'net_revenue' => $this->money((clone $earnings)->sum('net_amount')),
                'sales_count' => (clone $earnings)->count(),
                'commission_rate' => CapturePayment::COMMISSION_RATE,
            ],
            'monthly_revenue' => $this->monthlyRevenue($developerId),
        ];
    }

    /** @return array<string, mixed> */
    public function developerAccountPage(Request $request): array
    {
        $user = $request->user();
        $payments = Payment::query()->where('user_id', $user->id)->where('purpose', PaymentPurpose::DeveloperActivation->value)
            ->where('status', '<>', PaymentStatus::Created->value)->latest('id')->limit(5)->get();

        return [
            'account' => $this->developerAccount($user->developerProfile) + ['email' => $user->email],
            'fee' => ['amount' => number_format((float) config('services.paypal.developer_fee'), 2, '.', ''), 'currency' => $this->paypal->currency()],
            'payments' => PaymentResource::collection($payments)->resolve($request),
            'paypal' => $this->paypalConfig(),
        ];
    }

    /** @return array{client_id: string|null, currency: string, configured: bool} */
    public function paypalConfig(): array
    {
        return ['client_id' => $this->paypal->clientId(), 'currency' => $this->paypal->currency(), 'configured' => $this->paypal->isConfigured()];
    }

    /** @return array<string, mixed> */
    public function purchases(Request $request): array
    {
        $user = $request->user();
        $payments = Payment::query()->with(['application.category', 'promotion'])->where('user_id', $user->id)
            ->where('status', '<>', PaymentStatus::Created->value)->latest('id')->paginate(12, ['*'], 'purchases_page');
        $completed = Payment::query()->where('user_id', $user->id)->where('status', PaymentStatus::Completed->value);

        return [
            'payments' => ['data' => PaymentResource::collection($payments->getCollection())->resolve($request), 'meta' => $this->meta($payments)],
            'summary' => [
                'total_spent' => $this->money((clone $completed)->sum('amount')),
                'purchases_count' => (clone $completed)->where('purpose', PaymentPurpose::ApplicationPurchase->value)->count(),
                'free_downloads_count' => Download::query()->where('user_id', $user->id)->where('price_paid', 0)->count(),
                'total_saved' => $this->money(PromotionRedemption::query()->where('user_id', $user->id)->sum('discount_amount')),
                'currency' => $this->paypal->currency(),
            ],
        ];
    }

    /** @return array{company_name: string|null, payment_status: string|null, activated_at: string|null, is_activated: bool} */
    public function developerAccount(?DeveloperProfile $profile): array
    {
        return [
            'company_name' => $profile?->company_name,
            'payment_status' => $profile?->payment_status->value,
            'activated_at' => $profile?->activated_at?->toISOString(),
            'is_activated' => $profile?->isActivated() ?? false,
        ];
    }

    /** @return list<array{month: string, gross: string, net: string}> */
    private function monthlyRevenue(int $developerId): array
    {
        $start = now()->startOfMonth()->subMonths(5);
        $rows = DeveloperEarning::query()->where('developer_id', $developerId)->where('status', '<>', EarningStatus::Reversed->value)
            ->where('created_at', '>=', $start)->get(['created_at', 'gross_amount', 'net_amount'])
            ->groupBy(fn (DeveloperEarning $earning): string => $earning->created_at->format('Y-m'));

        return array_values(collect(range(0, 5))->map(function (int $offset) use ($start, $rows): array {
            $month = $start->copy()->addMonths($offset)->format('Y-m');

            return [
                'month' => $month,
                'gross' => $this->money($rows->get($month)?->sum(fn (DeveloperEarning $earning): float => (float) $earning->gross_amount) ?? 0),
                'net' => $this->money($rows->get($month)?->sum(fn (DeveloperEarning $earning): float => (float) $earning->net_amount) ?? 0),
            ];
        })->all());
    }

    public function money(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }

    /** @return array<string, mixed> */
    public function profile(Request $request): array
    {
        $user = $request->user();
        $reviews = $this->reviews($user)->where('user_id', $user->id)->latest('id')->paginate(10, ['*'], 'reviews_page');

        return [
            'profile' => (new UserResource($user->load('developerProfile')))->resolve($request),
            'reviews' => ['data' => ReviewResource::collection($reviews->getCollection())->resolve($request), 'meta' => $this->meta($reviews)],
            'summary' => [
                'downloads_count' => Download::query()->where('user_id', $user->id)->count(),
                'reviews_count' => $reviews->total(),
                'total_spent' => $this->money(Payment::query()->where('user_id', $user->id)->where('status', PaymentStatus::Completed->value)->sum('amount')),
                'total_saved' => $this->money(PromotionRedemption::query()->where('user_id', $user->id)->sum('discount_amount')),
            ],
            'promotions' => $this->userPromotions($user),
        ];
    }

    /**
     * Promotions assigned to the user that can still be used, and the ones already redeemed.
     *
     * @return array{available: list<array<string, mixed>>, redeemed: list<array<string, mixed>>}
     */
    public function userPromotions(User $user): array
    {
        $available = Promotion::query()->running()->whereHas('users', fn (Builder $users) => $users->whereKey($user->id))
            ->with(['applications' => fn ($applications) => $applications->visible()->orderBy('name')])->withCount('redemptions')
            ->orderBy('ends_at')->limit(20)->get()
            ->filter(fn (Promotion $promotion): bool => $promotion->max_redemptions === null || $promotion->getAttribute('redemptions_count') < $promotion->max_redemptions);
        $redeemed = PromotionRedemption::query()->with(['promotion', 'download.application'])->where('user_id', $user->id)
            ->latest('redeemed_at')->latest('id')->limit(20)->get();

        return [
            'available' => array_values($available->map(fn (Promotion $promotion): array => [
                'id' => $promotion->id,
                'name' => $promotion->name,
                'message' => $promotion->message,
                'discount_label' => $promotion->discountLabel(),
                'ends_at' => $promotion->ends_at->toISOString(),
                'all_applications' => $promotion->all_applications,
                'applications' => $promotion->applications->take(6)->map(fn (Application $application): array => ['id' => $application->id, 'name' => $application->name])->values()->all(),
            ])->all()),
            'redeemed' => array_values($redeemed->map(fn (PromotionRedemption $redemption): array => [
                'id' => $redemption->id,
                'promotion' => $redemption->promotion->name,
                'discount_amount' => (string) $redemption->discount_amount,
                'redeemed_at' => $redemption->redeemed_at->toISOString(),
                'application' => ['id' => $redemption->download->application->id, 'name' => $redemption->download->application->name],
            ])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function library(Request $request): array
    {
        $user = $request->user();
        $library = Download::query()->with('redemption.promotion')->where('user_id', $user->id)->orderByDesc('downloaded_at')->orderByDesc('id')->paginate(12, ['*'], 'library_page');
        $applications = $this->applications($user)->visible()->whereIn('id', $library->getCollection()->pluck('application_id'))->get()->keyBy('id');

        return [
            'library' => [
                'data' => $library->getCollection()->map(fn (Download $download): array => [
                    'id' => $download->id,
                    'application_id' => $download->application_id,
                    'downloaded_at' => $download->downloaded_at->toISOString(),
                    'price_paid' => (string) $download->price_paid,
                    'is_purchase' => $download->payment_id !== null,
                    'promotion' => $download->redemption === null ? null : [
                        'name' => $download->redemption->promotion->name,
                        'discount_amount' => (string) $download->redemption->discount_amount,
                    ],
                    'application' => isset($applications[$download->application_id]) ? (new ApplicationResource($applications[$download->application_id]))->resolve($request) : null,
                    'available' => isset($applications[$download->application_id]),
                ])->all(),
                'meta' => $this->meta($library),
            ],
            'summary' => [
                'downloads_count' => $library->total(),
                'total_spent' => $this->money(Download::query()->where('user_id', $user->id)->sum('price_paid')),
            ],
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, Application>  $page
     * @return array<string, mixed>
     */
    public function applicationPage(LengthAwarePaginator $page, Request $request): array
    {
        return ['data' => ApplicationResource::collection($page->getCollection())->resolve($request), 'meta' => $this->meta($page)];
    }

    /**
     * @param  LengthAwarePaginator<int, covariant \Illuminate\Database\Eloquent\Model>  $page
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    public function meta(LengthAwarePaginator $page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }
}
