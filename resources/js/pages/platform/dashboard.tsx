import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { blank, fill, RecordForm, Table } from '@/components/crud';
import type { FieldSpec } from '@/components/crud';
import { Action, control, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import Support from '@/features/platform/support';
import { day, xof } from '@/lib/format';

type Tenant = {
    id: string;
    name: string;
    slug: string;
    is_active: boolean;
    plan_id: string | null;
    trial_ends_at: string | null;
    paid_until: string | null;
    suspended_at: string | null;
    suspension_reason: string | null;
    users: number;
    agencies: number;
    tickets_30_days: number;
    storage_mb: number;
};
type Plan = {
    id: string;
    name: string;
    monthly_price: number;
    max_agencies: number;
    max_users: number;
    max_storage_mb: number | null;
    features: string[];
    is_active: boolean;
};
type Invoice = {
    id: string;
    tenant_id: string;
    reference: string;
    amount: number;
    period_start: string;
    period_end: string;
};
type Props = {
    metrics: {
        tenants: number;
        active_subscriptions: number;
        mrr: number;
        unpaid: number;
        churn: number | null;
    };
    tenants: Tenant[];
    plans: Plan[];
    invoices: Invoice[];
    reviews: {
        id: string;
        reference: string;
        amount: number;
        invoice: { reference: string; tenant_id: string };
    }[];
};

const features: Record<string, string> = {
    stock: 'Stock',
    contracts: 'Contrats',
    reporting: 'Rapports avancés',
};

function TenantForm({
    tenant,
    plans,
    onDone,
}: {
    tenant: Tenant;
    plans: Plan[];
    onDone: () => void;
}) {
    const fields: FieldSpec[] = [
        {
            name: 'plan_id',
            label: 'Formule',
            type: 'select',
            options: plans.map((p) => ({ value: p.id, label: p.name })),
        },
        { name: 'is_active', label: 'Compte actif', type: 'checkbox' },
        {
            name: 'suspended',
            label: 'Suspendu (lecture seule)',
            type: 'checkbox',
        },
        { name: 'suspension_reason', label: 'Motif de suspension' },
    ];

    return (
        <RecordForm
            fields={fields}
            values={fill(fields, {
                ...tenant,
                suspended: !!tenant.suspended_at,
            })}
            url={`/platform/tenants/${tenant.id}`}
            method="put"
            submit="Enregistrer"
            transform={(d) => ({
                ...d,
                plan_id: d.plan_id || null,
                suspension_reason: d.suspension_reason || null,
            })}
            onDone={onDone}
        />
    );
}

function PlanForm({ plan }: { plan: Plan }) {
    const form = useForm({
        name: plan.name,
        monthly_price: String(plan.monthly_price),
        max_agencies: String(plan.max_agencies),
        max_users: String(plan.max_users),
        max_storage_mb: String(plan.max_storage_mb ?? ''),
        features: plan.features,
        is_active: plan.is_active,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const inputs = [
        ['name', 'Nom'],
        ['monthly_price', 'Prix mensuel (F)'],
        ['max_agencies', 'Agences'],
        ['max_users', 'Utilisateurs'],
        ['max_storage_mb', 'Stockage (Mo)'],
    ] as const;

    return (
        <form
            className="flex flex-col gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) => ({
                    ...d,
                    max_storage_mb: d.max_storage_mb || null,
                }));
                form.put(`/platform/plans/${plan.id}`, {
                    preserveScroll: true,
                });
            }}
        >
            {inputs.map(([key, label]) => (
                <label
                    key={key}
                    className="flex items-center justify-between gap-3 text-[13px] text-muted-foreground"
                >
                    {label}
                    <input
                        className={`${control} max-w-40 text-[15px]`}
                        type={key === 'name' ? 'text' : 'number'}
                        value={form.data[key]}
                        onChange={(e) => form.setData(key, e.target.value)}
                    />
                    {errors[key] && (
                        <span className="text-destructive">{errors[key]}</span>
                    )}
                </label>
            ))}
            {Object.entries(features).map(([value, label]) => (
                <label key={value} className="flex items-center gap-2">
                    <input
                        type="checkbox"
                        className="size-5 accent-ebony-700"
                        checked={form.data.features.includes(value)}
                        onChange={(e) =>
                            form.setData(
                                'features',
                                e.target.checked
                                    ? [...form.data.features, value]
                                    : form.data.features.filter(
                                          (f) => f !== value,
                                      ),
                            )
                        }
                    />
                    {label}
                </label>
            ))}
            <label className="flex items-center gap-2">
                <input
                    type="checkbox"
                    className="size-5 accent-ebony-700"
                    checked={form.data.is_active}
                    onChange={(e) =>
                        form.setData('is_active', e.target.checked)
                    }
                />
                Proposée aux clients
            </label>
            <Action disabled={form.processing}>Enregistrer</Action>
        </form>
    );
}

