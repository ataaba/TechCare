import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Table } from '@/components/crud';
import { Action, control, Field } from '@/components/field';
import PageHeader from '@/components/page-header';
import Pagination from '@/components/pagination';
import type { Paginated } from '@/components/pagination';
import { xof } from '@/lib/format';

type Commission = {
    id: string;
    user_id: string;
    month: string;
    base: number;
    rate_bps: number;
    amount: number;
    status: string;
};

const states: Record<string, string> = {
    draft: 'À valider',
    validated: 'Validée',
    paid: 'Payée',
};

export default function Commissions({
    commissions,
    people,
}: {
    commissions: Paginated<Commission>;
    people: Record<string, string>;
}) {
    const validates = usePage().props.auth.permissions.includes(
        'commissions.validate',
    );
    const form = useForm({ month: new Date().toISOString().slice(0, 7) });
    const advance = (id: string, status: string) =>
        router.post(
            `/commissions/${id}/status`,
            { status },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Commissions" />
            <PageHeader
                title="Commissions"
                description="Calculées sur ce qui a été encaissé dans le mois."
            />
            {validates && (
                <form
                    className="mb-5 flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/commissions', { preserveScroll: true });
                    }}
                >
                    <Field label="Mois" error={form.errors.month}>
                        <input
                            type="month"
                            className={control}
                            value={form.data.month}
                            onChange={(e) =>
                                form.setData('month', e.target.value)
                            }
                        />
                    </Field>
                    <Action disabled={form.processing}>Calculer</Action>
                </form>
            )}
            <Table
                rows={commissions.data}
                empty="Aucune commission calculée."
                columns={[
                    { label: 'Mois', render: (c) => c.month.slice(0, 7) },
                    { label: 'Personne', render: (c) => people[c.user_id] },
                    { label: 'Base', render: (c) => xof(c.base) },
                    { label: 'Taux', render: (c) => `${c.rate_bps / 100} %` },
                    { label: 'Commission', render: (c) => xof(c.amount) },
                    {
                        label: 'État',
                        render: (c) => states[c.status] ?? c.status,
                    },
                ]}
                actions={
                    validates
                        ? (c) =>
                              c.status !== 'paid' && (
                                  <button
                                      type="button"
                                      className="text-[13px] underline"
                                      onClick={() =>
                                          advance(
                                              c.id,
                                              c.status === 'draft'
                                                  ? 'validated'
                                                  : 'paid',
                                          )
                                      }
                                  >
                                      {c.status === 'draft'
                                          ? 'Valider'
                                          : 'Marquer payée'}
                                  </button>
                              )
                        : undefined
                }
            />
            <Pagination page={commissions} />
        </>
    );
}
