import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Table } from '@/components/crud';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import Pagination from '@/components/pagination';
import type { Paginated } from '@/components/pagination';
import { day, xof } from '@/lib/format';

type Named = { id: string; name: string; type?: string; email?: string | null };
type Contract = {
    id: string;
    reference: string;
    customer_id: string;
    starts_on: string;
    ends_on: string;
    price: number;
    status: string;
    billing_every_months: number | null;
};
type Props = {
    contracts: Paginated<Contract>;
    customers: Named[];
    agencies: Named[];
    categories: Named[];
};

const numbers = [
    ['duration_months', 'Durée (mois)'],
    ['price', 'Prix du contrat (F HT)'],
    ['visit_every_months', 'Visite tous les (mois)'],
    ['billing_every_months', 'Facturé tous les (mois)'],
    ['sla_hours', 'Délai d’intervention (heures)'],
    ['max_interventions', 'Interventions au plus'],
] as const;

function ContractForm({
    customers,
    agencies,
    categories,
    onDone,
}: Omit<Props, 'contracts'> & { onDone: () => void }) {
    const form = useForm({
        customer_id: '',
        agency_id: agencies[0]?.id ?? '',
        category_id: '',
        starts_on: new Date().toISOString().slice(0, 10),
        duration_months: '12',
        price: '',
        visit_every_months: '',
        billing_every_months: '',
        sla_hours: '',
        max_interventions: '',
        auto_renew: false,
        coverage: '',
        exclusions: '',
        sites: [] as { name: string; address: string }[],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const select = (
        key: 'customer_id' | 'agency_id' | 'category_id',
        label: string,
        options: Named[],
    ) => (
        <Field label={label} error={errors[key]} className="flex-[1_1_220px]">
            <select
                className={control}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            >
                <option value="">Choisir</option>
                {options.map((o) => (
                    <option key={o.id} value={o.id}>
                        {o.name}
                    </option>
                ))}
            </select>
        </Field>
    );
    const site = (i: number, key: 'name' | 'address', value: string) =>
        form.setData(
            'sites',
            form.data.sites.map((s, n) =>
                n === i ? { ...s, [key]: value } : s,
            ),
        );

    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform(
                    (d) =>
                        Object.fromEntries(
                            Object.entries(d).map(([k, v]) => [
                                k,
                                v === '' ? null : v,
                            ]),
                        ) as never,
                );
                form.post('/contracts', {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
        >
            {select(
                'customer_id',
                'Client (entreprise avec e-mail)',
                customers.filter((c) => c.type === 'company' && c.email),
            )}
            {select('agency_id', 'Agence', agencies)}
            {select('category_id', 'Catégorie', categories)}
            <Field
                label="Début"
                error={errors.starts_on}
                className="flex-[1_1_180px]"
            >
                <input
                    type="date"
                    className={control}
                    value={form.data.starts_on}
                    onChange={(e) => form.setData('starts_on', e.target.value)}
                />
            </Field>
            {numbers.map(([key, label]) => (
                <Field
                    key={key}
                    label={label}
                    error={errors[key]}
                    className="flex-[1_1_180px]"
                >
                    <input
                        type="number"
                        min={0}
                        className={control}
                        value={form.data[key]}
                        onChange={(e) => form.setData(key, e.target.value)}
                    />
                </Field>
            ))}
            <Field
                label="Ce qui est couvert"
                error={errors.coverage}
                className="w-full"
            >
                <textarea
                    rows={2}
                    className={control}
                    value={form.data.coverage}
                    onChange={(e) => form.setData('coverage', e.target.value)}
                />
            </Field>
            <Field
                label="Ce qui est exclu"
                error={errors.exclusions}
                className="w-full"
            >
                <textarea
                    rows={2}
                    className={control}
                    value={form.data.exclusions}
                    onChange={(e) => form.setData('exclusions', e.target.value)}
                />
            </Field>
            {form.data.sites.map((s, i) => (
                <div key={i} className="enter flex w-full flex-wrap gap-3">
                    <Field
                        label="Nom du site"
                        error={errors[`sites.${i}.name`]}
                        className="flex-[1_1_200px]"
                    >
                        <input
                            className={control}
                            value={s.name}
                            onChange={(e) => site(i, 'name', e.target.value)}
                        />
                    </Field>
                    <Field
                        label="Adresse"
                        error={errors[`sites.${i}.address`]}
                        className="flex-[2_1_260px]"
                    >
                        <input
                            className={control}
                            value={s.address}
                            onChange={(e) => site(i, 'address', e.target.value)}
                        />
                    </Field>
                </div>
            ))}
            <label className="flex w-full items-center gap-2">
                <input
                    type="checkbox"
                    className="size-5 accent-ebony-700"
                    checked={form.data.auto_renew}
                    onChange={(e) =>
                        form.setData('auto_renew', e.target.checked)
                    }
                />
                Renouvellement automatique
            </label>
            <Action
                tone="ghost"
                type="button"
                onClick={() =>
                    form.setData('sites', [
                        ...form.data.sites,
                        { name: '', address: '' },
                    ])
                }
            >
                Ajouter un site
            </Action>
            <Action disabled={form.processing}>Créer le contrat</Action>
        </form>
    );
}

export default function Contracts({
    contracts,
    customers,
    agencies,
    categories,
}: Props) {
    const [creating, setCreating] = useState(false);

    return (
        <>
            <Head title="Contrats" />
            <PageHeader
                title="Contrats de maintenance"
                description={`${contracts.total} contrat(s)`}
            >
                <Action type="button" onClick={() => setCreating(!creating)}>
                    Nouveau contrat
                </Action>
            </PageHeader>
            {creating && (
                <div className="mb-5">
                    <Panel title="Nouveau contrat">
                        <ContractForm
                            customers={customers}
                            agencies={agencies}
                            categories={categories}
                            onDone={() => setCreating(false)}
                        />
                    </Panel>
                </div>
            )}
            <Table
                rows={contracts.data}
                empty="Aucun contrat."
                columns={[
                    {
                        label: 'Contrat',
                        render: (c) => (
                            <Link
                                href={`/contracts/${c.id}`}
                                className="underline"
                            >
                                {c.reference}
                            </Link>
                        ),
                    },
                    {
                        label: 'Client',
                        render: (c) =>
                            customers.find((x) => x.id === c.customer_id)?.name,
                    },
                    {
                        label: 'Période',
                        render: (c) =>
                            `${day(c.starts_on)} au ${day(c.ends_on)}`,
                    },
                    { label: 'Prix', render: (c) => xof(c.price) },
                    {
                        label: 'État',
                        render: (c) =>
                            c.status === 'active'
                                ? 'En cours'
                                : c.status === 'terminated'
                                  ? 'Résilié'
                                  : 'Terminé',
                    },
                ]}
            />
            <Pagination page={contracts} />
        </>
    );
}
