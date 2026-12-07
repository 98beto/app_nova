/** Shared API bundles and page-specific Inertia props (without shared auth/errors props). */
export type PageMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type Page<T> = { data: T[]; meta: PageMeta };

export type Category = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
};

export type StoreApplication = {
    id: number;
    slug: string;
    name: string;
    description: string;
    icon_url: string | null;
    minimum_age: number;
    /** Decimal string, never a client-calculated payment amount. */
    price: string;
    is_free: boolean;
    status:
        | 'draft'
        | 'pending_review'
        | 'approved'
        | 'rejected'
        | 'unpublished';
    published_at: string | null;
    category: Pick<Category, 'id' | 'name' | 'slug'>;
    /** id is developer_profiles.id, not users.id. */
    developer: { id: number; company_name: string };
    screenshots: { position: number; url: string }[];
    downloads_count: number;
    trending_downloads_count: number;
    reviews_count: number;
    average_rating: number | null;
    installed: boolean;
    /** Latest moderation reason; only set while rejected or unpublished. */
    rejection_reason: string | null;
    submitted_at: string | null;
    reviewed_at: string | null;
    /** Only in developer and admin listings. Decimal strings. */
    gross_revenue?: string;
    net_revenue?: string;
};

export type StoreReview = {
    id: number;
    application_id: number;
    author: { id: number; name: string; avatar_url: string | null };
    rating: number;
    body: string | null;
    likes_count: number;
    liked: boolean;
    is_own: boolean;
    created_at: string | null;
    updated_at: string | null;
};

/** GET /store; GET /api/v1/applications. Query free accepts 0/1, not "true"/"false". */
export type CatalogueBundle = {
    applications: Page<StoreApplication>;
    categories: Category[];
    /** Home discovery only (no search/category/free filter; newest sort). Up to four, ranked by all-time downloads. */
    popular?: StoreApplication[];
    /** Same home context. Up to four, ranked by downloads within the rolling last seven days. */
    trending?: StoreApplication[];
    filters: {
        search: string;
        category: string | null;
        free: boolean | null;
        sort: 'newest' | 'rating' | 'downloads' | 'trending';
    };
};

export type PayPalConfig = {
    client_id: string | null;
    currency: string;
    configured: boolean;
};

/** store/Show; GET /api/v1/applications/{id}; review PUT responses. */
export type ApplicationDetailBundle = {
    application: StoreApplication;
    reviews: Page<StoreReview>;
    own_review: StoreReview | null;
    similar: StoreApplication[];
    same_developer: StoreApplication[];
    paypal: PayPalConfig;
    /** Best running promotion assigned to the signed-in user; null when none applies or the app is installed. */
    promotion: PromotionOffer | null;
};

/** Server-computed discount for one paid application. Decimal strings. */
export type PromotionOffer = {
    id: number;
    name: string;
    message: string | null;
    discount_label: string;
    price: string;
    discount: string;
    final_price: string;
    ends_at: string;
};

export type DeveloperAccountSummary = {
    company_name: string | null;
    payment_status: 'pending' | 'paid' | 'failed' | 'refunded' | null;
    activated_at: string | null;
    is_activated: boolean;
};

export type Payment = {
    id: number;
    purpose: 'developer_activation' | 'application_purchase';
    status:
        | 'created'
        | 'approved'
        | 'completed'
        | 'failed'
        | 'denied'
        | 'refunded';
    /** Decimal string calculated by the server. */
    amount: string;
    currency: string;
    provider_order_id: string | null;
    /** Promotion discount already subtracted from amount; "0.00" without promotion. */
    discount_amount: string;
    promotion: { id: number; name: string } | null;
    paid_at: string | null;
    created_at: string | null;
    application: {
        id: number;
        name: string;
        icon_url: string | null;
        category: string | null;
    } | null;
};

/** POST /developer/activation, POST /applications/{id}/purchase (201). */
export type PaymentOrderBundle = { payment: Payment };

/** POST /payments/{id}/capture for a purchase. */
export type PurchaseCaptureBundle = ApplicationDetailBundle & {
    payment: Payment;
};

/** developer/Account; GET /api/v1/developer/account; activation capture response (plus payment). */
export type DeveloperAccountBundle = {
    account: DeveloperAccountSummary & { email: string };
    fee: { amount: string; currency: string };
    payments: Payment[];
    paypal: PayPalConfig;
};

