import { usePage } from '@inertiajs/react';
import { ActivationBanner } from '@/components/PanelUI';
import PublishForm from '@/components/PublishForm';
import { StoreLayout } from '@/components/StoreUI';
import type { Auth } from '@/types/auth';
import type { Category, DeveloperAccountSummary } from '@/types/store';

export default function Create({
    categories,
    account,
}: {
    categories: Category[];
    account: DeveloperAccountSummary;
}) {
    const user = usePage<{ auth: Auth }>().props.auth.user;
    const activated =
        account.is_activated || !!user?.developer_profile?.is_activated;
    return (
        <StoreLayout
            title="Nueva aplicación"
            subtitle="Completa todos los campos antes de enviar a revisión."
            active="publish"
        >
            {!activated && <ActivationBanner />}
            <PublishForm categories={categories} disabled={!activated} />
        </StoreLayout>
    );
}
