import { Head, Link, useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';

type Named = { id: string; name: string };
type Props = {
    company: {
        name: string;
        slug: string;
        phone: string | null;
        address: string | null;
    };
    privacyNotice: string;
    categories: Named[];
    agencies: Named[];
};

export default function PublicRequest({
    company,
    privacyNotice,
    categories,
    agencies,
}: Props) {
    const form = useForm({
        website: '',
        name: '',
        contact_name: '',
        customer_type: 'individual',
        phone: '',
        email: '',
        category_id: '',
        description: '',
        service_mode: 'atelier',
        address: '',
        brand: '',
        model: '',
        serial_number: '',
        requested_urgency: 'normale',
        availability: '',
        agency_id: agencies.length === 1 ? agencies[0].id : '',
        consent: false,
        submission_id: crypto.randomUUID(),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const input = (
        key: keyof typeof form.data,
        label: string,
        type = 'text',
        required = false,
    ) => (
        <Field label={label} error={errors[key]} className="flex-[1_1_240px]">
            <input
                type={type}
                required={required}
                className={control}
                value={String(form.data[key])}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );
    const select = (
        key: keyof typeof form.data,
        label: string,
        options: [string, string][],
        empty?: string,
    ) => (
        <Field label={label} error={errors[key]} className="flex-[1_1_240px]">
            <select
                className={control}
                value={String(form.data[key])}
                onChange={(e) => form.setData(key, e.target.value)}
            >
                {empty && <option value="">{empty}</option>}
                {options.map(([value, text]) => (
                    <option key={value} value={value}>
                        {text}
                    </option>
                ))}
            </select>
        </Field>
    );
    const away =
        form.data.service_mode === 'site' ||
        form.data.service_mode === 'collecte';

    return (
        <>
            <Head title={`Demande à ${company.name}`} />
            <h1 className="enter text-4xl font-extrabold sm:text-5xl">
                {company.name}
            </h1>
            <p className="enter mt-2 mb-6 text-muted-foreground">
                Décrivez votre panne, nous revenons vers vous.{' '}
                <Link href={`/${company.slug}/suivi`} className="underline">
                    Suivre un dossier existant
                </Link>
            </p>
            <form
                className="flex flex-col gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform(
                        (d) =>
                            Object.fromEntries(
                                Object.entries(d).filter(([, v]) => v !== ''),
                            ) as never,
                    );
                    form.post(`/${company.slug}/demande`);
                }}
            >
                <Panel title="La panne">
                    <div className="flex flex-wrap gap-3">
                        {select(
                            'category_id',
                            'Type d’appareil ou de service',
                            categories.map((c) => [c.id, c.name]),
                            'Choisir',
                        )}
                        {select('requested_urgency', 'Urgence', [
                            ['basse', 'Peu urgent'],
                            ['normale', 'Normale'],
                            ['haute', 'Urgent'],
                            ['urgente', 'Très urgent'],
                        ])}
                        {input('brand', 'Marque')}
                        {input('model', 'Modèle')}
                        {input('serial_number', 'Numéro de série')}
                        <Field
                            label="Que se passe-t-il ?"
                            error={errors.description}
                            className="w-full"
                        >
                            <textarea
                                rows={4}
                                required
                                className={control}
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                            />
                        </Field>
                        {select('service_mode', 'Comment intervenir ?', [
                            ['atelier', 'Je dépose à l’atelier'],
                            ['site', 'Chez moi ou sur mon site'],
                            ['collecte', 'Venez chercher l’appareil'],
                            ['distance', 'À distance'],
                        ])}
                        {agencies.length > 1 &&
                            select(
                                'agency_id',
                                'Agence',
                                agencies.map((a) => [a.id, a.name]),
                                'Peu importe',
                            )}
                        {away && input('address', 'Adresse', 'text', true)}
                        {input('availability', 'Vos disponibilités')}
                    </div>
                </Panel>
                <Panel title="Vous">
                    <div className="flex flex-wrap gap-3">
                        {select('customer_type', 'Vous êtes', [
                            ['individual', 'Un particulier'],
                            ['company', 'Une entreprise'],
                        ])}
                        {input(
                            'name',
                            form.data.customer_type === 'company'
                                ? 'Nom de l’entreprise'
                                : 'Nom complet',
                            'text',
                            true,
                        )}
                        {input(
                            'contact_name',
                            'Personne à contacter',
                            'text',
                            true,
                        )}
                        {input('phone', 'Téléphone', 'tel', true)}
                        {input('email', 'E-mail', 'email', true)}
                    </div>
                    <input
                        tabIndex={-1}
                        autoComplete="off"
                        aria-hidden="true"
                        className="absolute -left-[9999px]"
                        name="website"
                        value={form.data.website}
                        onChange={(e) =>
                            form.setData('website', e.target.value)
                        }
                    />
                </Panel>
                <p className="text-[13px] text-muted-foreground">
                    {privacyNotice}
                </p>
                <label className="flex items-start gap-3">
                    <input
                        type="checkbox"
                        required
                        className="mt-1 size-5 accent-ebony-700"
                        checked={form.data.consent}
                        onChange={(e) =>
                            form.setData('consent', e.target.checked)
                        }
                    />
                    J’accepte que ces informations servent à traiter ma demande.
                </label>
                {errors.consent && (
                    <p className="text-destructive">{errors.consent}</p>
                )}
                <Action className="self-start" disabled={form.processing}>
                    Envoyer ma demande
                </Action>
            </form>
        </>
    );
}
