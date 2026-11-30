export type User = {
    id: number;
    name: string;
    email: string;
    avatar_url: string | null;
    gender: 'male' | 'female' | 'non_binary' | 'prefer_not_to_say';
    birth_date: string;
    role: 'user' | 'developer' | 'admin';
    status: 'active' | 'suspended' | 'disabled';
    /** Shared Inertia prop: only present for developers. */
    developer_profile?: DeveloperAccount | null;
};

export type DeveloperAccount = {
    company_name: string | null;
    payment_status: 'pending' | 'paid' | 'failed' | 'refunded' | null;
    activated_at: string | null;
    is_activated: boolean;
};

export type Auth = {
    user: User | null;
};