/** purchases/Index; GET /api/v1/purchases. Paginated with purchases_page. */
export type PurchasesBundle = {
    payments: Page<Payment>;
    summary: {
        total_spent: string;
        purchases_count: number;
        free_downloads_count: number;
        total_saved: string;
        currency: string;
    };
};

/** developer/Dashboard; GET /api/v1/developer/applications. */
export type DeveloperBundle = {
    applications: Page<StoreApplication>;
    categories: Category[];
    account: DeveloperAccountSummary;
    summary: {
        applications_count: number;
        published_count: number;
        pending_count: number;
        downloads_count: number;
        reviews_count: number;
        average_rating: number | null;
        gross_revenue: string;
        commission: string;
        net_revenue: string;
        sales_count: number;
        commission_rate: number;
    };
    /** Last six months, oldest first; month is YYYY-MM. */
    monthly_revenue: { month: string; gross: string; net: string }[];
};

/** developer/Show and developer/Edit; GET/PUT /api/v1/developer/applications/{id}; publication POST (201). */
export type DeveloperApplicationBundle = {
    application: StoreApplication;
    categories: Category[];
    editable: boolean;
};

/** Multipart PUT (POST + _method=PUT); images optional, screenshots exactly four when sent. */
export type ResubmissionInput = Omit<
    PublicationInput,
    'icon' | 'screenshots'
> & {
    icon?: File | null;
    screenshots?: [File, File, File, File] | null;
};

export type AdminKpis = {
    active_users: number;
    developers: number;
    applications: number;
    published_applications: number;
    pending_reviews: number;
    downloads: number;
    downloads_this_week: number;
    revenue: string;
    store_income: string;
    currency: string;
};

/** admin/Dashboard; GET /api/v1/admin/dashboard. */
export type AdminDashboardBundle = {
    kpis: AdminKpis;
    /** Seven days ending today; date is YYYY-MM-DD. */
    weekly_downloads: { date: string; total: number }[];
    audience: {
        downloads: number;
        female_share: number;
        young_adult_share: number;
    };
    top_downloaded: StoreApplication[];
};

export type AudienceSegment = {
    key: string;
    label: string;
    downloads: number;
    applications: { downloads: number; application: StoreApplication }[];
};

/** admin/Analytics; GET /api/v1/admin/analytics. */
export type AdminAnalyticsBundle = {
    top_downloaded: StoreApplication[];
    top_revenue: StoreApplication[];
    trending: StoreApplication[];
    by_gender: AudienceSegment[];
    by_age: AudienceSegment[];
};

/** admin/Applications; GET /api/v1/admin/applications?status=&search=&page=. */
export type AdminModerationBundle = {
    applications: Page<StoreApplication>;
    counts: {
        pending_review: number;
        approved: number;
        rejected: number;
        unpublished: number;
        approved_today: number;
    };
    filters: { status: StoreApplication['status']; search: string };
};

/** admin/ApplicationShow; GET /api/v1/admin/applications/{id}; moderation PUT and admin POST responses. */
export type AdminApplicationBundle = {
    application: StoreApplication;
    developer: { company_name: string; email: string; name: string };
};

export type ModerationInput = {
    decision: 'approve' | 'reject' | 'unpublish';
    reason?: string | null;
};

export type AdminUser = StoreProfile & {
    role: 'user' | 'developer';
    downloads_count: number;
    created_at: string | null;
};

/** admin/Users; GET /api/v1/admin/users?search=&filter=&page=. */
export type AdminUsersBundle = {
    users: Page<AdminUser>;
    counts: {
        all: number;
        active: number;
        suspended: number;
        developers: number;
    };
    filters: {
        search: string;
        filter: 'all' | 'active' | 'suspended' | 'developers';
    };
};

export type PromotionStatus = 'running' | 'scheduled' | 'expired' | 'inactive';

export type AdminPromotion = {
    id: number;
    name: string;
    message: string | null;
    code: string;
    discount_type: 'percentage' | 'fixed';
    discount_value: string;
    discount_label: string;
    all_applications: boolean;
    applications: { id: number; name: string }[];
    audience: 'random' | 'selected' | 'segment';
    audience_rules: Record<string, number | string | null> | null;
    starts_at: string;
    ends_at: string;
    max_redemptions: number | null;
    is_active: boolean;
    status: PromotionStatus;
    users_count: number;
    redemptions_count: number;
    discount_total: string;
};

