import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';
import MediaGallery from '@/components/media-gallery';
import type { MediaItem } from '@/components/media-gallery';
import PageHeader from '@/components/page-header';
import SignaturePad from '@/components/signature-pad';
import TicketWire from '@/components/ticket-wire';
import Reservations from '@/features/tickets/reservations';
import type { Reservation } from '@/features/tickets/reservations';
import { dateTime, day } from '@/lib/format';
import type { TicketStatus } from '@/lib/tickets';
import { statusLabels } from '@/lib/tickets';

type Order = {
    report: string | null;
    completed_at: string | null;
    checklist: {
        id: string;
        label: string;
        done_at: string | null;
        done_by: { name: string } | null;
    }[];
    time_entries: {
        id: string;
        minutes: number;
        spent_on: string;
        note: string | null;
        author: { name: string } | null;
    }[];
    consumables: {
        id: string;
        label: string;
        quantity_milli: number;
        serial: string | null;
    }[];
};

type Props = {
    ticket: {
        id: string;
        reference: string;
        status: TicketStatus;
        contact_name: string;
    };
    workOrder: Order | null;
    qualityChecks: {
        id: string;
        passed: boolean;
        notes: string | null;
        created_at: string;
    }[];
    photos: MediaItem[];
    catalogItems: { id: string; name: string; stock_tracked: boolean }[];
    reservations: Reservation[];
    locations: { id: string; name: string }[];
};

