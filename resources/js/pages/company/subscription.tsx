import { Head, router } from '@inertiajs/react';
import { Table } from '@/components/crud';
import { Action, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { day, xof } from '@/lib/format';

type Plan = {
    id: string;
    code: string;
    name: string;
    monthly_price: number;
    max_users: number;
    max_agencies: number;
};
type Props = {
    plan: Plan | null;
    subscription: {
        trial_ends_at: string | null;
        paid_until: string | null;
        suspended_at: string | null;
    };
    usage: { users: number; agencies: number; storage_mb: number };
    plans: Plan[];
    onlinePayment: boolean;
    invoices: {
        id: string;
        reference: string;
        amount: number;
        period_start: string;
        period_end: string;
        status: string;
    }[];
};

export default function Subscription({
    plan,
    subscription,
    usage,
    plans,
    invoices,
    onlinePayment,
}: Props) {
    const state = subscription.suspended_at
        ? 'Suspendu : consultation et export seulement.'
        : subscription.paid_until
          ? `Payé jusqu’au ${day(subscription.paid_until)}.`
          : subscription.trial_ends_at
            ? `Essai jusqu’au ${day(subscription.trial_ends_at)}.`
            : '';

    return (
        <>
            <Head title="Abonnement" />
            <PageHeader
                title="Abonnement"
                description={
                    plan
                        ? `Formule ${plan.name}. ${state}`
                        : 'Aucun abonnement : aucune limite appliquée.'
                }
            />
            <div className="stagger mb-5 flex flex-wrap gap-5">
                {[
                    ['Utilisateurs', usage.users, plan?.max_users],
                    ['Agences', usage.agencies, plan?.max_agencies],
                    ['Stockage (Mo)', usage.storage_mb, undefined],
                ].map(([label, used, max]) => (
                    <div key={String(label)} className="panel flex-[1_1_220px]">
                        <p className="text-[13px] text-muted-foreground">
                            {label}
                        </p>
                        <p className="font-display text-[40px] font-semibold">
                            {used}
                            {max ? ` sur ${max}` : ''}
                        </p>
                        {max && (
                            <div className="h-2 rounded-full bg-muted">
                                <div
                                    className="grow-x h-full rounded-full bg-amber"
                                    style={{
                                        width: `${Math.min(100, (Number(used) / Number(max)) * 100)}%`,
                                    }}
                                />
                            </div>
                        )}
                    </div>
                ))}
            </div>
            {plan && (
                <Panel title="Changer de formule">
                    <div className="flex flex-wrap gap-2">
                        {plans.map((p) => (
                            <Action
                                key={p.id}
                                type="button"
                                tone={p.id === plan.id ? 'primary' : 'ghost'}
                                disabled={p.id === plan.id}
                                onClick={() =>
                                    router.post(
                                        '/subscription',
                                        { plan: p.code },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {p.name}, {xof(p.monthly_price)} par mois
                            </Action>
                        ))}
                    </div>
                </Panel>
            )}
            <div className="mt-5">
                <Table
                    rows={invoices}
                    empty="Aucune facture d’abonnement."
                    columns={[
                        { label: 'Facture', render: (i) => i.reference },
                        {
                            label: 'Période',
                            render: (i) =>
                                `${day(i.period_start)} au ${day(i.period_end)}`,
                        },
                        { label: 'Montant', render: (i) => xof(i.amount) },
                        {
                            label: 'État',
                            render: (i) =>
                                i.status === 'paid'
                                    ? 'Payée'
                                    : i.status === 'due'
                                      ? 'À régler'
                                      : 'Annulée',
                        },
                        ...(onlinePayment
                            ? [
                                  {
                                      label: '',
                                      render: (i: Props['invoices'][number]) =>
                                          i.status === 'due' && (
                                              <Action
                                                  type="button"
                                                  onClick={() =>
                                                      router.post(
                                                          `/subscription/invoices/${i.id}/checkout`,
                                                          {},
                                                          {
                                                              preserveScroll: true,
                                                          },
                                                      )
                                                  }
                                              >
                                                  Payer en ligne
                                              </Action>
                                          ),
                                  },
                              ]
                            : []),
                    ]}
                />
            </div>
        </>
    );
}