export default function Platform({
    metrics,
    tenants,
    plans,
    invoices,
    reviews,
}: Props) {
    const [editing, setEditing] = useState<Tenant | 'new' | null>(null);
    const [assisting, setAssisting] = useState<Tenant | null>(null);
    const newFields: FieldSpec[] = [
        { name: 'name', label: 'Entreprise' },
        { name: 'slug', label: 'Identifiant (adresses)' },
        { name: 'admin_name', label: 'Administrateur' },
        { name: 'admin_email', label: 'E-mail', type: 'email' },
        {
            name: 'plan_id',
            label: 'Formule',
            type: 'select',
            options: plans.map((p) => ({ value: p.id, label: p.name })),
        },
    ];
    const state = (t: Tenant) =>
        !t.is_active
            ? 'Désactivée'
            : t.suspended_at
              ? 'Suspendue'
              : t.paid_until
                ? `Payé jusqu’au ${day(t.paid_until)}`
                : t.trial_ends_at
                  ? `Essai jusqu’au ${day(t.trial_ends_at)}`
                  : 'Active';
    const tenantName = (id: string) => tenants.find((t) => t.id === id)?.name;

    return (
        <>
            <Head title="Plateforme" />
            <PageHeader
                title="Plateforme"
                description="Les entreprises abonnées. Leurs dossiers restent fermés, sauf accès ouvert par elles."
            >
                <Action type="button" onClick={() => setEditing('new')}>
                    Créer une entreprise
                </Action>
            </PageHeader>
            <div className="stagger mb-5 flex flex-wrap gap-4">
                {[
                    ['Entreprises', metrics.tenants],
                    ['Abonnements payés', metrics.active_subscriptions],
                    ['Revenu mensuel', xof(metrics.mrr)],
                    ['Impayés', xof(metrics.unpaid)],
                    [
                        'Départs sur 30 jours',
                        metrics.churn === null
                            ? 'Aucune donnée'
                            : `${Math.round(metrics.churn * 100)} %`,
                    ],
                ].map(([label, value]) => (
                    <div key={String(label)} className="panel flex-[1_1_180px]">
                        <p className="text-[13px] text-muted-foreground">
                            {label}
                        </p>
                        <p className="font-display text-[28px] font-semibold">
                            {value}
                        </p>
                    </div>
                ))}
            </div>
            {editing && (
                <div className="mb-5">
                    <Panel
                        title={
                            editing === 'new'
                                ? 'Nouvelle entreprise'
                                : editing.name
                        }
                        action={
                            <Action
                                tone="ghost"
                                type="button"
                                onClick={() => setEditing(null)}
                            >
                                Fermer
                            </Action>
                        }
                    >
                        {editing === 'new' ? (
                            <RecordForm
                                fields={newFields}
                                values={blank(newFields)}
                                url="/platform/tenants"
                                method="post"
                                submit="Créer"
                                transform={(d) => ({
                                    ...d,
                                    plan_id: d.plan_id || null,
                                })}
                                onDone={() => setEditing(null)}
                            />
                        ) : (
                            <TenantForm
                                key={editing.id}
                                tenant={editing}
                                plans={plans}
                                onDone={() => setEditing(null)}
                            />
                        )}
                    </Panel>
                </div>
            )}
            {assisting && (
                <Support
                    key={assisting.id}
                    company={assisting}
                    onClose={() => setAssisting(null)}
                />
            )}
            <Table
                rows={tenants}
                columns={[
                    {
                        label: 'Entreprise',
                        render: (t) => (
                            <>
                                {t.name}
                                <span className="block text-[13px] font-normal text-muted-foreground">
                                    {t.slug}
                                </span>
                            </>
                        ),
                    },
                    {
                        label: 'Formule',
                        render: (t) =>
                            plans.find((p) => p.id === t.plan_id)?.name ??
                            'Aucune',
                    },
                    { label: 'État', render: state },
                    { label: 'Utilisateurs', render: (t) => t.users },
                    {
                        label: 'Dossiers sur 30 jours',
                        render: (t) => t.tickets_30_days,
                    },
                    { label: 'Stockage (Mo)', render: (t) => t.storage_mb },
                ]}
                actions={(t) => (
                    <span className="flex gap-3">
                        <button
                            type="button"
                            className="text-[13px] underline"
                            onClick={() => setEditing(t)}
                        >
                            Modifier
                        </button>
                        <button
                            type="button"
                            className="text-[13px] underline"
                            onClick={() => setAssisting(t)}
                        >
                            Assistance
                        </button>
                    </span>
                )}
            />
            {reviews.length > 0 && (
                <>
                    <h2 className="mt-8 mb-1 text-[22px] font-semibold">
                        Paiements à contrôler
                    </h2>
                    <p className="mb-3 text-[13px] text-muted-foreground">
                        Argent reçu sur DexPay sans pouvoir solder la facture :
                        montant différent ou facture déjà payée. Remboursez ou
                        reportez, puis marquez comme traité.
                    </p>
                    <Table
                        rows={reviews}
                        empty=""
                        columns={[
                            {
                                label: 'Référence DexPay',
                                render: (r) => r.reference,
                            },
                            {
                                label: 'Entreprise',
                                render: (r) => tenantName(r.invoice.tenant_id),
                            },
                            { label: 'Montant', render: (r) => xof(r.amount) },
                        ]}
                        actions={(r) => (
                            <button
                                type="button"
                                className="text-[13px] underline"
                                onClick={() =>
                                    router.post(
                                        `/platform/checkouts/${r.id}/resolve`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Traité
                            </button>
                        )}
                    />
                </>
            )}
            <h2 className="mt-8 mb-3 text-[22px] font-semibold">
                Factures à régler
            </h2>
            <Table
                rows={invoices}
                empty="Aucune facture en attente."
                columns={[
                    { label: 'Facture', render: (i) => i.reference },
                    {
                        label: 'Entreprise',
                        render: (i) => tenantName(i.tenant_id),
                    },
                    {
                        label: 'Période',
                        render: (i) =>
                            `${day(i.period_start)} au ${day(i.period_end)}`,
                    },
                    { label: 'Montant', render: (i) => xof(i.amount) },
                ]}
                actions={(i) => (
                    <select
                        aria-label={`Enregistrer le règlement de ${i.reference}`}
                        className="rounded-lg border bg-card px-2 py-1.5 text-[13px]"
                        value=""
                        onChange={(e) => {
                            const method = e.target.value;

                            if (
                                method &&
                                window.confirm(
                                    `Marquer ${i.reference} comme payée ?`,
                                )
                            ) {
                                const reference =
                                    method === 'especes'
                                        ? null
                                        : window.prompt(
                                              'Référence de la transaction',
                                          );
                                router.post(
                                    `/platform/invoices/${i.id}/payment`,
                                    { method, external_reference: reference },
                                    { preserveScroll: true },
                                );
                            }
                        }}
                    >
                        <option value="">Marquer payée…</option>
                        <option value="especes">Espèces</option>
                        <option value="wave">Wave</option>
                        <option value="orange_money">Orange Money</option>
                        <option value="virement">Virement</option>
                    </select>
                )}
            />
            <h2 className="mt-8 mb-3 text-[22px] font-semibold">Formules</h2>
            <div className="stagger flex flex-wrap gap-4">
                {plans.map((p) => (
                    <div key={p.id} className="flex-[1_1_300px]">
                        <Panel title={p.name}>
                            <PlanForm plan={p} />
                        </Panel>
                    </div>
                ))}
            </div>
        </>
    );
}
