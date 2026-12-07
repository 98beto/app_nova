import type { ReactNode } from 'react';
import { useForm } from '@inertiajs/react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { Pagination, StoreLayout } from '@/components/StoreUI';
import AuthPromoPanel from '@/components/AuthPromoPanel';
import Dashboard from '@/pages/developer/Dashboard';
import Create from '@/pages/developer/Create';
import Profile from '@/pages/profile/Show';
import Library from '@/pages/library/Index';
import Show from '@/pages/store/Show';
import Index from '@/pages/store/Index';
import type { Auth, User } from '@/types/auth';
import type {
    ApplicationDetailBundle,
    StoreApplication,
    StoreReview,
} from '@/types/store';

const page = vi.hoisted(() => ({
    props: { auth: { user: null } as Auth },
    url: '/store/7',
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        href,
        children,
        className,
        'aria-current': ariaCurrent,
    }: {
        href: string | { url: string };
        children: ReactNode;
        className?: string;
        'aria-current'?: 'page';
    }) => (
        <a
            href={typeof href === 'string' ? href : href.url}
            className={className}
            aria-current={ariaCurrent}
        >
            {children}
        </a>
    ),
    usePage: () => page,
    useForm: vi.fn((data: object) => ({
        data,
        errors: {},
        processing: false,
        progress: null,
        setData: vi.fn(),
        transform: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        reset: vi.fn(),
    })),
}));

const user: User = {
    id: 1,
    name: 'Ana',
    email: 'ana@example.test',
    avatar_url: null,
    gender: 'prefer_not_to_say',
    birth_date: '2000-01-01',
    role: 'user',
    status: 'active',
};
const app: StoreApplication = {
    id: 7,
    slug: 'real-app',
    name: 'Real App',
    description: 'Una aplicación real.',
    icon_url: null,
    minimum_age: 0,
    price: '0.00',
    is_free: true,
    status: 'approved',
    published_at: null,
    category: { id: 1, name: 'Herramientas', slug: 'tools' },
    developer: { id: 2, company_name: 'Real Studio' },
    screenshots: [1, 2, 3, 4].map((position) => ({
        position,
        url: `/capture-${position}.png`,
    })),
    downloads_count: 0,
    trending_downloads_count: 0,
    reviews_count: 0,
    average_rating: null,
    installed: false,
    rejection_reason: null,
    submitted_at: null,
    reviewed_at: null,
};
const meta = { current_page: 1, last_page: 1, per_page: 10, total: 0 };
const bundle: ApplicationDetailBundle = {
    application: app,
    reviews: { data: [], meta },
    own_review: null,
    similar: [],
    same_developer: [],
    paypal: { client_id: null, currency: 'USD', configured: false },
    promotion: null,
};
const noPromotions = { available: [], redeemed: [] };
const ownReview: StoreReview = {
    id: 1,
    application_id: 7,
    author: { id: 1, name: 'Ana', avatar_url: null },
    rating: 4,
    body: 'Mi opinión.',
    likes_count: 0,
    liked: false,
    is_own: true,
    created_at: null,
    updated_at: null,
};

beforeEach(() => {
    vi.clearAllMocks();
    page.props.auth.user = user;
    page.url = '/store/7';
});

