import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { StatCard, jsonRequest, money } from '@/components/PanelUI';
import {
    Empty,
    FormErrors,
    Notice,
    Pagination,
    Section,
    StoreIcon,
    StoreLayout,
    date,
    number,
    useStoreFeedback,
} from '@/components/StoreUI';
import admin from '@/routes/admin';
import type {
    AdminPromotion,
    AdminPromotionsBundle,
    AdminUsersBundle,
    PromotionInput,
} from '@/types/store';

const promotionStatusLabels: Record<AdminPromotion['status'], string> = {
    running: 'VIGENTE',
    scheduled: 'PROGRAMADA',
    expired: 'FINALIZADA',
    inactive: 'DESACTIVADA',
};

function audienceLabel(promotion: AdminPromotion) {
    const users = `${number(promotion.users_count)} usuarios`;
    if (promotion.audience === 'random') {
        return `Aleatoria · ${promotion.audience_rules?.percentage ?? 0}% · ${users}`;
    }
    return promotion.audience === 'selected'
        ? `Usuarios elegidos · ${users}`
        : `Segmento · ${users}`;
}

/** Value for <input type="datetime-local"> in the browser's time zone. */
function localDateTime(value: Date) {
    const shifted = new Date(
        value.getTime() - value.getTimezoneOffset() * 60000,
    );
    return shifted.toISOString().slice(0, 16);
}

type PickedUser = { id: number; name: string; email: string };

