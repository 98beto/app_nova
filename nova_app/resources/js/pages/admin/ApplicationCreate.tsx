import { Link } from '@inertiajs/react';
import PublishForm from '@/components/PublishForm';
import { StoreLayout } from '@/components/StoreUI';
import admin from '@/routes/admin';
import type { Category } from '@/types/store';

export default function ApplicationCreate({
    categories,
}: {
    categories: Category[];
}) {
    return (
        <StoreLayout
            title="Agregar aplicación"
            subtitle="Publica una aplicación oficial con su icono, cuatro imágenes y precio."
            active="admin-applications"
        >
            <Link href={admin.applications.index()} className="store-back">
                ← Volver a aplicaciones
            </Link>
            <PublishForm categories={categories} mode="admin" />
        </StoreLayout>
    );
}
