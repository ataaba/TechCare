import { Head, usePage } from '@inertiajs/react';
import Crud, { fill } from '@/components/crud';
import type { FieldSpec } from '@/components/crud';

type Tax = {
    id: string;
    name: string;
    rate_bps: number;
    is_default: boolean;
    is_active: boolean;
};

const fields: FieldSpec[] = [
    { name: 'name', label: 'Nom' },
    { name: 'rate', label: 'Taux (%)', type: 'number' },
    { name: 'is_default', label: 'Proposée par défaut', type: 'checkbox' },
    { name: 'is_active', label: 'Active', type: 'checkbox', initial: true },
];

export default function Taxes({ taxes }: { taxes: Tax[] }) {
    const canEdit =
        usePage().props.auth.permissions.includes('settings.manage');

    return (
        <>
            <Head title="Taxes" />
            <Crud
                title="Taxes"
                description="Appliquées aux devis et aux factures."
                rows={taxes}
                columns={[
                    { label: 'Nom', render: (t) => t.name },
                    { label: 'Taux', render: (t) => `${t.rate_bps / 100} %` },
                    {
                        label: 'Par défaut',
                        render: (t) => (t.is_default ? 'Oui' : ''),
                    },
                    {
                        label: 'État',
                        render: (t) => (t.is_active ? 'Active' : 'Désactivée'),
                    },
                ]}
                fields={fields}
                values={(t) => fill(fields, { ...t, rate: t.rate_bps / 100 })}
                transform={({ rate, ...data }) => ({
                    ...data,
                    rate_bps: Math.round(Number(rate) * 100),
                })}
                url="/catalog/taxes"
                addLabel="Ajouter une taxe"
                canEdit={canEdit}
            />
        </>
    );
}
