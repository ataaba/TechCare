import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Menu, Moon, Sun, UserRound } from 'lucide-react';
import { useState } from 'react';
import Logo from '@/components/logo';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useAppearance } from '@/hooks/use-appearance';
import { navigation, platformNavigation } from '@/lib/navigation';
import { pourTheme } from '@/lib/theme-transition';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

/** Liens du menu, communs au bandeau latéral et au menu du téléphone. */
function Navigation({ onNavigate }: { onNavigate?: () => void }) {
    const { auth } = usePage().props;
    const path = usePage().url.split('?')[0];
    const permissions = auth.permissions ?? [];

    return (
        <nav
            aria-label="Menu principal"
            className="flex flex-col gap-4 px-3 pb-5"
        >
            {(auth.user?.tenant_id ? navigation : platformNavigation).map(
                (group) => {
                    const items = group.items.filter(
                        (item) =>
                            !item.permission ||
                            permissions.includes(item.permission),
                    );

                    return (
                        items.length > 0 && (
                            <div
                                key={group.title}
                                className="flex flex-col gap-0.5"
                            >
                                <p className="px-2.5 pb-1 text-[13px] text-moss">
                                    {group.title}
                                </p>
                                {items.map((item) => {
                                    const current =
                                        path === item.href ||
                                        path.startsWith(`${item.href}/`);

                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            onClick={onNavigate}
                                            aria-current={
                                                current ? 'page' : undefined
                                            }
                                            className={cn(
                                                'flex items-center gap-2.5 rounded-lg px-2.5 py-2 transition-all',
                                                current
                                                    ? 'bg-amber font-semibold text-ink'
                                                    : 'hover:translate-x-1 hover:bg-ebony-800',
                                            )}
                                        >
                                            <item.icon className="size-[18px] flex-none" />
                                            {item.label}
                                        </Link>
                                    );
                                })}
                            </div>
                        )
                    );
                },
            )}
        </nav>
    );
}

export default function AppLayout({
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const { auth } = usePage().props;
    const { url } = usePage();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const [open, setOpen] = useState(false);
    const dark = resolvedAppearance === 'dark';
    const path = url.split('?')[0];
    // Refus du serveur qui ne concerne pas un champ précis : toujours visible.
    const errors = Object.values(usePage().props.errors ?? {});

    return (
        <div className="flex min-h-svh flex-col lg:flex-row">
            {/* Ordinateur : menu fixe sur le côté. */}
            <aside className="hidden bg-sidebar text-sidebar-foreground lg:sticky lg:top-0 lg:block lg:h-svh lg:w-60 lg:flex-none lg:overflow-y-auto">
                <div className="p-4">
                    <Link href="/dashboard" className="text-linen">
                        <Logo />
                    </Link>
                </div>
                <Navigation />
            </aside>

            {/* Téléphone et tablette : barre en haut, menu par-dessus la page. */}
            <div className="sticky top-0 z-40 flex items-center justify-between bg-sidebar p-4 text-sidebar-foreground lg:hidden">
                <Link href="/dashboard" className="text-linen">
                    <Logo />
                </Link>
                <Sheet open={open} onOpenChange={setOpen}>
                    <SheetTrigger className="p-2" aria-label="Menu">
                        <Menu className="size-6" />
                    </SheetTrigger>
                    <SheetContent
                        side="left"
                        aria-describedby={undefined}
                        className="w-72 max-w-[85vw] gap-0 overflow-y-auto border-0 bg-sidebar text-sidebar-foreground"
                    >
                        <SheetTitle className="p-4 text-linen">
                            <Logo />
                        </SheetTitle>
                        <Navigation onNavigate={() => setOpen(false)} />
                    </SheetContent>
                </Sheet>
            </div>

            <div className="circuit flex min-w-0 flex-1 flex-col">
                <header className="flex flex-wrap items-center justify-end gap-3 px-4 pt-4 text-sm text-muted-foreground sm:px-8">
                    <Link
                        href="/settings/profile"
                        title="Mon compte"
                        className="mr-auto flex items-center gap-2 text-foreground hover:underline"
                    >
                        <UserRound className="size-4" />
                        {auth.user?.name}
                    </Link>
                    <button
                        type="button"
                        onClick={() =>
                            pourTheme(() =>
                                updateAppearance(dark ? 'light' : 'dark'),
                            )
                        }
                        className="flex items-center gap-2 rounded-full border bg-card px-4 py-2 text-foreground transition-transform hover:-translate-y-0.5"
                    >
                        {dark ? (
                            <Sun className="size-4" />
                        ) : (
                            <Moon className="size-4" />
                        )}
                        <span className="sr-only sm:not-sr-only">
                            {dark ? 'Thème clair' : 'Thème sombre'}
                        </span>
                    </button>
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        onClick={() => router.flushAll()}
                        data-test="logout-button"
                        className="flex items-center gap-2 rounded-full border bg-card px-4 py-2 text-foreground transition-transform hover:-translate-y-0.5"
                    >
                        <LogOut className="size-4" />
                        <span className="sr-only sm:not-sr-only">
                            Se déconnecter
                        </span>
                    </Link>
                </header>
                {errors.length > 0 && (
                    <div
                        role="alert"
                        className="enter mx-4 mt-4 rounded-xl border border-destructive bg-card px-4 py-3 text-destructive sm:mx-8"
                    >
                        {errors.map((message) => (
                            <p key={String(message)}>{String(message)}</p>
                        ))}
                    </div>
                )}
                <main key={path} className="enter flex-1 px-4 py-6 sm:px-8">
                    {children}
                </main>
            </div>
        </div>
    );
}