describe('store interaction and navigation contracts', () => {
    it('uses qualitative auth copy instead of invented platform statistics', () => {
        const html = renderToStaticMarkup(<AuthPromoPanel />);
        expect(html).toContain(
            'Descubre nuevas ideas, comparte tu experiencia',
        );
        expect(html).not.toMatch(/12 mil|4\.8|2 M\+|<dl>/);
        expect(html).not.toContain('compra');
    });

    it('uses the canonical phone hero, search link, and store heading copy', () => {
        const html = renderToStaticMarkup(
            <Index
                applications={{ data: [app], meta }}
                categories={[]}
                filters={{
                    search: '',
                    category: null,
                    free: null,
                    sort: 'newest',
                }}
                popular={[]}
                trending={[]}
            />,
        );
        const banner = html
            .split('<section class="store-banner">')[1]
            .split('</section>')[0];
        expect(banner).toContain('class="store-art-phone"');
        expect(banner).toContain('class="store-phone-notch"');
        expect(banner).toContain('TU PRÓXIMO DESCUBRIMIENTO');
        expect(banner).not.toContain('Real App');
        expect(html).toContain('UN MUNDO DE POSIBILIDADES');
        expect(html).toContain(
            'Ideas, herramientas y experiencias para tu día a día.',
        );
        expect(html).toContain('<button class="store-link">Buscar ');
    });

    it('keeps five navigation entries for guests on desktop and mobile', () => {
        page.props.auth.user = null;
        const html = renderToStaticMarkup(
            <StoreLayout title="Test">Contenido</StoreLayout>,
        );
        const desktop = html
            .split('<nav class="store-nav"')[1]
            .split('</nav>')[0];
        const mobile = html
            .split('<nav class="store-bottom-nav"')[1]
            .split('</nav>')[0];
        for (const nav of [desktop, mobile]) {
            expect(nav.match(/<a /g)).toHaveLength(5);
            expect(nav).toContain('href="/library"');
            expect(nav).toContain('href="/purchases"');
            expect(nav).toContain('href="/profile"');
        }
    });

    it('presents four detail fact columns and four gallery images without category pills', () => {
        const html = renderToStaticMarkup(<Show {...bundle} />);
        const facts = html
            .split('<div class="store-app-facts">')[1]
            .split('<div class="store-screenshots"')[0];
        expect(facts.match(/<strong>/g)).toHaveLength(4);
        expect(facts).toContain('Edad mínima');
        expect(facts).toContain('Precio');
        expect(html.match(/alt="Real App — captura [1-4]"/g)).toHaveLength(4);
        expect(html).not.toContain('class="store-tags"');
        expect(html).toContain('class="store-review-compose store-panel"');
    });

    it('renders independent popular and trending collections in server ranking order', () => {
        const popular = [
            { ...app, id: 9, name: 'Popular primero' },
            { ...app, id: 8, name: 'Popular segundo' },
        ];
        const trending = [{ ...app, id: 10, name: 'Tendencia real' }];
        const html = renderToStaticMarkup(
            <Index
                applications={{ data: [app], meta }}
                categories={[]}
                filters={{
                    search: '',
                    category: null,
                    free: null,
                    sort: 'newest',
                }}
                popular={popular}
                trending={trending}
            />,
        );
        const popularSection = html
            .split('<h2>Populares ahora</h2>')[1]
            .split('</section>')[0];
        const trendingSection = html
            .split('<h2>En tendencia</h2>')[1]
            .split('</section>')[0];
        expect(popularSection).toContain('/store?sort=downloads');
        expect(popularSection).toContain('Popular primero');
        expect(popularSection.indexOf('Popular primero')).toBeLessThan(
            popularSection.indexOf('Popular segundo'),
        );
        expect(popularSection).not.toContain('Real App');
        expect(popularSection).not.toContain('Tendencia real');
        expect(trendingSection).toContain('/store?sort=trending');
        expect(trendingSection).toContain('Tendencia real');
        expect(trendingSection).not.toContain('Popular primero');
        expect(trendingSection).not.toContain('Real App');
    });

    it('does not substitute newest apps for empty ranked collections', () => {
        const html = renderToStaticMarkup(
            <Index
                applications={{ data: [app], meta }}
                categories={[]}
                filters={{
                    search: '',
                    category: null,
                    free: null,
                    sort: 'newest',
                }}
                popular={[]}
                trending={[]}
            />,
        );
        const popularSection = html
            .split('<h2>Populares ahora</h2>')[1]
            .split('</section>')[0];
        const trendingSection = html
            .split('<h2>En tendencia</h2>')[1]
            .split('</section>')[0];
        expect(popularSection).toContain(
            'Las próximas favoritas están por llegar.',
        );
        expect(trendingSection).toContain(
            'Todavía no hay aplicaciones en tendencia.',
        );
        expect(popularSection).not.toContain('Real App');
        expect(trendingSection).not.toContain('Real App');
    });

    it('keeps ranked homepage sections out of filtered catalogue results', () => {
        const html = renderToStaticMarkup(
            <Index
                applications={{ data: [app], meta }}
                categories={[]}
                filters={{
                    search: 'real',
                    category: null,
                    free: null,
                    sort: 'newest',
                }}
                popular={[app]}
                trending={[app]}
            />,
        );
        expect(html).not.toContain('<h2>Populares ahora</h2>');
        expect(html).not.toContain('<h2>En tendencia</h2>');
        expect(html).toContain('Real App');
    });

    it('initializes like and unlike payloads with the server’s current review page', () => {
        page.url = '/store/7';
        const otherReview = { ...ownReview, id: 2, is_own: false };
        renderToStaticMarkup(
            <Show
                {...bundle}
                reviews={{
                    data: [otherReview, { ...otherReview, id: 3, liked: true }],
                    meta: { ...meta, current_page: 2, last_page: 3 },
                }}
            />,
        );
        const inputs = vi
            .mocked(useForm as (data: object) => unknown)
            .mock.calls.map(([data]) => data);
        expect(inputs).toContainEqual({ liked: true, reviews_page: 2 });
        expect(inputs).toContainEqual({ liked: false, reviews_page: 2 });
    });

    it('shows no invented rating and requires installation before reviewing', () => {
        const html = renderToStaticMarkup(<Show {...bundle} />);
        expect(html).toContain('Sin valoraciones');
        expect(html).toContain('>0</strong><span>Descargas</span>');
        expect(html).toContain(
            'Instala esta aplicación antes de publicar tu propia reseña.',
        );
        expect(html).not.toContain('id="review-body"');
        expect(html).toContain('Instalar gratis');
    });

    it('shows persisted install state and only the current user’s editable review', () => {
        const html = renderToStaticMarkup(
            <Show
                {...bundle}
                application={{ ...app, installed: true }}
                own_review={ownReview}
            />,
        );
        expect(html).toMatch(
            /<button[^>]*disabled=""[^>]*>.*?Instalada<\/button>/,
        );
        expect(html).toContain('Actualizar reseña');
        expect(html).toContain('Mi opinión.');
        expect(html).toMatch(
            /<option(?=[^>]*value="4")(?=[^>]*selected="")[^>]*>4 estrellas<\/option>/,
        );
        expect(html).not.toContain('Instalar gratis');
    });

    it('offers a PayPal purchase for paid apps instead of a free install', () => {
        page.props.auth.user = user;
        const html = renderToStaticMarkup(
            <Show
                {...bundle}
                application={{ ...app, is_free: false, price: '4.99' }}
            />,
        );
        expect(html).toMatch(
            /<button class="store-button" aria-expanded="false"><svg[^]*?Comprar · \$4[.,]99<\/button>/,
        );
        expect(html).toContain('<strong>$4.99 USD</strong><span>Precio</span>');
        expect(html).not.toContain('store-checkout');
        expect(html).not.toContain('Instalar gratis');
    });

    it('shows the promotional price and banner to an assigned user', () => {
        page.props.auth.user = user;
        const promotion = {
            id: 3,
            name: 'Semana Productiva',
            message: '20% en apps seleccionadas',
            discount_label: '20%',
            price: '4.99',
            discount: '1.00',
            final_price: '3.99',
            ends_at: '2026-12-13T23:59:00Z',
        };
        const html = renderToStaticMarkup(
            <Show
                {...bundle}
                application={{ ...app, is_free: false, price: '4.99' }}
                promotion={promotion}
            />,
        );
        expect(html).toMatch(
            /Comprar · <s class="store-price-old">\$4[.,]99<\/s>\$3[.,]99<\/button>/,
        );
        expect(html).toContain('<strong>Semana Productiva</strong>');
        expect(html).toMatch(/Ahorras (<!-- -->)?\$1[.,]00/);

        const free = renderToStaticMarkup(
            <Show
                {...bundle}
                application={{ ...app, is_free: false, price: '4.99' }}
                promotion={{
                    ...promotion,
                    discount: '4.99',
                    final_price: '0.00',
                }}
            />,
        );
        expect(free).toContain('Obtener gratis');
        expect(free).not.toContain('aria-expanded');
    });

    it('requires authentication for free installs and hides likes for guests', () => {
        page.props.auth.user = null;
        const otherReview = { ...ownReview, id: 2, is_own: false };
        const html = renderToStaticMarkup(
            <Show {...bundle} reviews={{ data: [otherReview], meta }} />,
        );
        expect(html).toContain('Inicia sesión para instalar');
        expect(html).not.toContain('class="store-like');
        expect(html).not.toContain('id="review-body"');
    });

    it('renders likes only for other users’ reviews', () => {
        const otherReview = {
            ...ownReview,
            id: 2,
            is_own: false,
            author: { id: 2, name: 'Otra persona', avatar_url: null },
        };
        const html = renderToStaticMarkup(
            <Show
                {...bundle}
                reviews={{ data: [ownReview, otherReview], meta }}
            />,
        );
        expect(html.match(/class="store-like /g)).toHaveLength(1);
    });

    it('does not offer login or review actions to an authenticated inactive account', () => {
        page.props.auth.user = { ...user, status: 'suspended' };
        const html = renderToStaticMarkup(<Show {...bundle} />);
        expect(html).toContain('Instalación no disponible');
        expect(html).toContain('Tu cuenta no tiene acceso a publicar reseñas.');
        expect(html).not.toContain('Inicia sesión para instalar');
        expect(html).not.toContain('id="review-body"');
    });

    it('keeps the same store and profile navigation, adding developer-only links', () => {
        const regular = renderToStaticMarkup(
            <StoreLayout title="Test">Contenido</StoreLayout>,
        );
        expect(regular).toContain('href="/profile"');
        expect(regular).not.toContain('Panel de desarrollador');
        page.props.auth.user = { ...user, role: 'developer' };
        const developer = renderToStaticMarkup(
            <StoreLayout title="Test">Contenido</StoreLayout>,
        );
        expect(developer).toContain('href="/store"');
        expect(developer).toContain('href="/profile"');
        expect(developer).toContain('Panel de desarrollador');
        expect(developer).toContain('href="/developer/dashboard"');
        page.url = '/developer/dashboard';
        const panel = renderToStaticMarkup(
            <StoreLayout title="Test" active="developer">
                Contenido
            </StoreLayout>,
        );
        expect(panel).toContain('/developer/applications/create');
        expect(panel).toContain('Resumen');
        expect(panel).toContain('Suscripción');
        expect(panel).not.toContain('Aplicaciones');
        for (const nav of [
            panel.split('<nav class="store-nav"')[1],
            panel.split('<nav class="store-bottom-nav"')[1],
        ]) {
            expect(nav.split('</nav>')[0].match(/<a /g)).toHaveLength(6);
            expect(nav.split('</nav>')[0]).toContain('href="/library"');
            expect(nav.split('</nav>')[0]).toContain(
                'href="/developer/account"',
            );
        }
        expect(panel).toContain('Ir a la tienda');
    });

    it.each([
        {
            role: 'developer',
            destinations: [
                '/developer/dashboard',
                '/developer/applications/create',
                '/developer/account',
                '/library',
                '/purchases',
                '/profile',
            ],
        },
        {
            role: 'user',
            destinations: [
                '/store',
                '/store?sort=trending',
                '/library',
                '/purchases',
                '/profile',
            ],
        },
    ] as const)(
        'renders the complete desktop and mobile library navigation for $role',
        ({ role, destinations }) => {
            page.props.auth.user = { ...user, role };
            page.url = '/library';
            const html = renderToStaticMarkup(
                <StoreLayout title="Biblioteca" active="library">
                    Contenido
                </StoreLayout>,
            );
            const desktop = html
                .split('<nav class="store-nav"')[1]
                .split('</nav>')[0];
            const mobile = html
                .split('<nav class="store-bottom-nav"')[1]
                .split('</nav>')[0];

            for (const nav of [desktop, mobile]) {
                for (const destination of destinations) {
                    expect(nav).toContain(`href="${destination}"`);
                }
                expect(nav.match(/<a /g)).toHaveLength(destinations.length);
                expect(nav).toMatch(
                    /href="\/library"[^>]*class="store-nav-active"[^>]*aria-current="page"/,
                );
                expect(nav).toContain('Biblioteca');
            }
            expect(html).toContain(
                role === 'developer'
                    ? 'ESPACIO DE DESARROLLADOR'
                    : 'DESCUBRE TU PRÓXIMA APP',
            );
        },
    );

    it('paginates profile reviews separately from the library page', () => {
        page.url = '/profile?reviews_page=2';
        const html = renderToStaticMarkup(
            <Pagination
                meta={{ ...meta, current_page: 2, last_page: 4 }}
                parameter="reviews_page"
            />,
        );
        expect(html).toContain('/profile?reviews_page=1');
        expect(html).toContain('/profile?reviews_page=3');
    });

    it('shows unavailable library entries without a broken application link', () => {
        const html = renderToStaticMarkup(
            <Library
                library={{
                    data: [
                        {
                            id: 1,
                            application_id: 999,
                            downloaded_at: '2026-10-25T12:00:00Z',
                            application: null,
                            available: false,
                            price_paid: '0.00',
                            is_purchase: false,
                            promotion: null,
                        },
                    ],
                    meta,
                }}
                summary={{ downloads_count: 1, total_spent: '0.00' }}
            />,
        );
        expect(html).toContain('Aplicación no disponible');
        expect(html).not.toContain('href="/store/999"');
        expect(html).not.toContain('Mis reseñas');
        expect(html).not.toContain('Editar perfil');
    });

    it.each(['user', 'developer'] as const)(
        'keeps account reviews and the linked library count separate for %s',
        (role) => {
            page.props.auth.user = { ...user, role };
            page.url = '/profile';
            const html = renderToStaticMarkup(
                <Profile
                    profile={{ ...user, role }}
                    reviews={{ data: [ownReview], meta }}
                    summary={{
                        downloads_count: 13,
                        reviews_count: 1,
                        total_spent: '0.00',
                        total_saved: '0.00',
                    }}
                    promotions={noPromotions}
                />,
            );
            expect(html).toContain('href="/library" class="store-panel"');
            expect(html).toContain('<strong>13</strong>');
            expect(html).toContain('Mi opinión.');
            expect(html).toContain('Ver aplicación y editar reseña');
            expect(html).toContain('Editar perfil');
            expect(html).not.toContain('store-library-list');
            expect(html).not.toContain('Paginación library_page');
            for (const nav of [
                html.split('<nav class="store-nav"')[1],
                html.split('<nav class="store-bottom-nav"')[1],
            ]) {
                expect(nav.split('</nav>')[0]).toMatch(
                    /href="\/profile"[^>]*aria-current="page"/,
                );
                expect(nav.split('</nav>')[0]).not.toMatch(
                    /href="\/library"[^>]*aria-current="page"/,
                );
            }
        },
    );

    it.each(['user', 'developer'] as const)(
        'renders installed apps and active library navigation for %s',
        (role) => {
            page.props.auth.user = { ...user, role };
            page.url = '/library';
            const html = renderToStaticMarkup(
                <Library
                    library={{
                        data: [
                            {
                                id: 1,
                                application_id: app.id,
                                downloaded_at: '2026-10-25T12:00:00Z',
                                application: app,
                                available: true,
                                price_paid: '0.00',
                                is_purchase: false,
                                promotion: null,
                            },
                        ],
                        meta: {
                            ...meta,
                            per_page: 12,
                            last_page: 2,
                            total: 13,
                        },
                    }}
                    summary={{ downloads_count: 13, total_spent: '0.00' }}
                />,
            );
            expect(html).toContain('Real App');
            expect(html).toContain('Descarga · Gratis');
            expect(html).toContain('href="/store/7"');
            expect(html).toContain('href="/store/7#reviews"');
            expect(html).toContain('Escribir o editar reseña');
            expect(html).toContain('/library?library_page=2');
            expect(html).not.toContain('Editar perfil');
            expect(html).not.toContain('Mis reseñas');
            expect(html).not.toContain('PayPal');
            for (const nav of [
                html.split('<nav class="store-nav"')[1],
                html.split('<nav class="store-bottom-nav"')[1],
            ]) {
                expect(nav.split('</nav>')[0]).toMatch(
                    /href="\/library"[^>]*aria-current="page"/,
                );
                expect(nav.split('</nav>')[0]).not.toMatch(
                    /href="\/profile"[^>]*aria-current="page"/,
                );
            }
        },
    );

    it('offers catalogue discovery for an empty library', () => {
        page.url = '/library';
        const html = renderToStaticMarkup(
            <Library
                library={{ data: [], meta }}
                summary={{ downloads_count: 0, total_spent: '0.00' }}
            />,
        );
        expect(html).toContain('Tu biblioteca está por descubrir');
        expect(html).toContain('Explora el catálogo');
        expect(html).not.toContain('Paginación library_page');
    });

    it('shows revenue stats, the activation banner and the paginated own app list', () => {
        const developer = {
            ...user,
            role: 'developer' as const,
            developer_profile: {
                company_name: 'Real Studio',
                payment_status: 'pending' as const,
                activated_at: null,
                is_activated: false,
            },
        };
        page.props.auth.user = developer;
        page.url = '/developer/dashboard';
        const html = renderToStaticMarkup(
            <Dashboard
                applications={{
                    data: [{ ...app, gross_revenue: '12.50' }],
                    meta: { ...meta, last_page: 2 },
                }}
                categories={[{ ...app.category, description: null }]}
                account={developer.developer_profile}
                summary={{
                    applications_count: 1,
                    published_count: 1,
                    pending_count: 0,
                    downloads_count: 3,
                    reviews_count: 0,
                    average_rating: null,
                    gross_revenue: '12.50',
                    commission: '0.38',
                    net_revenue: '12.12',
                    sales_count: 2,
                    commission_rate: 0.03,
                }}
                monthly_revenue={[
                    { month: '2026-10', gross: '0.00', net: '0.00' },
                    { month: '2026-11', gross: '12.50', net: '12.12' },
                ]}
            />,
        );
        const stats = html
            .split('aria-label="Resumen de tus aplicaciones">')[1]
            .split('</section>')[0];
        expect(stats.match(/<article /g)).toHaveLength(4);
        expect(stats).toContain('Ingresos brutos');
        expect(stats).toContain('Ganancias netas');
        expect(stats).toContain('−3% comisión');
        expect(html).toContain('Liquidación de Nov');
        expect(html).toContain('Activa tu cuenta de desarrollador');
        expect(html).toContain('href="/developer/account"');
        expect(html).toContain('Real App');
        expect(html).toContain('/developer/dashboard?page=2');
        expect(html).not.toContain('<form');
    });

    it('preserves catalogue filters when moving to another page', () => {
        page.url = '/store?search=real&category=tools&free=0&sort=rating';
        const html = renderToStaticMarkup(
            <Pagination meta={{ ...meta, last_page: 2 }} />,
        );
        expect(html).toContain(
            'search=real&amp;category=tools&amp;free=0&amp;sort=rating&amp;page=2',
        );
    });

    it('paginates the dedicated library without profile parameters', () => {
        page.url = '/library';
        const html = renderToStaticMarkup(
            <Pagination
                meta={{ ...meta, last_page: 2 }}
                parameter="library_page"
            />,
        );
        expect(html).toContain('/library?library_page=2');
        expect(html).not.toContain('%23library');
    });

    it('renders only the publication form on the dedicated create page with exactly four screenshots', () => {
        page.props.auth.user = { ...user, role: 'developer' };
        page.url = '/developer/applications/create';
        const html = renderToStaticMarkup(
            <Create
                categories={[{ ...app.category, description: null }]}
                account={{
                    company_name: 'Real Studio',
                    payment_status: 'paid',
                    activated_at: '2026-10-01T00:00:00Z',
                    is_activated: true,
                }}
            />,
        );
        expect(html).toContain('Nueva aplicación');
        expect(html.match(/aria-label="Captura [1-4]"/g)).toHaveLength(4);
        expect(html.match(/type="file"/g)).toHaveLength(5);
        expect(html).toContain('Enviar a revisión');
        expect(html).not.toContain('class="store-stats"');
        expect(html).not.toContain('store-own-app-list');
        expect(html).not.toContain('Activa tu cuenta de desarrollador');
        expect(html).toContain(
            'Un administrador la aprobará antes de publicarla',
        );
        expect(html).toMatch(
            /<button class="store-button"><svg[^]*?Enviar a revisión<\/button>/,
        );
    });

    it('blocks the publication form until the developer pays the activation', () => {
        page.props.auth.user = { ...user, role: 'developer' };
        page.url = '/developer/applications/create';
        const html = renderToStaticMarkup(
            <Create
                categories={[{ ...app.category, description: null }]}
                account={{
                    company_name: 'Real Studio',
                    payment_status: 'pending',
                    activated_at: null,
                    is_activated: false,
                }}
            />,
        );
        expect(html).toContain('Activa tu cuenta de desarrollador');
        expect(html).toMatch(/<fieldset disabled="">/);
    });

    it.each(['user', 'developer'] as const)(
        'shows the developer subscription card only on developer profiles (%s)',
        (role) => {
            page.props.auth.user = { ...user, role };
            page.url = '/profile';
            const html = renderToStaticMarkup(
                <Profile
                    profile={{ ...user, role }}
                    reviews={{ data: [], meta }}
                    summary={{
                        downloads_count: 0,
                        reviews_count: 0,
                        total_spent: '0.00',
                        total_saved: '0.00',
                    }}
                    promotions={noPromotions}
                />,
            );
            if (role === 'developer') {
                expect(html).toContain('Suscripción de desarrollador');
                expect(html).toContain('Activar con PayPal');
                expect(html).toContain('href="/developer/account"');
            } else {
                expect(html).not.toContain('PayPal');
            }
        },
    );

    it.each([null, 4.5])(
        'keeps detail rating values compact and their explanation secondary (%s)',
        (average_rating) => {
            const html = renderToStaticMarkup(
                <Show {...bundle} application={{ ...app, average_rating }} />,
            );
            const summary = html
                .split('class="store-panel store-rating-summary">')[1]
                .split('</div>')[0];
            expect(summary).toContain(
                `<strong>${average_rating === null ? '—' : '4.5'}</strong>`,
            );
            expect(summary).not.toContain('<strong>Sin valoraciones</strong>');
            if (average_rating === null) {
                expect(summary).toContain(
                    '<span class="store-muted">Sin valoraciones</span>',
                );
                expect(html).toContain(
                    '—</strong><span>Sin valoraciones</span>',
                );
            }
        },
    );
});
