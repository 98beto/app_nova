import { Link } from '@inertiajs/react';
import { ReviewCycle, money } from '@/components/PanelUI';
import {
    ApplicationPresentation,
    Section,
    StoreIcon,
    StoreLayout,
    date,
    number,
    statusLabels,
} from '@/components/StoreUI';
import { dashboard } from '@/routes/developer';
import { edit } from '@/routes/developer/applications';
import { show } from '@/routes/store';
import type { DeveloperApplicationBundle } from '@/types/store';

export default function Show({
    application,
    editable,
}: DeveloperApplicationBundle) {
    const live = application.status === 'approved' && application.published_at;
    return (
        <StoreLayout
            title="Tu aplicación"
            subtitle="Estado de revisión, rendimiento y detalles."
            active="applications"
        >
            <Link href={dashboard()} className="store-back">
                ← Volver a mis aplicaciones
            </Link>
            <section className="store-publication-status store-panel">
                <div>
                    <p className="store-eyebrow">ESTADO ACTUAL</p>
                    <h2>{statusLabels[application.status]}</h2>
                    <p className="store-muted">
                        {live
                            ? `Publicada el ${date(application.published_at)} · ${number(application.downloads_count)} descargas · ${money(application.gross_revenue ?? '0')} brutos / ${money(application.net_revenue ?? '0')} netos`
                            : application.status === 'pending_review'
                              ? 'Un administrador revisará tu envío antes de publicarlo.'
                              : 'Esta aplicación no está publicada en el catálogo.'}
                    </p>
                </div>
                {live ? (
                    <Link href={show(application.id)} className="store-button">
                        Ver en la tienda →
                    </Link>
                ) : (
                    editable && (
                        <Link
                            href={edit(application.id)}
                            className="store-button"
                        >
                            <StoreIcon name="edit" />
                            Editar y reenviar
                        </Link>
                    )
                )}
            </section>
            <Section title="Ciclo de revisión">
                <ReviewCycle application={application} />
            </Section>
            <ApplicationPresentation application={application} own>
                <span
                    className={`store-badge store-status-${application.status}`}
                >
                    {statusLabels[application.status]}
                </span>
            </ApplicationPresentation>
        </StoreLayout>
    );
}
