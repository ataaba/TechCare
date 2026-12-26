import { Head, useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';
import { xof } from '@/lib/format';

type Plan = {
    id: string;
    code: string;
    name: string;
    monthly_price: number;
    max_users: number;
    max_agencies: number;
};

export default function Signup({
    plans,
    trialDays,
    status,
}: {
    plans: Plan[];
    trialDays: number;
    status?: string | null;
}) {
    const form = useForm({
        website: '',
        name: '',
        slug: '',
        admin_name: '',
        admin_email: '',
        plan: plans[0]?.code ?? '',
        terms: false,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const input = (
        key: 'name' | 'slug' | 'admin_name' | 'admin_email',
        label: string,
        type = 'text',
    ) => (
        <Field label={label} error={errors[key]} className="flex-[1_1_240px]">
            <input
                type={type}
                required
                className={control}
                value={form.data[key]}
                onChange={(e) => form.setData(key, e.target.value)}
            />
        </Field>
    );

    return (
        <>
            <Head title="Créer un compte entreprise" />
            <h1 className="enter text-4xl font-extrabold sm:text-5xl">
                Essayez {trialDays} jours
            </h1>
            <p className="enter mt-2 mb-6 text-muted-foreground">
                Vous choisirez votre mot de passe depuis l’e-mail que nous vous
                enverrons.
            </p>
            {status && (
                <p role="status" className="panel enter mb-5 border-amber">
                    {status}
                </p>
            )}
            <form
                className="flex flex-col gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/inscription', {
                        onSuccess: () => form.reset(),
                    });
                }}
            >
                <div
                    className="stagger flex flex-wrap gap-4"
                    role="radiogroup"
                    aria-label="Formule"
                >
                    {plans.map((p) => (
                        <button
                            key={p.id}
                            type="button"
                            role="radio"
                            aria-checked={form.data.plan === p.code}
                            onClick={() => form.setData('plan', p.code)}
                            className={`panel flex-[1_1_220px] text-left transition-all hover:-translate-y-1 ${form.data.plan === p.code ? 'border-amber ring-4 ring-amber/30' : ''}`}
                        >
                            <span className="font-display text-2xl font-bold">
                                {p.name}
                            </span>
                            <span className="block text-lg">
                                {xof(p.monthly_price)} par mois
                            </span>
                            <span className="block text-[13px] text-muted-foreground">
                                {p.max_users} utilisateurs, {p.max_agencies}{' '}
                                agence(s)
                            </span>
                        </button>
                    ))}
                </div>
                <Panel title="Votre entreprise">
                    <div className="flex flex-wrap gap-3">
                        {input('name', 'Nom de l’entreprise')}
                        {input(
                            'slug',
                            'Identifiant dans les adresses (lettres et tirets)',
                        )}
                        {input('admin_name', 'Votre nom')}
                        {input('admin_email', 'Votre e-mail', 'email')}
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
                <label className="flex items-center gap-3">
                    <input
                        type="checkbox"
                        required
                        className="size-5 accent-ebony-700"
                        checked={form.data.terms}
                        onChange={(e) =>
                            form.setData('terms', e.target.checked)
                        }
                    />
                    <span>
                        J’accepte les{' '}
                        <a
                            href="/conditions"
                            target="_blank"
                            className="underline"
                        >
                            conditions d’utilisation
                        </a>
                        .
                    </span>
                </label>
                <Action className="self-start" disabled={form.processing}>
                    Créer mon compte
                </Action>
            </form>
        </>
    );
}
