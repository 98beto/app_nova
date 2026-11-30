import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { money } from '@/components/PanelUI';
import {
    AppIcon,
    Empty,
    Pagination,
    Section,
    StoreIcon,
    StoreLayout,
    date,
    number,
    price,
    statusLabels,
} from '@/components/StoreUI';
import admin from '@/routes/admin';
import type { AdminModerationBundle, StoreApplication } from '@/types/store';

const tabs: { status: StoreApplication['status']; label: string }[] = [
    { status: 'pending_review', label: 'Pendientes' },
    { status: 'approved', label: 'Publicadas' },
    { status: 'rejected', label: 'Rechazadas' },
    { status: 'unpublished', label: 'Despublicadas' },
];

export default function Applications({
    applications,
    counts,
    filters,
}: AdminModerationBundle) {
    const [search, setSearch] = useState(filters.search);
    const visit = (query: Record<string, string>) =>
        router.get(
            admin.applications.index.url({
                query: { status: filters.status, search, ...query },
            }),
            {},
            { preserveState: true },
        );
    return (
        <StoreLayout
            title="Revisión de aplicaciones"
            subtitle={`${number(counts.pending_review)} envíos pendientes de decisión`}
            active="admin-applications"
        >
            <section className="store-stats store-stats-three">
                <article className="store-panel store-count-card">
                    <strong>{number(counts.pending_review)}</strong>
                    <span className="store-badge store-status-pending_review">
                        PENDIENTES
                    </span>
                </article>
                <article className="store-panel store-count-card">
                    <strong>{number(counts.approved)}</strong>
                    <span className="store-badge">PUBLICADAS</span>
                </article>
                <article className="store-panel store-count-card">
                    <strong>{number(counts.approved_today)}</strong>
                    <span className="store-badge store-status-approved">
                        APROBADAS HOY
                    </span>
                </article>
            </section>
            <form
                className="store-search"
                role="search"
                onSubmit={(event) => {
                    event.preventDefault();
                    visit({ search });
                }}
            >
                <StoreIcon name="search" />
                <input
                    aria-label="Buscar por nombre o empresa"
                    placeholder="Buscar por nombre o empresa"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
            </form>
            <div className="store-chips" role="tablist">
                {tabs.map((tab) => (
                    <button
                        key={tab.status}
                        type="button"
                        role="tab"
                        aria-selected={filters.status === tab.status}
                        className={`store-chip${filters.status === tab.status ? ' store-chip-active' : ''}`}
                        onClick={() => visit({ status: tab.status, page: '1' })}
                    >
                        {tab.label} ·{' '}
                        {number(counts[tab.status as keyof typeof counts] ?? 0)}
                    </button>
                ))}
            </div>
            <Section
                title={statusLabels[filters.status]}
                action={
                    <Link
                        href={admin.applications.create()}
                        className="store-button"
                    >
                        <StoreIcon name="plus" />
                        Agregar aplicación
                    </Link>
                }
            >
                <div className="store-own-app-list">
                    {applications.data.length ? (
                        applications.data.map((app) => (
                            <Link
                                key={app.id}
                                href={admin.applications.show(app.id)}
                                className="store-own-app store-panel"
                            >
                                <AppIcon application={app} />
                                <div className="store-own-app-name">
                                    <h3>{app.name}</h3>
                                    <p>
                                        {app.developer.company_name} ·{' '}
                                        {app.category.name} · {price(app)}
                                    </p>
                                </div>
                                <span
                                    className={`store-badge store-status-${app.status}`}
                                >
                                    {statusLabels[app.status]}
                                </span>
                                <span className="store-own-app-stat">
                                    <strong>
                                        {date(
                                            filters.status === 'pending_review'
                                                ? app.submitted_at
                                                : app.reviewed_at,
                                        )}
                                    </strong>
                                    <small>
                                        {filters.status === 'pending_review'
                                            ? 'enviada'
                                            : 'revisada'}
                                    </small>
                                </span>
                                <span className="store-own-app-stat">
                                    <strong>
                                        {app.is_free
                                            ? number(app.downloads_count)
                                            : money(app.price)}
                                    </strong>
                                    <small>
                                        {app.is_free ? 'descargas' : 'precio'}
                                    </small>
                                </span>
                                <StoreIcon name="arrow" />
                            </Link>
                        ))
                    ) : (
                        <Empty>No hay aplicaciones en este estado.</Empty>
                    )}
                </div>
                <Pagination meta={applications.meta} />
            </Section>
        </StoreLayout>
    );
}
