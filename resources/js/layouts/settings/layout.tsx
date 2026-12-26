import type { PropsWithChildren } from 'react';

/** Le menu principal mène déjà à chaque réglage : ici, seulement la mise en page. */
export default function SettingsLayout({ children }: PropsWithChildren) {
    return (
        <div className="max-w-2xl">
            <section className="panel enter space-y-10">{children}</section>
        </div>
    );
}