export default function WorkOrderPage({
    ticket,
    workOrder,
    qualityChecks,
    photos,
    catalogItems,
    locations,
    reservations,
}: Props) {
    const permissions = usePage().props.auth.permissions;
    const canWrite = permissions.includes('work_orders.write');
    // Le serveur n'accepte les corrections que pendant l'intervention.
    const running = ticket.status === 'en_intervention';
    const keep = { preserveScroll: true };
    const item = useForm({ label: '' });
    const time = useForm({
        minutes: '',
        spent_on: new Date().toISOString().slice(0, 10),
        note: '',
    });
    const part = useForm({
        catalog_item_id: '',
        label: '',
        quantity: '1',
        location_id: '',
        serial: '',
    });
    const done = useForm({
        report: workOrder?.report ?? '',
        signer_name: '',
        signature: '',
    });
    const quality = useForm({ passed: true, notes: '' });
    const checklist = workOrder?.checklist ?? [];
    const checked = checklist.filter((c) => c.done_at).length;
    const minutes = (workOrder?.time_entries ?? []).reduce(
        (sum, t) => sum + t.minutes,
        0,
    );
    const remove = (url: string) =>
        canWrite &&
        running && (
            <button
                type="button"
                className="text-[13px] underline"
                onClick={() => router.delete(url, keep)}
            >
                Retirer
            </button>
        );

    return (
        <>
            <Head title={`Ordre de travail ${ticket.reference}`} />
            <Link
                href={`/tickets/${ticket.id}`}
                className="mb-2 inline-block text-[13px] underline"
            >
                Retour au dossier
            </Link>
            <PageHeader
                title="Ordre de travail"
                description={`${ticket.reference}, ${ticket.contact_name}. ${statusLabels[ticket.status]}.`}
            >
                {workOrder?.completed_at && (
                    <a
                        href={`/tickets/${ticket.id}/work/pdf`}
                        target="_blank"
                        rel="noreferrer"
                        className="rounded-full border border-input bg-card px-5 py-2.5"
                    >
                        Compte rendu PDF
                    </a>
                )}
            </PageHeader>
            <TicketWire status={ticket.status} />

            <div className="mt-5 flex flex-wrap items-start gap-5">
                <div className="flex flex-[1_1_380px] flex-col gap-5">
                    <Panel
                        title="Contrôles"
                        action={
                            <span className="text-muted-foreground">
                                {checked} sur {checklist.length}
                            </span>
                        }
                    >
                        <div className="mb-2 h-2 rounded-full bg-muted">
                            <div
                                className="h-full rounded-full bg-amber transition-all duration-500"
                                style={{
                                    width: `${checklist.length ? (checked / checklist.length) * 100 : 0}%`,
                                }}
                            />
                        </div>
                        {checklist.map((c) => (
                            <div
                                key={c.id}
                                className="flex items-center gap-3 border-b py-2"
                            >
                                <label className="flex min-h-11 flex-1 items-center gap-3">
                                    <input
                                        type="checkbox"
                                        className="size-5 accent-ebony-700"
                                        checked={!!c.done_at}
                                        disabled={!canWrite || !running}
                                        onChange={(e) =>
                                            router.put(
                                                `/work/checklist/${c.id}`,
                                                { done: e.target.checked },
                                                keep,
                                            )
                                        }
                                    />
                                    <span>
                                        {c.label}
                                        {c.done_by && (
                                            <span className="block text-[13px] text-muted-foreground">
                                                {c.done_by.name}
                                            </span>
                                        )}
                                    </span>
                                </label>
                                {remove(`/work/checklist/${c.id}`)}
                            </div>
                        ))}
                        {canWrite && running && (
                            <form
                                className="mt-3 flex gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    item.post(
                                        `/tickets/${ticket.id}/work/checklist`,
                                        {
                                            ...keep,
                                            onSuccess: () => item.reset(),
                                        },
                                    );
                                }}
                            >
                                <input
                                    aria-label="Nouveau point de contrôle"
                                    placeholder="Nouveau point de contrôle"
                                    className={control}
                                    value={item.data.label}
                                    onChange={(e) =>
                                        item.setData('label', e.target.value)
                                    }
                                />
                                <Action
                                    tone="ghost"
                                    disabled={!item.data.label.trim()}
                                >
                                    Ajouter
                                </Action>
                            </form>
                        )}
                    </Panel>

                    <Panel
                        title="Temps passé"
                        action={
                            <span className="text-muted-foreground">
                                {Math.floor(minutes / 60)} h {minutes % 60} min
                            </span>
                        }
                    >
                        {(workOrder?.time_entries ?? []).map((t) => (
                            <div
                                key={t.id}
                                className="flex justify-between gap-3 border-b py-2"
                            >
                                <span>
                                    {t.minutes} min, {day(t.spent_on)}
                                    {t.author ? `, ${t.author.name}` : ''}
                                    {t.note ? `. ${t.note}` : ''}
                                </span>
                                {remove(`/work/time/${t.id}`)}
                            </div>
                        ))}
                        {canWrite && running && (
                            <form
                                className="mt-3 flex flex-wrap items-end gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    time.post(
                                        `/tickets/${ticket.id}/work/time`,
                                        {
                                            ...keep,
                                            onSuccess: () => time.reset(),
                                        },
                                    );
                                }}
                            >
                                <Field
                                    label="Minutes"
                                    error={time.errors.minutes}
                                    className="w-28"
                                >
                                    <input
                                        type="number"
                                        min={1}
                                        className={control}
                                        value={time.data.minutes}
                                        onChange={(e) =>
                                            time.setData(
                                                'minutes',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Date"
                                    error={time.errors.spent_on}
                                    className="w-44"
                                >
                                    <input
                                        type="date"
                                        className={control}
                                        value={time.data.spent_on}
                                        onChange={(e) =>
                                            time.setData(
                                                'spent_on',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="Note" className="flex-1">
                                    <input
                                        className={control}
                                        value={time.data.note}
                                        onChange={(e) =>
                                            time.setData('note', e.target.value)
                                        }
                                    />
                                </Field>
                                <Action
                                    tone="ghost"
                                    disabled={!time.data.minutes}
                                >
                                    Ajouter
                                </Action>
                            </form>
                        )}
                    </Panel>

                    {canWrite &&
                        !['prete', 'livree', 'cloturee', 'annulee'].includes(
                            ticket.status,
                        ) && (
                            <Reservations
                                ticketId={ticket.id}
                                reservations={reservations}
                                items={catalogItems.filter(
                                    (c) => c.stock_tracked,
                                )}
                                locations={locations}
                            />
                        )}
                    <Panel title="Pièces utilisées">
                        {(workOrder?.consumables ?? []).map((c) => (
                            <div
                                key={c.id}
                                className="flex justify-between gap-3 border-b py-2"
                            >
                                <span>
                                    {c.label} × {c.quantity_milli / 1000}
                                    {c.serial ? `, série ${c.serial}` : ''}
                                </span>
                                {remove(`/work/consumables/${c.id}`)}
                            </div>
                        ))}
                        {canWrite && running && (
                            <form
                                className="mt-3 flex flex-wrap items-end gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    part.transform((d) => ({
                                        catalog_item_id:
                                            d.catalog_item_id || null,
                                        label: d.label || null,
                                        quantity_milli: Math.round(
                                            Number(
                                                d.quantity.replace(',', '.'),
                                            ) * 1000,
                                        ),
                                        location_id: d.location_id || null,
                                        serial: d.serial || null,
                                    }));
                                    part.post(
                                        `/tickets/${ticket.id}/work/consumables`,
                                        {
                                            ...keep,
                                            onSuccess: () => part.reset(),
                                        },
                                    );
                                }}
                            >
                                <Field
                                    label="Article"
                                    className="flex-[1_1_180px]"
                                >
                                    <select
                                        className={control}
                                        value={part.data.catalog_item_id}
                                        onChange={(e) =>
                                            part.setData(
                                                'catalog_item_id',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">Saisie libre</option>
                                        {catalogItems.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                {!part.data.catalog_item_id && (
                                    <Field
                                        label="Désignation"
                                        className="flex-1"
                                    >
                                        <input
                                            className={control}
                                            value={part.data.label}
                                            onChange={(e) =>
                                                part.setData(
                                                    'label',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                )}
                                <Field label="Quantité" className="w-24">
                                    <input
                                        inputMode="decimal"
                                        className={control}
                                        value={part.data.quantity}
                                        onChange={(e) =>
                                            part.setData(
                                                'quantity',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                {locations.length > 1 && (
                                    <Field label="Emplacement" className="w-44">
                                        <select
                                            className={control}
                                            value={part.data.location_id}
                                            onChange={(e) =>
                                                part.setData(
                                                    'location_id',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">Choisir</option>
                                            {locations.map((l) => (
                                                <option key={l.id} value={l.id}>
                                                    {l.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}
                                <Field label="Série" className="w-32">
                                    <input
                                        className={control}
                                        value={part.data.serial}
                                        onChange={(e) =>
                                            part.setData(
                                                'serial',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Action
                                    tone="ghost"
                                    disabled={
                                        !part.data.catalog_item_id &&
                                        !part.data.label.trim()
                                    }
                                >
                                    Ajouter
                                </Action>
                            </form>
                        )}
                    </Panel>
                </div>

                <div className="flex flex-[1_1_320px] flex-col gap-5">
                    <Panel title="Photos avant">
                        <MediaGallery
                            ticketId={ticket.id}
                            stage="before"
                            media={photos}
                            canAdd={canWrite}
                        />
                    </Panel>
                    <Panel title="Photos après">
                        <MediaGallery
                            ticketId={ticket.id}
                            stage="after"
                            media={photos}
                            canAdd={canWrite}
                        />
                    </Panel>

                    {canWrite && running && (
                        <Panel title="Terminer l’intervention">
                            <form
                                className="flex flex-col gap-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    done.post(
                                        `/tickets/${ticket.id}/work/complete`,
                                        keep,
                                    );
                                }}
                            >
                                <Field
                                    label="Compte rendu"
                                    error={done.errors.report}
                                >
                                    <textarea
                                        rows={4}
                                        className={control}
                                        value={done.data.report}
                                        onChange={(e) =>
                                            done.setData(
                                                'report',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="Nom du signataire (sur site)">
                                    <input
                                        className={control}
                                        value={done.data.signer_name}
                                        onChange={(e) =>
                                            done.setData(
                                                'signer_name',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <SignaturePad
                                    label="Signature du client (facultative)"
                                    onChange={(v) =>
                                        done.setData('signature', v)
                                    }
                                />
                                <Action
                                    disabled={
                                        done.processing ||
                                        !done.data.report.trim()
                                    }
                                >
                                    Terminer l’intervention
                                </Action>
                            </form>
                        </Panel>
                    )}

                    {(ticket.status === 'controle_qualite' ||
                        qualityChecks.length > 0) && (
                        <Panel title="Contrôle qualité">
                            {qualityChecks.map((q) => (
                                <p key={q.id} className="border-b py-2">
                                    {q.passed ? 'Conforme' : 'À reprendre'},{' '}
                                    {dateTime(q.created_at)}
                                    {q.notes ? `. ${q.notes}` : ''}
                                </p>
                            ))}
                            {ticket.status === 'controle_qualite' &&
                                permissions.includes('quality.control') && (
                                    <div className="mt-3 flex flex-col gap-2">
                                        <Field
                                            label="Remarques (obligatoires pour renvoyer en intervention)"
                                            error={quality.errors.notes}
                                        >
                                            <input
                                                className={control}
                                                value={quality.data.notes}
                                                onChange={(e) =>
                                                    quality.setData(
                                                        'notes',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <div className="flex gap-2">
                                            {[true, false].map((passed) => (
                                                <Action
                                                    key={String(passed)}
                                                    type="button"
                                                    tone={
                                                        passed
                                                            ? 'primary'
                                                            : 'ghost'
                                                    }
                                                    disabled={
                                                        quality.processing ||
                                                        (!passed &&
                                                            !quality.data.notes.trim())
                                                    }
                                                    onClick={() => {
                                                        quality.transform(
                                                            (d) => ({
                                                                passed,
                                                                notes:
                                                                    d.notes ||
                                                                    null,
                                                            }),
                                                        );
                                                        quality.post(
                                                            `/tickets/${ticket.id}/quality`,
                                                            keep,
                                                        );
                                                    }}
                                                >
                                                    {passed
                                                        ? 'Conforme'
                                                        : 'À reprendre'}
                                                </Action>
                                            ))}
                                        </div>
                                    </div>
                                )}
                        </Panel>
                    )}
                </div>
            </div>
        </>
    );
}
