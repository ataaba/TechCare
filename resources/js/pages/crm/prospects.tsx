import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { blank, fill, RecordForm } from '@/components/crud';
import type { FieldSpec, Values } from '@/components/crud';
import { Action, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import Pagination from '@/components/pagination';
import type { Paginated } from '@/components/pagination';
import { day, xof } from '@/lib/format';

type Prospect = {
    id: string;
    type: string;
    name: string;
    contact_name: string | null;
    phone: string;
    email: string | null;
    source: string | null;
    estimated_amount: number;
    next_follow_up_on: string | null;
    stage: string;
    lost_reason: string | null;
    owner_id: string;
    notes: { id: string; body: string; created_at: string }[];
};
type Props = {
    filters: { stage?: string; due?: string | boolean };
    people: Record<string, string>;
    prospects: Paginated<Prospect>;
};

const stages: Record<string, string> = {
    nouveau: 'Nouveau',
    contacte: 'Contacté',
    devis: 'Devis envoyé',
    gagne: 'Client',
    perdu: 'Perdu',
};
const clean = (d: Values) =>
    Object.fromEntries(
        Object.entries(d).map(([k, v]) => [k, v === '' ? null : v]),
    );

export default function Prospects({ filters, people, prospects }: Props) {
    const assigns = usePage().props.auth.permissions.includes(
        'commissions.validate',
    );
    const [open, setOpen] = useState<string | null>(null);
    const fields: FieldSpec[] = [
        {
            name: 'type',
            label: 'Type',
            type: 'select',
            initial: 'company',
            options: [
                { value: 'company', label: 'Entreprise' },
                { value: 'individual', label: 'Particulier' },
            ],
        },
        { name: 'name', label: 'Nom' },
        { name: 'contact_name', label: 'Personne à contacter' },
        { name: 'phone', label: 'Téléphone', type: 'tel' },
        { name: 'email', label: 'E-mail', type: 'email' },
        { name: 'source', label: 'Origine' },
        {
            name: 'estimated_amount',
            label: 'Montant espéré (F)',
            type: 'number',
        },
        { name: 'next_follow_up_on', label: 'Relancer le', type: 'date' },
        {
            name: 'stage',
            label: 'Étape',
            type: 'select',
            initial: 'nouveau',
            options: Object.entries(stages)
                .filter(([v]) => v !== 'gagne')
                .map(([value, label]) => ({ value, label })),
        },
        { name: 'lost_reason', label: 'Motif si perdu' },
        ...(assigns
            ? [
                  {
                      name: 'owner_id',
                      label: 'Suivi par',
                      type: 'select' as const,
                      options: Object.entries(people).map(([value, label]) => ({
                          value,
                          label,
                      })),
                  },
              ]
            : []),
    ];
    const filter = (query: Record<string, string>) =>
        router.get('/prospects', query, { preserveState: true });
    const chips: [string, Record<string, string>, boolean][] = [
        ['Tous', {}, !filters.stage && !filters.due],
        ['À relancer', { due: '1' }, !!filters.due],
        ...Object.entries(stages).map(
            ([stage, label]): [string, Record<string, string>, boolean] => [
                label,
                { stage },
                filters.stage === stage,
            ],
        ),
    ];

    return (
        <>
            <Head title="Prospects" />
            <PageHeader
                title="Prospects"
                description={`${prospects.total} prospect(s)`}
            >
                <Action
                    type="button"
                    onClick={() => setOpen(open === 'new' ? null : 'new')}
                >
                    Ajouter un prospect
                </Action>
            </PageHeader>
            {open === 'new' && (
                <div className="mb-5">
                    <Panel title="Nouveau prospect">
                        <RecordForm
                            fields={fields}
                            values={blank(fields)}
                            url="/prospects"
                            method="post"
                            submit="Ajouter"
                            transform={clean}
                            onDone={() => setOpen(null)}
                        />
                    </Panel>
                </div>
            )}
            <div className="mb-4 flex flex-wrap gap-2">
                {chips.map(([label, query, active]) => (
                    <button
                        key={label}
                        type="button"
                        aria-pressed={active}
                        className={`rounded-full px-4 py-2 transition-colors ${active ? 'bg-ebony-700 text-white' : 'border bg-card'}`}
                        onClick={() => filter(query)}
                    >
                        {label}
                    </button>
                ))}
            </div>
            {prospects.data.length === 0 && (
                <p className="panel text-center text-muted-foreground">
                    Aucun prospect ici.
                </p>
            )}
            <div className="stagger flex flex-col gap-3">
                {prospects.data.map((p) => (
                    <section key={p.id} className="panel">
                        <button
                            type="button"
                            aria-expanded={open === p.id}
                            className="flex w-full flex-wrap items-center justify-between gap-3 text-left"
                            onClick={() => setOpen(open === p.id ? null : p.id)}
                        >
                            <span>
                                <strong>{p.name}</strong>
                                <span className="block text-[13px] text-muted-foreground">
                                    {[
                                        p.phone,
                                        people[p.owner_id],
                                        p.next_follow_up_on &&
                                            `relance le ${day(p.next_follow_up_on)}`,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                </span>
                            </span>
                            <span className="flex items-center gap-3">
                                <span>{xof(p.estimated_amount)}</span>
                                <span className="rounded-full bg-muted px-3 py-1 text-[13px]">
                                    {stages[p.stage]}
                                </span>
                            </span>
                        </button>
                        {open === p.id && (
                            <div className="enter mt-4 flex flex-col gap-4 border-t pt-4">
                                {p.stage !== 'gagne' && (
                                    <>
                                        <RecordForm
                                            fields={fields}
                                            values={fill(fields, {
                                                ...p,
                                                next_follow_up_on:
                                                    p.next_follow_up_on?.slice(
                                                        0,
                                                        10,
                                                    ),
                                            })}
                                            url={`/prospects/${p.id}`}
                                            method="put"
                                            submit="Enregistrer"
                                            transform={clean}
                                            onDone={() => undefined}
                                        />
                                        <Action
                                            tone="secondary"
                                            type="button"
                                            className="self-start"
                                            onClick={() =>
                                                router.post(
                                                    `/prospects/${p.id}/convert`,
                                                )
                                            }
                                        >
                                            Convertir en client
                                        </Action>
                                    </>
                                )}
                                {p.notes.map((n) => (
                                    <p
                                        key={n.id}
                                        className="rounded-lg bg-muted px-3 py-2"
                                    >
                                        <span className="block text-[13px] text-muted-foreground">
                                            {day(n.created_at)}
                                        </span>
                                        {n.body}
                                    </p>
                                ))}
                                <RecordForm
                                    key={p.notes.length}
                                    fields={[
                                        {
                                            name: 'body',
                                            label: 'Nouvelle note',
                                            type: 'textarea',
                                        },
                                    ]}
                                    values={{ body: '' }}
                                    url={`/prospects/${p.id}/notes`}
                                    method="post"
                                    submit="Ajouter la note"
                                    onDone={() => undefined}
                                />
                            </div>
                        )}
                    </section>
                ))}
            </div>
            <Pagination page={prospects} />
        </>
    );
}
