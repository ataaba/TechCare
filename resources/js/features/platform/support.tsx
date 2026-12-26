import { useCallback, useEffect, useState } from 'react';
import { Action, Panel } from '@/components/field';
import { dateTime } from '@/lib/format';
import { statusLabels } from '@/lib/tickets';
import type { TicketStatus } from '@/lib/tickets';

type Ticket = {
    id: string;
    reference: string;
    status: string;
    priority: string | null;
    description: string;
    contact_name: string;
    contact_phone: string;
    created_at: string;
};
type Detail = Ticket & {
    history: { to_status: string; created_at: string }[];
    notifications: {
        event: string;
        channel: string;
        status: string;
        created_at: string;
    }[];
};
type Member = {
    id: string;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
};

const get = async <T,>(url: string): Promise<T> => {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
    });
    const body = await response.json().catch(() => null);

    if (!response.ok) {
        throw new Error(body?.message ?? 'Consultation impossible.');
    }

    return body.data as T;
};
const state = (value: string) => statusLabels[value as TicketStatus] ?? value;
// Événement, canal et résultat d'un message envoyé au client.
const words: Record<string, string> = {
    received: 'Demande reçue',
    status: 'Changement d’étape',
    ready: 'Appareil prêt',
    appointment: 'Rendez-vous',
    quote: 'Devis',
    receipt: 'Reçu de paiement',
    balance: 'Solde à payer',
    survey: 'Demande d’avis',
    message: 'Nouveau message',
    mail: 'e-mail',
    sent: 'envoyé',
    failed: 'échec',
    queued: 'en attente',
};
const word = (value: string) => words[value] ?? value;

/** Lecture seule, tant que l'entreprise l'autorise ; chaque consultation est tracée chez elle. */
export default function Support({
    company,
    onClose,
}: {
    company: { id: string; name: string };
    onClose: () => void;
}) {
    const base = `/platform/tenants/${company.id}/support`;
    const [data, setData] = useState<{
        tickets: Ticket[];
        users: Member[];
    } | null>(null);
    const [detail, setDetail] = useState<Detail | null>(null);
    const [error, setError] = useState<string | null>(null);

    const load = useCallback(async () => {
        try {
            const tickets = await get<Ticket[]>(`${base}/tickets`);
            const users = await get<Member[]>(`${base}/users`);
            setData({ tickets, users });
        } catch (failure) {
            setError((failure as Error).message);
        }
    }, [base]);

    useEffect(() => {
        void load();
    }, [load]);

    return (
        <div className="enter mb-5">
            <Panel
                title={`Assistance : ${company.name}`}
                action={
                    <Action tone="ghost" type="button" onClick={onClose}>
                        Fermer
                    </Action>
                }
            >
                {error && (
                    <p className="text-destructive">
                        {error} L’entreprise ouvre l’accès depuis sa page «
                        Accès support ».
                    </p>
                )}
                {!error && !data && (
                    <p className="text-muted-foreground">Chargement…</p>
                )}
                {data && (
                    <div className="flex flex-wrap gap-6">
                        <div className="min-w-0 flex-[2_1_360px]">
                            <h3 className="mb-2 font-semibold">
                                Dossiers récents
                            </h3>
                            {data.tickets.length === 0 && (
                                <p className="text-muted-foreground">
                                    Aucun dossier.
                                </p>
                            )}
                            {data.tickets.map((t) => (
                                <button
                                    key={t.id}
                                    type="button"
                                    className="flex min-h-11 w-full flex-wrap justify-between gap-2 border-b py-2 text-left hover:bg-muted"
                                    onClick={() =>
                                        void get<Detail>(
                                            `${base}/tickets/${t.id}`,
                                        ).then(setDetail, (f: Error) =>
                                            setError(f.message),
                                        )
                                    }
                                >
                                    <strong>{t.reference}</strong>
                                    <span className="truncate">
                                        {t.contact_name}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {state(t.status)}
                                    </span>
                                </button>
                            ))}
                        </div>
                        <div className="min-w-0 flex-[1_1_280px]">
                            {detail && (
                                <div key={detail.id} className="enter mb-5">
                                    <h3 className="mb-2 font-semibold">
                                        {detail.reference}
                                    </h3>
                                    <p className="whitespace-pre-line">
                                        {detail.description}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {detail.contact_name},{' '}
                                        {detail.contact_phone}
                                    </p>
                                    <h4 className="mt-3 font-medium">
                                        Historique
                                    </h4>
                                    {detail.history.map((h, i) => (
                                        <p key={i} className="text-[13px]">
                                            {dateTime(h.created_at)} :{' '}
                                            {state(h.to_status)}
                                        </p>
                                    ))}
                                    <h4 className="mt-3 font-medium">
                                        Messages envoyés
                                    </h4>
                                    {detail.notifications.length === 0 && (
                                        <p className="text-[13px] text-muted-foreground">
                                            Aucun.
                                        </p>
                                    )}
                                    {detail.notifications.map((n, i) => (
                                        <p key={i} className="text-[13px]">
                                            {dateTime(n.created_at)} :{' '}
                                            {word(n.event)} ({n.channel},{' '}
                                            {word(n.status)})
                                        </p>
                                    ))}
                                </div>
                            )}
                            <h3 className="mb-2 font-semibold">Comptes</h3>
                            {data.users.map((u) => (
                                <p key={u.id} className="border-b py-2">
                                    {u.name}
                                    {!u.is_active && ' (désactivé)'}
                                    <span className="block text-[13px] break-all text-muted-foreground">
                                        {u.email}, {u.roles.join(', ')}
                                    </span>
                                </p>
                            ))}
                        </div>
                    </div>
                )}
            </Panel>
        </div>
    );
}
