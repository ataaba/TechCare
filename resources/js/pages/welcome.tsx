import { Head, Link, usePage } from '@inertiajs/react';
import {
    Camera,
    Check,
    Coins,
    Package,
    Smartphone,
    Tablet,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import TicketWire from '@/components/ticket-wire';
import type { TicketStatus } from '@/lib/tickets';
import { cn } from '@/lib/utils';

const journey: {
    status: TicketStatus;
    name: string;
    text: string;
    note: string;
}[] = [
    {
        status: 'recue',
        name: 'Demande reçue',
        text: 'Le client dépose sa demande en ligne ou au comptoir.',
        note: 'Votre numéro de dossier vous est envoyé.',
    },
    {
        status: 'diagnostic',
        name: 'En diagnostic',
        text: 'Le technicien note ce qu’il trouve, photos à l’appui.',
        note: 'Votre appareil est entre les mains du technicien.',
    },
    {
        status: 'devis_en_attente',
        name: 'Devis à accepter',
        text: 'Le devis part, le client l’accepte depuis son téléphone.',
        note: 'Votre devis attend votre réponse.',
    },
    {
        status: 'en_intervention',
        name: 'En intervention',
        text: 'La réparation avance, les pièces sortent du stock.',
        note: 'Devis accepté, la réparation commence.',
    },
    {
        status: 'livree',
        name: 'Livrée',
        text: 'L’appareil est remis, signé, facturé et garanti.',
        note: 'Appareil remis. Donnez-nous votre avis.',
    },
];

const roles = [
    {
        name: 'Accueil',
        icon: Tablet,
        title: 'Une demande saisie en quatre gestes',
        points: [
            'Écran tablette à gros boutons, remis à zéro après chaque client',
            'Le client déjà venu est reconnu à son numéro',
            'Bon de dépôt signé à l’écran',
        ],
    },
    {
        name: 'Technicien',
        icon: Camera,
        title: 'L’ordre de travail dans la poche',
        points: [
            'Liste de contrôle, temps passé et pièces utilisées',
            'Photos et vidéos avant et après',
            'Contrôle qualité avant de rendre l’appareil',
        ],
    },
    {
        name: 'Responsable',
        icon: Package,
        title: 'Voir ce qui bloque avant que le client appelle',
        points: [
            'Délais surveillés selon l’urgence',
            'Planning des techniciens',
            'Stock, réservations et contrats de maintenance',
        ],
    },
    {
        name: 'Caisse',
        icon: Coins,
        title: 'Chaque franc a sa trace',
        points: [
            'Factures reprises du devis accepté',
            'Espèces, Wave, Orange Money ou virement',
            'Ouverture et clôture de caisse',
        ],
    },
    {
        name: 'Client',
        icon: Smartphone,
        title: 'Suivre sans créer de compte',
        points: [
            'Un lien envoyé par e-mail ouvre le dossier',
            'Le devis s’accepte ou se refuse depuis le téléphone',
            'Messages avec l’atelier au même endroit',
        ],
    },
];

const trades = [
    'Informatique',
    'Réseaux',
    'Vidéosurveillance',
    'Solaire',
    'Froid et climatisation',
    'Téléphonie',
    'Électroménager',
];

const button =
    'rounded-full px-7 py-3.5 font-semibold transition-transform hover:-translate-y-0.5';

export default function Welcome() {
    const { auth, signupEnabled } = usePage().props;
    const [step, setStep] = useState(0);
    const [paused, setPaused] = useState(false);
    const [role, setRole] = useState(0);
    const Icon = roles[role].icon;

    // Le dossier de démonstration avance tout seul, sauf si l'on choisit une étape ou si les animations sont réduites.
    useEffect(() => {
        if (
            paused ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        const timer = window.setInterval(
            () => setStep((s) => (s + 1) % journey.length),
            2600,
        );

        return () => window.clearInterval(timer);
    }, [paused]);

    const actions = (
        <div className="flex flex-wrap gap-3">
            <Link
                href={auth.user ? '/dashboard' : '/login'}
                className={`${button} bg-amber text-ink`}
            >
                {auth.user ? 'Ouvrir mon atelier' : 'Se connecter'}
            </Link>
            {!auth.user && !!signupEnabled && (
                <Link
                    href="/inscription"
                    className={`${button} border border-input bg-card`}
                >
                    Créer un compte entreprise
                </Link>
            )}
        </div>
    );

    return (
        <>
            <Head title="Le service après-vente, fil par fil" />

            <div className="mt-8 flex flex-wrap items-center gap-10">
                <div className="min-w-0 flex-[3_1_420px]">
                    <h1 className="enter text-5xl leading-[0.95] font-extrabold sm:text-7xl">
                        Chaque réparation suivie jusqu’à la remise.
                    </h1>
                    <p className="enter mt-5 mb-7 max-w-xl text-lg text-muted-foreground">
                        ATAABA TechCare réunit les demandes, les devis,
                        l’atelier, la caisse et le stock de votre service
                        après-vente.
                    </p>
                    {actions}
                </div>

                {/* Le bon de suivi tel que le client le voit : il s'allonge à chaque étape. */}
                <div
                    className="enter flex-[2_1_300px] rotate-2 transition-transform duration-500 hover:rotate-0"
                    aria-hidden="true"
                >
                    <div className="rounded-t-2xl bg-ink px-5 py-4 text-linen dark:bg-ebony-900">
                        <p className="text-[13px] opacity-70">
                            Dossier d’exemple
                        </p>
                        <p
                            key={step}
                            className="enter font-display text-2xl font-bold text-amber"
                        >
                            {journey[step].name}
                        </p>
                    </div>
                    <div className="min-h-72 space-y-2 border-x border-b border-dashed bg-card p-4">
                        {journey.slice(0, step + 1).map((j, i) => (
                            <p
                                key={j.status}
                                className={cn(
                                    'enter flex items-start gap-2 rounded-xl px-3 py-2 text-sm',
                                    i === step
                                        ? 'bg-amber/25'
                                        : 'text-muted-foreground',
                                )}
                            >
                                <Check className="mt-0.5 size-4 flex-none" />
                                {j.note}
                            </p>
                        ))}
                    </div>
                </div>
            </div>

            <section className="mt-16" aria-label="Le parcours d’un dossier">
                <TicketWire status={journey[step].status} />
                <p
                    key={step}
                    className="enter mt-5 min-h-16 font-display text-2xl font-semibold sm:text-3xl"
                    aria-live={paused ? 'polite' : 'off'}
                >
                    {journey[step].text}
                </p>
                <div className="flex gap-1">
                    {journey.map((j, i) => (
                        <button
                            key={j.status}
                            type="button"
                            aria-label={`Étape ${i + 1} : ${j.name}`}
                            aria-pressed={i === step}
                            onClick={() => {
                                setStep(i);
                                setPaused(true);
                            }}
                            className="flex h-8 items-center px-1"
                        >
                            <span
                                className={cn(
                                    'h-2.5 rounded-full transition-all duration-500',
                                    i === step
                                        ? 'w-12 bg-amber'
                                        : 'w-2.5 bg-muted-foreground/30',
                                )}
                            />
                        </button>
                    ))}
                </div>
            </section>

            <section className="mt-20">
                <h2 className="text-3xl font-bold sm:text-4xl">
                    Un même dossier, cinq points de vue
                </h2>
                <div className="mt-6 flex flex-wrap gap-2" role="tablist">
                    {roles.map((r, i) => (
                        <button
                            key={r.name}
                            type="button"
                            role="tab"
                            aria-selected={i === role}
                            onClick={() => setRole(i)}
                            className={cn(
                                'min-h-11 rounded-full border px-5 transition-all',
                                i === role
                                    ? 'border-amber bg-amber font-semibold text-ink'
                                    : 'bg-card hover:-translate-y-0.5',
                            )}
                        >
                            {r.name}
                        </button>
                    ))}
                </div>
                <div
                    key={role}
                    className="enter mt-4 flex flex-wrap items-center gap-8 rounded-3xl bg-ink p-8 text-linen dark:bg-ebony-900"
                >
                    <Icon
                        className="size-24 flex-none text-amber"
                        strokeWidth={1.2}
                    />
                    <div className="min-w-0 flex-[1_1_320px]">
                        <h3 className="text-2xl font-bold sm:text-3xl">
                            {roles[role].title}
                        </h3>
                        <ul className="stagger mt-4 space-y-2">
                            {roles[role].points.map((point) => (
                                <li key={point} className="flex gap-3">
                                    <Check className="mt-1 size-4 flex-none text-amber" />
                                    {point}
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </section>

            <section className="mt-20">
                <h2 className="text-3xl font-bold sm:text-4xl">
                    Fait pour ceux qui réparent et qui installent
                </h2>
                <ul className="mt-6 flex flex-wrap gap-3">
                    {trades.map((trade) => (
                        <li
                            key={trade}
                            className="rounded-full border bg-card px-5 py-3 text-lg transition-all hover:-translate-y-1 hover:border-amber"
                        >
                            {trade}
                        </li>
                    ))}
                </ul>
            </section>

            <section className="mt-20 flex flex-wrap items-center justify-between gap-6 rounded-3xl bg-amber p-8 text-ink sm:p-12">
                <h2 className="max-w-md text-3xl font-extrabold sm:text-4xl">
                    Prêt à ne plus perdre un dossier ?
                </h2>
                <div className="flex flex-wrap gap-3">
                    <Link
                        href={auth.user ? '/dashboard' : '/login'}
                        className={`${button} bg-ink text-linen`}
                    >
                        {auth.user ? 'Ouvrir mon atelier' : 'Se connecter'}
                    </Link>
                    <Link
                        href="/aide"
                        className={`${button} border border-ink`}
                    >
                        Lire l’aide
                    </Link>
                </div>
            </section>
        </>
    );
}
