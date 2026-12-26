import { useSyncExternalStore } from 'react';

const subscribe = (notify: () => void) => {
    window.addEventListener('online', notify);
    window.addEventListener('offline', notify);

    return () => {
        window.removeEventListener('online', notify);
        window.removeEventListener('offline', notify);
    };
};

/** Rien ne doit se perdre en silence : on prévient avant que la personne n'envoie. */
export default function OfflineNotice() {
    const online = useSyncExternalStore(
        subscribe,
        () => navigator.onLine,
        () => true,
    );

    return online ? null : (
        <div
            role="alert"
            className="enter fixed inset-x-3 bottom-3 z-50 rounded-xl bg-amber px-4 py-3 text-center font-medium text-ink shadow-lg"
        >
            Connexion perdue. Ne fermez pas la page : envoyez quand le réseau
            revient.
        </div>
    );
}
