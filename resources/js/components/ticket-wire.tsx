import { isBlocked, wirePosition, wireSteps } from '@/lib/tickets';
import type { TicketStatus } from '@/lib/tickets';
import { cn } from '@/lib/utils';

/** Le fil du dossier : la partie franchie est alimentée, un blocage passe au rouge. */
export default function TicketWire({
    status,
    compact = false,
}: {
    status: TicketStatus;
    compact?: boolean;
}) {
    const at = wirePosition(status);
    const blocked = isBlocked(status);

    if (compact) {
        return (
            <span
                aria-hidden="true"
                className="flex gap-0.5 rounded-full bg-ebony-800 p-[3px]"
            >
                {wireSteps.map((step, i) => (
                    <span
                        key={step}
                        className={cn(
                            'h-[5px] flex-1 rounded-full',
                            i < at || (i === at && !blocked)
                                ? 'bg-amber'
                                : i === at
                                  ? 'bg-destructive'
                                  : 'bg-ebony-600',
                        )}
                    />
                ))}
            </span>
        );
    }

    return (
        <ol className="flex flex-wrap gap-y-4 rounded-2xl border border-ebony-800 bg-ink px-6 py-6 text-linen dark:bg-ebony-900">
            {wireSteps.map((step, i) => (
                <li
                    key={step}
                    className="flex-[1_1_110px]"
                    aria-current={i === at ? 'step' : undefined}
                >
                    <span className="flex items-center">
                        <span
                            className={cn(
                                'size-3.5 rounded-full border-2',
                                i <= at
                                    ? 'border-amber bg-amber'
                                    : 'border-ebony-600',
                                i === at && !blocked && 'pulse-amber',
                                i === at &&
                                    blocked &&
                                    'border-destructive bg-destructive',
                            )}
                        />
                        {i < wireSteps.length - 1 && (
                            <span
                                className={cn(
                                    'h-[3px] flex-1',
                                    i < at ? 'flow' : 'bg-ebony-800',
                                )}
                            />
                        )}
                    </span>
                    <span
                        className={cn(
                            'mt-2.5 block text-sm',
                            i > at && 'opacity-55',
                        )}
                    >
                        {step}
                    </span>
                </li>
            ))}
        </ol>
    );
}
