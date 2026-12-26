import { Link } from '@inertiajs/react';
import Logo from '@/components/logo';
import ThemeButton from '@/components/theme-button';

/** Plein écran, sans menu : la tablette peut être tendue au client. */
export default function DeskLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    return (
        <div className="circuit flex min-h-svh flex-col">
            <header className="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 p-5">
                <Logo />
                <div className="flex items-center gap-3">
                    <ThemeButton />
                    <Link
                        href="/tickets"
                        className="rounded-full border bg-card px-4 py-2 text-sm"
                    >
                        Quitter
                    </Link>
                </div>
            </header>
            <main className="mx-auto w-full max-w-3xl flex-1 px-5 pb-10">
                {children}
            </main>
        </div>
    );
}
