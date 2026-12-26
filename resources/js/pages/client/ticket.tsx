import { Head, router, useForm } from '@inertiajs/react';
import { UploadStatus, useResumableUpload } from '@/lib/resumable-upload';
import { Action, control, Field, Panel } from '@/components/field';
import TicketWire from '@/components/ticket-wire';
import { methods } from '@/features/billing/payment-form';
import { dateTime, day, xof } from '@/lib/format';
import type { TicketStatus } from '@/lib/tickets';

type Quote = {
    id: string;
    reference: string;
    status: string;
    subtotal: number;
    total: number;
    tax_total: number;
    valid_until: string | null;
    delay_days: number | null;
    conditions: string | null;
    expired: boolean;
    can_answer: boolean;
    lines: { description: string; quantity_milli: number; net: number }[];
};
type Ticket = {
    id: string;
    reference: string;
    status: TicketStatus;
    status_label: string;
    appointment_at: string | null;
    description: string;
    survey_open: boolean;
    quote: Quote | null;
    invoices: {
        id: string;
        reference: string;
        total: number;
        credit_notes: { id: string; reference: string; amount: number }[];
    }[];
    payments: {
        id: string;
        reference: string;
        amount: number;
        method: string;
        paid_at: string;
    }[];
    warranties: { label: string; starts_on: string; ends_on: string }[];
    balance_due: number;
    files: { original_name: string; kind: string; status: string }[];
    messages: { body: string; at: string; from_customer: boolean }[];
};
type Props = {
    company: { name: string; slug: string; phone: string | null };
    ticket: Ticket;
    onlinePayment: boolean;
};

function QuotePanel({ quote, base }: { quote: Quote; base: string }) {
    const answer = (accept: boolean) => {
        if (
            window.confirm(
                accept
                    ? `Accepter le devis de ${xof(quote.total)} ?`
                    : 'Refuser ce devis ?',
            )
        ) {
            router.post(
                `${base}/devis/${quote.id}`,
                { accept },
                { preserveScroll: true },
            );
        }
    };

    return (
        <Panel
            title={`Devis ${quote.reference}`}
            action={
                <a className="underline" href={`${base}/devis/${quote.id}/pdf`}>
                    PDF
                </a>
            }
        >
            {quote.lines.map((l, i) => (
                <p key={i} className="flex justify-between gap-3 border-b py-2">
                    <span>
                        {l.description}{' '}
                        <span className="text-muted-foreground">
                            × {l.quantity_milli / 1000}
                        </span>
                    </span>
                    <span className="whitespace-nowrap">{xof(l.net)}</span>
                </p>
            ))}
            <p className="mt-2 text-right">Taxes {xof(quote.tax_total)}</p>
            <p className="text-right font-display text-3xl font-bold">
                {xof(quote.total)}
            </p>
            {quote.delay_days !== null && (
                <p>Délai annoncé : {quote.delay_days} jour(s).</p>
            )}
            {quote.valid_until && (
                <p>Valable jusqu’au {day(quote.valid_until)}.</p>
            )}
            {quote.conditions && (
                <p className="mt-2 whitespace-pre-line text-muted-foreground">
                    {quote.conditions}
                </p>
            )}
            {quote.status === 'accepted' && (
                <p className="mt-3 font-semibold">
                    Vous avez accepté ce devis.
                </p>
            )}
            {quote.status === 'refused' && (
                <p className="mt-3 font-semibold">Vous avez refusé ce devis.</p>
            )}
            {quote.can_answer && (
                <div className="mt-4 flex flex-wrap gap-3">
                    {quote.expired ? (
                        <p className="w-full text-destructive">
                            Ce devis a expiré, demandez-en un nouveau.
                        </p>
                    ) : (
                        <Action type="button" onClick={() => answer(true)}>
                            Accepter le devis
                        </Action>
                    )}
                    <Action
                        type="button"
                        tone="ghost"
                        onClick={() => answer(false)}
                    >
                        Refuser
                    </Action>
                </div>
            )}
        </Panel>
    );
}

