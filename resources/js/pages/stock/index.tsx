import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { RecordForm, Table } from '@/components/crud';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { dateTime } from '@/lib/format';

type Named = { id: string; name: string };
type Item = {
    id: string;
    name: string;
    reference: string | null;
    serialized: boolean;
    min_stock_milli: number;
};
type Level = {
    location_id: string;
    catalog_item_id: string;
    quantity_milli: number;
    reserved_milli: number;
    available_milli: number;
};
type Movement = {
    id: string;
    kind: string;
    quantity_milli: number;
    location_id: string;
    catalog_item_id: string;
    reason: string | null;
    serial: string | null;
    created_at: string;
};
type Props = {
    locations: (Named & { is_active: boolean })[];
    agencies: Named[];
    suppliers: Named[];
    items: Item[];
    levels: Level[];
    alerts: string[];
    movements: Movement[];
};

const operations = {
    entries: 'Entrée',
    exits: 'Sortie',
    counts: 'Inventaire',
    transfers: 'Transfert',
};
const kinds: Record<string, string> = {
    entry: 'Entrée',
    exit: 'Sortie',
    count: 'Inventaire',
    transfer_in: 'Transfert reçu',
    transfer_out: 'Transfert envoyé',
    consumption: 'Utilisée en atelier',
    return: 'Retour',
};
const q = (milli: number) => (milli / 1000).toLocaleString('fr-FR');

