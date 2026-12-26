import { Link } from '@inertiajs/react';
import Logo from '@/components/logo';
import ThemeButton from '@/components/theme-button';

export default function PublicLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    return (
        <div className="circuit flex min-h-svh flex-col">
            <header className="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 p-5">
                <Link href="/">
                    <Logo />
                </Link>
                <ThemeButton />
            </header>
            <main className="mx-auto w-full max-w-5xl flex-1 px-5 pb-16">
                {children}
            </main>
            <footer className="border-t bg-card">
                <nav
                    aria-label="Informations"
                    className="mx-auto flex w-full max-w-5xl flex-wrap items-center gap-x-6 gap-y-1 px-5 py-5 text-sm"
                >
                    <span className="mr-auto text-muted-foreground">
                        ATAABA TechCare
                    </span>
                    {[
                        ['/aide', 'Aide et support'],
                        ['/confidentialite', 'Confidentialité'],
                        ['/conditions', 'Conditions d’utilisation'],
                    ].map(([href, label]) => (
                        <Link
                            key={href}
                            href={href}
                            className="py-2 underline-offset-4 hover:underline"
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
            </footer>
        </div>
    );
}
