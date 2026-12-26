import { Head, usePage } from '@inertiajs/react';
import Crud from '@/components/crud';

type Category = { id: string; name: string; is_active: boolean };

export default function Categories({ categories }: { categories: Category[] }) {
    const canEdit =
        usePage().props.auth.permissions.includes('settings.manage');

    return (
        <>
            <Head title="Catégories" />
            <Crud
                title="Catégories"
                description="Les types d’intervention proposés à la demande."
                rows={categories}
                columns={[
                    { label: 'Nom', render: (c) => c.name },
                    {
                        label: 'État',
                        render: (c) => (c.is_active ? 'Active' : 'Désactivée'),
                    },
                ]}
                fields={[{ name: 'name', label: 'Nom' }]}
                editFields={[
                    { name: 'is_active', label: 'Active', type: 'checkbox' },
                ]}
                url="/catalog/categories"
                addLabel="Ajouter une catégorie"
                canEdit={canEdit}
            />
        </>
    );
}
