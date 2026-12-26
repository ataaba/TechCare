import { Head } from '@inertiajs/react';
import { Table } from '@/components/crud';
import PageHeader from '@/components/page-header';
import Pagination from '@/components/pagination';
import type { Paginated } from '@/components/pagination';
import { dateTime } from '@/lib/format';

type Entry = {
    id: string;
    description: string;
    log_name: string | null;
    subject_type: string | null;
    created_at: string;
    causer: { name: string } | null;
};

const verbs: Record<string, string> = {
    created: 'Création',
    updated: 'Modification',
    deleted: 'Suppression',
    login: 'Connexion',
    logout: 'Déconnexion',
    login_failed: 'Connexion refusée',
    invoices_exported: 'Factures exportées',
    access_updated: 'Droits modifiés',
    api_token_issued: 'Accès mobile ouvert',
    customer_anonymized: 'Client anonymisé',
    customer_data_exported: 'Données client exportées',
    plan_changed: 'Formule changée',
    sessions_revoked: 'Sessions fermées',
    subscription_updated: 'Abonnement modifié',
    support_access: 'Consultation par le support',
};

export default function Audit({ entries }: { entries: Paginated<Entry> }) {
    return (
        <>
            <Head title="Journal" />
            <PageHeader
                title="Journal"
                description="Qui a fait quoi. Il ne peut pas être modifié."
            />
            <Table
                rows={entries.data.map((e) => ({ ...e, id: String(e.id) }))}
                columns={[
                    { label: 'Date', render: (e) => dateTime(e.created_at) },
                    {
                        label: 'Personne',
                        render: (e) => e.causer?.name ?? 'Système ou client',
                    },
                    {
                        label: 'Action',
                        render: (e) => verbs[e.description] ?? e.description,
                    },
                    {
                        label: 'Objet',
                        render: (e) => e.subject_type?.split('\\').pop(),
                    },
                ]}
            />
            <Pagination page={entries} />
        </>
    );
}
