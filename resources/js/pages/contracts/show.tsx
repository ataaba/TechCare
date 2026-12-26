import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { RecordForm } from '@/components/crud';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import TicketWire from '@/components/ticket-wire';
import PaymentForm, { methods } from '@/features/billing/payment-form';
import { dateTime, day, xof } from '@/lib/format';
import { statusLabels } from '@/lib/tickets';
import type { TicketStatus } from '@/lib/tickets';

type Equipment = {
    id: string;
    brand: string | null;
    model: string | null;
    serial_number: string | null;
};
type Contract = {
    id: string;
    reference: string;
    starts_on: string;
    ends_on: string;
    price: number;
    status: string;
    coverage: string | null;
    exclusions: string | null;
    next_visit_on: string | null;
    next_billing_on: string | null;
    sites: { id: string; name: string; address: string }[];
    park: { id: string; equipment_id: string; site_id: string | null }[];
};
type Props = {
    contract: Contract;
    customer: { id: string; name: string };
    equipments: Equipment[];
    tickets: { id: string; reference: string; status: TicketStatus }[];
    invoices: {
        id: string;
        reference: string;
        total: number;
        created_at: string;
    }[];
    payments: {
        id: string;
        reference: string;
        amount: number;
        method: string;
        created_at: string;
    }[];
    balance: { invoiced: number; paid: number; due: number };
};

