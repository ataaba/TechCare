import { usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';

/** Logo fourni par le serveur ; à défaut, un emplacement réservé. */
export default function Logo({ className }: { className?: string }) {
    const { logo, name } = usePage().props;

    if (logo) {
        return (
            <img
                src={logo}
                alt={name}
                className={cn('h-9 w-auto', className)}
            />
        );
    }

    return (
        <span className={cn('inline-flex items-center gap-2.5', className)}>
            <span
                aria-hidden="true"
                className="flex size-9 items-center justify-center rounded-lg border-2 border-dashed border-amber text-[10px] font-semibold"
            >
                Logo
            </span>
            <span className="font-display text-xl font-extrabold">ATAABA</span>
        </span>
    );
}
