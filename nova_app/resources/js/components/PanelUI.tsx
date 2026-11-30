import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { AppIcon, StoreIcon, number } from '@/components/StoreUI';
import { account } from '@/routes/developer';
import type { PayPalConfig, StoreApplication } from '@/types/store';

export const money = (value: string | number, currency = 'USD') =>
    `$${Number(value).toLocaleString('es', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${currency === 'USD' ? '' : ` ${currency}`}`;

const weekdays = ['D', 'L', 'M', 'X', 'J', 'V', 'S'];
const months = [
    'Ene',
    'Feb',
    'Mar',
    'Abr',
    'May',
    'Jun',
    'Jul',
    'Ago',
    'Sep',
    'Oct',
    'Nov',
    'Dic',
];
export const weekdayLabel = (date: string) =>
    weekdays[new Date(`${date}T12:00:00`).getDay()];
export const monthLabel = (month: string) =>
    months[Number(month.slice(5, 7)) - 1] ?? month;

export function StatCard({
    icon,
    tone = '',
    value,
    label,
    trend,
}: {
    icon: string;
    tone?: string;
    value: ReactNode;
    label: string;
    trend?: ReactNode;
}) {
    return (
        <article className="store-panel">
            {trend !== undefined && (
                <span className="store-stat-trend">{trend}</span>
            )}
            <span className={`store-stat-icon ${tone}`}>
                <StoreIcon name={icon} />
            </span>
            <strong>{value}</strong>
            <p>{label}</p>
        </article>
    );
}

export function BarChart({
    bars,
    label,
}: {
    bars: { label: string; value: number; title: string }[];
    label: string;
}) {
    const max = Math.max(1, ...bars.map((bar) => bar.value));
    return (
        <div className="store-chart" role="img" aria-label={label}>
            {bars.map((bar, index) => (
                <div
                    key={`${bar.label}-${index}`}
                    className={`store-chart-bar${index === bars.length - 1 ? ' store-chart-bar-active' : ''}`}
                    title={bar.title}
                >
                    <span style={{ height: `${(bar.value / max) * 100}%` }} />
                    <small>{bar.label}</small>
                </div>
            ))}
        </div>
    );
}

export function Donut({
    value,
    label,
    color = '#276dff',
}: {
    value: number;
    label: string;
    color?: string;
}) {
    const circumference = 2 * Math.PI * 40;
    const filled = (Math.min(100, Math.max(0, value)) / 100) * circumference;
    return (
        <figure className="store-donut">
            <span className="store-donut-value">
                <svg viewBox="0 0 100 100" aria-hidden="true">
                    <circle
                        cx="50"
                        cy="50"
                        r="40"
                        fill="none"
                        stroke="#eef2fa"
                        strokeWidth="12"
                    />
                    <circle
                        cx="50"
                        cy="50"
                        r="40"
                        fill="none"
                        stroke={color}
                        strokeWidth="12"
                        strokeLinecap="round"
                        strokeDasharray={`${filled} ${circumference}`}
                    />
                </svg>
                <strong>{Math.round(value)}%</strong>
            </span>
            <figcaption>{label}</figcaption>
        </figure>
    );
}

export function Ranking({
    applications,
    href,
    value,
    empty = 'Aún no hay datos suficientes.',
}: {
    applications: StoreApplication[];
    href: (application: StoreApplication) => string;
    value: (application: StoreApplication) => ReactNode;
    empty?: string;
}) {
    if (!applications.length) {
        return <p className="store-muted store-small">{empty}</p>;
    }
    return (
        <ol className="store-ranking">
            {applications.map((application, index) => (
                <li key={application.id} className="store-panel">
                    <Link href={href(application)}>
                        <span className="store-rank">{index + 1}</span>
                        <AppIcon application={application} />
                        <span className="store-ranking-name">
                            <strong>{application.name}</strong>
                            <small>
                                {application.category.name} ·{' '}
                                {application.developer.company_name}
                            </small>
                        </span>
                        <span className="store-ranking-value">
                            {value(application)}
                        </span>
                    </Link>
                </li>
            ))}
        </ol>
    );
}

export const downloadsValue = (application: StoreApplication) =>
    `${number(application.downloads_count)} descargas`;

function xsrfToken() {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice(11)) : '';
}

