import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Action, control, Field, Panel } from '@/components/field';
import type { Choice } from './new-ticket';
import type { Ticket } from './types';

export type Transition = { value: string; label: string; needsReason: boolean };

/** Ce qui fait avancer le dossier : qualification, affectation, rendez-vous et statut. */
export default function Steering({
    ticket,
    transitions,
    technicians,
    categories,
    agencies,
    permissions,
}: {
    ticket: Ticket;
    transitions: Transition[];
    technicians: Choice[];
    categories: Choice[];
    agencies: Choice[];
    permissions: string[];
}) {
    const canAssign = permissions.includes('tickets.assign');
    const closed = ['livree', 'cloturee', 'annulee'].includes(ticket.status);
    const [chosen, setChosen] = useState<Transition | null>(null);
    const move = useForm({ status: '', reason: '', version: ticket.version });
    const qualify = useForm({
        priority: ticket.priority ?? ticket.requested_urgency ?? 'normale',
        category_id: ticket.category_id,
        agency_id: ticket.agency_id,
        service_mode: ticket.service_mode,
        address: ticket.address ?? '',
        version: ticket.version,
    });
    const assign = useForm({
        technician_id: ticket.technician_id ?? '',
        version: ticket.version,
    });
    const meeting = useForm({ appointment_at: '' });
    const select = (
        value: string,
        onChange: (v: string) => void,
        choices: Choice[],
    ) => (
        <select
            className={control}
            value={value}
            onChange={(e) => onChange(e.target.value)}
        >
            <option value="">Choisir</option>
            {choices.map((c) => (
                <option key={c.id} value={c.id}>
                    {c.name}
                </option>
            ))}
        </select>
    );
    const send = (to: Transition, reason: string) => {
        // La version protège contre un écran resté ouvert pendant qu'un collègue avançait le dossier.
        move.transform(() => ({
            status: to.value,
            reason: reason || null,
            version: ticket.version,
        }));
        move.post(`/tickets/${ticket.id}/transition`, {
            preserveScroll: true,
            onSuccess: () => setChosen(null),
        });
    };

    return (
        <>
            {transitions.length > 0 && (
                <Panel title="Changer le statut">
                    <div className="flex flex-wrap gap-2">
                        {transitions.map((to, i) => (
                            <Action
                                key={to.value}
                                type="button"
                                tone={
                                    i === 0 && !to.needsReason
                                        ? 'primary'
                                        : 'ghost'
                                }
                                disabled={move.processing}
                                onClick={() =>
                                    to.needsReason ||
                                    to.value === 'en_intervention'
                                        ? setChosen(to)
                                        : send(to, '')
                                }
                            >
                                {to.label}
                            </Action>
                        ))}
                    </div>
                    {chosen && (
                        <div className="enter mt-3 flex flex-col gap-2">
                            <Field
                                label={
                                    chosen.needsReason
                                        ? `Motif (${chosen.label})`
                                        : 'Motif, si le devis n’est pas accepté'
                                }
                            >
                                <input
                                    className={control}
                                    value={move.data.reason}
                                    onChange={(e) =>
                                        move.setData('reason', e.target.value)
                                    }
                                    autoFocus
                                />
                            </Field>
                            <div className="flex gap-2">
                                <Action
                                    type="button"
                                    disabled={
                                        chosen.needsReason &&
                                        !move.data.reason.trim()
                                    }
                                    onClick={() =>
                                        send(chosen, move.data.reason)
                                    }
                                >
                                    Confirmer
                                </Action>
                                <Action
                                    tone="ghost"
                                    type="button"
                                    onClick={() => setChosen(null)}
                                >
                                    Annuler
                                </Action>
                            </div>
                        </div>
                    )}
                </Panel>
            )}

            {canAssign &&
                ['recue', 'reouverte_garantie'].includes(ticket.status) && (
                    <Panel title="Qualifier">
                        <form
                            className="flex flex-col gap-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                qualify.transform((d) => ({
                                    ...d,
                                    version: ticket.version,
                                }));
                                qualify.post(`/tickets/${ticket.id}/qualify`, {
                                    preserveScroll: true,
                                });
                            }}
                        >
                            <Field label="Priorité">
                                <select
                                    className={control}
                                    value={qualify.data.priority}
                                    onChange={(e) =>
                                        qualify.setData(
                                            'priority',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {[
                                        'basse',
                                        'normale',
                                        'haute',
                                        'urgente',
                                    ].map((p) => (
                                        <option key={p} value={p}>
                                            {p}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field
                                label="Catégorie"
                                error={qualify.errors.category_id}
                            >
                                {select(
                                    qualify.data.category_id,
                                    (v) => qualify.setData('category_id', v),
                                    categories,
                                )}
                            </Field>
                            <Field
                                label="Agence"
                                error={qualify.errors.agency_id}
                            >
                                {select(
                                    qualify.data.agency_id,
                                    (v) => qualify.setData('agency_id', v),
                                    agencies,
                                )}
                            </Field>
                            <Field label="Lieu">
                                <select
                                    className={control}
                                    value={qualify.data.service_mode}
                                    onChange={(e) =>
                                        qualify.setData(
                                            'service_mode',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="atelier">Atelier</option>
                                    <option value="site">Sur site</option>
                                    <option value="distance">À distance</option>
                                    <option value="collecte">Collecte</option>
                                </select>
                            </Field>
                            {['site', 'collecte'].includes(
                                qualify.data.service_mode,
                            ) && (
                                <Field
                                    label="Adresse"
                                    error={qualify.errors.address}
                                >
                                    <input
                                        className={control}
                                        value={qualify.data.address}
                                        onChange={(e) =>
                                            qualify.setData(
                                                'address',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            )}
                            <Action disabled={qualify.processing}>
                                Qualifier le dossier
                            </Action>
                        </form>
                    </Panel>
                )}

            {!closed &&
                (canAssign || permissions.includes('tickets.create')) && (
                    <Panel title="Organisation">
                        {canAssign && ticket.status !== 'recue' && (
                            <form
                                className="mb-4 flex flex-col gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    assign.transform((d) => ({
                                        ...d,
                                        version: ticket.version,
                                    }));
                                    assign.post(
                                        `/tickets/${ticket.id}/assign`,
                                        { preserveScroll: true },
                                    );
                                }}
                            >
                                <Field
                                    label="Technicien"
                                    error={assign.errors.technician_id}
                                >
                                    {select(
                                        assign.data.technician_id,
                                        (v) =>
                                            assign.setData('technician_id', v),
                                        technicians,
                                    )}
                                </Field>
                                <Action
                                    tone="secondary"
                                    disabled={
                                        assign.processing ||
                                        !assign.data.technician_id ||
                                        assign.data.technician_id ===
                                            ticket.technician_id
                                    }
                                >
                                    Affecter
                                </Action>
                            </form>
                        )}
                        {permissions.includes('tickets.create') && (
                            <form
                                className="flex flex-col gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    meeting.transform((d) => ({
                                        appointment_at:
                                            d.appointment_at || null,
                                    }));
                                    meeting.post(
                                        `/tickets/${ticket.id}/appointment`,
                                        { preserveScroll: true },
                                    );
                                }}
                            >
                                <Field
                                    label="Rendez-vous"
                                    error={meeting.errors.appointment_at}
                                >
                                    <input
                                        type="datetime-local"
                                        className={control}
                                        value={meeting.data.appointment_at}
                                        onChange={(e) =>
                                            meeting.setData(
                                                'appointment_at',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Action
                                    tone="ghost"
                                    disabled={
                                        meeting.processing ||
                                        (!meeting.data.appointment_at &&
                                            !ticket.appointment_at)
                                    }
                                >
                                    {meeting.data.appointment_at
                                        ? 'Fixer le rendez-vous'
                                        : 'Annuler le rendez-vous'}
                                </Action>
                            </form>
                        )}
                    </Panel>
                )}
        </>
    );
}