export default function ContractPage({
    contract,
    customer,
    equipments,
    tickets,
    invoices,
    payments,
    balance,
}: Props) {
    const permissions = usePage().props.auth.permissions;
    const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
    const name = (id: string) => {
        const e = equipments.find((x) => x.id === id);

        return e
            ? [e.brand, e.model, e.serial_number].filter(Boolean).join(' ')
            : '';
    };

    return (
        <>
            <Head title={contract.reference} />
            <Link
                href="/contracts"
                className="mb-2 inline-block text-[13px] underline"
            >
                Tous les contrats
            </Link>
            <PageHeader
                title={contract.reference}
                description={`${customer.name}, du ${day(contract.starts_on)} au ${day(contract.ends_on)}. ${xof(contract.price)}.`}
            >
                {contract.status === 'active' && (
                    <Action
                        tone="ghost"
                        type="button"
                        onClick={() =>
                            window.confirm(
                                'Résilier ce contrat ? Plus aucune visite ni facture ne sera créée.',
                            ) &&
                            router.post(`/contracts/${contract.id}/terminate`)
                        }
                    >
                        Résilier
                    </Action>
                )}
            </PageHeader>
            <div className="flex flex-wrap items-start gap-5">
                <div className="flex flex-[2_1_440px] flex-col gap-5">
                    <Panel title="Couverture">
                        <p className="whitespace-pre-line">
                            {contract.coverage ?? 'Non précisée.'}
                        </p>
                        {contract.exclusions && (
                            <p className="mt-2 whitespace-pre-line text-muted-foreground">
                                Exclu : {contract.exclusions}
                            </p>
                        )}
                        {contract.next_visit_on && (
                            <p className="mt-2">
                                Prochaine visite le{' '}
                                {day(contract.next_visit_on)}.
                            </p>
                        )}
                        {contract.next_billing_on && (
                            <p>
                                Prochaine facture le{' '}
                                {day(contract.next_billing_on)}.
                            </p>
                        )}
                        {contract.sites.map((s) => (
                            <p key={s.id} className="border-t py-2">
                                <strong>{s.name}</strong>, {s.address}
                            </p>
                        ))}
                    </Panel>
                    <Panel title="Parc couvert">
                        {contract.park.map((p) => (
                            <p key={p.id} className="border-b py-2">
                                {name(p.equipment_id)}
                            </p>
                        ))}
                        {equipments.length === 0 ? (
                            <p className="text-muted-foreground">
                                Ajoutez d’abord des appareils sur la{' '}
                                <Link
                                    href={`/customers/${customer.id}`}
                                    className="underline"
                                >
                                    fiche du client
                                </Link>
                                .
                            </p>
                        ) : (
                            <div className="mt-3">
                                <RecordForm
                                    fields={[
                                        {
                                            name: 'equipment_id',
                                            label: 'Appareil',
                                            type: 'select',
                                            options: equipments
                                                .filter(
                                                    (e) =>
                                                        !contract.park.some(
                                                            (p) =>
                                                                p.equipment_id ===
                                                                e.id,
                                                        ),
                                                )
                                                .map((e) => ({
                                                    value: e.id,
                                                    label: name(e.id),
                                                })),
                                        },
                                        {
                                            name: 'site_id',
                                            label: 'Site',
                                            type: 'select',
                                            options: contract.sites.map(
                                                (s) => ({
                                                    value: s.id,
                                                    label: s.name,
                                                }),
                                            ),
                                        },
                                    ]}
                                    values={{ equipment_id: '', site_id: '' }}
                                    url={`/contracts/${contract.id}/equipments`}
                                    method="post"
                                    submit="Ajouter au parc"
                                    transform={(d) => ({
                                        ...d,
                                        site_id: d.site_id || null,
                                    })}
                                    onDone={() => undefined}
                                />
                            </div>
                        )}
                    </Panel>
                    <Panel title="Interventions">
                        {tickets.length === 0 && (
                            <p className="text-muted-foreground">
                                Aucune intervention.
                            </p>
                        )}
                        {tickets.map((t) => (
                            <Link
                                key={t.id}
                                href={`/tickets/${t.id}`}
                                className="flex flex-wrap items-center gap-4 border-b py-3 transition-transform last:border-0 hover:translate-x-1"
                            >
                                <strong className="w-36">{t.reference}</strong>
                                <span className="w-40">
                                    <TicketWire status={t.status} compact />
                                </span>
                                <span className="text-muted-foreground">
                                    {statusLabels[t.status]}
                                </span>
                            </Link>
                        ))}
                    </Panel>
                </div>
                <div className="flex flex-[1_1_320px] flex-col gap-5">
                    <Panel title="Factures">
                        <p className="mb-2">
                            Facturé {xof(balance.invoiced)}, réglé{' '}
                            {xof(balance.paid)}.{' '}
                            <strong>Reste {xof(balance.due)}</strong>
                        </p>
                        {invoices.map((i) => (
                            <p
                                key={i.id}
                                className="flex justify-between border-b py-2"
                            >
                                <a
                                    className="underline"
                                    href={`/invoices/${i.id}/pdf`}
                                >
                                    {i.reference}
                                </a>
                                <span>{xof(i.total)}</span>
                            </p>
                        ))}
                        {payments.map((p) => (
                            <p
                                key={p.id}
                                className="flex justify-between border-b py-2 text-[13px]"
                            >
                                <a
                                    className="underline"
                                    href={`/payments/${p.id}/receipt`}
                                >
                                    {methods[p.method] ?? p.method},{' '}
                                    {dateTime(p.created_at)}
                                </a>
                                <span>{xof(p.amount)}</span>
                            </p>
                        ))}
                    </Panel>
                    {permissions.includes('payments.record') &&
                        balance.due > 0 && (
                            <Panel title="Encaissement">
                                <PaymentForm
                                    url={`/contracts/${contract.id}/payments`}
                                    due={balance.due}
                                    refund={false}
                                />
                            </Panel>
                        )}
                    <Panel title="Rapport mensuel">
                        <Field label="Mois">
                            <input
                                type="month"
                                className={control}
                                value={month}
                                onChange={(e) => setMonth(e.target.value)}
                            />
                        </Field>
                        <a
                            className="mt-3 inline-block underline"
                            href={`/contracts/${contract.id}/report?month=${month}`}
                        >
                            Ouvrir le PDF
                        </a>
                    </Panel>
                </div>
            </div>
        </>
    );
}
