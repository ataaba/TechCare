import { useForm } from '@inertiajs/react';
import { UploadStatus, useResumableUpload } from '@/lib/resumable-upload';

export type MediaItem = {
    id: string;
    kind: 'photo' | 'video';
    stage: string;
    status: string;
    original_name: string;
};

/** Fichiers d'une étape, avec ajout. Un fichier n'est visible qu'après l'analyse antivirus. */
export default function MediaGallery({
    ticketId,
    stage,
    media,
    canAdd = true,
}: {
    ticketId: string;
    stage: string;
    media: MediaItem[];
    canAdd?: boolean;
}) {
    const form = useForm<{ file: File | null; stage: string }>({
        file: null,
        stage,
    });
    const items = media.filter((item) => item.stage === stage);
    const large = useResumableUpload(`/tickets/${ticketId}/uploads`);

    return (
        <div className="flex flex-wrap gap-3">
            {items.map((item) =>
                item.status !== 'clean' ? (
                    <div
                        key={item.id}
                        className="flex h-24 w-32 items-center justify-center rounded-lg bg-muted p-2 text-center text-[13px]"
                    >
                        {item.status === 'rejected'
                            ? 'Fichier refusé'
                            : 'Analyse en cours'}
                    </div>
                ) : (
                    <a
                        key={item.id}
                        href={`/media/${item.id}`}
                        target="_blank"
                        rel="noreferrer"
                        className="overflow-hidden rounded-lg transition-transform hover:scale-105"
                    >
                        {item.kind === 'photo' ? (
                            <img
                                src={`/media/${item.id}`}
                                alt={item.original_name}
                                loading="lazy"
                                className="h-24 w-32 object-cover"
                            />
                        ) : (
                            <span className="flex h-24 w-32 items-center justify-center bg-ebony-800 text-[13px] text-white">
                                Voir la vidéo
                            </span>
                        )}
                    </a>
                ),
            )}
            {canAdd && (
                <label className="flex h-24 w-32 cursor-pointer items-center justify-center rounded-lg border-2 border-dashed border-input p-2 text-center text-[13px] transition-colors focus-within:ring-4 focus-within:ring-amber/30 hover:border-amber">
                    {form.processing ? 'Envoi…' : 'Ajouter un fichier'}
                    <input
                        type="file"
                        accept="image/*,video/*"
                        className="sr-only"
                        disabled={form.processing}
                        onChange={(e) => {
                            const file = e.target.files?.[0];

                            if (file && large.handles(file)) {
                                void large.send(file, stage);
                            } else if (file) {
                                form.transform((data) => ({ ...data, file }));
                                form.post(`/tickets/${ticketId}/media`, {
                                    preserveScroll: true,
                                    forceFormData: true,
                                });
                            }

                            e.target.value = '';
                        }}
                    />
                </label>
            )}
            <UploadStatus progress={large.progress} error={large.error} />
        </div>
    );
}
