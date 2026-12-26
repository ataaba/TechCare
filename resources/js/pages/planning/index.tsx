import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { blank, fill, RecordForm } from '@/components/crud';
import type { FieldSpec } from '@/components/crud';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { dateTime, day, xof } from '@/lib/format';

type Slot = {
    id: string;
    ticket_id: string;
    technician_id: string;
    kind: string;
    status: string;
    starts_at: string;
    ends_at: string;
    address: string | null;
    fee: number;
    notes: string | null;
};
type Short = {
    id: string;
    reference: string;
    contact_name: string;
    contact_phone?: string;
};
type Props = {
    from: string;
    to: string;
    slots: Slot[];
    tickets: Short[];
    openTickets: Short[];
    technicians: { id: string; name: string }[];
    overdue: { id: string; reference: string; due_at: string }[];
};

const kinds: Record<string, string> = {
    atelier: 'Atelier',
    site: 'Sur site',
    collecte: 'Collecte',
    livraison: 'Livraison',
};
const hour = (iso: string) =>
    new Date(iso).toLocaleTimeString('fr-FR', {
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Africa/Dakar',
    });

export default function Planning({
    from,
    to,
    slots,
    tickets,
    openTickets,
    technicians,
    overdue,
}: Props) {
    const { auth } = usePage().props;
    const plans =
        auth.permissions.includes('tickets.assign') ||
        auth.permissions.includes('tickets.create');
    const [adding, setAdding] = useState(false);
    const [moving, setMoving] = useState<string | null>(null);
    const [range, setRange] = useState({ from, to });
    const ticket = (id: string) => tickets.find((t) => t.id === id);
    const days = [...new Set(slots.map((s) => s.starts_at.slice(0, 10)))];
    const fields: FieldSpec[] = [
        {
            name: 'ticket_id',
            label: 'Dossier',
            type: 'select',
            options: openTickets.map((t) => ({
                value: t.id,
                label: `${t.reference}, ${t.contact_name}`,
            })),
        },
        {
            name: 'technician_id',
            label: 'Technicien',
            type: 'select',
            options: technicians.map((t) => ({ value: t.id, label: t.name })),
        },
        {
            name: 'kind',
            label: 'Type',
            type: 'select',
            initial: 'atelier',
            options: Object.entries(kinds).map(([value, label]) => ({
                value,
                label,
            })),
        },
        { name: 'starts_at', label: 'Début', type: 'datetime-local' },
        { name: 'ends_at', label: 'Fin', type: 'datetime-local' },
        { name: 'address', label: 'Adresse (hors atelier)' },
        { name: 'fee', label: 'Frais de déplacement (F)', type: 'number' },
        { name: 'notify', label: 'Prévenir le client', type: 'checkbox' },
    ];

    return (
        <>
            <Head title="Planning" />
            <PageHeader
                title="Planning"
                description={`Du ${day(from)} au ${day(to)}.`}
            >
                {plans && (
                    <Action type="button" onClick={() => setAdding(!adding)}>
                        Planifier un créneau
                    </Action>
                )}
            </PageHeader>
            {adding && (
                <div className="mb-5">
                    <Panel title="Nouveau créneau">
                        <PlanForm
                            fields={fields}
                            onDone={() => setAdding(false)}
                        />
                    </Panel>
                </div>
            )}
            <form
                className="mb-5 flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    router.get('/planning', range, { preserveState: true });
                }}
            >
                <Field label="Du">
                    <input
                        type="date"
                        className={control}
                        value={range.from}
                        onChange={(e) =>
                            setRange({ ...range, from: e.target.value })
                        }
                    />
                </Field>
                <Field label="Au">
                    <input
                        type="date"
                        className={control}
                        value={range.to}
                        onChange={(e) =>
                            setRange({ ...range, to: e.target.value })
                        }
                    />
                </Field>
                <Action tone="ghost">Afficher</Action>
            </form>
            {overdue.length > 0 && (
                <p className="panel mb-5">
                    <strong className="text-destructive">En retard :</strong>{' '}
                    {overdue.map((t) => (
                        <Link
                            key={t.id}
                            href={`/tickets/${t.id}`}
                            className="mr-3 underline"
                        >
                            {t.reference} ({dateTime(t.due_at)})
                        </Link>
                    ))}
                </p>
            )}
            {days.length === 0 && (
                <p className="panel text-center text-muted-foreground">
                    Aucun créneau sur cette période.
                </p>
            )}
            <div className="stagger flex flex-col gap-5">
                {days.map((d) => (
                    <Panel key={d} title={day(d)}>
                        {slots
                            .filter((s) => s.starts_at.startsWith(d))
                            .map((s) => (
                                <div
                                    key={s.id}
                                    className={`flex flex-wrap items-center gap-4 border-b py-3 last:border-0 ${s.status !== 'planned' ? 'opacity-60' : ''}`}
                                >
                                    <strong className="w-28">
                                        {hour(s.starts_at)} à {hour(s.ends_at)}
                                    </strong>
                                    <span className="rounded-full bg-muted px-3 py-1 text-[13px]">
                                        {kinds[s.kind]}
                                    </span>
                                    <span className="flex-[1_1_240px]">
                                        <Link
                                            href={`/tickets/${s.ticket_id}`}
                                            className="underline"
                                        >
                                            {ticket(s.ticket_id)?.reference}
                                        </Link>{' '}
                                        {ticket(s.ticket_id)?.contact_name}
                                        <span className="block text-[13px] text-muted-foreground">
                                            {[
                                                technicians.find(
                                                    (t) =>
                                                        t.id ===
                                                        s.technician_id,
                                                )?.name,
                                                s.address,
                                                s.fee ? xof(s.fee) : null,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')}
                                        </span>
                                    </span>
                                    {s.status === 'planned' ? (
                                        <span className="flex gap-3 text-[13px]">
                                            {(plans ||
                                                s.technician_id ===
                                                    String(auth.user.id)) && (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() =>
                                                        router.post(
                                                            `/slots/${s.id}/status`,
                                                            { status: 'done' },
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Fait
                                                </button>
                                            )}
                                            {plans && (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() =>
                                                        setMoving(
                                                            moving === s.id
                                                                ? null
                                                                : s.id,
                                                        )
                                                    }
                                                >
                                                    Déplacer
                                                </button>
                                            )}
                                            {plans && (
                                                <button
                                                    type="button"
                                                    className="underline"
                                                    onClick={() =>
                                                        router.post(
                                                            `/slots/${s.id}/status`,
                                                            {
                                                                status: 'cancelled',
                                                            },
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Annuler
                                                </button>
                                            )}
                                        </span>
                                    ) : (
                                        <span className="text-[13px]">
                                            {s.status === 'done'
                                                ? 'Fait'
                                                : 'Annulé'}
                                        </span>
                                    )}
                                    {moving === s.id &&
                                        plans &&
                                        s.status === 'planned' && (
                                            <div className="enter w-full">
                                                <RecordForm
                                                    fields={fields.slice(1)}
                                                    values={fill(
                                                        fields.slice(1),
                                                        {
                                                            ...s,
                                                            starts_at:
                                                                s.starts_at.slice(
                                                                    0,
                                                                    16,
                                                                ),
                                                            ends_at:
                                                                s.ends_at.slice(
                                                                    0,
                                                                    16,
                                                                ),
                                                            fee: s.fee || '',
                                                        },
                                                    )}
                                                    url={`/slots/${s.id}`}
                                                    method="put"
                                                    submit="Enregistrer le nouveau créneau"
                                                    transform={(d) => ({
                                                        ...d,
                                                        address:
                                                            d.address || null,
                                                        fee: d.fee || null,
                                                    })}
                                                    onDone={() =>
                                                        setMoving(null)
                                                    }
                                                />
                                            </div>
                                        )}
                                </div>
                            ))}
                    </Panel>
                ))}
            </div>
        </>
    );
}

/** Le dossier choisi fait partie de l'adresse d'envoi. */
function PlanForm({
    fields,
    onDone,
}: {
    fields: FieldSpec[];
    onDone: () => void;
}) {
    const [ticket, setTicket] = useState('');
    const [picker, ...rest] = fields;

    return (
        <div className="flex flex-col gap-3">
            <Field label={picker.label}>
                <select
                    className={control}
                    value={ticket}
                    onChange={(e) => setTicket(e.target.value)}
                >
                    <option value="">Choisir</option>
                    {picker.options?.map((o) => (
                        <option key={o.value} value={o.value}>
                            {o.label}
                        </option>
                    ))}
                </select>
            </Field>
            {ticket && (
                <RecordForm
                    fields={rest}
                    values={blank(rest)}
                    url={`/tickets/${ticket}/slots`}
                    method="post"
                    submit="Planifier"
                    transform={(d) => ({
                        ...d,
                        address: d.address || null,
                        fee: d.fee || null,
                    })}
                    onDone={onDone}
                />
            )}
        </div>
    );
}
