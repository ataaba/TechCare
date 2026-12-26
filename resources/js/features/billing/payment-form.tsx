import { useForm } from '@inertiajs/react';
import { Action, control, Field } from '@/components/field';
import { xof } from '@/lib/format';

export const methods: Record<string, string> = {
    especes: 'Espèces',
    wave: 'Wave',
    orange_money: 'Orange Money',
    virement: 'Virement',
    en_ligne: 'En ligne',
};

/** La clé d'idempotence empêche qu'un double clic encaisse deux fois ; elle change après chaque succès. */
export default function PaymentForm({
    url,
    due,
    refund,
}: {
    url: string;
    due: number;
    refund: boolean;
}) {
    const form = useForm({
        amount: !refund && due > 0 ? String(due) : '',
        method: 'especes',
        external_reference: '',
        note: '',
        idempotency_key: crypto.randomUUID(),
    });

    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();

                if (
                    refund &&
                    !window.confirm(
                        `Rembourser ${xof(Number(form.data.amount))} ?`,
                    )
                ) {
                    return;
                }

                form.transform((data) => ({
                    ...data,
                    refund,
                    external_reference: data.external_reference || null,
                    note: data.note || null,
                }));
                form.post(url, {
                    preserveScroll: true,
                    onSuccess: () =>
                        form.setData({
                            amount: '',
                            method: 'especes',
                            external_reference: '',
                            note: '',
                            idempotency_key: crypto.randomUUID(),
                        }),
                });
            }}
        >
            <Field
                label="Montant (F)"
                error={form.errors.amount}
                className="flex-[1_1_160px]"
            >
                <input
                    type="number"
                    min={1}
                    required
                    className={control}
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
            </Field>
            <Field
                label="Mode"
                error={form.errors.method}
                className="flex-[1_1_160px]"
            >
                <select
                    className={control}
                    value={form.data.method}
                    onChange={(e) => form.setData('method', e.target.value)}
                >
                    {Object.entries(methods)
                        .filter(([k]) => k !== 'en_ligne')
                        .map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                </select>
            </Field>
            {form.data.method !== 'especes' && (
                <Field
                    label="Référence de la transaction"
                    error={form.errors.external_reference}
                    className="flex-[1_1_220px]"
                >
                    <input
                        required
                        className={control}
                        value={form.data.external_reference}
                        onChange={(e) =>
                            form.setData('external_reference', e.target.value)
                        }
                    />
                </Field>
            )}
            {refund && (
                <Field
                    label="Motif du remboursement"
                    error={form.errors.note}
                    className="w-full"
                >
                    <input
                        required
                        className={control}
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                </Field>
            )}
            <Action disabled={form.processing}>
                {refund ? 'Rembourser' : 'Encaisser'}
            </Action>
        </form>
    );
}
