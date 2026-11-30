import { Link } from '@inertiajs/react';
import {
    BarChart,
    Donut,
    Ranking,
    StatCard,
    downloadsValue,
    money,
    weekdayLabel,
} from '@/components/PanelUI';
import { Section, StoreLayout, date, number } from '@/components/StoreUI';
import admin from '@/routes/admin';
import type { AdminDashboardBundle } from '@/types/store';

export default function Dashboard({
    kpis,
    weekly_downloads,
    audience,
    top_downloaded,
}: AdminDashboardBundle) {
    return (
        <StoreLayout
            title="Panel de administración"
            subtitle={`Vista global de AppNova · ${date(new Date().toISOString())}`}
            active="admin"
        >
            <section className="store-stats" aria-label="Indicadores clave">
                <StatCard
                    icon="users"
                    value={number(kpis.active_users)}
                    label="Usuarios activos"
                    trend={`${number(kpis.developers)} devs`}
                />
                <StatCard
                    icon="grid"
                    tone="store-violet"
                    value={number(kpis.applications)}
                    label="Aplicaciones"
                    trend={`${number(kpis.pending_reviews)} en revisión`}
                />
                <StatCard
                    icon="download"
                    tone="store-green"
                    value={number(kpis.downloads)}
                    label="Descargas"
                    trend={`+${number(kpis.downloads_this_week)} semana`}
                />
                <StatCard
                    icon="dollar"
                    tone="store-amber"
                    value={money(kpis.revenue)}
                    label="Ingresos"
                    trend={`${money(kpis.store_income)} tienda`}
                />
            </section>
            <div className="store-two-col">
                <section className="store-panel">
                    <div className="store-panel-heading">
                        <h2>Descargas semanales</h2>
                        <span>Últimos 7 días</span>
                    </div>
                    <BarChart
                        label="Descargas de los últimos siete días"
                        bars={weekly_downloads.map((day) => ({
                            label: weekdayLabel(day.date),
                            value: day.total,
                            title: `${date(`${day.date}T12:00:00`)}: ${number(day.total)} descargas`,
                        }))}
                    />
                </section>
                <section className="store-panel">
                    <div className="store-panel-heading">
                        <h2>Audiencia</h2>
                        <Link href={admin.analytics()} className="store-link">
                            Ver analítica
                        </Link>
                    </div>
                    <div className="store-donuts">
                        <Donut value={audience.female_share} label="Mujeres" />
                        <Donut
                            value={audience.young_adult_share}
                            label="18–34 años"
                            color="#8a5cf6"
                        />
                    </div>
                    <p className="store-muted store-small">
                        Porcentaje sobre {number(audience.downloads)} descargas
                        totales.
                    </p>
                </section>
            </div>
            <Section
                title="Aplicaciones más descargadas"
                action={
                    <Link href={admin.analytics()} className="store-link">
                        Ver ranking completo
                    </Link>
                }
            >
                <Ranking
                    applications={top_downloaded}
                    href={(app) => admin.applications.show.url(app.id)}
                    value={downloadsValue}
                />
            </Section>
        </StoreLayout>
    );
}
