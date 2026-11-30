import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Avatar,
    Empty,
    Notice,
    Pagination,
    Section,
    StoreIcon,
    StoreLayout,
    number,
    useStoreFeedback,
} from '@/components/StoreUI';
import admin from '@/routes/admin';
import type { AdminUser, AdminUsersBundle } from '@/types/store';

const filterLabels: Record<AdminUsersBundle['filters']['filter'], string> = {
    all: 'Todos',
    active: 'Activos',
    suspended: 'Suspendidos',
    developers: 'Desarrolladores',
};

export default function Users({ users, counts, filters }: AdminUsersBundle) {
    const [search, setSearch] = useState(filters.search);
    const [busy, setBusy] = useState<number | null>(null);
    const feedback = useStoreFeedback();
    const visit = (query: Record<string, string>) =>
        router.get(
            admin.users.index.url({
                query: { filter: filters.filter, search, ...query },
            }),
            {},
            { preserveState: true },
        );
    const toggle = (user: AdminUser) => {
        setBusy(user.id);
        router.patch(
            admin.users.update.url(user.id),
            { status: user.status === 'active' ? 'suspended' : 'active' },
            {
                ...feedback.options,
                preserveScroll: true,
                onFinish: () => setBusy(null),
            },
        );
    };
    return (
        <StoreLayout
            title="Usuarios de AppNova"
            subtitle="Administración de cuentas y permisos"
            active="admin-users"
        >
            <form
                className="store-search"
                role="search"
                onSubmit={(event) => {
                    event.preventDefault();
                    visit({ search, page: '1' });
                }}
            >
                <StoreIcon name="search" />
                <input
                    aria-label="Buscar por nombre, correo o ID"
                    placeholder="Buscar por nombre, correo o ID"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
            </form>
            <div className="store-chips" role="tablist">
                {(
                    Object.keys(filterLabels) as (keyof typeof filterLabels)[]
                ).map((filter) => (
                    <button
                        key={filter}
                        type="button"
                        role="tab"
                        aria-selected={filters.filter === filter}
                        className={`store-chip${filters.filter === filter ? ' store-chip-active' : ''}`}
                        onClick={() => visit({ filter, page: '1' })}
                    >
                        {filterLabels[filter]} · {number(counts[filter])}
                    </button>
                ))}
            </div>
            <Notice error>{feedback.message}</Notice>
            <Section title={`${number(users.meta.total)} cuentas`}>
                {users.data.length ? (
                    <ol className="store-ranking">
                        {users.data.map((user) => (
                            <li key={user.id} className="store-panel">
                                <div className="store-user-row">
                                    <Avatar
                                        name={user.name}
                                        url={user.avatar_url}
                                    />
                                    <span className="store-ranking-name">
                                        <strong>
                                            {user.developer_profile
                                                ?.company_name ?? user.name}
                                        </strong>
                                        <small>
                                            {user.email} · ID {user.id} ·{' '}
                                            {number(user.downloads_count)}{' '}
                                            descargas
                                        </small>
                                    </span>
                                    <span className="store-user-role">
                                        {user.role === 'developer'
                                            ? `Desarrollador${user.developer_profile?.payment_status === 'paid' ? '' : ' · sin activar'}`
                                            : 'Usuario'}
                                    </span>
                                    <span
                                        className={`store-badge store-status-${user.status}`}
                                    >
                                        {user.status === 'active'
                                            ? 'ACTIVO'
                                            : user.status === 'suspended'
                                              ? 'SUSPENDIDO'
                                              : 'DESHABILITADO'}
                                    </span>
                                    <button
                                        type="button"
                                        className="store-button store-button-secondary"
                                        disabled={busy === user.id}
                                        onClick={() => toggle(user)}
                                    >
                                        {user.status === 'active'
                                            ? 'Suspender'
                                            : 'Reactivar'}
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ol>
                ) : (
                    <Empty>No hay cuentas con estos filtros.</Empty>
                )}
                <Pagination meta={users.meta} />
            </Section>
        </StoreLayout>
    );
}
