import { Head, router } from '@inertiajs/react';
import { RecordForm, Table } from '@/components/crud';
import { Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { dateTime } from '@/lib/format';

type Grant = {
    id: string;
    reason: string;
    created_at: string;
    expires_at: string;
    revoked_at: string | null;
};

export default function SupportAccess({ grants }: { grants: Grant[] }) {
    const active = (g: Grant) =>
        !g.revoked_at && new Date(g.expires_at) > new Date();

    return (
        <>
            <Head title="Accès support" />
            <PageHeader
                title="Accès support"
                description="Vous décidez quand le support peut lire vos dossiers, en lecture seule."
            />
            <div className="mb-5">
                <Panel title="Autoriser un accès">
                    <RecordForm
                        fields={[
                            { name: 'reason', label: 'Motif' },
                            {
                                name: 'hours',
                                label: 'Durée en heures (72 au plus)',
                                type: 'number',
                                initial: '24',
                            },
                        ]}
                        values={{ reason: '', hours: '24' }}
                        url="/support-access"
                        method="post"
                        submit="Autoriser"
                        onDone={() => undefined}
                    />
                </Panel>
            </div>
            <Table
                rows={grants}
                empty="Le support n’a jamais eu accès."
                columns={[
                    { label: 'Motif', render: (g) => g.reason },
                    {
                        label: 'Ouvert le',
                        render: (g) => dateTime(g.created_at),
                    },
                    {
                        label: 'Expire le',
                        render: (g) => dateTime(g.expires_at),
                    },
                    {
                        label: 'État',
                        render: (g) =>
                            active(g)
                                ? 'En cours'
                                : g.revoked_at
                                  ? 'Retiré'
                                  : 'Terminé',
                    },
                ]}
                actions={(g) =>
                    active(g) && (
                        <button
                            type="button"
                            className="text-[13px] underline"
                            onClick={() =>
                                router.delete(`/support-access/${g.id}`, {
                                    preserveScroll: true,
                                })
                            }
                        >
                            Retirer
                        </button>
                    )
                }
            />
        </>
    );
}
