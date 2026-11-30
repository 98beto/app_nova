import { Link } from '@inertiajs/react';
import { Ranking, downloadsValue, money } from '@/components/PanelUI';
import { AppIcon, Section, StoreLayout, number } from '@/components/StoreUI';
import admin from '@/routes/admin';
import type { AdminAnalyticsBundle, AudienceSegment } from '@/types/store';

function Segments({ segments }: { segments: AudienceSegment[] }) {
    return (
        <div className="store-segments">
            {segments.map((segment) => (
                <article
                    key={segment.key}
                    className="store-panel store-segment"
                >
                    <h3>{segment.label}</h3>
                    <p>{number(segment.downloads)} descargas</p>
                    {segment.applications.length ? (
                        <ol className="store-ranking">
                            {segment.applications.map((row, index) => (
                                <li key={row.application.id}>
                                    <Link
                                        href={admin.applications.show.url(
                                            row.application.id,
                                        )}
                                    >
                                        <span className="store-rank">
                                            {index + 1}
                                        </span>
                                        <AppIcon
                                            application={row.application}
                                        />
                                        <span className="store-ranking-name">
                                            <strong>
                                                {row.application.name}
                                            </strong>
                                            <small>
                                                {row.application.category.name}
                                            </small>
                                        </span>
                                        <span className="store-ranking-value">
                                            {number(row.downloads)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p className="store-muted store-small">
                            Sin descargas en este segmento.
                        </p>
                    )}
                </article>
            ))}
        </div>
    );
}

export default function Analytics({
    top_downloaded,
    top_revenue,
    trending,
    by_gender,
    by_age,
}: AdminAnalyticsBundle) {
    const href = (id: number) => admin.applications.show.url(id);
    return (
        <StoreLayout
            title="Analítica"
            subtitle="Descargas, recaudación, tendencias y audiencia."
            active="admin-analytics"
        >
            <div className="store-two-col">
                <Section title="Más descargadas">
                    <Ranking
                        applications={top_downloaded}
                        href={(app) => href(app.id)}
                        value={downloadsValue}
                    />
                </Section>
                <Section title="Mayor recaudación">
                    <Ranking
                        applications={top_revenue}
                        href={(app) => href(app.id)}
                        value={(app) => money(app.gross_revenue ?? '0')}
                        empty="Aún no hay ventas de aplicaciones de pago."
                    />
                </Section>
            </div>
            <Section title="En tendencia · últimos 7 días">
                <Ranking
                    applications={trending}
                    href={(app) => href(app.id)}
                    value={(app) =>
                        `+${number(app.trending_downloads_count)} esta semana`
                    }
                    empty="No hubo descargas en los últimos 7 días."
                />
            </Section>
            <Section title="Más descargadas por género">
                <Segments segments={by_gender} />
            </Section>
            <Section title="Más descargadas por rango de edad">
                <Segments segments={by_age} />
            </Section>
        </StoreLayout>
    );
}
