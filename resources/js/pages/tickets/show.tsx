import { Head, Link, usePage } from '@inertiajs/react';
import ContractLink from '@/features/tickets/contract';
import type { CustodyTransfer } from '@/features/tickets/types';
import PageHeader from '@/components/page-header';
import TicketWire from '@/components/ticket-wire';
import Custody from '@/features/tickets/custody';
import DiagnosticPanel from '@/features/tickets/diagnostic';
import Messages from '@/features/tickets/messages';
import type { Choice } from '@/features/tickets/new-ticket';
import QuotePanel from '@/features/tickets/quote';
import Steering from '@/features/tickets/steering';
import type { Transition } from '@/features/tickets/steering';
import type {
    CatalogItem,
    Diagnostic,
    Quote,
    Reception,
    Tax,
    Ticket,
} from '@/features/tickets/types';
import { Panel } from '@/components/field';
import { dateTime } from '@/lib/format';
import { statusLabels } from '@/lib/tickets';

type Props = {
    custodyTransfers: CustodyTransfer[];
    contract: { id: string; reference: string } | null;
    contracts: { id: string; reference: string }[];
    ticket: Ticket;
    transitions: Transition[];
    diagnosticOpen: boolean;
    quoteOpen: boolean;
    satisfaction: { rating: number; comment: string | null } | null;
    quote: Quote | null;
    catalogItems: CatalogItem[];
    taxes: Tax[];
    receptions: Reception[];
    diagnostic: Diagnostic | null;
    technicians: Choice[];
    agencies: Choice[];
    categories: Choice[];
};

export default function TicketPage({
    custodyTransfers,
    contract,
    contracts,
    ticket,
    transitions,
    diagnosticOpen,
    quoteOpen,
    satisfaction,
    quote,
    catalogItems,
    taxes,
    receptions,
    diagnostic,
    technicians,
    agencies,
    categories,
}: Props) {
    const permissions = usePage().props.auth.permissions;
    const can = (permission: string) => permissions.includes(permission);
    const device = [ticket.equipment?.brand, ticket.equipment?.model]
        .filter(Boolean)
        .join(' ');

    return (
        <>
            <Head title={ticket.reference} />
            <Link
                href="/tickets"
                className="mb-2 inline-block text-[13px] underline"
            >
                Tous les dossiers
            </Link>
            <PageHeader
                title={ticket.reference}
                description={`${ticket.customer.name}. ${statusLabels[ticket.status]}.`}
            >
                <div className="flex flex-wrap gap-2">
                    {(can('invoices.issue') || can('payments.record')) && (
                        <Link
                            href={`/tickets/${ticket.id}/billing`}
                            className="rounded-full border border-input bg-card px-5 py-2.5 transition-transform hover:-translate-y-0.5"
                        >
                            Facturation
                        </Link>
                    )}
                    {['prete', 'livree', 'cloturee'].includes(
                        ticket.status,
                    ) && (
                        <Link
                            href={`/tickets/${ticket.id}/warranty`}
                            className="rounded-full border border-input bg-card px-5 py-2.5 transition-transform hover:-translate-y-0.5"
                        >
                            Garantie
                        </Link>
                    )}
                    {can('work_orders.write') && (
                        <Link
                            href={`/tickets/${ticket.id}/work`}
                            className="rounded-full border border-input bg-card px-5 py-2.5 transition-transform hover:-translate-y-0.5"
                        >
                            Ordre de travail
                        </Link>
                    )}
                </div>
            </PageHeader>

            <TicketWire status={ticket.status} />

            <div className="mt-5 flex flex-wrap items-start gap-5">
                <div className="flex min-w-0 flex-[2_1_460px] flex-col gap-5">
                    <Panel title="Panne signalée">
                        <p className="whitespace-pre-line">
                            {ticket.description}
                        </p>
                        {ticket.availability && (
                            <p className="mt-2 text-muted-foreground">
                                Disponibilités : {ticket.availability}
                            </p>
                        )}
                    </Panel>
                    <DiagnosticPanel
                        ticket={ticket}
                        diagnostic={diagnostic}
                        canWrite={can('diagnostics.write') && diagnosticOpen}
                    />
                    <QuotePanel
                        ticket={ticket}
                        quote={quote}
                        catalogItems={catalogItems}
                        taxes={taxes}
                        canQuote={can('quotes.create') && quoteOpen}
                    />
                    <Messages ticket={ticket} />
                </div>

                <aside className="flex flex-[1_1_300px] flex-col gap-5">
                    <Steering
                        ticket={ticket}
                        transitions={transitions}
                        technicians={technicians}
                        categories={categories}
                        agencies={agencies}
                        permissions={permissions}
                    />
                    <ContractLink
                        ticketId={ticket.id}
                        contract={contract}
                        contracts={contracts}
                    />
                    <Panel title="Client et appareil">
                        <p className="font-semibold">{ticket.contact_name}</p>
                        <p>
                            <a
                                href={`tel:${ticket.contact_phone}`}
                                className="underline"
                            >
                                {ticket.contact_phone}
                            </a>
                        </p>
                        <p className="break-all">{ticket.contact_email}</p>
                        {can('customers.create') && (
                            <Link
                                href={`/customers/${ticket.customer.id}`}
                                className="text-[13px] underline"
                            >
                                Voir la fiche client
                            </Link>
                        )}
                        <p className="mt-3">
                            {device || 'Appareil non précisé'}
                        </p>
                        {ticket.equipment?.serial_number && (
                            <p className="text-muted-foreground">
                                Série {ticket.equipment.serial_number}
                            </p>
                        )}
                        <p className="mt-3 text-muted-foreground">
                            {ticket.category?.name}
                            {ticket.priority
                                ? `, priorité ${ticket.priority}`
                                : ''}
                        </p>
                        {ticket.technician && (
                            <p>Technicien : {ticket.technician.name}</p>
                        )}
                        {ticket.appointment_at && (
                            <p>
                                Rendez-vous : {dateTime(ticket.appointment_at)}
                            </p>
                        )}
                        {ticket.due_at && (
                            <p>Délai : {dateTime(ticket.due_at)}</p>
                        )}
                        {satisfaction && (
                            <p className="mt-3">
                                Avis du client : {satisfaction.rating} sur 5
                                {satisfaction.comment
                                    ? `. « ${satisfaction.comment} »`
                                    : ''}
                            </p>
                        )}
                    </Panel>
                    <Custody
                        ticket={ticket}
                        receptions={receptions}
                        canReceive={can('tickets.create')}
                        transfers={custodyTransfers}
                        canMove={
                            can('tickets.create') || can('diagnostics.write')
                        }
                    />
                    <Panel title="Historique">
                        <ol className="stagger">
                            {[...ticket.status_events]
                                .reverse()
                                .map((event) => (
                                    <li key={event.id} className="flex gap-3">
                                        <span className="flex flex-col items-center">
                                            <span className="mt-1.5 size-3 rounded-full bg-amber ring-2 ring-input" />
                                            <span className="w-0.5 flex-1 bg-border" />
                                        </span>
                                        <span className="pb-3">
                                            <strong className="block">
                                                {statusLabels[event.to_status]}
                                            </strong>
                                            <span className="text-[13px] text-muted-foreground">
                                                {dateTime(event.created_at)}
                                                {event.author
                                                    ? `, ${event.author.name}`
                                                    : ''}
                                                {event.reason
                                                    ? `. ${event.reason}`
                                                    : ''}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                        </ol>
                    </Panel>
                </aside>
            </div>
        </>
    );
}
