import { useForm, usePage } from '@inertiajs/react';
import { Action, Panel } from '@/components/field';

type Result = {
    preview: boolean;
    created: number;
    skipped: number;
    errors: { line: number; message: string }[];
};

/** Import CSV en deux temps : un aperçu sans rien écrire, puis la confirmation. */
export default function CsvImport({
    url,
    template,
}: {
    url: string;
    template: string;
}) {
    const form = useForm<{ file: File | null; preview: boolean }>({
        file: null,
        preview: true,
    });
    const result = (usePage() as unknown as { flash?: { import?: Result } })
        .flash?.import;
    const send = (preview: boolean) => {
        form.transform((data) => ({ ...data, preview }));
        form.post(url, { preserveScroll: true, forceFormData: true });
    };

    return (
        <div className="mt-5">
            <Panel
                title="Importer un fichier CSV"
                action={
                    <a href={template} className="underline">
                        Télécharger le modèle
                    </a>
                }
            >
                <div className="flex flex-wrap items-center gap-3">
                    <input
                        type="file"
                        accept=".csv,.txt"
                        aria-label="Fichier CSV"
                        onChange={(e) =>
                            form.setData('file', e.target.files?.[0] ?? null)
                        }
                    />
                    <Action
                        tone="ghost"
                        type="button"
                        disabled={!form.data.file || form.processing}
                        onClick={() => send(true)}
                    >
                        Vérifier
                    </Action>
                    <Action
                        type="button"
                        disabled={
                            !form.data.file ||
                            form.processing ||
                            !result?.preview ||
                            result.created === 0
                        }
                        onClick={() => send(false)}
                    >
                        Importer
                    </Action>
                </div>
                {form.errors.file && (
                    <p className="mt-2 text-destructive">{form.errors.file}</p>
                )}
                {result && (
                    <div role="status" className="enter mt-3">
                        <p>
                            {result.preview ? 'Aperçu : ' : 'Import terminé : '}
                            {result.created} à créer ou créés, {result.skipped}{' '}
                            déjà présents, {result.errors.length} en erreur.
                        </p>
                        {result.errors.map((e) => (
                            <p
                                key={e.line}
                                className="text-[13px] text-destructive"
                            >
                                Ligne {e.line} : {e.message}
                            </p>
                        ))}
                    </div>
                )}
            </Panel>
        </div>
    );
}
