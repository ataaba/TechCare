import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

/** Taille d'un morceau : au-delà, un fichier est envoyé en plusieurs fois. */
const PART_SIZE = 5 * 1024 * 1024;

type Pending = {
    id: string;
    part_size: number;
    parts: { number: number; url: string }[];
};

const call = async (url: string, method: string, body?: object) => {
    const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token),
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        const data = await response.json().catch(() => null);

        throw Object.assign(new Error(data?.message ?? 'Envoi interrompu.'), {
            status: response.status,
        });
    }

    return response;
};

/** Trois essais par morceau : une coupure brève passe inaperçue. */
const put = async (url: string, part: Blob) => {
    for (let attempt = 1; ; attempt++) {
        try {
            const response = await fetch(url, { method: 'PUT', body: part });

            if (response.ok) {
                return;
            }
        } catch {
            // Réseau coupé : on retente.
        }

        if (attempt === 3) {
            throw new Error('Connexion perdue.');
        }

        await new Promise((done) => window.setTimeout(done, attempt * 1500));
    }
};

/**
 * Envoi direct des gros fichiers avec reprise. L'envoi commencé est mémorisé sur
 * l'appareil : choisir de nouveau le même fichier ne renvoie que ce qui manque.
 */
export function useResumableUpload(url: string) {
    const available = !!(usePage().props as { directUpload?: boolean })
        .directUpload;
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);

    const send = async (file: File, stage?: string) => {
        const memory = `upload:${url}:${file.name}:${file.size}:${stage ?? ''}`;
        setError(null);
        setProgress(0);

        try {
            const known = localStorage.getItem(memory);
            // Un envoi oublié par le serveur (trop ancien) repart de zéro.
            let pending: Pending | null = known
                ? await call(`${url}/${known}`, 'GET')
                      .then((r) => r.json())
                      .catch(() => null)
                : null;
            pending ??= (await call(url, 'POST', {
                name: file.name,
                size: file.size,
                mime: file.type,
                stage,
            }).then((r) => r.json())) as Pending;
            localStorage.setItem(memory, pending.id);

            const total = Math.ceil(file.size / pending.part_size);
            let done = total - pending.parts.length;

            for (const { number, url: target } of pending.parts) {
                setProgress(Math.round((done / total) * 100));
                await put(
                    target,
                    file.slice(
                        (number - 1) * pending.part_size,
                        number * pending.part_size,
                    ),
                );
                done++;
            }

            await call(`${url}/${pending.id}/complete`, 'POST');
            localStorage.removeItem(memory);
            setProgress(null);
            router.reload();
        } catch (failure) {
            setProgress(null);
            setError(
                `${(failure as Error).message} Choisissez de nouveau ce fichier pour reprendre.`,
            );
        }
    };

    return {
        /** Vrai si ce fichier doit passer par l'envoi en morceaux. */
        handles: (file: File) => available && file.size > PART_SIZE,
        send,
        progress,
        error,
    };
}

export function UploadStatus({
    progress,
    error,
}: {
    progress: number | null;
    error: string | null;
}) {
    return (
        <>
            {progress !== null && (
                <div className="mt-2 w-full" role="status">
                    <div className="h-2 overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full rounded-full bg-amber transition-all duration-500"
                            style={{ width: `${progress}%` }}
                        />
                    </div>
                    <p className="mt-1 text-[13px] text-muted-foreground">
                        Envoi en cours, {progress} %
                    </p>
                </div>
            )}
            {error && (
                <p className="enter mt-2 w-full text-destructive">{error}</p>
            )}
        </>
    );
}
