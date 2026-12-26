import { Head, Link } from '@inertiajs/react';
import PageHeader from '@/components/page-header';
import { xof } from '@/lib/format';
import { statusLabels, wirePosition, wireSteps } from '@/lib/tickets';
import type { TicketStatus } from '@/lib/tickets';
import { cn } from '@/lib/utils';

type Row = {
    id: string;
    reference: string;
    contact_name: string;
    status: TicketStatus;
};
type Board = {
    open: number;
    overdue: number;
    received: { date: string; count: number }[];
    statuses: Partial<Record<TicketStatus, number>>;
    late: Row[];
    ready: Row[];
    appointments: (Row & { at: string; technician: string | null })[];
    money: {
        today: Record<string, number>;
        week: { date: string; total: number }[];
    } | null;
    lowStock: { name: string; available: number; minimum: number }[] | null;
};

const methods: Record<string, string> = {
    especes: 'Espèces',
    wave: 'Wave',
    orange_money: 'Orange Money',
    virement: 'Virement',
    en_ligne: 'En ligne',
};
const weekday = (date: string) =>
    new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', {
        weekday: 'short',
    });

function Bars({
    values,
    format,
}: {
    values: { date: string; value: number }[];
    format: (v: number) => string;
}) {
    const max = Math.max(1, ...values.map((v) => v.value));

    return (
        <ul className="flex h-40 items-end gap-2">
            {values.map((v, i) => (
                <li
                    key={v.date}
                    className="flex h-full flex-1 flex-col items-center justify-end gap-1.5"
                    title={format(v.value)}
                >
                    <span className="sr-only">{`${weekday(v.date)} : ${format(v.value)}`}</span>
                    <span
                        className={cn(
                            'grow-y w-full rounded-t-lg',
                            i === values.length - 1 ? 'bg-amber' : 'bg-moss',
                        )}
                        style={{
                            height: `${Math.max(3, (v.value / max) * 100)}%`,
                        }}
                    />
                    <span
                        aria-hidden="true"
                        className="text-[13px] text-muted-foreground"
                    >
                        {weekday(v.date)}
                    </span>
                </li>
            ))}
        </ul>
    );
}

