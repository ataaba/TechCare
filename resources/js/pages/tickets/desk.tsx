import { Head, router, useForm } from '@inertiajs/react';
import { Camera, Check } from 'lucide-react';
import { useEffect, useState } from 'react';
import { control, Field, Panel } from '@/components/field';
import { cn } from '@/lib/utils';

type Choice = { id: string; name: string };
type Props = {
    categories: Choice[];
    agencies: Choice[];
    known: { name: string; contact_name: string; email: string } | null;
    created: { id: string; reference: string; files: number } | null;
};

const steps = ['Client', 'Appareil', 'Panne', 'Vérification'];
const places = [
    ['atelier', 'Atelier'],
    ['site', 'Sur site'],
    ['distance', 'À distance'],
    ['collecte', 'Collecte'],
];
const urgencies = [
    ['basse', 'Pas pressé'],
    ['normale', 'Normal'],
    ['haute', 'Pressé'],
    ['urgente', 'Urgent'],
];
const big = cn(control, 'min-h-14 text-lg');
const primary =
    'min-h-14 flex-1 rounded-2xl bg-amber px-6 text-lg font-semibold text-ink transition-transform active:scale-95 disabled:opacity-60';
const secondary =
    'min-h-14 rounded-2xl border bg-card px-6 text-lg transition-transform active:scale-95';

function Choices({
    value,
    options,
    onChange,
}: {
    value: string;
    options: string[][];
    onChange: (next: string) => void;
}) {
    return (
        <div className="flex flex-wrap gap-3">
            {options.map(([key, label]) => (
                <button
                    key={key}
                    type="button"
                    aria-pressed={value === key}
                    onClick={() => onChange(key)}
                    className={cn(
                        'min-h-14 flex-[1_1_140px] rounded-2xl border px-4 text-lg transition-all active:scale-95',
                        value === key
                            ? 'border-amber bg-amber font-semibold text-ink'
                            : 'bg-card',
                    )}
                >
                    {label}
                </button>
            ))}
        </div>
    );
}

/** Après l'envoi : photos éventuelles, puis retour à un écran vide. */
function Done({ created }: { created: NonNullable<Props['created']> }) {
    const form = useForm<{ file: File | null; stage: string }>({
        file: null,
        stage: 'request',
    });
    const next = () => router.visit('/accueil', { replace: true });

    // Tablette oubliée : on revient seul à l'écran vide.
    useEffect(() => {
        const timer = window.setTimeout(
            () => router.visit('/accueil', { replace: true }),
            90_000,
        );

        return () => window.clearTimeout(timer);
    }, [created.files]);

    return (
        <div className="enter text-center">
            <span className="mx-auto flex size-20 items-center justify-center rounded-full bg-amber text-ink">
                <Check className="size-10" />
            </span>
            <h1 className="mt-5 text-3xl font-bold">Demande enregistrée</h1>
            <p className="mt-2 text-muted-foreground">Numéro à conserver</p>
            <p className="text-4xl font-bold tracking-tight">
                {created.reference}
            </p>
            <label
                className={cn(
                    secondary,
                    'mt-8 flex items-center justify-center gap-3',
                )}
            >
                <Camera className="size-6" />
                {form.processing ? 'Envoi…' : 'Photographier l’appareil'}
                <input
                    type="file"
                    accept="image/*"
                    capture="environment"
                    className="sr-only"
                    disabled={form.processing}
                    onChange={(e) => {
                        const file = e.target.files?.[0];

                        if (file) {
                            form.transform((data) => ({ ...data, file }));
                            form.post(`/tickets/${created.id}/media`, {
                                preserveScroll: true,
                                forceFormData: true,
                            });
                        }

                        e.target.value = '';
                    }}
                />
            </label>
            {form.errors.file && (
                <p className="mt-2 text-destructive">{form.errors.file}</p>
            )}
            {created.files > 0 && (
                <p className="mt-2 text-muted-foreground">
                    {created.files} photo(s) jointe(s)
                </p>
            )}
            <button
                type="button"
                className={cn(primary, 'mt-4 w-full')}
                onClick={next}
            >
                Terminer
            </button>
        </div>
    );
}

export default function Desk({ categories, agencies, known, created }: Props) {
    if (created) {
        return (
            <>
                <Head title="Demande enregistrée" />
                <Done created={created} />
            </>
        );
    }

    return <Intake categories={categories} agencies={agencies} known={known} />;
}

