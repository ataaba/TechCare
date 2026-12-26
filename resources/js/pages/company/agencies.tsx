import { Head } from '@inertiajs/react';
import Crud from '@/components/crud';

type Agency = {
    id: string;
    name: string;
    code: string;
    phone: string | null;
    address: string | null;
    is_active: boolean;
};

export default function Agencies({ agencies }: { agencies: Agency[] }) {
    return (
        <>
            <Head title="Agences" />
            <Crud
                title="Agences"
                description="Vos lieux de travail."
                rows={agencies}
                columns={[
                    { label: 'Nom', render: (a) => a.name },
                    { label: 'Code', render: (a) => a.code },
                    { label: 'Téléphone', render: (a) => a.phone },
                    { label: 'Adresse', render: (a) => a.address },
                    {
                        label: 'État',
                        render: (a) => (a.is_active ? 'Active' : 'Désactivée'),
                    },
                ]}
                fields={[
                    { name: 'name', label: 'Nom' },
                    { name: 'code', label: 'Code' },
                    { name: 'phone', label: 'Téléphone', type: 'tel' },
                    { name: 'address', label: 'Adresse' },
                ]}
                editFields={[
                    { name: 'is_active', label: 'Active', type: 'checkbox' },
                ]}
                url="/agencies"
                addLabel="Ajouter une agence"
                canEdit
            />
        </>
    );
}
