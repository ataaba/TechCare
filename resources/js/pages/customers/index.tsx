import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { blank, RecordForm, Table } from '@/components/crud';
import CsvImport from '@/components/csv-import';
import { Action, control, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import Pagination from '@/components/pagination';
import type { Paginated } from '@/components/pagination';
import { customerFields } from '@/features/customers/fields';

type Customer = {
    id: string;
    name: string;
    type: string;
    phone: string;
    email: string;
};

export default function Customers({
    customers,
}: {
    customers: Paginated<Customer>;
}) {
    const canImport =
        usePage().props.auth.permissions.includes('settings.manage');
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState('');

    return (
        <>
            <Head title="Clients" />
            <PageHeader
                title="Clients"
                description={`${customers.total} client(s)`}
            >
                <Action type="button" onClick={() => setCreating(true)}>
                    Ajouter un client
                </Action>
            </PageHeader>
            {creating && (
                <div className="mb-5">
                    <Panel
                        title="Nouveau client"
                        action={
                            <Action
                                tone="ghost"
                                type="button"
                                onClick={() => setCreating(false)}
                            >
                                Fermer
                            </Action>
                        }
                    >
                        <RecordForm
                            fields={customerFields}
                            values={blank(customerFields)}
                            url="/customers"
                            method="post"
                            submit="Créer le client"
                            onDone={() => setCreating(false)}
                        />
                    </Panel>
                </div>
            )}
            <form
                className="mb-4 max-w-sm"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get('/customers', search ? { search } : {}, {
                        preserveState: true,
                    });
                }}
            >
                <input
                    type="search"
                    aria-label="Rechercher un client"
                    placeholder="Nom, e-mail ou téléphone"
                    className={control}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            </form>
            <Table
                rows={customers.data}
                columns={[
                    {
                        label: 'Nom',
                        render: (c) => (
                            <Link
                                href={`/customers/${c.id}`}
                                className="underline"
                            >
                                {c.name}
                            </Link>
                        ),
                    },
                    {
                        label: 'Type',
                        render: (c) =>
                            c.type === 'company' ? 'Entreprise' : 'Particulier',
                    },
                    { label: 'Téléphone', render: (c) => c.phone },
                    { label: 'E-mail', render: (c) => c.email },
                ]}
            />
            <Pagination page={customers} />
            {canImport && (
                <CsvImport
                    url="/customers/import"
                    template="/customers/import/template"
                />
            )}
        </>
    );
}
