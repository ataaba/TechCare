import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Crud, { fill } from '@/components/crud';
import type { FieldSpec } from '@/components/crud';
import CsvImport from '@/components/csv-import';
import { control } from '@/components/field';
import Pagination from '@/components/pagination';
import type { Paginated } from '@/components/pagination';
import { xof } from '@/lib/format';

type Item = {
    id: string;
    type: string;
    name: string;
    reference: string | null;
    unit_price: number;
    is_active: boolean;
    stock_tracked: boolean;
    serialized: boolean;
    warranty_days: number | null;
    min_stock_milli: number;
    purchase_price?: number | null;
};

const fields: FieldSpec[] = [
    {
        name: 'type',
        label: 'Type',
        type: 'select',
        initial: 'service',
        options: [
            { value: 'service', label: 'Prestation' },
            { value: 'part', label: 'Pièce' },
        ],
    },
    { name: 'name', label: 'Désignation' },
    { name: 'reference', label: 'Référence' },
    { name: 'unit_price', label: 'Prix de vente (F)', type: 'number' },
    { name: 'warranty_days', label: 'Garantie (jours)', type: 'number' },
    { name: 'purchase_price', label: 'Prix d’achat (F)', type: 'number' },
    { name: 'min_stock', label: 'Seuil d’alerte', type: 'number' },
    { name: 'stock_tracked', label: 'Suivi en stock', type: 'checkbox' },
    { name: 'serialized', label: 'Numéros de série', type: 'checkbox' },
    { name: 'is_active', label: 'Actif', type: 'checkbox', initial: true },
];

export default function Items({ items }: { items: Paginated<Item> }) {
    const permissions = usePage().props.auth.permissions;
    const canEdit = permissions.includes('settings.manage');
    const [search, setSearch] = useState('');

    return (
        <>
            <Head title="Catalogue" />
            <Crud
                title="Catalogue"
                description={`${items.total} article(s)`}
                rows={items.data}
                columns={[
                    { label: 'Désignation', render: (i) => i.name },
                    { label: 'Référence', render: (i) => i.reference },
                    {
                        label: 'Type',
                        render: (i) =>
                            i.type === 'part'
                                ? i.stock_tracked
                                    ? 'Pièce suivie'
                                    : 'Pièce'
                                : 'Prestation',
                    },
                    { label: 'Prix', render: (i) => xof(i.unit_price) },
                    {
                        label: 'État',
                        render: (i) => (i.is_active ? 'Actif' : 'Désactivé'),
                    },
                ]}
                fields={fields}
                values={(i) =>
                    fill(fields, {
                        ...i,
                        min_stock: i.min_stock_milli
                            ? i.min_stock_milli / 1000
                            : '',
                    })
                }
                transform={({ min_stock, ...data }) => ({
                    ...data,
                    reference: data.reference || null,
                    warranty_days: data.warranty_days || null,
                    purchase_price: data.purchase_price || null,
                    min_stock_milli: Math.round(Number(min_stock || 0) * 1000),
                })}
                url="/catalog/items"
                addLabel="Ajouter un article"
                canEdit={canEdit}
            >
                <form
                    className="mb-4 max-w-sm"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get('/catalog/items', search ? { search } : {}, {
                            preserveState: true,
                        });
                    }}
                >
                    <input
                        type="search"
                        aria-label="Rechercher un article"
                        placeholder="Désignation ou référence"
                        className={control}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </form>
            </Crud>
            <Pagination page={items} />
            {canEdit && (
                <CsvImport
                    url="/catalog/items/import"
                    template="/catalog/items/import/template"
                />
            )}
        </>
    );
}
