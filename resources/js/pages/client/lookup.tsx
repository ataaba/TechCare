import { Head, useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';

type Props = {
    company: { name: string; slug: string };
    reference: string;
    status?: string | null;
};

export default function Lookup({ company, reference, status }: Props) {
    const form = useForm({ reference, phone: '', code: '' });
    const sent = !!status;

    return (
        <div className="mx-auto max-w-md">
            <Head title="Suivre mon dossier" />
            <h1 className="enter mb-2 text-4xl font-extrabold">
                Suivre mon dossier
            </h1>
            <p className="enter mb-6 text-muted-foreground">
                {company.name}. Un code vous est envoyé pour vérifier que c’est
                bien vous.
            </p>
            {status && (
                <p role="status" className="panel enter mb-4">
                    {status}
                </p>
            )}
            <Panel title={sent ? 'Entrez le code reçu' : 'Recevoir un code'}>
                <form
                    className="flex flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(
                            `/${company.slug}/suivi/${sent ? 'verification' : 'code'}`,
                            { preserveState: true },
                        );
                    }}
                >
                    <Field
                        label="Numéro de dossier"
                        error={form.errors.reference}
                    >
                        <input
                            required
                            className={control}
                            placeholder="TK-2026-00001"
                            value={form.data.reference}
                            onChange={(e) =>
                                form.setData('reference', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Téléphone donné à la demande"
                        error={form.errors.phone}
                    >
                        <input
                            type="tel"
                            required
                            className={control}
                            value={form.data.phone}
                            onChange={(e) =>
                                form.setData('phone', e.target.value)
                            }
                        />
                    </Field>
                    {sent && (
                        <Field
                            label="Code à 6 chiffres"
                            error={form.errors.code}
                        >
                            <input
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                maxLength={6}
                                required
                                className={`${control} text-center text-2xl tracking-[0.4em]`}
                                value={form.data.code}
                                onChange={(e) =>
                                    form.setData('code', e.target.value)
                                }
                            />
                        </Field>
                    )}
                    <Action disabled={form.processing}>
                        {sent ? 'Voir mon dossier' : 'Envoyer le code'}
                    </Action>
                </form>
            </Panel>
        </div>
    );
}