/** JSON request against the Laravel web routes (session + XSRF cookie). */
export async function jsonRequest<T>(url: string, method = 'POST'): Promise<T> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
    });
    const payload = (await response.json().catch(() => ({}))) as {
        message?: string;
        errors?: Record<string, string[]>;
    };
    if (!response.ok) {
        const first = payload.errors
            ? Object.values(payload.errors)[0]?.[0]
            : undefined;
        throw new Error(
            first ?? payload.message ?? 'No se pudo completar el pago.',
        );
    }
    return payload as T;
}

type PayPalButtons = {
    render: (container: HTMLElement) => Promise<void>;
    close?: () => Promise<void>;
};
type PayPalNamespace = {
    Buttons: (options: {
        style?: Record<string, string>;
        createOrder: () => Promise<string>;
        onApprove: () => Promise<void>;
        onCancel?: () => void;
        onError?: (error: unknown) => void;
    }) => PayPalButtons;
};
declare global {
    interface Window {
        paypal?: PayPalNamespace;
    }
}

const sdkPromises = new Map<string, Promise<PayPalNamespace>>();
function loadPayPal(config: PayPalConfig): Promise<PayPalNamespace> {
    const src = `https://www.paypal.com/sdk/js?${new URLSearchParams({
        'client-id': config.client_id ?? '',
        currency: config.currency,
        intent: 'capture',
        components: 'buttons',
    })}`;
    const cached = sdkPromises.get(src);
    if (cached) return cached;
    const promise = new Promise<PayPalNamespace>((resolve, reject) => {
        document
            .querySelectorAll('script[data-appnova-paypal]')
            .forEach((script) => script.remove());
        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.dataset.appnovaPaypal = 'true';
        script.onload = () =>
            window.paypal
                ? resolve(window.paypal)
                : reject(new Error('PayPal no se pudo cargar.'));
        script.onerror = () => {
            sdkPromises.delete(src);
            reject(new Error('No se pudo cargar PayPal Sandbox.'));
        };
        document.head.appendChild(script);
    });
    sdkPromises.set(src, promise);
    return promise;
}

export type CheckoutState = 'idle' | 'pending' | 'success' | 'error';

/**
 * PayPal Sandbox buttons. The server creates the order and the amount; the client only approves.
 */
export function PayPalCheckout<T>({
    config,
    startUrl,
    captureUrl,
    onCaptured,
    onStateChange,
}: {
    config: PayPalConfig;
    startUrl: string;
    captureUrl: (paymentId: number) => string;
    onCaptured: (result: T) => void;
    onStateChange?: (state: CheckoutState, message: string) => void;
}) {
    const container = useRef<HTMLDivElement>(null);
    const callbacks = useRef({ onCaptured, onStateChange });
    callbacks.current = { onCaptured, onStateChange };
    const [message, setMessage] = useState('');
    const [loading, setLoading] = useState(config.configured);

    useEffect(() => {
        if (!config.configured || !container.current) return;
        let active = true;
        let buttons: PayPalButtons | null = null;
        let paymentId: number | null = null;
        let lastError = '';
        const report = (state: CheckoutState, text: string) => {
            if (!active) return;
            setMessage(state === 'error' ? text : '');
            callbacks.current.onStateChange?.(state, text);
        };
        loadPayPal(config)
            .then((paypal) => {
                if (!active || !container.current) return;
                buttons = paypal.Buttons({
                    style: {
                        layout: 'vertical',
                        color: 'blue',
                        shape: 'rect',
                        label: 'pay',
                    },
                    createOrder: async () => {
                        lastError = '';
                        report('pending', '');
                        try {
                            const result = await jsonRequest<{
                                payment: {
                                    id: number;
                                    provider_order_id: string;
                                };
                            }>(startUrl);
                            paymentId = result.payment.id;
                            return result.payment.provider_order_id;
                        } catch (error) {
                            lastError =
                                error instanceof Error ? error.message : '';
                            throw error;
                        }
                    },
                    onApprove: async () => {
                        if (paymentId === null) return;
                        try {
                            const result = await jsonRequest<T>(
                                captureUrl(paymentId),
                            );
                            report('success', '');
                            callbacks.current.onCaptured(result);
                        } catch (error) {
                            report(
                                'error',
                                error instanceof Error
                                    ? error.message
                                    : 'No se pudo confirmar el pago.',
                            );
                        }
                    },
                    onCancel: () =>
                        report('error', 'Cancelaste el pago en PayPal.'),
                    onError: () =>
                        report(
                            'error',
                            lastError ||
                                'PayPal no pudo procesar el pago. Inténtalo de nuevo.',
                        ),
                });
                return buttons.render(container.current);
            })
            .catch((error: unknown) =>
                report(
                    'error',
                    error instanceof Error
                        ? error.message
                        : 'No se pudo cargar PayPal.',
                ),
            )
            .finally(() => active && setLoading(false));
        return () => {
            active = false;
            void buttons?.close?.().catch(() => undefined);
        };
    }, [config.client_id, config.currency, config.configured, startUrl]);

    if (!config.configured) {
        return (
            <p className="store-alert" role="alert">
                PayPal Sandbox no está configurado en el servidor. Agrega
                PAYPAL_CLIENT_ID y PAYPAL_CLIENT_SECRET para habilitar pagos.
            </p>
        );
    }
    return (
        <div>
            {loading && (
                <p className="store-muted store-small" role="status">
                    Cargando PayPal Sandbox…
                </p>
            )}
            <div ref={container} className="store-paypal-buttons" />
            {message && (
                <p className="store-alert" role="alert">
                    {message}
                </p>
            )}
            <p className="store-muted store-small">
                Entorno seguro de simulación. No se realizará ningún cargo real.
            </p>
        </div>
    );
}

