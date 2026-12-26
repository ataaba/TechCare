import { useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';

export type Choice = { id: string; name: string };

export default function NewTicket({
    categories,
    agencies,
    onClose,
}: {
    categories: Choice[];
    agencies: Choice[];
    onClose: () => void;
}) {
    const form = useForm({
        name: '',
        contact_name: '',
        phone: '',
        email: '',
        category_id: '',
        description: '',
        service_mode: 'atelier',
        address: '',
        brand: '',
        model: '',
        serial_number: '',
        agency_id: '',
        consent: false,
    });
    const input = (
        key: Exclude<keyof typeof form.data, 'consent'>,
        label: string,
        type = 'text',
    ) => (
        <Field
            label={label}
            error={form.errors[key]}
            className="flex-[1_1_220px]"
        >
            <input
                type={type}
                className={control}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );
    const select = (
        key: 'category_id' | 'agency_id',
        label: string,
        choices: Choice[],
    ) => (
        <Field
            label={label}
            error={form.errors[key]}
            className="flex-[1_1_220px]"
        >
            <select
                className={control}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            >
                <option value="">Choisir</option>
                {choices.map((choice) => (
                    <option key={choice.id} value={choice.id}>
                        {choice.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <div className="mb-6">
            <Panel
                title="Nouveau dossier"
                action={
                    <Action tone="ghost" type="button" onClick={onClose}>
                        Fermer
                    </Action>
                }
            >
                <form
                    className="flex flex-wrap gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        // La personne à contacter est le client lui-même, sauf indication contraire.
                        form.transform((data) => ({
                            ...data,
                            contact_name: data.contact_name || data.name,
                        }));
                        form.post('/tickets');
                    }}
                >
                    {input('name', 'Nom du client ou de l’entreprise')}
                    {input(
                        'contact_name',
                        'Personne à contacter (si différente)',
                    )}
                    {input('phone', 'Téléphone', 'tel')}
                    {input('email', 'E-mail', 'email')}
                    {select('category_id', 'Catégorie', categories)}
                    {select('agency_id', 'Agence', agencies)}
                    <Field
                        label="Lieu d’intervention"
                        className="flex-[1_1_220px]"
                    >
                        <select
                            className={control}
                            value={form.data.service_mode}
                            onChange={(e) =>
                                form.setData('service_mode', e.target.value)
                            }
                        >
                            <option value="atelier">Atelier</option>
                            <option value="site">Sur site</option>
                            <option value="distance">À distance</option>
                            <option value="collecte">Collecte</option>
                        </select>
                    </Field>
                    {(form.data.service_mode === 'site' ||
                        form.data.service_mode === 'collecte') &&
                        input('address', 'Adresse')}
                    {input('brand', 'Marque')}
                    {input('model', 'Modèle')}
                    {input('serial_number', 'Numéro de série')}
                    <Field
                        label="Panne signalée"
                        error={form.errors.description}
                        className="w-full"
                    >
                        <textarea
                            rows={3}
                            className={control}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                    </Field>
                    <label className="flex w-full items-center gap-3">
                        <input
                            type="checkbox"
                            className="size-5 accent-ebony-700"
                            checked={form.data.consent}
                            onChange={(e) =>
                                form.setData('consent', e.target.checked)
                            }
                        />
                        Le client accepte que ses données servent à traiter sa
                        demande
                    </label>
                    {form.errors.consent && (
                        <p className="w-full text-destructive">
                            {form.errors.consent}
                        </p>
                    )}
                    <Action disabled={form.processing}>Créer le dossier</Action>
                </form>
            </Panel>
        </div>
    );
}