function Intake({
    categories,
    agencies,
    known,
}: Pick<Props, 'categories' | 'agencies' | 'known'>) {
    const [step, setStep] = useState(0);
    const form = useForm({
        customer_type: 'individual',
        name: '',
        contact_name: '',
        phone: '',
        email: '',
        category_id: '',
        brand: '',
        model: '',
        serial_number: '',
        service_mode: 'atelier',
        address: '',
        agency_id: agencies.length === 1 ? agencies[0].id : '',
        description: '',
        requested_urgency: 'normale',
        consent: false,
        submission_id: crypto.randomUUID(),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const needsAddress = ['site', 'collecte'].includes(form.data.service_mode);
    const category = categories.find((c) => c.id === form.data.category_id);

    const findCustomer = () => {
        if (form.data.phone.replace(/\D/g, '').length < 7) {
            return;
        }

        router.reload({
            only: ['known'],
            data: { phone: form.data.phone },
            onSuccess: (page) => {
                const found = (page.props as unknown as Props).known;

                if (found) {
                    form.setData((data) => ({
                        ...data,
                        name: data.name || found.name,
                        contact_name: data.contact_name || found.contact_name,
                        email: data.email || found.email,
                    }));
                }
            },
        });
    };

    const input = (
        key:
            | 'name'
            | 'contact_name'
            | 'email'
            | 'brand'
            | 'model'
            | 'serial_number'
            | 'address',
        label: string,
        type = 'text',
        required = false,
    ) => (
        <Field label={label} error={errors[key]} className="flex-[1_1_260px]">
            <input
                type={type}
                required={required}
                autoComplete="off"
                className={big}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (step === 1 && !form.data.category_id) {
            form.setError('category_id', 'Choisissez une catégorie.');

            return;
        }

        if (step < steps.length - 1) {
            setStep(step + 1);

            return;
        }

        form.transform((data) => ({
            ...data,
            contact_name: data.contact_name || data.name,
        }));
        form.post('/accueil', {
            // Une erreur renvoie à l'étape qui la contient.
            onError: (found) => {
                const keys = Object.keys(found);
                const first = [
                    ['phone', 'name', 'contact_name', 'email'],
                    ['category_id', 'agency_id', 'address'],
                    ['description'],
                ].findIndex((list) => list.some((k) => keys.includes(k)));
                setStep(first === -1 ? 3 : first);
            },
        });
    };

    return (
        <>
            <Head title="Accueil" />
            <h1 className="sr-only">Nouvelle demande à l’accueil</h1>
            <ol className="mb-5 flex gap-2">
                {steps.map((label, i) => (
                    <li key={label} className="flex-1">
                        <span
                            className={cn(
                                'block h-2 rounded-full transition-colors duration-500',
                                i <= step ? 'bg-amber' : 'bg-muted',
                            )}
                        />
                        <span
                            className={cn(
                                'mt-1 block text-sm',
                                i === step
                                    ? 'font-semibold'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {label}
                        </span>
                    </li>
                ))}
            </ol>

            <form onSubmit={submit}>
                <div key={step} className="enter">
                    {step === 0 && (
                        <Panel title="Qui êtes-vous ?">
                            <div className="flex flex-col gap-4">
                                <Field label="Téléphone" error={errors.phone}>
                                    <input
                                        type="tel"
                                        inputMode="tel"
                                        required
                                        autoFocus
                                        autoComplete="off"
                                        className={cn(big, 'text-2xl')}
                                        value={form.data.phone}
                                        onChange={(e) =>
                                            form.setData(
                                                'phone',
                                                e.target.value,
                                            )
                                        }
                                        onBlur={findCustomer}
                                    />
                                </Field>
                                {known && (
                                    <p className="enter rounded-xl border border-amber px-4 py-3">
                                        Client déjà connu : {known.name}
                                    </p>
                                )}
                                <Choices
                                    value={form.data.customer_type}
                                    options={[
                                        ['individual', 'Particulier'],
                                        ['company', 'Entreprise'],
                                    ]}
                                    onChange={(v) =>
                                        form.setData('customer_type', v)
                                    }
                                />
                                <div className="flex flex-wrap gap-4">
                                    {input(
                                        'name',
                                        form.data.customer_type === 'company'
                                            ? 'Nom de l’entreprise'
                                            : 'Nom complet',
                                        'text',
                                        true,
                                    )}
                                    {form.data.customer_type === 'company' &&
                                        input(
                                            'contact_name',
                                            'Personne à contacter',
                                        )}
                                    {input('email', 'E-mail', 'email', true)}
                                </div>
                            </div>
                        </Panel>
                    )}
                    {step === 1 && (
                        <Panel title="Quel appareil ou quel service ?">
                            <div className="flex flex-col gap-4">
                                <Choices
                                    value={form.data.category_id}
                                    options={categories.map((c) => [
                                        c.id,
                                        c.name,
                                    ])}
                                    onChange={(v) => {
                                        form.setData('category_id', v);
                                        form.clearErrors('category_id');
                                    }}
                                />
                                {errors.category_id && (
                                    <p className="text-destructive">
                                        {errors.category_id}
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-4">
                                    {input('brand', 'Marque')}
                                    {input('model', 'Modèle')}
                                    {input('serial_number', 'Numéro de série')}
                                </div>
                                <Choices
                                    value={form.data.service_mode}
                                    options={places}
                                    onChange={(v) =>
                                        form.setData('service_mode', v)
                                    }
                                />
                                {needsAddress &&
                                    input('address', 'Adresse', 'text', true)}
                                {agencies.length > 1 && (
                                    <Field
                                        label="Agence"
                                        error={errors.agency_id}
                                    >
                                        <select
                                            required
                                            className={big}
                                            value={form.data.agency_id}
                                            onChange={(e) =>
                                                form.setData(
                                                    'agency_id',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">Choisir</option>
                                            {agencies.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}
                            </div>
                        </Panel>
                    )}
                    {step === 2 && (
                        <Panel title="Que se passe-t-il ?">
                            <div className="flex flex-col gap-4">
                                <Field
                                    label="Description"
                                    error={errors.description}
                                >
                                    <textarea
                                        rows={5}
                                        required
                                        autoFocus
                                        className={big}
                                        value={form.data.description}
                                        onChange={(e) =>
                                            form.setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Choices
                                    value={form.data.requested_urgency}
                                    options={urgencies}
                                    onChange={(v) =>
                                        form.setData('requested_urgency', v)
                                    }
                                />
                            </div>
                        </Panel>
                    )}
                    {step === 3 && (
                        <Panel title="Tout est juste ?">
                            <dl className="grid grid-cols-[auto_1fr] gap-x-5 gap-y-2 text-lg">
                                {[
                                    ['Nom', form.data.name],
                                    ['Téléphone', form.data.phone],
                                    ['E-mail', form.data.email],
                                    [
                                        'Appareil',
                                        [
                                            category?.name,
                                            form.data.brand,
                                            form.data.model,
                                        ]
                                            .filter(Boolean)
                                            .join(' '),
                                    ],
                                    ['Panne', form.data.description],
                                ].map(([label, value]) => (
                                    <div key={label} className="contents">
                                        <dt className="text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="break-words">{value}</dd>
                                    </div>
                                ))}
                            </dl>
                            <label className="mt-5 flex min-h-14 items-center gap-4 text-lg">
                                <input
                                    type="checkbox"
                                    required
                                    className="size-7 flex-none accent-ebony-700"
                                    checked={form.data.consent}
                                    onChange={(e) =>
                                        form.setData(
                                            'consent',
                                            e.target.checked,
                                        )
                                    }
                                />
                                J’accepte que mes données servent à traiter ma
                                demande
                            </label>
                            {Object.values(errors).map((message) => (
                                <p key={message} className="text-destructive">
                                    {message}
                                </p>
                            ))}
                        </Panel>
                    )}
                </div>
                <div className="mt-5 flex gap-3">
                    {step > 0 ? (
                        <button
                            type="button"
                            className={secondary}
                            onClick={() => setStep(step - 1)}
                        >
                            Retour
                        </button>
                    ) : null}
                    <button
                        type="submit"
                        className={primary}
                        disabled={form.processing}
                    >
                        {step === steps.length - 1
                            ? 'Enregistrer la demande'
                            : 'Continuer'}
                    </button>
                </div>
            </form>
        </>
    );
}
