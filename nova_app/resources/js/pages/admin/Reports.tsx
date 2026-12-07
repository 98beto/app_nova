import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    FormErrors,
    Notice,
    Section,
    StoreIcon,
    StoreLayout,
} from '@/components/StoreUI';
import admin from '@/routes/admin';
import type { AdminReportsBundle, ReportKey } from '@/types/store';

const reportFiles: Record<ReportKey, string> = {
    finanzas: 'Finanzas',
    descargas: 'Descargas',
    usuarios: 'Usuarios',
    moderacion: 'Moderacion',
    promociones: 'Promociones',
};

const reportIcons: Record<ReportKey, string> = {
    finanzas: 'dollar',
    descargas: 'download',
    usuarios: 'users',
    moderacion: 'shield',
    promociones: 'spark',
};

/** Client-side check that mirrors the server rules for the report period. */
function rangeError(from: string, to: string, today: string) {
    if (!from || !to) return 'Indica las dos fechas del periodo.';
    if (from > to)
        return 'La fecha de fin debe ser igual o posterior al inicio.';
    if (to > today) return 'La fecha de fin no puede ser futura.';
    const days =
        (new Date(`${to}T00:00:00Z`).getTime() -
            new Date(`${from}T00:00:00Z`).getTime()) /
        86400000;
    return days > 366 ? 'El periodo no puede superar un año.' : '';
}

export default function Reports({ reports, range }: AdminReportsBundle) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [from, setFrom] = useState(range.from);
    const [to, setTo] = useState(range.to);
    const problem = rangeError(from, to, range.to);
    return (
        <StoreLayout
            title="Centro de reportes"
            subtitle="Datos listos para análisis y auditoría, exportables a Excel"
            active="admin-reports"
        >
            <div className="store-report-toolbar">
                <label className="store-field">
                    Desde
                    <input
                        type="date"
                        value={from}
                        max={range.to}
                        onChange={(event) => setFrom(event.target.value)}
                    />
                </label>
                <label className="store-field">
                    Hasta
                    <input
                        type="date"
                        value={to}
                        max={range.to}
                        onChange={(event) => setTo(event.target.value)}
                    />
                </label>
            </div>
            <Notice error>{problem}</Notice>
            <FormErrors errors={errors ?? {}} />
            <Section title="Reportes disponibles">
                <ol className="store-ranking">
                    {reports.map((report) => (
                        <li key={report.key} className="store-panel">
                            <div className="store-report-row">
                                <span className="store-stat-icon store-green">
                                    <StoreIcon name={reportIcons[report.key]} />
                                </span>
                                <span className="store-ranking-name">
                                    <strong>{report.title}</strong>
                                    <small>{report.description}</small>
                                </span>
                                <span className="store-report-file">
                                    AppNova_{reportFiles[report.key]}_{from}_
                                    {to}.xlsx
                                </span>
                                {problem ? (
                                    <button
                                        type="button"
                                        className="store-button store-button-success"
                                        disabled
                                    >
                                        <StoreIcon name="download" />
                                        Exportar a Excel
                                    </button>
                                ) : (
                                    <a
                                        className="store-button store-button-success"
                                        href={admin.reports.download.url(
                                            report.key,
                                            { query: { from, to } },
                                        )}
                                        download
                                    >
                                        <StoreIcon name="download" />
                                        Exportar a Excel
                                    </a>
                                )}
                            </div>
                        </li>
                    ))}
                </ol>
            </Section>
        </StoreLayout>
    );
}
