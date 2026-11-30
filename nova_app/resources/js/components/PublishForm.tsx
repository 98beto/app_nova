import { useForm } from '@inertiajs/react';
import {
    FormErrors,
    ImagePicker,
    Notice,
    StoreIcon,
    useStoreFeedback,
} from '@/components/StoreUI';
import { store as adminStore } from '@/routes/admin/applications';
import { store, update } from '@/routes/developer/applications';
import type { Category, StoreApplication } from '@/types/store';

export type PublishMode = 'developer' | 'admin' | 'edit';

const copy: Record<
    PublishMode,
    {
        title: string;
        subtitle: string;
        notice: string;
        submit: string;
        busy: string;
    }
> = {
    developer: {
        title: 'Nueva aplicación',
        subtitle: 'Completa todos los campos antes de enviar.',
        notice: 'Tu aplicación quedará en revisión. Un administrador la aprobará antes de publicarla en la tienda.',
        submit: 'Enviar a revisión',
        busy: 'Enviando…',
    },
    admin: {
        title: 'Nueva aplicación oficial',
        subtitle: 'Se publica con el perfil AppNova Oficial.',
        notice: 'Como administrador, la aplicación se publicará de inmediato en la tienda.',
        submit: 'Publicar aplicación',
        busy: 'Publicando…',
    },
    edit: {
        title: 'Editar y reenviar',
        subtitle: 'Corrige los detalles indicados y vuelve a enviarla.',
        notice: 'Al guardar, la aplicación vuelve a revisión. Deja las imágenes vacías para conservar las actuales.',
        submit: 'Guardar y reenviar',
        busy: 'Guardando…',
    },
};

export default function PublishForm({
    categories,
    mode = 'developer',
    application,
    disabled = false,
}: {
    categories: Category[];
    mode?: PublishMode;
    application?: StoreApplication;
    disabled?: boolean;
}) {
    const editing = mode === 'edit' && application !== undefined;
    const form = useForm({
        name: application?.name ?? '',
        description: application?.description ?? '',
        category_id: application ? String(application.category.id) : '',
        minimum_age: String(application?.minimum_age ?? 0),
        price: application?.price ?? '0.00',
        icon: null as File | null,
        screenshots: [null, null, null, null] as (File | null)[],
    });
    const feedback = useStoreFeedback();
    const text = copy[mode];
    const existingScreens = [...(application?.screenshots ?? [])].sort(
        (a, b) => a.position - b.position,
    );
    return (
        <section id="publish" className="store-publication">
            <div className="store-section-heading">
                <div>
                    <p className="store-eyebrow">
                        COMPARTE TU PRÓXIMA GRAN IDEA
                    </p>
                    <h2>{text.title}</h2>
                    <p className="store-muted">{text.subtitle}</p>
                </div>
            </div>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    const picked = form.data.screenshots.filter(Boolean).length;
                    if (editing && picked > 0 && picked < 4) {
                        feedback.setMessage(
                            'Selecciona las cuatro capturas nuevas o deja todas vacías para conservar las actuales.',
                        );
                        return;
                    }
                    if (editing) {
                        form.transform((data) => ({
                            ...data,
                            _method: 'put',
                            icon: data.icon ?? undefined,
                            screenshots:
                                picked === 4 ? data.screenshots : undefined,
                        }));
                    }
                    form.post(
                        editing
                            ? update.url(application.id)
                            : mode === 'admin'
                              ? adminStore.url()
                              : store.url(),
                        { ...feedback.options, forceFormData: true },
                    );
                }}
            >
                <fieldset disabled={form.processing || disabled}>
                    <div className="store-publish-grid">
                        <div className="store-panel">
                            <h3>Información principal</h3>
                            <label className="store-field">
                                Nombre de la aplicación
                                <input
                                    id="app-name"
                                    required
                                    maxLength={255}
                                    placeholder="El nombre de tu próxima gran idea"
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    aria-invalid={!!form.errors.name}
                                />
                            </label>
                            <label className="store-field">
                                Descripción
                                <textarea
                                    id="app-description"
                                    rows={6}
                                    maxLength={20000}
                                    placeholder="Cuéntanos qué hace especial a tu app…"
                                    value={form.data.description}
                                    onChange={(event) =>
                                        form.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={!!form.errors.description}
                                />
                            </label>
                            <div className="store-field-grid store-field-grid-three">
                                <label className="store-field">
                                    Categoría
                                    <select
                                        id="app-category"
                                        value={form.data.category_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'category_id',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    >
                                        <option disabled value="">
                                            Seleccionar
                                        </option>
                                        {categories.map((category) => (
                                            <option
                                                key={category.id}
                                                value={category.id}
                                            >
                                                {category.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="store-field">
                                    Edad mínima
                                    <input
                                        id="minimum-age"
                                        type="number"
                                        min="0"
                                        max="18"
                                        step="1"
                                        required
                                        value={form.data.minimum_age}
                                        onChange={(event) =>
                                            form.setData(
                                                'minimum_age',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="store-field">
                                    Precio (USD)
                                    <input
                                        id="app-price"
                                        type="number"
                                        min="0"
                                        max="9999999999.99"
                                        step="0.01"
                                        required
                                        value={form.data.price}
                                        onChange={(event) =>
                                            form.setData(
                                                'price',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </div>
                            <p className="store-muted store-small">
                                Indica 0 para una aplicación gratuita. Las apps
                                de pago se compran con PayPal Sandbox y AppNova
                                retiene un 3% de comisión.
                            </p>
                        </div>
                        <div className="store-panel">
                            <h3>Recursos visuales</h3>
                            <p className="store-muted store-small">
                                JPG, PNG o WebP · máximo 5 MB por imagen.
                            </p>
                            <ImagePicker
                                label="Icono de la aplicación"
                                value={form.data.icon}
                                existing={application?.icon_url}
                                onChange={(file) => form.setData('icon', file)}
                                required={!editing}
                            />
                            <h4>Cuatro capturas de pantalla</h4>
                            <div className="store-upload-grid">
                                {form.data.screenshots.map((file, index) => (
                                    <ImagePicker
                                        key={index}
                                        label={`Captura ${index + 1}`}
                                        value={file}
                                        existing={existingScreens[index]?.url}
                                        onChange={(value) =>
                                            form.setData(
                                                'screenshots',
                                                form.data.screenshots.map(
                                                    (previous, position) =>
                                                        position === index
                                                            ? value
                                                            : previous,
                                                ),
                                            )
                                        }
                                        required={!editing}
                                    />
                                ))}
                            </div>
                        </div>
                    </div>
                    <div className="store-publish-notice">
                        <StoreIcon name="check" />
                        <p>{text.notice}</p>
                    </div>
                    <Notice error>{feedback.message}</Notice>
                    <FormErrors errors={form.errors} />
                    {form.progress && (
                        <progress
                            max="100"
                            value={form.progress.percentage}
                            aria-label="Subiendo imágenes"
                        />
                    )}
                    <div className="store-form-actions">
                        <span className="store-muted store-small">
                            Revisa los datos antes de compartir tu aplicación.
                        </span>
                        <button
                            className="store-button"
                            disabled={
                                form.processing ||
                                disabled ||
                                categories.length === 0
                            }
                        >
                            <StoreIcon
                                name={mode === 'admin' ? 'plus' : 'send'}
                            />
                            {form.processing ? text.busy : text.submit}
                        </button>
                    </div>
                </fieldset>
            </form>
        </section>
    );
}
