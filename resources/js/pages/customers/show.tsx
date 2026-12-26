import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { blank, fill, RecordForm } from '@/components/crud';
import type { FieldSpec } from '@/components/crud';
import { Action, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import TicketWire from '@/components/ticket-wire';
import { customerFields } from '@/features/customers/fields';
import { statusLabels } from '@/lib/tickets';
import type { TicketStatus } from '@/lib/tickets';

type Contact = {
    id: string;
    name: string;
    phone: string | null;
    email: string | null;
    role: string | null;
};
type Equipment = {
    id: string;
    brand: string | null;
    model: string | null;
    serial_number: string | null;
    notes: string | null;
};
type Customer = {
    id: string;
    name: string;
    phone: string;
    email: string;
    anonymized_at: string | null;
    contacts: Contact[];
    equipments: Equipment[];
};
type Props = {
    customer: Customer;
    tickets: { id: string; reference: string; status: TicketStatus }[];
    possibleDuplicates: { id: string; name: string; phone: string }[];
};

const contactFields: FieldSpec[] = [
    { name: 'name', label: 'Nom' },
    { name: 'role', label: 'Fonction' },
    { name: 'phone', label: 'Téléphone', type: 'tel' },
    { name: 'email', label: 'E-mail', type: 'email' },
];
const equipmentFields: FieldSpec[] = [
    { name: 'brand', label: 'Marque' },
    { name: 'model', label: 'Modèle' },
    { name: 'serial_number', label: 'Numéro de série' },
    { name: 'notes', label: 'Notes' },
];

/** Liste d'éléments rattachés au client, avec ajout et modification sur place. */
function Related<T extends { id: string }>({
    title,
    url,
    rows,
    fields,
    line,
    onRemove,
}: {
    title: string;
    url: string;
    rows: T[];
    fields: FieldSpec[];
    line: (row: T) => string;
    onRemove?: (row: T) => void;
}) {
    const [editing, setEditing] = useState<T | 'new' | null>(null);

    return (
        <Panel
            title={title}
            action={
                <Action
                    tone="ghost"
                    type="button"
                    onClick={() => setEditing(editing ? null : 'new')}
                >
                    {editing ? 'Fermer' : 'Ajouter'}
                </Action>
            }
        >
            {rows.length === 0 && !editing && (
                <p className="text-muted-foreground">Rien d’enregistré.</p>
            )}
            {rows.map((row) => (
                <div
                    key={row.id}
                    className="flex justify-between gap-3 border-b py-2 last:border-0"
                >
                    <span>{line(row)}</span>
                    <span className="flex gap-3 text-[13px] whitespace-nowrap">
                        <button
                            type="button"
                            className="underline"
                            onClick={() => setEditing(row)}
                        >
                            Modifier
                        </button>
                        {onRemove && (
                            <button
                                type="button"
                                className="underline"
                                onClick={() => onRemove(row)}
                            >
                                Retirer
                            </button>
                        )}
                    </span>
                </div>
            ))}
            {editing && (
                <div className="enter mt-3">
                    <RecordForm
                        key={editing === 'new' ? 'new' : editing.id}
                        fields={fields}
                        values={
                            editing === 'new'
                                ? blank(fields)
                                : fill(fields, editing)
                        }
                        url={editing === 'new' ? url : `${url}/${editing.id}`}
                        method={editing === 'new' ? 'post' : 'put'}
                        submit="Enregistrer"
                        onDone={() => setEditing(null)}
                    />
                </div>
            )}
        </Panel>
    );
}

export default function CustomerPage({
    customer,
    tickets,
    possibleDuplicates,
}: Props) {
    const isAdmin =
        usePage().props.auth.permissions.includes('settings.manage');
    const join = (...parts: (string | null)[]) =>
        parts.filter(Boolean).join(', ');

    return (
        <>
            <Head title={customer.name} />
            <Link
                href="/customers"
                className="mb-2 inline-block text-[13px] underline"
            >
                Tous les clients
            </Link>
            <PageHeader
                title={customer.name}
                description={join(customer.phone, customer.email)}
            >
                {isAdmin && (
                    <div className="flex flex-wrap gap-2">
                        <a
                            href={`/customers/${customer.id}/donnees`}
                            className="rounded-full border border-input bg-card px-5 py-2.5"
                        >
                            Exporter ses données
                        </a>
                        {!customer.anonymized_at && (
                            <Action
                                tone="ghost"
                                type="button"
                                onClick={() =>
                                    window.confirm(
                                        'Effacer définitivement l’identité de ce client ? Cette action ne s’annule pas.',
                                    ) &&
                                    router.post(
                                        `/customers/${customer.id}/anonymisation`,
                                    )
                                }
                            >
                                Anonymiser
                            </Action>
                        )}
                    </div>
                )}
            </PageHeader>
            {possibleDuplicates.length > 0 && (
                <p className="panel mb-5">
                    Doublon possible :{' '}
                    {possibleDuplicates.map((d) => (
                        <Link
                            key={d.id}
                            href={`/customers/${d.id}`}
                            className="mr-3 underline"
                        >
                            {d.name} ({d.phone})
                        </Link>
                    ))}
                </p>
            )}
            <div className="flex flex-wrap items-start gap-5">
                <div className="flex flex-[2_1_440px] flex-col gap-5">
                    <Panel title="Dossiers">
                        {tickets.length === 0 && (
                            <p className="text-muted-foreground">
                                Aucun dossier.
                            </p>
                        )}
                        {tickets.map((t) => (
                            <Link
                                key={t.id}
                                href={`/tickets/${t.id}`}
                                className="flex flex-wrap items-center gap-4 border-b py-3 transition-all last:border-0 hover:translate-x-1"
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
                    <Panel title="Informations">
                        <RecordForm
                            fields={customerFields}
                            values={fill(customerFields, customer)}
                            url={`/customers/${customer.id}`}
                            method="put"
                            submit="Enregistrer"
                            onDone={() => undefined}
                        />
                    </Panel>
                </div>
                <div className="flex flex-[1_1_320px] flex-col gap-5">
                    <Related
                        title="Appareils"
                        url={`/customers/${customer.id}/equipments`}
                        rows={customer.equipments}
                        fields={equipmentFields}
                        line={(e) => join(e.brand, e.model, e.serial_number)}
                    />
                    <Related
                        title="Contacts"
                        url={`/customers/${customer.id}/contacts`}
                        rows={customer.contacts}
                        fields={contactFields}
                        line={(c) => join(c.name, c.role, c.phone)}
                        onRemove={(c) =>
                            router.delete(
                                `/customers/${customer.id}/contacts/${c.id}`,
                                { preserveScroll: true },
                            )
                        }
                    />
                </div>
            </div>
        </>
    );
}
