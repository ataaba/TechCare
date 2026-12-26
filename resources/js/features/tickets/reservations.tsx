import { router, useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';

export type Reservation = {
    id: string;
    catalog_item_id: string;
    location_id: string;
    quantity_milli: number;
};
type Named = { id: string; name: string };
type Props = {
    ticketId: string;
    reservations: Reservation[];
    items: Named[];
    locations: Named[];
};

/** Mettre une pièce de côté pour ce dossier : elle n'est plus disponible pour les autres. */
export default function Reservations({
    ticketId,
    reservations,
    items,
    locations,
}: Props) {
    const form = useForm({
        catalog_item_id: '',
        location_id: locations.length === 1 ? locations[0].id : '',
        quantity: '1',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const name = (list: Named[], id: string) =>
        list.find((x) => x.id === id)?.name ?? '';
    const select = (
        key: 'catalog_item_id' | 'location_id',
        label: string,
        options: Named[],
    ) => (
        <Field label={label} error={errors[key]} className="flex-[1_1_180px]">
            <select
                className={control}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            >
                <option value="">Choisir</option>
                {options.map((o) => (
                    <option key={o.id} value={o.id}>
                        {o.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <Panel title="Pièces réservées">
            {reservations.length === 0 && (
                <p className="text-muted-foreground">
                    Aucune pièce mise de côté.
                </p>
            )}
            {reservations.map((r) => (
                <div
                    key={r.id}
                    className="flex justify-between gap-3 border-b py-2"
                >
                    <span>
                        {name(items, r.catalog_item_id)} ×{' '}
                        {r.quantity_milli / 1000},{' '}
                        {name(locations, r.location_id)}
                    </span>
                    <button
                        type="button"
                        className="text-[13px] underline"
                        onClick={() =>
                            router.delete(`/reservations/${r.id}`, {
                                preserveScroll: true,
                            })
                        }
                    >
                        Libérer
                    </button>
                </div>
            ))}
            {items.length === 0 || locations.length === 0 ? (
                <p className="mt-2 text-[13px] text-muted-foreground">
                    Il faut une pièce suivie en stock et un emplacement dans
                    cette agence.
                </p>
            ) : (
                <form
                    className="mt-3 flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform(
                            ({ quantity, ...d }) =>
                                ({
                                    ...d,
                                    quantity_milli: Math.round(
                                        Number(quantity.replace(',', '.')) *
                                            1000,
                                    ),
                                }) as never,
                        );
                        form.post(`/tickets/${ticketId}/reservations`, {
                            preserveScroll: true,
                            onSuccess: () =>
                                form.reset('quantity', 'catalog_item_id'),
                        });
                    }}
                >
                    {select('catalog_item_id', 'Pièce à réserver', items)}
                    {select('location_id', 'Depuis', locations)}
                    <Field
                        label="Nombre"
                        error={errors.quantity_milli}
                        className="w-24"
                    >
                        <input
                            inputMode="decimal"
                            className={control}
                            value={form.data.quantity}
                            onChange={(e) =>
                                form.setData('quantity', e.target.value)
                            }
                        />
                    </Field>
                    <Action
                        tone="ghost"
                        disabled={
                            !form.data.catalog_item_id ||
                            !form.data.location_id ||
                            form.processing
                        }
                    >
                        Réserver
                    </Action>
                </form>
            )}
        </Panel>
    );
}