export default function Promotions({
    promotions,
    summary,
    options,
}: AdminPromotionsBundle) {
    const feedback = useStoreFeedback();
    const [busy, setBusy] = useState<number | null>(null);
    const [search, setSearch] = useState('');
    const [results, setResults] = useState<PickedUser[]>([]);
    const [picked, setPicked] = useState<PickedUser[]>([]);
    const [searchError, setSearchError] = useState('');
    const now = new Date();
    const form = useForm<PromotionInput>({
        name: '',
        message: '',
        discount_type: 'percentage',
        discount_value: '20',
        starts_at: localDateTime(now),
        ends_at: localDateTime(new Date(now.getTime() + 7 * 86400000)),
        max_redemptions: '',
        all_applications: true,
        application_ids: [],
        audience: 'random',
        percentage: '25',
        user_ids: [],
        gender: '',
        age_min: '',
        age_max: '',
        category_id: '',
    });
    const toggleApplication = (id: number) =>
        form.setData(
            'application_ids',
            form.data.application_ids.includes(id)
                ? form.data.application_ids.filter((item) => item !== id)
                : [...form.data.application_ids, id],
        );
    const findUsers = async () => {
        setSearchError('');
        try {
            const bundle = await jsonRequest<AdminUsersBundle>(
                admin.users.index.url({
                    query: { search, filter: 'active' },
                }),
                'GET',
            );
            setResults(
                bundle.users.data
                    .filter(
                        (user) => !picked.some((item) => item.id === user.id),
                    )
                    .map(({ id, name, email }) => ({ id, name, email })),
            );
        } catch {
            setSearchError('No se pudo buscar usuarios. Inténtalo de nuevo.');
        }
    };
    const pick = (user: PickedUser) => {
        const next = [...picked, user];
        setPicked(next);
        form.setData(
            'user_ids',
            next.map((item) => item.id),
        );
        setResults(results.filter((item) => item.id !== user.id));
    };
    const unpick = (id: number) => {
        const next = picked.filter((item) => item.id !== id);
        setPicked(next);
        form.setData(
            'user_ids',
            next.map((item) => item.id),
        );
    };
    const toggle = (promotion: AdminPromotion) => {
        setBusy(promotion.id);
        router.patch(
            admin.promotions.update.url(promotion.id),
            { is_active: !promotion.is_active },
            {
                ...feedback.options,
                preserveScroll: true,
                onFinish: () => setBusy(null),
            },
        );
    };
    return (
        <StoreLayout
            title="Promociones"
            subtitle="Descuentos para usuarios elegidos al azar o por segmento"
            active="admin-promotions"
        >
            <section
                className="store-stats"
                aria-label="Resumen de promociones"
            >
                <StatCard
                    icon="spark"
                    value={number(summary.running)}
                    label="Promociones vigentes"
                    trend={`${number(summary.total)} en total`}
                />
                <StatCard
                    icon="check"
                    tone="store-green"
                    value={number(summary.redemptions)}
                    label="Usos"
                />
                <StatCard
                    icon="dollar"
                    tone="store-amber"
                    value={money(summary.discount_total)}
                    label="Descuento otorgado"
                />
                <StatCard
                    icon="users"
                    tone="store-violet"
                    value={number(options.eligible_users)}
                    label="Usuarios elegibles"
                />
            </section>
            <form
                className="store-publication"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.transform((data) => ({
                        ...data,
                        starts_at: new Date(data.starts_at).toISOString(),
                        ends_at: new Date(data.ends_at).toISOString(),
                    }));
                    form.post(admin.promotions.store.url(), {
                        ...feedback.options,
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                            setPicked([]);
                            setResults([]);
                            feedback.setMessage('');
                        },
                    });
                }}
            >
                <fieldset disabled={form.processing}>
                    <div className="store-two-col">
                        <section className="store-panel">
                            <h2>Nueva promoción</h2>
                            <label className="store-field">
                                Nombre
                                <input
                                    required
                                    maxLength={120}
                                    placeholder="Semana Productiva"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    aria-invalid={!!form.errors.name}
                                />
                            </label>
                            <label className="store-field">
                                Mensaje
                                <input
                                    maxLength={255}
                                    placeholder="20% de descuento en apps seleccionadas"
                                    value={form.data.message}
                                    onChange={(event) =>
                                        form.setData(
                                            'message',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <div className="store-field-grid store-field-grid-three">
                                <label className="store-field">
                                    Tipo de descuento
                                    <select
                                        value={form.data.discount_type}
                                        onChange={(event) =>
                                            form.setData(
                                                'discount_type',
                                                event.target
                                                    .value as PromotionInput['discount_type'],
                                            )
                                        }
                                    >
                                        <option value="percentage">
                                            Porcentaje
                                        </option>
                                        <option value="fixed">
                                            Monto fijo (USD)
                                        </option>
                                    </select>
                                </label>
                                <label className="store-field">
                                    {form.data.discount_type === 'percentage'
                                        ? 'Descuento (%)'
                                        : 'Descuento (USD)'}
                                    <input
                                        type="number"
                                        required
                                        min="0.01"
                                        step="0.01"
                                        max={
                                            form.data.discount_type ===
                                            'percentage'
                                                ? '100'
                                                : '9999.99'
                                        }
                                        value={form.data.discount_value}
                                        onChange={(event) =>
                                            form.setData(
                                                'discount_value',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            !!form.errors.discount_value
                                        }
                                    />
                                </label>
                                <label className="store-field">
                                    Límite de usos
                                    <input
                                        type="number"
                                        min="1"
                                        step="1"
                                        placeholder="Sin límite"
                                        value={form.data.max_redemptions}
                                        onChange={(event) =>
                                            form.setData(
                                                'max_redemptions',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </div>
                            <div className="store-field-grid">
                                <label className="store-field">
                                    Inicio
                                    <input
                                        type="datetime-local"
                                        required
                                        value={form.data.starts_at}
                                        onChange={(event) =>
                                            form.setData(
                                                'starts_at',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="store-field">
                                    Fin
                                    <input
                                        type="datetime-local"
                                        required
                                        value={form.data.ends_at}
                                        onChange={(event) =>
                                            form.setData(
                                                'ends_at',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={!!form.errors.ends_at}
                                    />
                                </label>
                            </div>
                            <label className="store-check">
                                <input
                                    type="checkbox"
                                    checked={form.data.all_applications}
                                    onChange={(event) =>
                                        form.setData(
                                            'all_applications',
                                            event.target.checked,
                                        )
                                    }
                                />
                                Aplicar a todas las apps de pago
                            </label>
                            {!form.data.all_applications &&
                                (options.applications.length ? (
                                    <div
                                        className="store-check-list"
                                        role="group"
                                        aria-label="Aplicaciones con descuento"
                                    >
                                        {options.applications.map((app) => (
                                            <label
                                                key={app.id}
                                                className="store-check"
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={form.data.application_ids.includes(
                                                        app.id,
                                                    )}
                                                    onChange={() =>
                                                        toggleApplication(
                                                            app.id,
                                                        )
                                                    }
                                                />
                                                {app.name}
                                                <small>
                                                    {money(app.price)}
                                                </small>
                                            </label>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="store-muted store-small">
                                        Todavía no hay aplicaciones de pago
                                        publicadas.
                                    </p>
                                ))}
                        </section>
                        <section className="store-panel">
                            <h2>Audiencia</h2>
                            <div className="store-audience-options">
                                {(
                                    [
                                        [
                                            'random',
                                            'Aleatoria',
                                            'Elige al azar un porcentaje de los usuarios activos.',
                                        ],
                                        [
                                            'segment',
                                            'Dirigida',
                                            'Segmenta por género, edad o categoría descargada.',
                                        ],
                                        [
                                            'selected',
                                            'Usuarios elegidos',
                                            'Busca y elige a cada usuario.',
                                        ],
                                    ] as const
                                ).map(([value, title, description]) => (
                                    <button
                                        key={value}
                                        type="button"
                                        className="store-audience-option"
                                        aria-pressed={
                                            form.data.audience === value
                                        }
                                        onClick={() =>
                                            form.setData('audience', value)
                                        }
                                    >
                                        <StoreIcon
                                            name={
                                                value === 'random'
                                                    ? 'spark'
                                                    : value === 'segment'
                                                      ? 'users'
                                                      : 'user'
                                            }
                                        />
                                        <span>
                                            <strong>{title}</strong>
                                            <small>{description}</small>
                                        </span>
                                    </button>
                                ))}
                            </div>
                            {form.data.audience === 'random' && (
                                <label className="store-field">
                                    Porcentaje de usuarios
                                    <input
                                        type="number"
                                        min="1"
                                        max="100"
                                        step="1"
                                        required
                                        value={form.data.percentage}
                                        onChange={(event) =>
                                            form.setData(
                                                'percentage',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <small className="store-muted">
                                        ≈{' '}
                                        {number(
                                            Math.max(
                                                options.eligible_users ? 1 : 0,
                                                Math.round(
                                                    (options.eligible_users *
                                                        Number(
                                                            form.data
                                                                .percentage,
                                                        )) /
                                                        100,
                                                ),
                                            ),
                                        )}{' '}
                                        de {number(options.eligible_users)}{' '}
                                        usuarios
                                    </small>
                                </label>
                            )}
                            {form.data.audience === 'segment' && (
                                <>
                                    <div className="store-field-grid">
                                        <label className="store-field">
                                            Género
                                            <select
                                                value={form.data.gender}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'gender',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">Todos</option>
                                                {options.genders.map(
                                                    (gender) => (
                                                        <option
                                                            key={gender.value}
                                                            value={gender.value}
                                                        >
                                                            {gender.label}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </label>
                                        <label className="store-field">
                                            Descargó apps de
                                            <select
                                                value={form.data.category_id}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'category_id',
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Cualquier categoría
                                                </option>
                                                {options.categories.map(
                                                    (category) => (
                                                        <option
                                                            key={category.id}
                                                            value={category.id}
                                                        >
                                                            {category.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </label>
                                    </div>
                                    <div className="store-field-grid">
                                        <label className="store-field">
                                            Edad mínima
                                            <input
                                                type="number"
                                                min="0"
                                                max="120"
                                                value={form.data.age_min}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'age_min',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <label className="store-field">
                                            Edad máxima
                                            <input
                                                type="number"
                                                min="0"
                                                max="120"
                                                value={form.data.age_max}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'age_max',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>
                                </>
                            )}
                            {form.data.audience === 'selected' && (
                                <div>
                                    <label className="store-field">
                                        Buscar usuarios
                                        <span className="store-search">
                                            <StoreIcon name="search" />
                                            <input
                                                type="search"
                                                placeholder="Nombre, correo o ID"
                                                value={search}
                                                onChange={(event) =>
                                                    setSearch(
                                                        event.target.value,
                                                    )
                                                }
                                                onKeyDown={(event) => {
                                                    if (event.key === 'Enter') {
                                                        event.preventDefault();
                                                        void findUsers();
                                                    }
                                                }}
                                            />
                                        </span>
                                    </label>
                                    <button
                                        type="button"
                                        className="store-button store-button-secondary"
                                        onClick={() => void findUsers()}
                                    >
                                        Buscar
                                    </button>
                                    <Notice error>{searchError}</Notice>
                                    {results.length > 0 && (
                                        <ul className="store-user-results">
                                            {results.map((user) => (
                                                <li key={user.id}>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            pick(user)
                                                        }
                                                    >
                                                        <strong>
                                                            {user.name}
                                                        </strong>{' '}
                                                        · {user.email}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <div
                                        className="store-picked"
                                        aria-label="Usuarios elegidos"
                                    >
                                        {picked.map((user) => (
                                            <button
                                                key={user.id}
                                                type="button"
                                                onClick={() => unpick(user.id)}
                                                aria-label={`Quitar a ${user.name}`}
                                            >
                                                {user.name}
                                                <StoreIcon name="close" />
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                            <Notice error>{feedback.message}</Notice>
                            <FormErrors errors={form.errors} />
                            <button className="store-button">
                                <StoreIcon name="plus" />
                                {form.processing
                                    ? 'Creando…'
                                    : 'Crear promoción'}
                            </button>
                        </section>
                    </div>
                </fieldset>
            </form>
            <Section title={`${number(promotions.meta.total)} promociones`}>
                {promotions.data.length ? (
                    <ol className="store-ranking">
                        {promotions.data.map((promotion) => (
                            <li key={promotion.id} className="store-panel">
                                <div className="store-promo-row">
                                    <span className="store-ranking-name">
                                        <strong>
                                            {promotion.name} ·{' '}
                                            {promotion.discount_label}
                                        </strong>
                                        <small>
                                            {promotion.code} ·{' '}
                                            {promotion.all_applications
                                                ? 'Todas las apps de pago'
                                                : promotion.applications
                                                      .map((app) => app.name)
                                                      .join(', ')}
                                        </small>
                                        <p>
                                            {audienceLabel(promotion)} ·{' '}
                                            {date(promotion.starts_at)} –{' '}
                                            {date(promotion.ends_at)}
                                        </p>
                                    </span>
                                    <span className="store-promo-usage">
                                        <strong>
                                            {number(
                                                promotion.redemptions_count,
                                            )}
                                            {promotion.max_redemptions
                                                ? ` / ${number(promotion.max_redemptions)}`
                                                : ''}{' '}
                                            usos
                                        </strong>
                                        {money(promotion.discount_total)} de
                                        descuento
                                    </span>
                                    <span
                                        className={`store-badge store-status-${promotion.status}`}
                                    >
                                        {
                                            promotionStatusLabels[
                                                promotion.status
                                            ]
                                        }
                                    </span>
                                    <button
                                        type="button"
                                        className="store-button store-button-secondary"
                                        disabled={busy === promotion.id}
                                        onClick={() => toggle(promotion)}
                                    >
                                        {promotion.is_active
                                            ? 'Desactivar'
                                            : 'Activar'}
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ol>
                ) : (
                    <Empty>
                        Todavía no hay promociones. Crea la primera arriba.
                    </Empty>
                )}
                <Pagination meta={promotions.meta} />
            </Section>
        </StoreLayout>
    );
}
