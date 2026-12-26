import { useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';
import MediaGallery from '@/components/media-gallery';
import type { Diagnostic, Ticket } from './types';

const texts = [
    ['findings', 'Constat'],
    ['tests', 'Tests réalisés'],
    ['probable_cause', 'Cause probable'],
    ['parts', 'Pièces nécessaires'],
    ['labour', 'Travail à prévoir'],
    ['risks', 'Risques'],
    ['report', 'Compte rendu pour le client'],
] as const;

export default function DiagnosticPanel({
    ticket,
    diagnostic,
    canWrite,
}: {
    ticket: Ticket;
    diagnostic: Diagnostic | null;
    canWrite: boolean;
}) {
    const form = useForm({
        findings: diagnostic?.findings ?? '',
        tests: diagnostic?.tests ?? '',
        probable_cause: diagnostic?.probable_cause ?? '',
        parts: diagnostic?.parts ?? '',
        labour: diagnostic?.labour ?? '',
        risks: diagnostic?.risks ?? '',
        report: diagnostic?.report ?? '',
        estimated_days: diagnostic?.estimated_days?.toString() ?? '',
        fee: diagnostic?.fee?.toString() ?? '',
    });

    return (
        <Panel title="Diagnostic">
            {canWrite ? (
                <form
                    className="flex flex-wrap gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`/tickets/${ticket.id}/diagnostic`, {
                            preserveScroll: true,
                        });
                    }}
                >
                    {texts.map(([key, label]) => (
                        <Field
                            key={key}
                            label={label}
                            error={form.errors[key]}
                            className="w-full"
                        >
                            <textarea
                                rows={key === 'findings' ? 3 : 2}
                                className={control}
                                value={form.data[key]}
                                onChange={(e) =>
                                    form.setData(key, e.target.value)
                                }
                            />
                        </Field>
                    ))}
                    <Field
                        label="Durée estimée (jours)"
                        error={form.errors.estimated_days}
                        className="flex-1"
                    >
                        <input
                            type="number"
                            min={0}
                            className={control}
                            value={form.data.estimated_days}
                            onChange={(e) =>
                                form.setData('estimated_days', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Frais de diagnostic (F)"
                        error={form.errors.fee}
                        className="flex-1"
                    >
                        <input
                            type="number"
                            min={0}
                            className={control}
                            value={form.data.fee}
                            onChange={(e) =>
                                form.setData('fee', e.target.value)
                            }
                        />
                    </Field>
                    <div className="w-full">
                        <Action disabled={form.processing}>
                            {form.recentlySuccessful
                                ? 'Diagnostic enregistré'
                                : 'Enregistrer le diagnostic'}
                        </Action>
                    </div>
                </form>
            ) : (
                <dl className="space-y-2">
                    {!diagnostic && (
                        <p className="text-muted-foreground">
                            Pas encore de diagnostic.
                            {ticket.status === 'affectee' &&
                                ' Passez le dossier en « Diagnostic » pour le saisir.'}
                        </p>
                    )}
                    {texts.map(
                        ([key, label]) =>
                            diagnostic?.[key] && (
                                <div key={key}>
                                    <dt className="text-[13px] text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="whitespace-pre-line">
                                        {diagnostic[key]}
                                    </dd>
                                </div>
                            ),
                    )}
                </dl>
            )}
            <p className="mt-4 mb-2 text-[13px] text-muted-foreground">
                Photos de la demande et du diagnostic
            </p>
            <MediaGallery
                ticketId={ticket.id}
                stage="request"
                media={ticket.media}
                canAdd={canWrite}
            />
        </Panel>
    );
}