function Survey({ base }: { base: string }) {
    const form = useForm({ rating: 0, comment: '' });

    return (
        <Panel title="Votre avis">
            <form
                className="flex flex-col gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`${base}/avis`, { preserveScroll: true });
                }}
            >
                <div
                    className="flex gap-2"
                    role="radiogroup"
                    aria-label="Note sur 5"
                >
                    {[1, 2, 3, 4, 5].map((n) => (
                        <button
                            key={n}
                            type="button"
                            role="radio"
                            aria-checked={form.data.rating === n}
                            className={`size-12 rounded-full border font-semibold transition-all hover:scale-110 ${form.data.rating >= n ? 'border-amber bg-amber text-ink' : 'bg-card'}`}
                            onClick={() => form.setData('rating', n)}
                        >
                            {n}
                        </button>
                    ))}
                </div>
                {form.errors.rating && (
                    <p className="text-destructive">{form.errors.rating}</p>
                )}
                <Field label="Un commentaire" error={form.errors.comment}>
                    <textarea
                        rows={3}
                        className={control}
                        value={form.data.comment}
                        onChange={(e) =>
                            form.setData('comment', e.target.value)
                        }
                    />
                </Field>
                <Action
                    className="self-start"
                    disabled={form.processing || form.data.rating === 0}
                >
                    Envoyer mon avis
                </Action>
            </form>
        </Panel>
    );
}

