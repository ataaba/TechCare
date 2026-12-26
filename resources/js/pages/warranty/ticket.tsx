import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { day, xof } from '@/lib/format';

type Warranty = {
    id: string;
    label: string;
    starts_on: string;
    ends_on: string;
};
type Claim = {
    id: string;
    warranty_id: string | null;
    description: string;
    decision: string | null;
    decision_reason: string | null;
    created_at: string;
    covered: boolean;
    cost: { parts: number; minutes: number; extra: number } | null;
};
type Props = {
    ticket: { id: string; reference: string; contact_name: string };
    warranties: Warranty[];
    claims: Claim[];
};

function ClaimForm({
    ticketId,
    warranties,
}: {
    ticketId: string;
    warranties: Warranty[];
}) {
    const form = useForm({ warranty_id: '', description: '' });

    return (
        <form
            className="flex flex-col gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform(
                    (d) =>
                        ({ ...d, warranty_id: d.warranty_id || null }) as never,
                );
                form.post(`/tickets/${ticketId}/claims`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <Field label="Garantie concernée" error={form.errors.warranty_id}>
                <select
                    className={control}
                    value={form.data.warranty_id}
                    onChange={(e) =>
                        form.setData('warranty_id', e.target.value)
                    }
                >
                    <option value="">Aucune en particulier</option>
                    {warranties.map((w) => (
                        <option key={w.id} value={w.id}>
                            {w.label}
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                label="Ce que le client signale"
                error={form.errors.description}
            >
                <textarea
                    rows={3}
                    required
                    className={control}
                    value={form.data.description}
                    onChange={(e) =>
                        form.setData('description', e.target.value)
                    }
                />
            </Field>
            <Action disabled={form.processing}>Ouvrir la réclamation</Action>
        </form>
    );
}

function Decision({ claim }: { claim: Claim }) {
    const form = useForm({ accept: true, reason: '' });
    const send = (accept: boolean) => {
        form.transform(
            (d) => ({ ...d, accept, reason: d.reason || null }) as never,
        );
        form.post(`/claims/${claim.id}/decision`, { preserveScroll: true });
    };
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <div className="mt-3 flex flex-wrap items-end gap-2">
            <Field
                label="Motif de la décision"
                error={errors.reason ?? errors.accept}
                className="flex-[1_1_240px]"
            >
                <input
                    className={control}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            <Action
                type="button"
                disabled={form.processing}
                onClick={() => send(true)}
            >
                Accepter
            </Action>
            <Action
                type="button"
                tone="ghost"
                disabled={form.processing}
                onClick={() => send(false)}
            >
                Refuser
            </Action>
        </div>
    );
}

function ExtraCost({ claim }: { claim: Claim }) {
    const form = useForm({ extra_cost: String(claim.cost?.extra ?? 0) });

    return (
        <form
            className="mt-2 flex flex-wrap items-end gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(`/claims/${claim.id}/cost`, { preserveScroll: true });
            }}
        >
            <Field label="Autres frais (F)" error={form.errors.extra_cost}>
                <input
                    type="number"
                    min={0}
                    className={control}
                    value={form.data.extra_cost}
                    onChange={(e) => form.setData('extra_cost', e.target.value)}
                />
            </Field>
            <Action tone="ghost" disabled={form.processing}>
                Enregistrer
            </Action>
        </form>
    );
}

export default function TicketWarranty({ ticket, warranties, claims }: Props) {
    const permissions = usePage().props.auth.permissions;

    return (
        <>
            <Head title={`Garantie ${ticket.reference}`} />
            <Link
                href={`/tickets/${ticket.id}`}
                className="mb-2 inline-block text-[13px] underline"
            >
                Retour au dossier
            </Link>
            <PageHeader
                title="Garantie"
                description={`${ticket.reference}, ${ticket.contact_name}`}
            />
            <div className="flex flex-wrap items-start gap-5">
                <div className="flex flex-[2_1_440px] flex-col gap-5">
                    <Panel title="Garanties en cours">
                        {warranties.length === 0 && (
                            <p className="text-muted-foreground">
                                Aucune garantie : elle démarre à la remise de
                                l’appareil.
                            </p>
                        )}
                        {warranties.map((w) => (
                            <p
                                key={w.id}
                                className="flex flex-wrap justify-between gap-2 border-b py-2 last:border-0"
                            >
                                <span>{w.label}</span>
                                <span className="text-muted-foreground">
                                    du {day(w.starts_on)} au {day(w.ends_on)}
                                </span>
                            </p>
                        ))}
                    </Panel>
                    {claims.map((c) => (
                        <Panel
                            key={c.id}
                            title={`Réclamation du ${day(c.created_at)}`}
                            action={
                                <span className="rounded-full bg-muted px-3 py-1 text-[13px]">
                                    {c.decision === 'accepted'
                                        ? 'Acceptée'
                                        : c.decision === 'rejected'
                                          ? 'Refusée'
                                          : 'À décider'}
                                </span>
                            }
                        >
                            <p className="whitespace-pre-line">
                                {c.description}
                            </p>
                            <p className="mt-1 text-[13px] text-muted-foreground">
                                {c.covered
                                    ? 'Dans la période couverte.'
                                    : 'Hors période couverte.'}
                                {c.decision_reason
                                    ? ` ${c.decision_reason}`
                                    : ''}
                            </p>
                            {c.cost && (
                                <>
                                    <p className="mt-2">
                                        Coût : pièces {xof(c.cost.parts)},{' '}
                                        {c.cost.minutes} min de travail, autres
                                        frais {xof(c.cost.extra)}.
                                    </p>
                                    <ExtraCost claim={c} />
                                </>
                            )}
                            {c.decision === 'pending' &&
                                permissions.includes('tickets.assign') && (
                                    <Decision claim={c} />
                                )}
                        </Panel>
                    ))}
                </div>
                {permissions.includes('tickets.create') && (
                    <div className="flex-[1_1_320px]">
                        <Panel title="Nouvelle réclamation">
                            <ClaimForm
                                ticketId={ticket.id}
                                warranties={warranties}
                            />
                        </Panel>
                    </div>
                )}
            </div>
        </>
    );
}
