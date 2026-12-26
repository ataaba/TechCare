import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import PaymentForm, { methods } from '@/features/billing/payment-form';
import { dateTime, xof } from '@/lib/format';

type Line = {
    id: string;
    description: string;
    quantity_milli: number;
    unit_price: number;
    net: number;
    tax: number;
};
type Invoice = {
    id: string;
    reference: string;
    total: number;
    subtotal: number;
    tax_total: number;
    created_at: string;
    lines: Line[];
    credit_notes: {
        id: string;
        reference: string;
        amount: number;
        reason: string;
    }[];
};
type Payment = {
    id: string;
    reference: string;
    amount: number;
    method: string;
    created_at: string;
    external_reference: string | null;
};
type Props = {
    ticket: { id: string; reference: string; contact_name: string };
    balance: { invoiced: number; credited: number; paid: number; due: number };
    invoices: Invoice[];
    payments: Payment[];
    canInvoice: boolean;
};

/** Sans ligne saisie, la facture reprend le devis accepté. */
function InvoiceForm({ ticketId }: { ticketId: string }) {
    const form = useForm<{
        lines: { description: string; quantity: string; unit_price: string }[];
    }>({ lines: [] });
    const set = (
        i: number,
        key: 'description' | 'quantity' | 'unit_price',
        value: string,
    ) =>
        form.setData(
            'lines',
            form.data.lines.map((l, n) =>
                n === i ? { ...l, [key]: value } : l,
            ),
        );
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.transform(
                    ({ lines }) =>
                        ({
                            lines: lines.map(
                                ({ quantity, unit_price, description }) => ({
                                    description,
                                    quantity_milli: Math.round(
                                        Number(quantity) * 1000,
                                    ),
                                    unit_price: Number(unit_price),
                                }),
                            ),
                        }) as never,
                );
                form.post(`/tickets/${ticketId}/invoices`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <p className="mb-3 text-muted-foreground">
                Sans ligne ajoutée, la facture reprend le devis accepté.
            </p>
            {form.data.lines.map((line, i) => (
                <div key={i} className="enter mb-3 flex flex-wrap gap-3">
                    <Field
                        label="Désignation"
                        error={errors[`lines.${i}.description`]}
                        className="flex-[3_1_220px]"
                    >
                        <input
                            className={control}
                            value={line.description}
                            onChange={(e) =>
                                set(i, 'description', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Quantité"
                        error={errors[`lines.${i}.quantity_milli`]}
                        className="flex-[1_1_90px]"
                    >
                        <input
                            type="number"
                            step="0.001"
                            min="0.001"
                            className={control}
                            value={line.quantity}
                            onChange={(e) => set(i, 'quantity', e.target.value)}
                        />
                    </Field>
                    <Field
                        label="Prix unitaire"
                        error={errors[`lines.${i}.unit_price`]}
                        className="flex-[1_1_130px]"
                    >
                        <input
                            type="number"
                            min={0}
                            className={control}
                            value={line.unit_price}
                            onChange={(e) =>
                                set(i, 'unit_price', e.target.value)
                            }
                        />
                    </Field>
                </div>
            ))}
            <div className="flex flex-wrap gap-2">
                <Action
                    tone="ghost"
                    type="button"
                    onClick={() =>
                        form.setData('lines', [
                            ...form.data.lines,
                            { description: '', quantity: '1', unit_price: '' },
                        ])
                    }
                >
                    Ajouter une ligne
                </Action>
                <Action disabled={form.processing}>Émettre la facture</Action>
            </div>
        </form>
    );
}

function CreditForm({ invoice }: { invoice: Invoice }) {
    const form = useForm({ amount: '', reason: '' });

    return (
        <form
            className="enter mt-3 flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/invoices/${invoice.id}/credit-notes`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <Field
                label="Montant de l’avoir (F)"
                error={form.errors.amount}
                className="flex-[1_1_160px]"
            >
                <input
                    type="number"
                    min={1}
                    max={invoice.total}
                    required
                    className={control}
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
            </Field>
            <Field
                label="Motif"
                error={form.errors.reason}
                className="flex-[2_1_220px]"
            >
                <input
                    required
                    className={control}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            <Action tone="secondary" disabled={form.processing}>
                Émettre l’avoir
            </Action>
        </form>
    );
}

export default function TicketBilling({
    ticket,
    balance,
    invoices,
    payments,
    canInvoice,
}: Props) {
    const permissions = usePage().props.auth.permissions;
    const can = (p: string) => permissions.includes(p);
    const [crediting, setCrediting] = useState<string | null>(null);
    const [refunding, setRefunding] = useState(false);

    return (
        <>
            <Head title={`Facturation ${ticket.reference}`} />
            <Link
                href={`/tickets/${ticket.id}`}
                className="mb-2 inline-block text-[13px] underline"
            >
                Retour au dossier
            </Link>
            <PageHeader
                title="Facturation"
                description={`${ticket.reference}, ${ticket.contact_name}`}
            >
                {balance.due > 0 && can('invoices.issue') && (
                    <Action
                        tone="ghost"
                        type="button"
                        onClick={() =>
                            router.post(
                                `/tickets/${ticket.id}/balance-reminder`,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Relancer le client
                    </Action>
                )}
            </PageHeader>
            <div className="stagger mb-5 flex flex-wrap gap-4">
                {[
                    ['Facturé', balance.invoiced],
                    ['Avoirs', balance.credited],
                    ['Encaissé', balance.paid],
                    ['Reste à payer', balance.due],
                ].map(([label, amount]) => (
                    <div key={String(label)} className="panel flex-[1_1_190px]">
                        <p className="text-[13px] text-muted-foreground">
                            {label}
                        </p>
                        <p className="font-display text-[30px] font-semibold">
                            {xof(Number(amount))}
                        </p>
                    </div>
                ))}
            </div>
            <div className="flex flex-wrap items-start gap-5">
                <div className="flex flex-[2_1_460px] flex-col gap-5">
                    {invoices.map((invoice) => (
                        <Panel
                            key={invoice.id}
                            title={invoice.reference}
                            action={
                                <a
                                    className="underline"
                                    href={`/invoices/${invoice.id}/pdf`}
                                >
                                    PDF
                                </a>
                            }
                        >
                            {invoice.lines.map((l) => (
                                <div
                                    key={l.id}
                                    className="flex justify-between gap-3 border-b py-2"
                                >
                                    <span>
                                        {l.description}{' '}
                                        <span className="text-muted-foreground">
                                            × {l.quantity_milli / 1000}
                                        </span>
                                    </span>
                                    <span className="whitespace-nowrap">
                                        {xof(l.net)}
                                    </span>
                                </div>
                            ))}
                            <p className="mt-2 text-right">
                                Taxes {xof(invoice.tax_total)}.{' '}
                                <strong>Total {xof(invoice.total)}</strong>
                            </p>
                            {invoice.credit_notes.map((c) => (
                                <p key={c.id} className="text-[13px]">
                                    <a
                                        className="underline"
                                        href={`/credit-notes/${c.id}/pdf`}
                                    >
                                        {c.reference}
                                    </a>{' '}
                                    : {xof(c.amount)}, {c.reason}
                                </p>
                            ))}
                            {can('payments.refund') && (
                                <>
                                    <button
                                        type="button"
                                        className="mt-2 text-[13px] underline"
                                        onClick={() =>
                                            setCrediting(
                                                crediting === invoice.id
                                                    ? null
                                                    : invoice.id,
                                            )
                                        }
                                    >
                                        Corriger par un avoir
                                    </button>
                                    {crediting === invoice.id && (
                                        <CreditForm invoice={invoice} />
                                    )}
                                </>
                            )}
                        </Panel>
                    ))}
                    {can('invoices.issue') && canInvoice && (
                        <Panel title="Nouvelle facture">
                            <InvoiceForm ticketId={ticket.id} />
                        </Panel>
                    )}
                </div>
                <div className="flex flex-[1_1_340px] flex-col gap-5">
                    {can('payments.record') && (
                        <Panel
                            title={refunding ? 'Remboursement' : 'Encaissement'}
                            action={
                                can('payments.refund') && (
                                    <button
                                        type="button"
                                        className="text-[13px] underline"
                                        onClick={() => setRefunding(!refunding)}
                                    >
                                        {refunding
                                            ? 'Revenir à l’encaissement'
                                            : 'Rembourser'}
                                    </button>
                                )
                            }
                        >
                            <PaymentForm
                                key={`${refunding}`}
                                url={`/tickets/${ticket.id}/payments`}
                                due={balance.due}
                                refund={refunding}
                            />
                        </Panel>
                    )}
                    <Panel title="Règlements">
                        {payments.length === 0 && (
                            <p className="text-muted-foreground">
                                Aucun règlement.
                            </p>
                        )}
                        {payments.map((p) => (
                            <div
                                key={p.id}
                                className="flex justify-between gap-3 border-b py-2 last:border-0"
                            >
                                <span>
                                    {methods[p.method] ?? p.method}
                                    <span className="block text-[13px] text-muted-foreground">
                                        {dateTime(p.created_at)}
                                        {p.external_reference
                                            ? `, ${p.external_reference}`
                                            : ''}
                                    </span>
                                </span>
                                <span className="text-right whitespace-nowrap">
                                    {xof(p.amount)}
                                    <a
                                        className="block text-[13px] underline"
                                        href={`/payments/${p.id}/receipt`}
                                    >
                                        Reçu
                                    </a>
                                </span>
                            </div>
                        ))}
                    </Panel>
                </div>
            </div>
        </>
    );
}
