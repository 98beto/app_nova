import { router } from '@inertiajs/react';
import { useState } from 'react';
import { PayPalCheckout, money } from '@/components/PanelUI';
import type { CheckoutState } from '@/components/PanelUI';
import { Section, StoreIcon, StoreLayout, date } from '@/components/StoreUI';
import { activation } from '@/routes/developer';
import { capture } from '@/routes/payments';
import type { DeveloperAccountBundle } from '@/types/store';

const paymentLabels: Record<string, string> = {
    completed: 'EXITOSO',
    denied: 'RECHAZADO',
    failed: 'FALLIDO',
    approved: 'PENDIENTE',
    refunded: 'REEMBOLSADO',
    created: 'CREADO',
};

export default function Account({
    account,
    fee,
    payments,
    paypal,
}: DeveloperAccountBundle) {
    const [checkout, setCheckout] = useState<CheckoutState>(
        account.is_activated
            ? 'success'
            : account.payment_status === 'failed'
              ? 'error'
              : 'idle',
    );
    const states = [
        {
            key: 'pending',
            icon: 'clock',
            badge: 'store-status-pending',
            label: 'PENDIENTE',
            text: 'Esperando confirmación de PayPal. No cierres esta ventana.',
            current: checkout === 'pending' || checkout === 'idle',
        },
        {
            key: 'success',
            icon: 'check',
            badge: 'store-status-completed',
            label: 'EXITOSO',
            text: 'Pago confirmado. Tu cuenta ya puede publicar aplicaciones.',
            current: checkout === 'success',
        },
        {
            key: 'error',
            icon: 'close',
            badge: 'store-status-denied',
            label: 'RECHAZADO',
            text: 'El método fue rechazado. Prueba otra cuenta Sandbox.',
            current: checkout === 'error',
        },
    ];
    return (
        <StoreLayout
            title={
                account.is_activated
                    ? 'Tu cuenta de desarrollador'
                    : 'Activa tu cuenta de desarrollador'
            }
            subtitle={
                account.is_activated
                    ? `Activa desde el ${date(account.activated_at)}.`
                    : 'Un último paso antes de publicar en AppNova.'
            }
            active="account"
        >
            <div className="store-two-col">
                <section className="store-panel">
                    <h2>Cuenta de desarrollador</h2>
                    <dl className="store-definition">
                        <div>
                            <dt>Nombre de empresa</dt>
                            <dd>{account.company_name ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>Correo de contacto</dt>
                            <dd>{account.email}</dd>
                        </div>
                        <div>
                            <dt>Estado</dt>
                            <dd>
                                {account.is_activated
                                    ? 'Activada'
                                    : 'Pendiente de pago'}
                            </dd>
                        </div>
                        <div>
                            <dt>Activación</dt>
                            <dd>{date(account.activated_at)}</dd>
                        </div>
                    </dl>
                    <p className="store-muted store-small">
                        La cuenta requiere un pago único de registro. No existen
                        cargos recurrentes.
                    </p>
                </section>
                <section className="store-panel store-paypal-card">
                    <header>
                        <strong>
                            <StoreIcon name="card" /> PayPal Sandbox
                        </strong>
                        <span className="store-badge">PRUEBA</span>
                    </header>
                    <span className="store-muted store-small">
                        Pago único de registro
                    </span>
                    <p className="store-paypal-amount">
                        {money(fee.amount)} {fee.currency}
                    </p>
                    {account.is_activated ? (
                        <p className="store-success" role="status">
                            <StoreIcon name="check" /> Pago confirmado. Ya
                            puedes publicar aplicaciones.
                        </p>
                    ) : (
                        <PayPalCheckout
                            config={paypal}
                            startUrl={activation.url()}
                            captureUrl={(id) => capture.url(id)}
                            onStateChange={(state) => setCheckout(state)}
                            onCaptured={() =>
                                router.reload({
                                    onFinish: () => setCheckout('success'),
                                })
                            }
                        />
                    )}
                </section>
            </div>
            <Section
                title="Estados del pago"
                action={
                    <span className="store-link store-small">
                        PayPal Sandbox
                    </span>
                }
            >
                <div className="store-state-cards">
                    {states.map((state) => (
                        <article
                            key={state.key}
                            className={`store-panel store-state-card${state.current ? (state.key === 'error' ? ' store-state-card-error' : state.key === 'success' ? ' store-state-card-done' : ' store-state-card-current') : ''}`}
                            aria-current={state.current ? 'step' : undefined}
                        >
                            <span className={`store-badge ${state.badge}`}>
                                {state.label}
                            </span>
                            <span>{state.text}</span>
                        </article>
                    ))}
                </div>
            </Section>
            {payments.length > 0 && (
                <Section title="Historial de pagos de activación">
                    <ol className="store-ranking">
                        {payments.map((payment) => (
                            <li key={payment.id} className="store-panel">
                                <div>
                                    <span className="store-ranking-name">
                                        <strong>
                                            Activación · {money(payment.amount)}{' '}
                                            {payment.currency}
                                        </strong>
                                        <small>
                                            {date(
                                                payment.paid_at ??
                                                    payment.created_at,
                                            )}{' '}
                                            · Orden {payment.provider_order_id}
                                        </small>
                                    </span>
                                    <span
                                        className={`store-badge store-status-${payment.status}`}
                                    >
                                        {paymentLabels[payment.status]}
                                    </span>
                                </div>
                            </li>
                        ))}
                    </ol>
                </Section>
            )}
        </StoreLayout>
    );
}
