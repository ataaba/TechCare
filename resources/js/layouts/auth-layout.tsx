import { Link } from '@inertiajs/react';
import Logo from '@/components/logo';
import TicketWire from '@/components/ticket-wire';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex min-h-svh flex-wrap">
            <aside className="flex flex-[1_1_380px] flex-col justify-between gap-12 bg-ink p-8 text-linen lg:p-14">
                <Link href="/">
                    <Logo />
                </Link>
                <p className="max-w-md font-display text-4xl leading-none font-bold lg:text-6xl">
                    Reprenez le fil là où vous l’avez laissé.
                </p>
                <TicketWire status="en_intervention" compact />
            </aside>
            <main className="circuit flex flex-[1_1_440px] items-center justify-center p-6">
                <div className="enter flex w-full max-w-sm flex-col gap-6">
                    <div>
                        <h1 className="text-4xl leading-tight font-bold">
                            {title}
                        </h1>
                        <p className="mt-2 text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