export default function ClientTicket({
    company,
    ticket,
    onlinePayment,
}: Props) {
    const base = `/${company.slug}/suivi/dossiers/${ticket.id}`;
    const message = useForm({ body: '' });
    const upload = useForm<{ file: File | null }>({ file: null });
    const large = useResumableUpload(`${base}/uploads`);

    return (
        <>
            <Head title={ticket.reference} />
            <p className="text-muted-foreground">
                {company.name}
                {company.phone && (
                    <>
                        ,{' '}
                        <a className="underline" href={`tel:${company.phone}`}>
                            {company.phone}
                        </a>
                    </>
                )}
            </p>
            <h1 className="enter mb-4 text-4xl font-extrabold sm:text-5xl">
                {ticket.status_label}
            </h1>
            <TicketWire status={ticket.status} />
            <div className="mt-5 flex flex-wrap items-start gap-5">
                <div className="flex min-w-0 flex-[2_1_440px] flex-col gap-5">
                    {ticket.quote && (
                        <QuotePanel quote={ticket.quote} base={base} />
                    )}
                    {ticket.survey_open && <Survey base={base} />}
                    <Panel title="Messages">
                        {ticket.messages.length === 0 && (
                            <p className="text-muted-foreground">
                                Écrivez-nous ici.
                            </p>
                        )}
                        {ticket.messages.map((m, i) => (
                            <div
                                key={i}
                                className={`mb-2 max-w-[85%] rounded-2xl px-4 py-2 ${m.from_customer ? 'ml-auto bg-amber/25' : 'bg-muted'}`}
                            >
                                <p className="whitespace-pre-line">{m.body}</p>
                                <p className="text-[13px] text-muted-foreground">
                                    {m.from_customer ? 'Vous' : company.name},{' '}
                                    {dateTime(m.at)}
                                </p>
                            </div>
                        ))}
                        <form
                            className="mt-3 flex flex-col gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                message.post(`${base}/messages`, {
                                    preserveScroll: true,
                                    onSuccess: () => message.reset(),
                                });
                            }}
                        >
                            <textarea
                                rows={2}
                                required
                                aria-label="Votre message"
                                className={control}
                                value={message.data.body}
                                onChange={(e) =>
                                    message.setData('body', e.target.value)
                                }
                            />
                            {message.errors.body && (
                                <p className="text-destructive">
                                    {message.errors.body}
                                </p>
                            )}
                            <Action
                                className="self-end"
                                disabled={message.processing}
                            >
                                Envoyer
                            </Action>
                        </form>
                    </Panel>
                </div>
                <div className="flex flex-[1_1_300px] flex-col gap-5">
                    <Panel title={ticket.reference}>
                        <p className="whitespace-pre-line">
                            {ticket.description}
                        </p>
                        {ticket.appointment_at && (
                            <p className="mt-2 font-semibold">
                                Rendez-vous le {dateTime(ticket.appointment_at)}
                            </p>
                        )}
                    </Panel>
                    {(ticket.files.length > 0 || ticket.status === 'recue') && (
                        <Panel title="Photos et vidéos">
                            {ticket.files.map((f, i) => (
                                <p
                                    key={i}
                                    className="flex justify-between gap-3 border-b py-2"
                                >
                                    <span className="truncate">
                                        {f.original_name}
                                    </span>
                                    <span className="text-[13px] text-muted-foreground">
                                        {f.status === 'clean'
                                            ? 'Reçu'
                                            : f.status === 'pending'
                                              ? 'Vérification'
                                              : 'Refusé'}
                                    </span>
                                </p>
                            ))}
                            {ticket.status === 'recue' && (
                                <div className="mt-3">
                                    <input
                                        type="file"
                                        accept="image/*,video/*"
                                        aria-label="Ajouter un fichier"
                                        disabled={upload.processing}
                                        onChange={(e) => {
                                            const file = e.target.files?.[0];

                                            if (file && large.handles(file)) {
                                                void large.send(file);
                                            } else if (file) {
                                                router.post(
                                                    `${base}/fichiers`,
                                                    { file },
                                                    {
                                                        preserveScroll: true,
                                                        forceFormData: true,
                                                        onError: (errors) =>
                                                            upload.setError(
                                                                'file',
                                                                errors.file,
                                                            ),
                                                    },
                                                );
                                            }

                                            e.target.value = '';
                                        }}
                                    />
                                    <UploadStatus
                                        progress={large.progress}
                                        error={large.error}
                                    />
                                    {upload.errors.file && (
                                        <p className="text-destructive">
                                            {upload.errors.file}
                                        </p>
                                    )}
                                </div>
                            )}
                        </Panel>
                    )}
                    {(ticket.invoices.length > 0 ||
                        ticket.payments.length > 0) && (
                        <Panel title="Factures et reçus">
                            {ticket.invoices.map((inv) => (
                                <div key={inv.id} className="border-b py-2">
                                    <p className="flex justify-between">
                                        <a
                                            className="underline"
                                            href={`${base}/factures/${inv.id}/pdf`}
                                        >
                                            {inv.reference}
                                        </a>
                                        <span>{xof(inv.total)}</span>
                                    </p>
                                    {inv.credit_notes.map((c) => (
                                        <p
                                            key={c.id}
                                            className="flex justify-between text-[13px]"
                                        >
                                            <a
                                                className="underline"
                                                href={`${base}/avoirs/${c.id}/pdf`}
                                            >
                                                {c.reference}
                                            </a>
                                            <span>{xof(-c.amount)}</span>
                                        </p>
                                    ))}
                                </div>
                            ))}
                            {ticket.payments.map((p) => (
                                <p
                                    key={p.id}
                                    className="flex justify-between border-b py-2 text-[13px]"
                                >
                                    <a
                                        className="underline"
                                        href={`${base}/recus/${p.id}/pdf`}
                                    >
                                        {methods[p.method] ?? p.method},{' '}
                                        {day(p.paid_at)}
                                    </a>
                                    <span>{xof(p.amount)}</span>
                                </p>
                            ))}
                            {ticket.balance_due > 0 && (
                                <p className="mt-2 font-semibold">
                                    Reste à payer : {xof(ticket.balance_due)}
                                </p>
                            )}
                            {ticket.balance_due > 0 && onlinePayment && (
                                <Action
                                    type="button"
                                    className="mt-3 w-full"
                                    onClick={() =>
                                        router.post(`${base}/paiement`)
                                    }
                                >
                                    Payer en ligne
                                </Action>
                            )}
                        </Panel>
                    )}
                    {ticket.warranties.length > 0 && (
                        <Panel title="Garantie">
                            {ticket.warranties.map((w, i) => (
                                <p key={i} className="border-b py-2">
                                    {w.label}, jusqu’au {day(w.ends_on)}
                                </p>
                            ))}
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}
