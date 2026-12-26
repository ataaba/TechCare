import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Table } from '@/components/crud';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { day, xof } from '@/lib/format';
import { statusLabels } from '@/lib/tickets';
import type { TicketStatus } from '@/lib/tickets';

type Named = { id: string; name: string };
type Counts = Record<string, number>;
type Kpis = {
    requests_by_channel: Counts;
    requests_by_category: Counts;
    backlog_by_status: Counts;
    completed: number;
    median_hours: number | null;
    quotes_sent: number;
    quote_conversion: number | null;
    invoiced: number;
    collected: number;
    unpaid: number;
    unpaid_tickets: {
        id: string;
        reference: string;
        contact_name: string;
        due: number;
    }[];
    satisfaction: {
        average: number | null;
        responses: number;
        comments: {
            ticket_id: string;
            rating: number;
            comment: string;
            created_at: string;
        }[];
    };
};
type Advanced = {
    by_category: Record<
        string,
        { tickets: number; revenue: number; cost: number; margin: number }
    >;
    average_cost: number | null;
    warranty_return_rate: number | null;
    sla_compliance: number | null;
    productivity: Record<string, { completed: number; minutes: number }>;
    contract_revenue: number;
    monthly_recurring_revenue: number;
};
type Filters = {
    from: string;
    to: string;
    agency_id?: string;
    technician_id?: string;
    category_id?: string;
};
type Props = {
    filters: Filters;
    kpis: Kpis;
    advanced: Advanced | null;
    agencies: Named[];
    categories: Named[];
    technicians: Named[];
};

const channels: Record<string, string> = {
    web: 'Formulaire en ligne',
    accueil: 'Accueil',
    contrat: 'Contrat',
};
const percent = (value: number | null) =>
    value === null ? 'Aucune donnée' : `${Math.round(value * 100)} %`;