function TicketList({
    title,
    rows,
    empty,
}: {
    title: string;
    rows: Row[];
    empty: string;
}) {
    return (
        <section className="panel flex-[1_1_320px]">
            <h2 className="mb-2 text-[22px] font-semibold">{title}</h2>
            {rows.length === 0 && (
                <p className="text-muted-foreground">{empty}</p>
            )}
            <ul className="stagger">
                {rows.map((row) => (
                    <li key={row.id} className="border-b last:border-0">
                        <Link
                            href={`/tickets/${row.id}`}
                            className="flex flex-wrap justify-between gap-2 py-3 transition-all hover:translate-x-1"
                        >
                            <span className="font-medium">
                                {row.contact_name}
                            </span>
                            <span className="text-muted-foreground">
                                {row.reference}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function Dashboard({ board }: { board: Board | null }) {
    if (!board) {
        return (
            <>
                <Head title="Tableau de bord" />
                <PageHeader
                    title="Tableau de bord"
                    description="Ce compte n’est rattaché à aucune entreprise."
                />
            </>
        );
    }

    // Les statuts sont regroupés par étape du fil ; les attentes ont leur propre station.
    const stations = wireSteps.slice(0, 6).map((name, step) => ({
        name,
        count: (Object.entries(board.statuses) as [TicketStatus, number][])
            .filter(
                ([status]) =>
                    status !== 'attente_pieces' &&
                    status !== 'attente_client' &&
                    wirePosition(status) === step,
            )
            .reduce((sum, [, n]) => sum + Number(n), 0),
    }));
    const waiting =
        Number(board.statuses.attente_pieces ?? 0) +
        Number(board.statuses.attente_client ?? 0);
    const today = Object.entries(board.money?.today ?? {});

    return (
        <>
            <Head title="Tableau de bord" />
            <PageHeader
                title="Tableau de bord"
                description={new Date().toLocaleDateString('fr-FR', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                })}
            />

            <div className="stagger mb-5 flex flex-wrap gap-5">
                {[
                    {
                        label: 'Dossiers ouverts',
                        value: board.open,
                        href: '/tickets',
                    },
                    {
                        label: 'En retard',
                        value: board.overdue,
                        href: '/tickets?overdue=1',
                        alert: board.overdue > 0,
                    },
                    {
                        label: 'En attente de pièces ou du client',
                        value: waiting,
                        href: '/tickets',
                    },
                    ...(board.money
                        ? [
                              {
                                  label: 'Encaissé aujourd’hui',
                                  value: xof(
                                      today.reduce(
                                          (s, [, n]) => s + Number(n),
                                          0,
                                      ),
                                  ),
                                  href: '/tickets',
                              },
                          ]
                        : []),
                ].map((kpi) => (
                    <Link
                        key={kpi.label}
                        href={kpi.href}
                        className="panel flex-[1_1_200px] transition-transform hover:-translate-y-1"
                    >
                        <span className="block text-[13px] text-muted-foreground">
                            {kpi.label}
                        </span>
                        <span
                            className={cn(
                                'font-display text-[40px] font-semibold',
                                'alert' in kpi &&
                                    kpi.alert &&
                                    'text-destructive',
                            )}
                        >
                            {kpi.value}
                        </span>
                    </Link>
                ))}
            </div>

            <section className="enter rounded-2xl border border-ebony-800 bg-ink p-7 text-linen dark:bg-ebony-900">
                <h2 className="mb-6 text-[22px] font-semibold">
                    L’atelier en ce moment
                </h2>
                <ul className="stagger flex flex-wrap gap-y-6">
                    {stations.map((station, i) => (
                        <li key={station.name} className="flex-[1_1_130px]">
                            <span className="block font-display text-[56px] leading-none font-semibold">
                                {station.count}
                            </span>
                            <span className="my-3 flex items-center">
                                <span
                                    className={cn(
                                        'size-3.5 rounded-full',
                                        station.count > 0
                                            ? 'bg-amber'
                                            : 'bg-ebony-600',
                                    )}
                                />
                                {i < stations.length - 1 && (
                                    <span className="flow h-1 flex-1" />
                                )}
                            </span>
                            <span className="opacity-80">{station.name}</span>
                        </li>
                    ))}
                </ul>
            </section>

            <div className="mt-5 flex flex-wrap gap-5">
                <TicketList
                    title="En retard"
                    rows={board.late}
                    empty="Aucun dossier en retard."
                />
                <TicketList
                    title="Prêts à remettre"
                    rows={board.ready}
                    empty="Rien à remettre pour l’instant."
                />
                <section className="panel flex-[1_1_320px]">
                    <h2 className="mb-2 text-[22px] font-semibold">
                        Rendez-vous du jour
                    </h2>
                    {board.appointments.length === 0 && (
                        <p className="text-muted-foreground">
                            Aucun rendez-vous aujourd’hui.
                        </p>
                    )}
                    <ul className="stagger">
                        {board.appointments.map((row) => (
                            <li key={row.id}>
                                <Link
                                    href={`/tickets/${row.id}`}
                                    className="flex gap-3 py-2.5 transition-all hover:translate-x-1"
                                >
                                    <strong className="w-12">{row.at}</strong>
                                    <span className="flex-1 border-l-4 border-amber pl-3">
                                        {row.contact_name}
                                        <span className="block text-[13px] text-muted-foreground">
                                            {row.technician ?? 'Non affecté'},{' '}
                                            {statusLabels[row.status]}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>

            <div className="mt-5 flex flex-wrap gap-5">
                <section className="panel flex-[1_1_320px]">
                    <h2 className="mb-4 text-[22px] font-semibold">
                        Demandes reçues, 7 jours
                    </h2>
                    <Bars
                        values={board.received.map((r) => ({
                            date: r.date,
                            value: r.count,
                        }))}
                        format={(v) => `${v} demande(s)`}
                    />
                </section>
                {board.money && (
                    <section className="panel flex-[1_1_320px]">
                        <h2 className="mb-4 text-[22px] font-semibold">
                            Encaissements, 7 jours
                        </h2>
                        <Bars
                            values={board.money.week.map((r) => ({
                                date: r.date,
                                value: r.total,
                            }))}
                            format={xof}
                        />
                        <ul className="mt-4">
                            {today.map(([method, total]) => (
                                <li
                                    key={method}
                                    className="flex justify-between border-t py-2"
                                >
                                    <span>{methods[method] ?? method}</span>
                                    <strong>{xof(Number(total))}</strong>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {board.lowStock && (
                    <section className="panel flex-[1_1_280px]">
                        <h2 className="mb-4 text-[22px] font-semibold">
                            Stock à surveiller
                        </h2>
                        {board.lowStock.length === 0 && (
                            <p className="text-muted-foreground">
                                Aucun article sous son seuil.
                            </p>
                        )}
                        {board.lowStock.map((item) => (
                            <div key={item.name} className="mb-3.5">
                                <p className="flex justify-between gap-2">
                                    <span>{item.name}</span>
                                    <strong>
                                        {item.available} sur {item.minimum}
                                    </strong>
                                </p>
                                <div className="mt-1.5 h-[7px] rounded-full bg-muted">
                                    <div
                                        className="grow-x h-full rounded-full bg-destructive"
                                        style={{
                                            width: `${Math.min(100, Math.max(4, (item.available / item.minimum) * 100))}%`,
                                        }}
                                    />
                                </div>
                            </div>
                        ))}
                    </section>
                )}
            </div>
        </>
    );
}
