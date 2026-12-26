import { useRef } from 'react';

/** Signature au doigt ou à la souris ; rend une image PNG en « data URL ». */
export default function SignaturePad({
    label,
    onChange,
}: {
    label: string;
    onChange: (dataUrl: string) => void;
}) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);

    const point = (e: React.PointerEvent<HTMLCanvasElement>) => {
        const box = e.currentTarget.getBoundingClientRect();

        return [
            (e.clientX - box.left) * (e.currentTarget.width / box.width),
            (e.clientY - box.top) * (e.currentTarget.height / box.height),
        ] as const;
    };

    const stop = () => {
        if (drawing.current && canvas.current) {
            onChange(canvas.current.toDataURL('image/png'));
        }

        drawing.current = false;
    };

    return (
        <div className="flex flex-col gap-1.5">
            <div className="flex justify-between text-[13px] text-muted-foreground">
                <span>{label}</span>
                <button
                    type="button"
                    className="underline"
                    onClick={() => {
                        canvas.current
                            ?.getContext('2d')
                            ?.clearRect(
                                0,
                                0,
                                canvas.current.width,
                                canvas.current.height,
                            );
                        onChange('');
                    }}
                >
                    Effacer
                </button>
            </div>
            <canvas
                ref={canvas}
                width={600}
                height={180}
                role="img"
                aria-label={label}
                // Fond blanc : la signature reste lisible dans les deux thèmes et sur les PDF.
                className="w-full touch-none rounded-xl border-2 border-dashed border-input bg-white"
                onPointerDown={(e) => {
                    const context = e.currentTarget.getContext('2d');

                    if (!context) {
                        return;
                    }

                    drawing.current = true;
                    e.currentTarget.setPointerCapture(e.pointerId);
                    context.lineWidth = 3;
                    context.lineCap = 'round';
                    context.strokeStyle = '#101213';
                    context.beginPath();
                    context.moveTo(...point(e));
                }}
                onPointerMove={(e) => {
                    const context = e.currentTarget.getContext('2d');

                    if (drawing.current && context) {
                        context.lineTo(...point(e));
                        context.stroke();
                    }
                }}
                onPointerUp={stop}
                onPointerCancel={stop}
            />
        </div>
    );
}
