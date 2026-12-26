import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Action, control, Field, Panel } from '@/components/field';
import SignaturePad from '@/components/signature-pad';
import { dateTime } from '@/lib/format';
import type { CustodyTransfer, Reception, Ticket } from './types';

/** Dépôt de l'appareil à l'atelier, puis restitution, chacun sous signature. */
export default function Custody({
    ticket,
    receptions,
    transfers,
    canReceive,
    canMove,
}: {
    ticket: Ticket;
    receptions: Reception[];
    transfers: CustodyTransfer[];
    canReceive: boolean;
    canMove: boolean;
}) {
    const open = receptions.find((r) => !r.returned_at);
    const [active, setActive] = useState(false);
    const receive = useForm({
        condition: '',
        accessories: '',
        serial_number: ticket.equipment?.serial_number ?? '',
        visible_defects: '',
        signature: '',
    });
    const handover = useForm({
        recipient_name: ticket.contact_name,
        signature: '',
    });
    const returning = !!open && ticket.status === 'prete';
    const receiving =
        !open && !['livree', 'cloturee', 'annulee'].includes(ticket.status);

    return (
        <Panel
            title="Appareil en dépôt"
            action={
                canReceive &&
                !active &&
                (receiving || returning) && (
                    <Action
                        tone="ghost"
                        type="button"
                        onClick={() => setActive(true)}
                    >
                        {returning ? 'Remettre au client' : 'Réceptionner'}
                    </Action>
                )
            }
        >
            {receptions.length === 0 && !active && (
                <p className="text-muted-foreground">
                    Aucun appareil réceptionné.
                </p>
            )}
            <ul>
                {receptions.map((r) => (
                    <li key={r.id} className="border-b py-2 last:border-0">
                        <p>
                            {r.condition}
                            {r.accessories
                                ? `. Accessoires : ${r.accessories}`
                                : ''}
                        </p>
                        <p className="text-[13px] text-muted-foreground">
                            {r.reference}, reçu le {dateTime(r.created_at)}
                            {r.returned_at
                                ? `, rendu le ${dateTime(r.returned_at)}`
                                : ''}
                        </p>
                    </li>
                ))}
            </ul>
            {receptions.length > 0 && (
                <p className="mt-2 flex flex-wrap gap-4 text-[13px] underline">
                    <a
                        href={`/tickets/${ticket.id}/reception/pdf`}
                        target="_blank"
                        rel="noreferrer"
                    >
                        Bon de dépôt
                    </a>
                    <a
                        href={`/tickets/${ticket.id}/reception/pdf?label=1`}
                        target="_blank"
                        rel="noreferrer"
                    >
                        Étiquette
                    </a>
                    {!open && (
                        <a
                            href={`/tickets/${ticket.id}/handover/pdf`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            Bon de restitution
                        </a>
                    )}
                </p>
            )}
            {(transfers.length > 0 || (open && canMove)) && (
                <Moves
                    ticketId={ticket.id}
                    transfers={transfers}
                    canAdd={!!open && canMove}
                />
            )}
            {active && receiving && (
                <form
                    className="enter mt-3 flex flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        receive.post(`/tickets/${ticket.id}/reception`, {
                            preserveScroll: true,
                            onSuccess: () => setActive(false),
                        });
                    }}
                >
                    <Field
                        label="État de l’appareil"
                        error={receive.errors.condition}
                    >
                        <input
                            className={control}
                            value={receive.data.condition}
                            onChange={(e) =>
                                receive.setData('condition', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Accessoires remis">
                        <input
                            className={control}
                            value={receive.data.accessories}
                            onChange={(e) =>
                                receive.setData('accessories', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Numéro de série">
                        <input
                            className={control}
                            value={receive.data.serial_number}
                            onChange={(e) =>
                                receive.setData('serial_number', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Défauts visibles">
                        <input
                            className={control}
                            value={receive.data.visible_defects}
                            onChange={(e) =>
                                receive.setData(
                                    'visible_defects',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <SignaturePad
                        label="Signature du client"
                        onChange={(v) => receive.setData('signature', v)}
                    />
                    <Action
                        disabled={receive.processing || !receive.data.signature}
                    >
                        Créer le bon de dépôt
                    </Action>
                </form>
            )}
            {active && returning && (
                <form
                    className="enter mt-3 flex flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        handover.post(`/tickets/${ticket.id}/handover`, {
                            preserveScroll: true,
                            onSuccess: () => setActive(false),
                        });
                    }}
                >
                    <Field
                        label="Nom de la personne qui récupère"
                        error={handover.errors.recipient_name}
                    >
                        <input
                            className={control}
                            value={handover.data.recipient_name}
                            onChange={(e) =>
                                handover.setData(
                                    'recipient_name',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <SignaturePad
                        label="Signature"
                        onChange={(v) => handover.setData('signature', v)}
                    />
                    <Action
                        disabled={
                            handover.processing || !handover.data.signature
                        }
                    >
                        Confirmer la remise
                    </Action>
                </form>
            )}
        </Panel>
    );
}

/** Registre des déplacements de l'appareil tant qu'il est en dépôt. */
function Moves({
    ticketId,
    transfers,
    canAdd,
}: {
    ticketId: string;
    transfers: CustodyTransfer[];
    canAdd: boolean;
}) {
    const [open, setOpen] = useState(false);
    const last = transfers.at(-1)?.to_location ?? '';
    const form = useForm({ from_location: last, to_location: '', note: '' });
    const field = (
        key: 'from_location' | 'to_location' | 'note',
        label: string,
    ) => (
        <Field label={label} error={form.errors[key]}>
            <input
                className={control}
                required={key !== 'note'}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );

    return (
        <div className="mt-3 border-t pt-3">
            {transfers.map((t) => (
                <p key={t.id} className="py-1">
                    De {t.from_location} vers {t.to_location}
                    <span className="block text-[13px] text-muted-foreground">
                        {dateTime(t.created_at)}
                        {t.note ? `, ${t.note}` : ''}
                    </span>
                </p>
            ))}
            {canAdd && (
                <button
                    type="button"
                    className="mt-1 text-[13px] underline"
                    onClick={() => setOpen(!open)}
                >
                    {open ? 'Fermer' : 'Déplacer l’appareil'}
                </button>
            )}
            {open && canAdd && (
                <form
                    className="enter mt-3 flex flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/tickets/${ticketId}/custody`, {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.setData({
                                    from_location: form.data.to_location,
                                    to_location: '',
                                    note: '',
                                });
                                setOpen(false);
                            },
                        });
                    }}
                >
                    {field('from_location', 'Depuis (lieu ou personne)')}
                    {field('to_location', 'Vers')}
                    {field('note', 'Note')}
                    <Action disabled={form.processing}>
                        Enregistrer le déplacement
                    </Action>
                </form>
            )}
        </div>
    );
}
