import { Moon, Sun } from 'lucide-react';
import { useAppearance } from '@/hooks/use-appearance';
import { pourTheme } from '@/lib/theme-transition';

export default function ThemeButton() {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';

    return (
        <button
            type="button"
            onClick={() =>
                pourTheme(() => updateAppearance(dark ? 'light' : 'dark'))
            }
            className="inline-flex items-center gap-2 rounded-full border bg-card px-4 py-2 text-foreground transition-transform hover:-translate-y-0.5"
        >
            {dark ? <Sun className="size-4" /> : <Moon className="size-4" />}
            <span className="sr-only sm:not-sr-only">
                {dark ? 'Thème clair' : 'Thème sombre'}
            </span>
        </button>
    );
}