const dateTime = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('es', {
              day: 'numeric',
              month: 'short',
              hour: '2-digit',
              minute: '2-digit',
          }).format(new Date(value))
        : '—';

/** Review cycle cards from the developer mockup: sent, in review, approved, published, rejected. */
export function ReviewCycle({
    application,
}: {
    application: StoreApplication;
}) {
    const status = application.status;
    const approved = status === 'approved';
    const stopped = status === 'rejected' || status === 'unpublished';
    const steps: {
        key: string;
        label: string;
        badge: string;
        text: ReactNode;
        state: '' | 'done' | 'current' | 'error';
    }[] = [
        {
            key: 'sent',
            label: 'ENVIADA',
            badge: '',
            text: dateTime(application.submitted_at),
            state: application.submitted_at ? 'done' : '',
        },
        {
            key: 'review',
            label: 'EN REVISIÓN',
            badge: 'store-status-pending_review',
            text: 'Control de calidad del administrador',
            state:
                status === 'pending_review'
                    ? 'current'
                    : approved || stopped
                      ? 'done'
                      : '',
        },
        {
            key: 'approved',
            label: 'APROBADA',
            badge: 'store-status-approved',
            text: approved
                ? dateTime(application.reviewed_at)
                : 'Lista para publicar',
            state: approved ? 'done' : '',
        },
        {
            key: 'published',
            label: 'PUBLICADA',
            badge: 'store-status-approved',
            text: 'Visible en AppNova',
            state: approved && application.published_at ? 'done' : '',
        },
        {
            key: 'rejected',
            label: status === 'unpublished' ? 'DESPUBLICADA' : 'RECHAZADA',
            badge: 'store-status-rejected',
            text: stopped ? (
                <span className="store-cycle-reason">
                    Motivo: {application.rejection_reason ?? 'sin detalle'}
                </span>
            ) : (
                'Si se rechaza, verás aquí el motivo'
            ),
            state: stopped ? 'error' : '',
        },
    ];
    return (
        <div className="store-state-cards" aria-label="Ciclo de revisión">
            {steps.map((step) => (
                <article
                    key={step.key}
                    className={`store-panel store-state-card${step.state ? ` store-state-card-${step.state}` : ''}`}
                    aria-current={step.state === 'current' ? 'step' : undefined}
                >
                    <span className={`store-badge ${step.badge}`}>
                        {step.label}
                    </span>
                    <span>{step.text}</span>
                </article>
            ))}
        </div>
    );
}

export function ActivationBanner() {
    return (
        <section className="store-publication-status store-panel" role="status">
            <div>
                <p className="store-eyebrow">ACTIVACIÓN PENDIENTE</p>
                <h2>Activa tu cuenta de desarrollador</h2>
                <p className="store-muted">
                    Realiza el pago único con PayPal Sandbox para poder enviar
                    aplicaciones. Mientras tanto puedes descargar y reseñar.
                </p>
            </div>
            <Link href={account()} className="store-button">
                <StoreIcon name="shield" />
                Activar cuenta
            </Link>
        </section>
    );
}
