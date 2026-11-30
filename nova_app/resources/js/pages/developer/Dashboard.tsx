import { Link } from '@inertiajs/react';
import {
    ActivationBanner,
    BarChart,
    StatCard,
    money,
    monthLabel,
} from '@/components/PanelUI';
import {
    AppIcon,
    Empty,
    Pagination,
    Section,
    StoreIcon,
    StoreLayout,
    number,
    price,
    statusLabels,
} from '@/components/StoreUI';
import { create, show } from '@/routes/developer/applications';
import type { DeveloperBundle } from '@/types/store';

export default function Dashboard({
    applications,
    summary,
    account,
    monthly_revenue,
}: DeveloperBundle) {
    const currentMonth = monthly_revenue[monthly_revenue.length - 1];
    return (
        <StoreLayout
            title={`Hola, ${account.company_name || 'creador'}`}
            subtitle="Rendimiento consolidado de tus aplicaciones en AppNova."
            active="developer"
        >
            {!account.is_activated && <ActivationBanner />}
            <section
                className="store-stats"
                aria-label="Resumen de tus aplicaciones"
            >
                <StatCard
                    icon="grid"
                    value={number(summary.applications_count)}
                    label="Aplicaciones"
                    trend={`${number(summary.published_count)} publicadas`}
                />
                <StatCard
                    icon="download"
                    tone="store-violet"
                    value={number(summary.downloads_count)}
                    label="Descargas"
                    trend={`${number(summary.sales_count)} ventas`}
                />
                <StatCard
                    icon="dollar"
                    tone="store-green"
                    value={money(summary.gross_revenue)}
                    label="Ingresos brutos"
                />
                <StatCard
                    icon="card"
                    tone="store-amber"
                    value={money(summary.net_revenue)}
                    label="Ganancias netas"
                    trend={`−${Math.round(summary.commission_rate * 100)}% comisión`}
                />
            </section>
            <div className="store-two-col">
                <section className="store-panel">
                    <div className="store-panel-heading">
                        <h2>Ingresos mensuales</h2>
                        <span>Últimos 6 meses</span>
                    </div>
                    <BarChart
                        label="Ingresos brutos de los últimos seis meses"
                        bars={monthly_revenue.map((row) => ({
                            label: monthLabel(row.month),
                            value: Number(row.gross),
                            title: `${monthLabel(row.month)}: ${money(row.gross)} brutos · ${money(row.net)} netos`,
                        }))}
                    />
                </section>
                <section className="store-dark-card">
                    <h2>Liquidación de {monthLabel(currentMonth.month)}</h2>
                    <dl>
                        <div>
                            <dt>Ventas brutas</dt>
                            <dd>{money(currentMonth.gross)}</dd>
                        </div>
                        <div>
                            <dt>
                                Comisión AppNova ·{' '}
                                {Math.round(summary.commission_rate * 100)}%
                            </dt>
                            <dd>
                                −
                                {money(
                                    Number(currentMonth.gross) -
                                        Number(currentMonth.net),
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt>Ganancias netas</dt>
                            <dd className="store-net">
                                {money(currentMonth.net)}
                            </dd>
                        </div>
                    </dl>
                    <p>
                        Total histórico: {money(summary.gross_revenue)} brutos ·{' '}
                        {money(summary.commission)} de comisión.
                    </p>
                </section>
            </div>
            <Section
                title="Tus aplicaciones"
                className="store-developer-apps"
                action={
                    account.is_activated ? (
                        <Link href={create()} className="store-button">
                            <StoreIcon name="plus" />
                            Publicar app
                        </Link>
                    ) : undefined
                }
            >
                <div className="store-own-app-list">
                    {applications.data.length ? (
                        applications.data.map((app) => (
                            <Link
                                key={app.id}
                                href={show(app.id)}
                                className="store-own-app store-panel"
                            >
                                <AppIcon application={app} />
                                <div className="store-own-app-name">
                                    <h3>{app.name}</h3>
                                    <p>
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
                                        {number(app.downloads_count)}
                                    </strong>
                                    <small>descargas</small>
                                </span>
                                <span className="store-own-app-stat">
                                    <strong>
                                        {money(app.gross_revenue ?? '0')}
                                    </strong>
                                    <small>ingresos</small>
                                </span>
                                <StoreIcon name="arrow" />
                            </Link>
                        ))
                    ) : (
                        <Empty>
                            Tu primera gran idea empieza aquí
                            <br />
                            <Link href={create()} className="store-link">
                                Publica tu primera aplicación →
                            </Link>
                        </Empty>
                    )}
                </div>
                <Pagination meta={applications.meta} />
            </Section>
        </StoreLayout>
    );
}
