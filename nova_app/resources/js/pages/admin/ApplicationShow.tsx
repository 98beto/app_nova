import { Link, useForm } from '@inertiajs/react';
import { ReviewCycle } from '@/components/PanelUI';
import {
    ApplicationPresentation,
    FormErrors,
    Notice,
    Section,
    StoreIcon,
    StoreLayout,
    statusLabels,
    useStoreFeedback,
} from '@/components/StoreUI';
import admin from '@/routes/admin';
import { show } from '@/routes/store';
import type { AdminApplicationBundle, ModerationInput } from '@/types/store';

export default function ApplicationShow({
    application,
    developer,
}: AdminApplicationBundle) {
    const form = useForm<{ reason: string }>({
        reason: application.rejection_reason ?? '',
    });
    const feedback = useStoreFeedback();
    const decide = (decision: ModerationInput['decision']) => {
        form.transform((data) => ({
            decision,
            reason: decision === 'approve' ? null : data.reason,
        }));
        form.put(admin.applications.moderate.url(application.id), {
            ...feedback.options,
            preserveScroll: true,
            onSuccess: () => feedback.setMessage(''),
        });
    };
    const status = application.status;
    return (
        <StoreLayout
            title="Revisión de aplicación"
            subtitle={`${developer.company_name} · ${developer.email}`}
            active="admin-applications"
        >
            <Link
                href={admin.applications.index({ query: { status } })}
                className="store-back"
            >
                ← Volver a la lista
            </Link>
            <div className="store-two-col">
                <ApplicationPresentation application={application} own>
                    <span className={`store-badge store-status-${status}`}>
                        {statusLabels[status]}
                    </span>
                </ApplicationPresentation>
                <section className="store-panel store-decision">
                    <h2>Decisión</h2>
                    <label className="store-field">
                        Motivo para el desarrollador
                        <textarea
                            rows={4}
                            maxLength={2000}
                            value={form.data.reason}
                            placeholder='Ej.: "La imagen 3 contiene texto promocional no permitido".'
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            aria-invalid={!!form.errors.reason}
                        />
                    </label>
                    {(status === 'pending_review' ||
                        status === 'unpublished') && (
                        <button
                            type="button"
                            className="store-button store-button-success"
                            disabled={form.processing}
                            onClick={() => decide('approve')}
                        >
                            <StoreIcon name="check" />
                            {status === 'unpublished'
                                ? 'Volver a publicar'
                                : 'Aprobar aplicación'}
                        </button>
                    )}
                    {status === 'pending_review' && (
                        <button
                            type="button"
                            className="store-button store-button-danger"
                            disabled={form.processing}
                            onClick={() => decide('reject')}
                        >
                            <StoreIcon name="close" />
                            Rechazar
                        </button>
                    )}
                    {status === 'approved' && (
                        <>
                            <Link
                                href={show(application.id)}
                                className="store-button store-button-secondary"
                            >
                                Ver en la tienda →
                            </Link>
                            <button
                                type="button"
                                className="store-button store-button-danger"
                                disabled={form.processing}
                                onClick={() => decide('unpublish')}
                            >
                                <StoreIcon name="close" />
                                Despublicar
                            </button>
                        </>
                    )}
                    {status === 'rejected' && (
                        <p className="store-muted store-small">
                            Esperando a que el desarrollador corrija y reenvíe
                            la aplicación.
                        </p>
                    )}
                    <p className="store-decision-note">
                        <strong>
                            Motivo obligatorio al rechazar o despublicar.
                        </strong>
                        <br />
                        El desarrollador lo verá junto al estado de su
                        aplicación.
                    </p>
                    <Notice error>{feedback.message}</Notice>
                    <FormErrors errors={form.errors} />
                </section>
            </div>
            <Section title="Ciclo de revisión">
                <ReviewCycle application={application} />
            </Section>
        </StoreLayout>
    );
}
