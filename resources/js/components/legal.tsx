import { Head } from '@inertiajs/react';

/** Ce qu'ATAABA doit encore fournir : bien visible, pour ne jamais partir en ligne par oubli. */
export function Todo({ children }: { children: React.ReactNode }) {
    return (
        <mark className="rounded bg-amber/40 px-1.5 text-foreground">
            À compléter : {children}
        </mark>
    );
}

export default function Legal({
    title,
    intro,
    sections,
}: {
    title: string;
    intro: string;
    sections: { id: string; title: string; body: React.ReactNode }[];
}) {
    return (
        <>
            <Head title={title} />
            <h1 className="enter mt-6 text-4xl font-extrabold sm:text-5xl">
                {title}
            </h1>
            <p className="enter mt-3 max-w-2xl text-lg text-muted-foreground">
                {intro}
            </p>
            <p className="mt-4 max-w-2xl rounded-xl border border-amber px-4 py-3 text-sm">
                Projet de texte, à faire relire par un juriste avant la mise en
                ligne.
            </p>
            <div className="mt-8 flex flex-col gap-10 lg:flex-row">
                <nav
                    aria-label="Sommaire"
                    className="lg:sticky lg:top-6 lg:w-56 lg:flex-none lg:self-start"
                >
                    <ol className="flex flex-col gap-1 border-l">
                        {sections.map((s) => (
                            <li key={s.id}>
                                <a
                                    href={`#${s.id}`}
                                    className="-ml-px block border-l-2 border-transparent py-1 pl-4 text-muted-foreground transition-colors hover:border-amber hover:text-foreground"
                                >
                                    {s.title}
                                </a>
                            </li>
                        ))}
                    </ol>
                </nav>
                <div className="max-w-2xl min-w-0 flex-1">
                    {sections.map((s) => (
                        <section
                            key={s.id}
                            id={s.id}
                            className="mb-9 scroll-mt-6 space-y-3 leading-relaxed [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5"
                        >
                            <h2 className="text-2xl font-bold">{s.title}</h2>
                            {s.body}
                        </section>
                    ))}
                </div>
            </div>
        </>
    );
}
