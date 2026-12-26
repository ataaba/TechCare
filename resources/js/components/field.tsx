import { cn } from '@/lib/utils';

export const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2.5 text-foreground transition-shadow focus:ring-4 focus:ring-amber/30 focus:outline-none';

export function Field({
    label,
    error,
    className,
    children,
}: {
    label: string;
    error?: string;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <label
            className={cn(
                'flex flex-col gap-1.5 text-[13px] text-muted-foreground',
                className,
            )}
        >
            {label}
            <span className="text-[15px] text-foreground">{children}</span>
            {error && <span className="text-destructive">{error}</span>}
        </label>
    );
}

type ActionProps = React.ButtonHTMLAttributes<HTMLButtonElement> & {
    tone?: 'primary' | 'secondary' | 'ghost';
};

export function Action({
    tone = 'primary',
    className,
    type = 'submit',
    ...props
}: ActionProps) {
    return (
        <button
            type={type}
            className={cn(
                'rounded-full px-5 py-2.5 font-semibold transition-all hover:-translate-y-0.5 active:scale-[0.97] disabled:pointer-events-none disabled:opacity-50',
                tone === 'primary' && 'bg-amber text-ink',
                tone === 'secondary' && 'bg-ebony-700 text-white',
                tone === 'ghost' && 'border border-input bg-card font-medium',
                className,
            )}
            {...props}
        />
    );
}

export function Panel({
    title,
    action,
    children,
}: {
    title: string;
    action?: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <section className="panel enter">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-[22px] font-semibold">{title}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}
