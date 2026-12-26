import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Action } from '@/components/field';
import PageHeader from '@/components/page-header';
import TicketWire from '@/components/ticket-wire';
import { Input } from '@/components/ui/input';
import NewTicket from '@/features/tickets/new-ticket';
import type { Choice } from '@/features/tickets/new-ticket';
import { day } from '@/lib/format';
import { statusLabels } from '@/lib/tickets';
import type { TicketStatus } from '@/lib/tickets';
import { cn } from '@/lib/utils';

type TicketRow = {
    id: string;
    reference: string;
    contact_name: string;
    status: TicketStatus;
    priority: string | null;
    due_at: string | null;
    completed_at: string | null;
    awaiting_reply: boolean;
    technician: { name: string } | null;
    category: { name: string } | null;
};

type Props = {
    filters: {
        status?: TicketStatus;
        search?: string;
        priority?: string;
        overdue?: string;
        awaiting_reply?: string;
    };
    categories: Choice[];
    agencies: Choice[];
    tickets: {
        data: TicketRow[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const quick = [
    { label: 'Tous', params: {} },
    { label: 'En retard', params: { overdue: 1 } },
    { label: 'Réponse attendue', params: { awaiting_reply: 1 } },
    { label: 'Prêts', params: { status: 'prete' } },
    { label: 'Attente de pièces', params: { status: 'attente_pieces' } },
];

export default function Tickets({
    filters,
    tickets,
    categories,
    agencies,
}: Props) {
    const canCreate =
        usePage().props.auth.permissions.includes('tickets.create');
    const [creating, setCreating] = useState(false);
    const [search, setSearch] = useState(filters.search ?? '');
    const visit = (params: Record<string, string | number>) =>
        router.get('/tickets', params, { preserveState: true, replace: true });
    const active = filters.overdue
        ? 'En retard'
        : filters.awaiting_reply
          ? 'Réponse attendue'
          : filters.status === 'prete'
            ? 'Prêts'
            : filters.status === 'attente_pieces'
              ? 'Attente de pièces'
              : filters.status
                ? ''
                : 'Tous';

    return (
        <>
            <Head title="Dossiers" />
            <PageHeader
                title="Dossiers"
                description={`${tickets.total} dossier(s)`}
            >
                {canCreate && !creating && (
                    <Action type="button" onClick={() => setCreating(true)}>
                        Nouveau dossier
                    </Action>
                )}
            </PageHeader>
            {creating && (
                <NewTicket
                    categories={categories}
                    agencies={agencies}
                    onClose={() => setCreating(false)}
                />
            )}

            <div className="mb-4 flex flex-wrap items-center gap-2">
                {quick.map((filter) => (
                    <button
                        key={filter.label}
                        type="button"
                        aria-pressed={active === filter.label}
                        onClick={() =>
                            visit(
                                filter.params as Record<
                                    string,
                                    string | number
                                >,
                            )
                        }
                        className={cn(
                            'rounded-full border px-4 py-2 transition-all hover:-translate-y-0.5',
                            active === filter.label
                                ? 'border-ebony-800 bg-ebony-800 text-white'
                                : 'bg-card',
                        )}
                    >
                        {filter.label}
                    </button>
                ))}
                <form
                    className="ml-auto w-full sm:w-72"
                    onSubmit={(e) => {
                        e.preventDefault();
                        visit(search ? { search } : {});
                    }}
                >
                    <Input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Référence, nom ou téléphone"
                        aria-label="Rechercher un dossier"
                        className="bg-card"
                    />
                </form>
            </div>

            <ul className="stagger overflow-hidden rounded-2xl border bg-card">
                {tickets.data.length === 0 && (
                    <li className="p-8 text-center text-muted-foreground">
                        Aucun dossier ne correspond à ces critères.
                    </li>
                )}
                {tickets.data.map((ticket) => {
                    const late =
                        !!ticket.due_at &&
                        !ticket.completed_at &&
                        new Date(ticket.due_at) < new Date();

                    return (
                        <li key={ticket.id} className="border-b last:border-0">
                            <Link
                                href={`/tickets/${ticket.id}`}
                                prefetch
                                className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4 transition-all hover:bg-muted hover:shadow-[inset_4px_0_0_#ffcc00]"
                            >
                                <span className="w-32 text-muted-foreground tabular-nums">
                                    {ticket.reference}
                                </span>
                                <span className="flex-[2_1_220px]">
                                    <span className="block font-semibold">
                                        {ticket.contact_name}
                                    </span>
                                    <span className="block text-muted-foreground">
                                        {ticket.category?.name}
                                        {ticket.technician
                                            ? `, ${ticket.technician.name}`
                                            : ''}
                                    </span>
                                </span>
                                <span className="flex flex-[1_1_180px] flex-col gap-2">
                                    <TicketWire
                                        status={ticket.status}
                                        compact
                                    />
                                    <span className="text-[13px]">
                                        {statusLabels[ticket.status]}
                                    </span>
                                </span>
                                <span
                                    className={cn(
                                        'w-36 text-[13px]',
                                        late
                                            ? 'font-semibold text-destructive'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {ticket.awaiting_reply
                                        ? 'Réponse attendue'
                                        : ticket.due_at
                                          ? `${late ? 'En retard, ' : 'Pour le '}${day(ticket.due_at)}`
                                          : ''}
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ul>

            {tickets.last_page > 1 && (
                <nav
                    aria-label="Pages"
                    className="mt-4 flex items-center justify-center gap-3"
                >
                    {tickets.prev_page_url && (
                        <Link
                            href={tickets.prev_page_url}
                            className="rounded-full border bg-card px-4 py-2"
                        >
                            Précédente
                        </Link>
                    )}
                    <span className="text-muted-foreground">
                        Page {tickets.current_page} sur {tickets.last_page}
                    </span>
                    {tickets.next_page_url && (
                        <Link
                            href={tickets.next_page_url}
                            className="rounded-full border bg-card px-4 py-2"
                        >
                            Suivante
                        </Link>
                    )}
                </nav>
            )}
        </>
    );
}
