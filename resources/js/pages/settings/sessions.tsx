import { Head, router, useForm } from '@inertiajs/react';
import { Action, control, Field } from '@/components/field';

type Session = {
    key: string;
    ip_address: string | null;
    user_agent: string | null;
    last_activity: number;
    current: boolean;
};

/** Nom lisible du navigateur et du système, à partir de la signature envoyée. */
const device = (agent: string | null) => {
    const find = (list: [string, string][]) =>
        list.find(([mark]) => agent?.includes(mark))?.[1];
    const browser =
        find([
            ['Edg/', 'Edge'],
            ['Firefox/', 'Firefox'],
            ['Chrome/', 'Chrome'],
            ['Safari/', 'Safari'],
        ]) ?? 'Navigateur inconnu';
    const system = find([
        ['Android', 'Android'],
        ['iPhone', 'iPhone'],
        ['iPad', 'iPad'],
        ['Windows', 'Windows'],
        ['Mac OS', 'Mac'],
        ['Linux', 'Linux'],
    ]);

    return system ? `${browser} sur ${system}` : browser;
};

export default function Sessions({ sessions }: { sessions: Session[] }) {
    const form = useForm({ password: '' });

    return (
        <>
            <Head title="Sessions ouvertes" />
            <div>
                <h1 className="text-3xl font-bold">Sessions ouvertes</h1>
                <p className="text-muted-foreground">
                    Les appareils connectés à votre compte.
                </p>
            </div>
            <div className="stagger">
                {sessions.map((s) => (
                    <div
                        key={s.key}
                        className="flex flex-wrap items-center justify-between gap-3 border-b py-3 last:border-0"
                    >
                        <span>
                            <strong>{device(s.user_agent)}</strong>
                            <span className="block text-[13px] text-muted-foreground">
                                {s.ip_address}, active le{' '}
                                {new Date(
                                    s.last_activity * 1000,
                                ).toLocaleString('fr-FR', {
                                    timeZone: 'Africa/Dakar',
                                })}
                            </span>
                        </span>
                        {s.current ? (
                            <span className="rounded-full bg-amber px-3 py-1 text-[13px] text-ink">
                                Cet appareil
                            </span>
                        ) : (
                            <button
                                type="button"
                                className="underline"
                                onClick={() =>
                                    router.delete(
                                        `/settings/sessions/${s.key}`,
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Fermer
                            </button>
                        )}
                    </div>
                ))}
            </div>
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.delete('/settings/sessions', {
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
                }}
            >
                <Field
                    label="Votre mot de passe"
                    error={form.errors.password}
                    className="flex-[1_1_240px]"
                >
                    <input
                        type="password"
                        required
                        autoComplete="current-password"
                        className={control}
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                    />
                </Field>
                <Action disabled={form.processing}>
                    Fermer toutes les autres
                </Action>
            </form>
        </>
    );
}
