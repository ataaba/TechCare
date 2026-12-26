import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Table } from '@/components/crud';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { methods } from '@/features/billing/payment-form';
import { dateTime, day, xof } from '@/lib/format';

type Session = {
    id: string;
    user_id: string;
    opening_float: number;
    created_at: string;
    closed_at: string | null;
    expected_cash: number | null;
    counted_cash: number | null;
    difference: number | null;
    justification: string | null;
};
type Payment = {
    id: string;
    reference: string;
    amount: number;
    method: string;
    created_at: string;
};
type Props = {
    session: Session | null;
    payments: Payment[];
    totals: Record<string, number>;
    agencies: { id: string; name: string }[];
    sessions: Session[];
    agents: Record<string, string>;
};

function OpenForm({ agencies }: { agencies: Props['agencies'] }) {
    const form = useForm({
        agency_id: agencies[0]?.id ?? '',
        opening_float: '0',
    });

    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/cash-register', { preserveScroll: true });
            }}
        >
            <Field
                label="Agence"
                error={form.errors.agency_id}
                className="flex-[1_1_220px]"
            >
                <select
                    className={control}
                    value={form.data.agency_id}
                    onChange={(e) => form.setData('agency_id', e.target.value)}
                >
                    {agencies.map((a) => (
                        <option key={a.id} value={a.id}>
                            {a.name}
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                label="Fond de caisse (F)"
                error={form.errors.opening_float}
                className="flex-[1_1_180px]"
            >
                <input
                    type="number"
                    min={0}
                    className={control}
                    value={form.data.opening_float}
                    onChange={(e) =>
                        form.setData('opening_float', e.target.value)
                    }
                />
            </Field>
            <Action disabled={form.processing}>Ouvrir la caisse</Action>
        </form>
    );
}

function CloseForm({ id }: { id: string }) {
    const form = useForm({ counted_cash: '', justification: '' });

    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/cash-register/${id}/close`, {
                    preserveScroll: true,
                });
            }}
        >
            <Field
                label="Espèces comptées (F)"
                error={form.errors.counted_cash}
                className="flex-[1_1_180px]"
            >
                <input
                    type="number"
                    min={0}
                    required
                    className={control}
                    value={form.data.counted_cash}
                    onChange={(e) =>
                        form.setData('counted_cash', e.target.value)
                    }
                />
            </Field>
            <Field
                label="Justification en cas d’écart"
                error={form.errors.justification}
                className="flex-[2_1_220px]"
            >
                <input
                    className={control}
                    value={form.data.justification}
                    onChange={(e) =>
                        form.setData('justification', e.target.value)
                    }
                />
            </Field>
            <Action tone="secondary" disabled={form.processing}>
                Clôturer
            </Action>
        </form>
    );
}

function Exports() {
    const permissions = usePage().props.auth.permissions;
    const today = new Date().toISOString().slice(0, 10);
    const [from, setFrom] = useState(`${today.slice(0, 8)}01`);
    const [to, setTo] = useState(today);
    const link = (base: string, format: string) =>
        `${base}?from=${from}&to=${to}&format=${format}`;
    const journals = [
        ['Encaissements', '/payments/export'],
        ...(permissions.includes('invoices.issue') ||
        permissions.includes('payments.record')
            ? [['Ventes', '/invoices/export']]
            : []),
    ];

    return (
        <Panel title="Journaux à exporter">
            <div className="mb-3 flex flex-wrap gap-3">
                <Field label="Du">
                    <input
                        type="date"
                        className={control}
                        value={from}
                        onChange={(e) => setFrom(e.target.value)}
                    />
                </Field>
                <Field label="Au">
                    <input
                        type="date"
                        className={control}
                        value={to}
                        onChange={(e) => setTo(e.target.value)}
                    />
                </Field>
            </div>
            {journals.map(([label, url]) => (
                <p key={url}>
                    {label} :{' '}
                    <a className="underline" href={link(url, 'csv')}>
                        CSV
                    </a>{' '}
                    ou{' '}
                    <a className="underline" href={link(url, 'xlsx')}>
                        Excel
                    </a>
                </p>
            ))}
        </Panel>
    );
}

export default function Register({
    session,
    payments,
    totals,
    agencies,
    sessions,
    agents,
}: Props) {
    const [closing, setClosing] = useState<string | null>(null);

    return (
        <>
            <Head title="Caisse" />
            <PageHeader
                title="Caisse"
                description={
                    session
                        ? `Ouverte depuis le ${dateTime(session.created_at)}, fond de ${xof(session.opening_float)}.`
                        : 'Votre caisse est fermée.'
                }
            />
            <div className="flex flex-wrap items-start gap-5">
                <div className="flex flex-[2_1_480px] flex-col gap-5">
                    {!session && (
                        <Panel title="Ouvrir la caisse">
                            <OpenForm agencies={agencies} />
                        </Panel>
                    )}
                    {session && (
                        <>
                            <div className="stagger flex flex-wrap gap-4">
                                {Object.entries(totals).map(
                                    ([method, total]) => (
                                        <div
                                            key={method}
                                            className="panel flex-[1_1_170px]"
                                        >
                                            <p className="text-[13px] text-muted-foreground">
                                                {methods[method] ?? method}
                                            </p>
                                            <p className="font-display text-[28px] font-semibold">
                                                {xof(total)}
                                            </p>
                                        </div>
                                    ),
                                )}
                            </div>
                            <Table
                                rows={payments}
                                empty="Aucun règlement depuis l’ouverture."
                                columns={[
                                    {
                                        label: 'Reçu',
                                        render: (p) => (
                                            <a
                                                className="underline"
                                                href={`/payments/${p.id}/receipt`}
                                            >
                                                {p.reference}
                                            </a>
                                        ),
                                    },
                                    {
                                        label: 'Heure',
                                        render: (p) => dateTime(p.created_at),
                                    },
                                    {
                                        label: 'Mode',
                                        render: (p) =>
                                            methods[p.method] ?? p.method,
                                    },
                                    {
                                        label: 'Montant',
                                        render: (p) => xof(p.amount),
                                    },
                                ]}
                            />
                            <Panel title="Clôturer la caisse">
                                <CloseForm id={session.id} />
                            </Panel>
                        </>
                    )}
                </div>
                <div className="flex-[1_1_320px]">
                    <Exports />
                </div>
            </div>
            {sessions.length > 0 && (
                <div className="mt-5">
                    <h2 className="mb-3 text-[22px] font-semibold">
                        Toutes les caisses
                    </h2>
                    {closing && (
                        <div className="mb-3">
                            <Panel title="Clôturer cette caisse">
                                <CloseForm key={closing} id={closing} />
                            </Panel>
                        </div>
                    )}
                    <Table
                        rows={sessions}
                        columns={[
                            {
                                label: 'Personne',
                                render: (s) => agents[s.user_id],
                            },
                            {
                                label: 'Ouverte le',
                                render: (s) => day(s.created_at),
                            },
                            {
                                label: 'Attendu',
                                render: (s) =>
                                    s.expected_cash === null
                                        ? ''
                                        : xof(s.expected_cash),
                            },
                            {
                                label: 'Compté',
                                render: (s) =>
                                    s.counted_cash === null
                                        ? ''
                                        : xof(s.counted_cash),
                            },
                            {
                                label: 'Écart',
                                render: (s) =>
                                    s.difference ? (
                                        <span className="text-destructive">
                                            {xof(s.difference)},{' '}
                                            {s.justification}
                                        </span>
                                    ) : s.closed_at ? (
                                        'Aucun'
                                    ) : (
                                        'En cours'
                                    ),
                            },
                        ]}
                        actions={(s) =>
                            !s.closed_at && (
                                <button
                                    type="button"
                                    className="text-[13px] underline"
                                    onClick={() => setClosing(s.id)}
                                >
                                    Clôturer
                                </button>
                            )
                        }
                    />
                </div>
            )}
        </>
    );
}