function Operation({
    locations,
    items,
    suppliers,
}: Pick<Props, 'locations' | 'items' | 'suppliers'>) {
    const [type, setType] = useState<keyof typeof operations>('entries');
    const form = useForm({
        location_id: locations[0]?.id ?? '',
        catalog_item_id: '',
        quantity: '1',
        to_location_id: '',
        supplier_id: '',
        unit_cost: '',
        serial: '',
        reason: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const item = items.find((i) => i.id === form.data.catalog_item_id);
    const input = (
        key: keyof typeof form.data,
        label: string,
        props: React.InputHTMLAttributes<HTMLInputElement> = {},
        error: string = key,
    ) => (
        <Field label={label} error={errors[error]} className="flex-[1_1_180px]">
            <input
                className={control}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
                {...props}
            />
        </Field>
    );
    const select = (
        key: keyof typeof form.data,
        label: string,
        options: Named[],
        empty = 'Choisir',
    ) => (
        <Field label={label} error={errors[key]} className="flex-[1_1_220px]">
            <select
                className={control}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            >
                <option value="">{empty}</option>
                {options.map((o) => (
                    <option key={o.id} value={o.id}>
                        {o.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <Panel
            title="Mouvement de stock"
            action={
                <div className="flex flex-wrap gap-1">
                    {Object.entries(operations).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={type === key}
                            className={`rounded-full px-3 py-1.5 text-[13px] transition-colors ${type === key ? 'bg-ebony-700 text-white' : 'bg-muted'}`}
                            onClick={() => {
                                setType(key as keyof typeof operations);
                                form.clearErrors();
                            }}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            }
        >
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform(
                        ({ quantity, ...d }) =>
                            ({
                                location_id: d.location_id,
                                catalog_item_id: d.catalog_item_id,
                                ...(type === 'counts'
                                    ? {
                                          counted_milli: Math.round(
                                              Number(quantity) * 1000,
                                          ),
                                      }
                                    : {
                                          quantity_milli: Math.round(
                                              Number(quantity) * 1000,
                                          ),
                                          serial: d.serial || null,
                                      }),
                                ...(type === 'transfers'
                                    ? { to_location_id: d.to_location_id }
                                    : { reason: d.reason || null }),
                                ...(type === 'entries'
                                    ? {
                                          supplier_id: d.supplier_id || null,
                                          unit_cost: d.unit_cost || null,
                                      }
                                    : {}),
                            }) as never,
                    );
                    form.post(`/stock/${type}`, {
                        preserveScroll: true,
                        onSuccess: () =>
                            form.reset(
                                'quantity',
                                'serial',
                                'reason',
                                'unit_cost',
                            ),
                    });
                }}
            >
                {select(
                    'location_id',
                    type === 'transfers' ? 'Depuis' : 'Emplacement',
                    locations,
                )}
                {select('catalog_item_id', 'Pièce', items)}
                {type === 'transfers' &&
                    select('to_location_id', 'Vers', locations)}
                {input(
                    'quantity',
                    type === 'counts' ? 'Quantité comptée' : 'Quantité',
                    { type: 'number', step: '0.001', min: 0, required: true },
                    type === 'counts' ? 'counted_milli' : 'quantity_milli',
                )}
                {item?.serialized &&
                    type !== 'counts' &&
                    input('serial', 'Numéro de série')}
                {type === 'entries' &&
                    select(
                        'supplier_id',
                        'Fournisseur',
                        suppliers,
                        'Non précisé',
                    )}
                {type === 'entries' &&
                    input('unit_cost', 'Prix d’achat unitaire (F)', {
                        type: 'number',
                        min: 0,
                    })}
                {type !== 'transfers' &&
                    input('reason', type === 'entries' ? 'Note' : 'Motif', {
                        required: type !== 'entries',
                    })}
                <Action disabled={form.processing}>Enregistrer</Action>
            </form>
        </Panel>
    );
}

export default function Stock({
    locations,
    agencies,
    suppliers,
    items,
    levels,
    alerts,
    movements,
}: Props) {
    const permissions = usePage().props.auth.permissions;
    const manages = permissions.includes('stock.manage');
    const [adding, setAdding] = useState(false);
    const itemName = (id: string) => items.find((i) => i.id === id)?.name ?? '';
    const locationName = (id: string) =>
        locations.find((l) => l.id === id)?.name ?? '';
    const active = locations.filter((l) => l.is_active);

    return (
        <>
            <Head title="Stock" />
            <PageHeader
                title="Stock"
                description="Ce qui est en rayon, réservé et à recommander."
            >
                <div className="flex flex-wrap gap-2">
                    {manages && (
                        <Link
                            href="/suppliers"
                            className="rounded-full border border-input bg-card px-5 py-2.5"
                        >
                            Fournisseurs
                        </Link>
                    )}
                    {permissions.includes('settings.manage') && (
                        <Action
                            type="button"
                            onClick={() => setAdding(!adding)}
                        >
                            Ajouter un emplacement
                        </Action>
                    )}
                </div>
            </PageHeader>
            {adding && (
                <div className="mb-5">
                    <Panel title="Nouvel emplacement">
                        <RecordForm
                            fields={[
                                {
                                    name: 'agency_id',
                                    label: 'Agence',
                                    type: 'select',
                                    options: agencies.map((a) => ({
                                        value: a.id,
                                        label: a.name,
                                    })),
                                },
                                { name: 'name', label: 'Nom' },
                            ]}
                            values={{ agency_id: '', name: '' }}
                            url="/stock/locations"
                            method="post"
                            submit="Ajouter"
                            transform={(d) => ({ ...d, is_active: true })}
                            onDone={() => setAdding(false)}
                        />
                    </Panel>
                </div>
            )}
            {alerts.length > 0 && (
                <p className="panel enter mb-5 border-amber">
                    <strong>À recommander :</strong>{' '}
                    {alerts.map(itemName).join(', ')}
                </p>
            )}
            {items.length === 0 && (
                <p className="panel mb-5 text-muted-foreground">
                    Aucune pièce suivie. Cochez « Suivi en stock » sur une pièce
                    du catalogue.
                </p>
            )}
            {manages && active.length > 0 && items.length > 0 && (
                <div className="mb-5">
                    <Operation
                        locations={active}
                        items={items}
                        suppliers={suppliers}
                    />
                </div>
            )}
            <Table
                rows={levels.map((l) => ({
                    ...l,
                    id: `${l.location_id}${l.catalog_item_id}`,
                }))}
                empty={
                    locations.length === 0
                        ? 'Créez d’abord un emplacement.'
                        : 'Aucune quantité en stock.'
                }
                columns={[
                    {
                        label: 'Pièce',
                        render: (l) => itemName(l.catalog_item_id),
                    },
                    {
                        label: 'Emplacement',
                        render: (l) => locationName(l.location_id),
                    },
                    { label: 'En rayon', render: (l) => q(l.quantity_milli) },
                    { label: 'Réservé', render: (l) => q(l.reserved_milli) },
                    {
                        label: 'Disponible',
                        render: (l) => <strong>{q(l.available_milli)}</strong>,
                    },
                ]}
            />
            <h2 className="mt-8 mb-3 text-[22px] font-semibold">
                Derniers mouvements
            </h2>
            <Table
                rows={movements}
                empty="Aucun mouvement."
                columns={[
                    { label: 'Date', render: (m) => dateTime(m.created_at) },
                    { label: 'Type', render: (m) => kinds[m.kind] ?? m.kind },
                    {
                        label: 'Pièce',
                        render: (m) => itemName(m.catalog_item_id),
                    },
                    {
                        label: 'Emplacement',
                        render: (m) => locationName(m.location_id),
                    },
                    { label: 'Quantité', render: (m) => q(m.quantity_milli) },
                    {
                        label: 'Motif',
                        render: (m) =>
                            [m.reason, m.serial].filter(Boolean).join(', '),
                    },
                ]}
            />
        </>
    );
}