/** admin/Promotions; GET /api/v1/admin/promotions. POST returns it with `promotion` (201). */
export type AdminPromotionsBundle = {
    promotions: Page<AdminPromotion>;
    summary: {
        running: number;
        total: number;
        redemptions: number;
        discount_total: string;
    };
    options: {
        applications: { id: number; name: string; price: string }[];
        categories: Category[];
        genders: { value: string; label: string }[];
        eligible_users: number;
    };
};

export type PromotionInput = {
    name: string;
    message: string;
    discount_type: 'percentage' | 'fixed';
    discount_value: string;
    starts_at: string;
    ends_at: string;
    max_redemptions: string;
    all_applications: boolean;
    application_ids: number[];
    audience: 'random' | 'selected' | 'segment';
    percentage: string;
    user_ids: number[];
    gender: string;
    age_min: string;
    age_max: string;
    category_id: string;
};

export type ReportKey =
    | 'finanzas'
    | 'descargas'
    | 'usuarios'
    | 'moderacion'
    | 'promociones';

/** admin/Reports; GET /api/v1/admin/reports. Files: GET .../reports/{key}?from&to (xlsx). */
export type AdminReportsBundle = {
    reports: { key: ReportKey; title: string; description: string }[];
    range: { from: string; to: string };
};

export type StoreProfile = {
    id: number;
    name: string;
    email: string;
    avatar_url: string | null;
    gender: 'male' | 'female' | 'non_binary' | 'prefer_not_to_say';
    birth_date: string;
    role: 'user' | 'developer';
    status: 'active' | 'suspended' | 'disabled';
    developer_profile?: {
        company_name: string | null;
        payment_status: 'pending' | 'paid' | 'failed' | 'refunded' | null;
        activated_at: string | null;
    } | null;
};

/** profile/Show; profile GET/PATCH responses. Reviews paginate with reviews_page. */
export type ProfileBundle = {
    profile: StoreProfile;
    reviews: Page<StoreReview>;
    summary: {
        downloads_count: number;
        reviews_count: number;
        total_spent: string;
        total_saved: string;
    };
    promotions: UserPromotions;
};

/** Promotions assigned to the user that are still usable, and the ones already redeemed. */
export type UserPromotions = {
    available: {
        id: number;
        name: string;
        message: string | null;
        discount_label: string;
        ends_at: string;
        all_applications: boolean;
        applications: { id: number; name: string }[];
    }[];
    redeemed: {
        id: number;
        promotion: string;
        discount_amount: string;
        redeemed_at: string;
        application: { id: number; name: string };
    }[];
};

/** library/Index; GET /api/v1/library. Paginated with library_page, 12 rows per page. */
export type LibraryBundle = {
    library: Page<{
        id: number;
        application_id: number;
        downloaded_at: string;
        application: StoreApplication | null;
        available: boolean;
        /** Decimal string; 0.00 for free installs. */
        price_paid: string;
        is_purchase: boolean;
        promotion: { name: string; discount_amount: string } | null;
    }>;
    summary: { downloads_count: number; total_spent: string };
};

/** POST /applications/{id}/downloads returns 200 for both initial and repeated install. */
export type InstallBundle = ApplicationDetailBundle & {
    download: { id: number; application_id: number; downloaded_at: string };
};

/** multipart/form-data; screenshots[] is exactly four raster images; no binary upload. */
export type PublicationInput = {
    name: string;
    description: string;
    category_id: number;
    minimum_age: number;
    price: string;
    icon: File;
    screenshots: [File, File, File, File];
};

/** All fields optional; use POST + _method=PATCH for multipart avatar uploads. */
export type ProfileInput = Partial<{
    name: string;
    email: string;
    gender: StoreProfile['gender'];
    birth_date: string;
    avatar: File;
    /** Developers only. */
    company_name: string;
}>;

export type ReviewInput = { rating: number; body?: string | null };
export type LikeInput = {
    liked: boolean;
    /** Positive page number preserved by web redirects; accepted in body or query. */
    reviews_page?: number;
};
export type LikeBundle = { review: StoreReview };

/** API: 422 includes errors; 401/403/404 return message. Web forms redirect with Inertia errors. */
export type StoreApiError = {
    message: string;
    errors?: Record<string, string[]>;
};
