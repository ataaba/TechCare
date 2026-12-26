import { Head, Link } from '@inertiajs/react';
import { Mail, Phone, Search } from 'lucide-react';
import { useState } from 'react';
import { control } from '@/components/field';
import { cn } from '@/lib/utils';

type Props = { contact: { email: string | null; phone: string | null } };

const questions = {
    Client: [
        [
            'Comment faire une demande ?',
            'Utilisez le lien ou le code QR donné par votre atelier, décrivez la panne et envoyez. Aucun compte n’est nécessaire.',
        ],
        [
            'Comment suivre mon appareil ?',
            'Ouvrez le lien reçu par e-mail. S’il a expiré, demandez un nouveau code sur la page de suivi de votre atelier.',
        ],
        [
            'Comment répondre à un devis ?',
            'Depuis la page de votre dossier, acceptez ou refusez. Une question sur le prix ? Écrivez à l’atelier avant de répondre.',
        ],
        [
            'Je ne reçois pas les e-mails.',
            'Regardez dans les courriers indésirables, puis vérifiez avec l’atelier que votre adresse est bien écrite.',
        ],
    ],
    Équipe: [
        [
            'J’ai oublié mon mot de passe.',
            'Sur la page de connexion, choisissez « Mot de passe oublié ». Un lien vous est envoyé par e-mail.',
        ],
        [
            'Comment ajouter un collègue ?',
            'L’administrateur ouvre « Utilisateurs », ajoute la personne et choisit son rôle. Elle reçoit un lien pour créer son mot de passe.',
        ],
        [
            'Pourquoi un bouton n’apparaît-il pas ?',
            'Chaque rôle ne voit que ses actions, et certaines n’existent qu’à une étape précise du dossier.',
        ],
        [
            'Comment saisir une demande au comptoir ?',
            'Ouvrez « Accueil tablette » : quatre étapes, puis l’écran revient à zéro pour le client suivant.',
        ],
        [
            'Comment faire intervenir le support ?',
            'L’administrateur ouvre « Accès support », indique le motif et la durée. L’accès est en lecture seule et peut être retiré à tout moment.',
        ],
    ],
};
type Audience = keyof typeof questions;

const plain = (text: string) =>
    text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();

export default function Help({ contact }: Props) {
    const [audience, setAudience] = useState<Audience>('Client');
    const [search, setSearch] = useState('');
    // Une recherche couvre tout ; sinon on montre les questions du public choisi.
    const found = search.trim()
        ? Object.values(questions)
              .flat()
              .filter(([q, a]) => plain(`${q} ${a}`).includes(plain(search)))
        : questions[audience];

    return (
        <>
            <Head title="Aide et support" />
            <h1 className="enter mt-6 text-4xl font-extrabold sm:text-5xl">
                Aide et support
            </h1>
            <label className="enter relative mt-6 block max-w-xl">
                <span className="sr-only">Rechercher dans l’aide</span>
                <Search className="absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted-foreground" />
                <input
                    type="search"
                    placeholder="Rechercher : devis, mot de passe…"
                    className={cn(control, 'min-h-13 pl-12 text-lg')}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            </label>
            {!search.trim() && (
                <div className="mt-5 flex gap-2" role="tablist">
                    {(Object.keys(questions) as Audience[]).map((name) => (
                        <button
                            key={name}
                            type="button"
                            role="tab"
                            aria-selected={audience === name}
                            onClick={() => setAudience(name)}
                            className={cn(
                                'min-h-11 rounded-full border px-5 transition-all',
                                audience === name
                                    ? 'border-amber bg-amber font-semibold text-ink'
                                    : 'bg-card hover:-translate-y-0.5',
                            )}
                        >
                            {name}
                        </button>
                    ))}
                </div>
            )}
            <div key={audience} className="stagger mt-5 max-w-2xl">
                {found.map(([question, answer]) => (
                    <details
                        key={question}
                        className="panel mb-3 open:border-amber"
                    >
                        <summary className="cursor-pointer text-lg font-semibold">
                            {question}
                        </summary>
                        <p className="enter mt-3 text-muted-foreground">
                            {answer}
                        </p>
                    </details>
                ))}
                {found.length === 0 && (
                    <p className="text-muted-foreground">
                        Rien ne correspond. Essayez un autre mot.
                    </p>
                )}
            </div>
            <section className="mt-10 max-w-2xl">
                <h2 className="text-2xl font-bold">Nous joindre</h2>
                <p className="mt-2 text-muted-foreground">
                    Pour une réparation en cours, contactez d’abord l’atelier
                    qui la suit, depuis la page de votre dossier.
                </p>
                <div className="mt-4 flex flex-wrap gap-3">
                    {contact.email && (
                        <a
                            href={`mailto:${contact.email}`}
                            className="flex min-h-12 items-center gap-2 rounded-full bg-amber px-6 font-semibold text-ink"
                        >
                            <Mail className="size-5" />
                            {contact.email}
                        </a>
                    )}
                    {contact.phone && (
                        <a
                            href={`tel:${contact.phone}`}
                            className="flex min-h-12 items-center gap-2 rounded-full border bg-card px-6"
                        >
                            <Phone className="size-5" />
                            {contact.phone}
                        </a>
                    )}
                </div>
                <p className="mt-4 text-sm">
                    <Link href="/confidentialite" className="underline">
                        Questions sur vos données
                    </Link>
                </p>
            </section>
        </>
    );
}
