import { flushSync } from 'react-dom';

/** Bord d'eau : une vague qui descend. `level` en % de la hauteur, `amplitude` des ondulations. */
const water = (level: number, amplitude: number, phase: number) => {
    const points = Array.from({ length: 90 }, (_, i) => {
        const x = (i / 89) * 100;
        const y =
            level +
            Math.sin((i / 89) * Math.PI * 4 + phase) * amplitude +
            Math.sin((i / 89) * Math.PI * 9 - phase * 1.7) * amplitude * 0.45;

        return `${x}% ${y}%`;
    });

    return `polygon(0% -30%, 100% -30%, ${points.reverse().join(', ')})`;
};

/** Applique le changement de thème en le « versant » sur l'écran, si le navigateur le permet. */
export function pourTheme(apply: () => void) {
    if (
        !document.startViewTransition ||
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    ) {
        apply();

        return;
    }

    const transition = document.startViewTransition(() => flushSync(apply));

    void transition.ready.then(() => {
        const frames = Array.from({ length: 9 }, (_, i) => {
            const t = i / 8;

            return {
                clipPath: water(
                    -12 + t * t * 40 + t * 90,
                    8 * Math.sin(t * Math.PI) + 2,
                    t * 9,
                ),
            };
        });

        document.documentElement.animate(frames, {
            duration: 1100,
            easing: 'cubic-bezier(0.45, 0.05, 0.35, 1)',
            fill: 'both',
            pseudoElement: '::view-transition-new(root)',
        });
    });
}
