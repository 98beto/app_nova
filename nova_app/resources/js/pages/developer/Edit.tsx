import { Link } from '@inertiajs/react';
import { ReviewCycle } from '@/components/PanelUI';
import PublishForm from '@/components/PublishForm';
import { Section, StoreLayout } from '@/components/StoreUI';
import { show } from '@/routes/developer/applications';
import type { DeveloperApplicationBundle } from '@/types/store';

export default function Edit({
    application,
    categories,
    editable,
}: DeveloperApplicationBundle) {
    return (
        <StoreLayout
            title={`Editar ${application.name}`}
            subtitle="Corrige lo necesario y vuelve a enviarla a revisión."
            active="applications"
        >
            <Link href={show(application.id)} className="store-back">
                ← Volver a la aplicación
            </Link>
            <Section title="Ciclo de revisión">
                <ReviewCycle application={application} />
            </Section>
            {editable ? (
                <PublishForm
                    categories={categories}
                    mode="edit"
                    application={application}
                />
            ) : (
                <p className="store-alert" role="alert">
                    Solo puedes editar aplicaciones en revisión, rechazadas o
                    despublicadas.
                </p>
            )}
        </StoreLayout>
    );
}