/** Barres horizontales triées : une seule teinte, la valeur écrite à côté. */
function Bars({
    data,
    label,
}: {
    data: Counts;
    label: (key: string) => string;
}) {
    const rows = Object.entries(data).sort((a, b) => b[1] - a[1]);
    const max = Math.max(1, ...rows.map(([, v]) => v));

    if (rows.length === 0) {
        return <p className="text-muted-foreground">Rien sur cette période.</p>;
    }

    return (
        <div className="flex flex-col gap-3">
            {rows.map(([key, value]) => (
                <div key={key}>
                    <p className="flex justify-between gap-3 text-[13px]">
                        <span>{label(key)}</span>
                        <strong>{value}</strong>
                    </p>
                    <div className="h-2.5 rounded-full bg-muted">
                        <div
                            className="grow-x h-full rounded-full bg-amber"
                            style={{ width: `${(value / max) * 100}%` }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}

function Figures({ items }: { items: [string, string][] }) {
    return (
        <div className="stagger mb-5 flex flex-wrap gap-4">
            {items.map(([label, value]) => (
                <div key={label} className="panel flex-[1_1_180px]">
                    <p className="text-[13px] text-muted-foreground">{label}</p>
                    <p className="font-display text-[28px] font-semibold">
                        {value}
                    </p>
                </div>
            ))}
        </div>
    );
}

export default function KpiPage({
    filters,
    kpis,
    advanced,
    agencies,
    categories,
    technicians,
}: Props) {
    const [values, setValues] = useState(filters);
    const nameIn = (list: Named[]) => (id: string) =>
        list.find((x) => x.id === id)?.name ?? 'Non précisé';
    const selects: [keyof Filters, string, Named[]][] = [
        ['agency_id', 'Agence', agencies],
        ['category_id', 'Catégorie', categories],
        ['technician_id', 'Technicien', technicians],
    ];

    return (
        <>
            <Head title="Indicateurs" />
            <PageHeader
                title="Indicateurs"
                description={`Du ${day(filters.from)} au ${day(filters.to)}.`}
            />
            <form
                className="mb-5 flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get(
                        '/reports',
                        Object.fromEntries(
                            Object.entries(values).filter(([, v]) => v),
                        ) as Record<string, string>,
                        { preserveState: true },
                    );
                }}
            >
                <Field label="Du">
                    <input
                        type="date"
                        className={control}
                        value={values.from}
                        onChange={(e) =>
                            setValues({ ...values, from: e.target.value })
                        }
                    />
                </Field>
                <Field label="Au">
                    <input
                        type="date"
                        className={control}
                        value={values.to}
                        onChange={(e) =>
                            setValues({ ...values, to: e.target.value })
                        }
                    />
                </Field>
                {selects.map(([key, label, list]) => (
                    <Field key={key} label={label} className="min-w-44">
                        <select
                            className={control}
                            value={values[key] ?? ''}
                            onChange={(e) =>
                                setValues({ ...values, [key]: e.target.value })
                            }
                        >
                            <option value="">Tout</option>
                            {list.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                ))}
                <Action>Afficher</Action>
            </form>
            <Figures
                items={[
                    ['Facturé', xof(kpis.invoiced)],
                    ['Encaissé', xof(kpis.collected)],
                    ['Impayé à ce jour', xof(kpis.unpaid)],
                    ['Dossiers terminés', String(kpis.completed)],
                    [
                        'Durée médiane',
                        kpis.median_hours === null
                            ? 'Aucune donnée'
                            : `${kpis.median_hours} h`,
                    ],
                    [
                        `Devis acceptés sur ${kpis.quotes_sent}`,
                        percent(kpis.quote_conversion),
                    ],
                ]}
            />
            <div className="mb-5 flex flex-wrap items-start gap-5">
                <div className="flex-[1_1_300px]">
                    <Panel title="Dossiers ouverts">
                        <Bars
                            data={kpis.backlog_by_status}
                            label={(s) => statusLabels[s as TicketStatus] ?? s}
                        />
                    </Panel>
                </div>
                <div className="flex-[1_1_300px]">
                    <Panel title="Demandes par canal">
                        <Bars
                            data={kpis.requests_by_channel}
                            label={(c) => channels[c] ?? c}
                        />
                    </Panel>
                </div>
                <div className="flex-[1_1_300px]">
                    <Panel title="Demandes par catégorie">
                        <Bars
                            data={kpis.requests_by_category}
                            label={nameIn(categories)}
                        />
                    </Panel>
                </div>
            </div>
            <div className="flex flex-wrap items-start gap-5">
                <div className="flex-[1_1_380px]">
                    <Panel title="À relancer">
                        {kpis.unpaid_tickets.length === 0 && (
                            <p className="text-muted-foreground">
                                Aucun impayé.
                            </p>
                        )}
                        {kpis.unpaid_tickets.map((t) => (
                            <Link
                                key={t.id}
                                href={`/tickets/${t.id}/billing`}
                                className="flex justify-between gap-3 border-b py-2 transition-transform last:border-0 hover:translate-x-1"
                            >
                                <span>
                                    <strong>{t.reference}</strong>{' '}
                                    {t.contact_name}
                                </span>
                                <span className="whitespace-nowrap">
                                    {xof(t.due)}
                                </span>
                            </Link>
                        ))}
                    </Panel>
                </div>
                <div className="flex-[1_1_380px]">
                    <Panel
                        title="Satisfaction"
                        action={
                            <strong>
                                {kpis.satisfaction.average === null
                                    ? 'Aucune réponse'
                                    : `${kpis.satisfaction.average} sur 5 (${kpis.satisfaction.responses})`}
                            </strong>
                        }
                    >
                        {kpis.satisfaction.comments.map((c) => (
                            <p
                                key={c.ticket_id}
                                className="border-b py-2 last:border-0"
                            >
                                <Link
                                    href={`/tickets/${c.ticket_id}`}
                                    className="underline"
                                >
                                    {c.rating} sur 5
                                </Link>{' '}
                                {c.comment}
                            </p>
                        ))}
                    </Panel>
                </div>
            </div>
            {advanced && (
                <div className="mt-8">
                    <h2 className="mb-3 text-[26px] font-semibold">
                        Coûts et marges
                    </h2>
                    <Figures
                        items={[
                            [
                                'Coût moyen d’un dossier',
                                advanced.average_cost === null
                                    ? 'Aucune donnée'
                                    : xof(advanced.average_cost),
                            ],
                            ['Délais tenus', percent(advanced.sla_compliance)],
                            [
                                'Retours sous garantie',
                                percent(advanced.warranty_return_rate),
                            ],
                            [
                                'Facturé sur contrats',
                                xof(advanced.contract_revenue),
                            ],
                            [
                                'Revenu mensuel des contrats',
                                xof(advanced.monthly_recurring_revenue),
                            ],
                        ]}
                    />
                    <Table
                        rows={Object.entries(advanced.by_category).map(
                            ([id, v]) => ({ id, ...v }),
                        )}
                        empty="Aucun dossier terminé sur la période."
                        columns={[
                            {
                                label: 'Catégorie',
                                render: (r) => nameIn(categories)(r.id),
                            },
                            { label: 'Dossiers', render: (r) => r.tickets },
                            {
                                label: 'Facturé HT',
                                render: (r) => xof(r.revenue),
                            },
                            { label: 'Coût', render: (r) => xof(r.cost) },
                            {
                                label: 'Marge',
                                render: (r) => (
                                    <span
                                        className={
                                            r.margin < 0
                                                ? 'text-destructive'
                                                : ''
                                        }
                                    >
                                        {xof(r.margin)}
                                    </span>
                                ),
                            },
                        ]}
                    />
                    <div className="mt-5">
                        <Table
                            rows={Object.entries(advanced.productivity).map(
                                ([id, v]) => ({ id, ...v }),
                            )}
                            empty="Aucun temps saisi sur la période."
                            columns={[
                                {
                                    label: 'Technicien',
                                    render: (r) => nameIn(technicians)(r.id),
                                },
                                {
                                    label: 'Dossiers terminés',
                                    render: (r) => r.completed,
                                },
                                {
                                    label: 'Temps saisi',
                                    render: (r) =>
                                        `${Math.floor(r.minutes / 60)} h ${r.minutes % 60}`,
                                },
                            ]}
                        />
                    </div>
                </div>
            )}
        </>
    );
}
