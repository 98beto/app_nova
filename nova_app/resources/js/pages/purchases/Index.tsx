import { Link } from '@inertiajs/react';
import { StatCard, money } from '@/components/PanelUI';
import {
    Empty,
    Pagination,
    Section,
    StoreIcon,
    StoreLayout,
    date,
    number,
} from '@/components/StoreUI';
import { store } from '@/routes';
import { show } from '@/routes/store';
import type { Payment, PurchasesBundle } from '@/types/store';

export const paymentStatusLabels: Record<Payment['status'], string> = {
    created: 'CREADO',
    approved: 'PENDIENTE',
    completed: 'PAGADO',
    failed: 'FALLIDO',
    denied: 'RECHAZADO',
    refunded: 'REEMBOLSADO',
};

export default function Index({ payments, summary }: PurchasesBundle) {
    return (
        <StoreLayout
            title="Compras"
            subtitle="Historial de pagos realizados con PayPal Sandbox."
            active="purchases"
        >
            <section className="store-stats">
                <StatCard
                    icon="dollar"
                    tone="store-green"
                    value={money(summary.total_spent)}
                    label="Dinero gastado"
                />
                <StatCard
                    icon="card"
                    value={number(summary.purchases_count)}
                    label="Apps compradas"
                />
                <StatCard
                    icon="download"
                    tone="store-violet"
                    value={number(summary.free_downloads_count)}
                    label="Descargas gratuitas"
                />
                <StatCard
                    icon="spark"
                    tone="store-amber"
                    value={money(summary.total_saved)}
                    label="Ahorrado con promociones"
                />
            </section>
            <Section
                title="Historial de pagos"
                action={
                    <Link href={store()} className="store-link">
                        Descubrir más →
                    </Link>
                }
            >
                {payments.data.length ? (
                    <ol className="store-ranking">
                        {payments.data.map((payment) => (
                            <li key={payment.id} className="store-panel">
                                <div>
                                    <span className="store-stat-icon">
                                        <StoreIcon
                                            name={
                                                payment.purpose ===
                                                'developer_activation'
                                                    ? 'shield'
                                                    : 'card'
                                            }
                                        />
                                    </span>
                                    <span className="store-ranking-name">
                                        <strong>
                                            {payment.application ? (
                                                <Link
                                                    href={show(
                                                        payment.application.id,
                                                    )}
                                                >
                                                    {payment.application.name}
                                                </Link>
                                            ) : (
                                                'Activación de desarrollador'
                                            )}
                                        </strong>
                                        <small>
                                            {payment.purpose ===
                                            'developer_activation'
                                                ? 'Pago único'
                                                : 'Compra'}{' '}
                                            · {money(payment.amount)}{' '}
                                            {payment.currency} ·{' '}
                                            {payment.promotion &&
                                                `Promoción «${payment.promotion.name}» −${money(payment.discount_amount)} · `}
                                            {date(
                                                payment.paid_at ??
                                                    payment.created_at,
                                            )}
                                        </small>
                                    </span>
                                    <span
                                        className={`store-badge store-status-${payment.status}`}
                                    >
                                        {paymentStatusLabels[payment.status]}
                                    </span>
                                </div>
                            </li>
                        ))}
                    </ol>
                ) : (
                    <Empty>
                        Aún no has realizado compras.
                        <br />
                        <Link href={store()} className="store-link">
                            Explora el catálogo →
                        </Link>
                    </Empty>
                )}
                <Pagination meta={payments.meta} parameter="purchases_page" />
            </Section>
        </StoreLayout>
    );
}
