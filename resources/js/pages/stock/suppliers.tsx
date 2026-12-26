import { Head } from '@inertiajs/react';
import Crud from '@/components/crud';

type Supplier = {
    id: string;
    name: string;
    phone: string | null;
    email: string | null;
    notes: string | null;
    is_active: boolean;
};

export default function Suppliers({ suppliers }: { suppliers: Supplier[] }) {
    return (
        <>
            <Head title="Fournisseurs" />
            <Crud
                title="Fournisseurs"
                rows={suppliers}
                columns={[
                    { label: 'Nom', render: (s) => s.name },
                    { label: 'Téléphone', render: (s) => s.phone },
                    { label: 'E-mail', render: (s) => s.email },
                    {
                        label: 'État',
                        render: (s) => (s.is_active ? 'Actif' : 'Désactivé'),
                    },
                ]}
                fields={[
                    { name: 'name', label: 'Nom' },
                    { name: 'phone', label: 'Téléphone', type: 'tel' },
                    { name: 'email', label: 'E-mail', type: 'email' },
                    { name: 'notes', label: 'Notes' },
                    {
                        name: 'is_active',
                        label: 'Actif',
                        type: 'checkbox',
                        initial: true,
                    },
                ]}
                url="/suppliers"
                addLabel="Ajouter un fournisseur"
                canEdit
            />
        </>
    );
}
