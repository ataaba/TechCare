import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import {
    Checklists,
    days,
    Delays,
    documentTexts,
    documentTypes,
    Hours,
    mails,
    Mails,
    Numbering,
    priorities,
    Texts,
} from '@/features/company/rules';
import type { Day, Mail } from '@/features/company/rules';
import { cn } from '@/lib/utils';

type Settings = {
    diagnostic_fee?: number;
    quote_validity_days?: number;
    warranty_days?: number;
    commission_rate_bps?: number;
    labor_hourly_cost?: number;
    messaging?: { sms?: boolean; whatsapp?: boolean };
    online_payment?: boolean;
    stock?: { allow_negative?: boolean };
    business_hours?: Record<string, [string, string]>;
    sla_hours?: Record<string, number>;
    numbering?: Record<string, string>;
    checklists?: Record<string, string[]>;
    documents?: Record<string, string | null>;
    notifications?: Record<
        string,
        { subject?: string | null; intro?: string | null }
    >;
};
const tabs = [
    'Entreprise',
    'Fonctionnement',
    'Horaires et délais',
    'Documents',
    'E-mails',
] as const;
type Company = {
    name: string;
    legal_name: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    tax_number: string | null;
    timezone: string;
    settings: Settings | null;
};

const identity = [
    ['name', 'Nom'],
    ['legal_name', 'Raison sociale'],
    ['phone', 'Téléphone'],
    ['email', 'E-mail'],
    ['address', 'Adresse'],
    ['tax_number', 'Numéro fiscal (NINEA)'],
    ['timezone', 'Fuseau horaire'],
] as const;
const numbers = [
    ['diagnostic_fee', 'Frais de diagnostic (F)'],
    ['quote_validity_days', 'Validité d’un devis (jours)'],
    ['warranty_days', 'Garantie par défaut (jours)'],
    ['labor_hourly_cost', 'Coût d’une heure de travail (F)'],
] as const;

export default function CompanySettings({
    company,
    logoUrl,
    defaultPrefixes,
    categories,
}: {
    company: Company;
    logoUrl: string | null;
    defaultPrefixes: Record<string, string>;
    categories: { id: string; name: string }[];
}) {
    const s = company.settings ?? {};
    const [tab, setTab] = useState<(typeof tabs)[number]>('Entreprise');
    const form = useForm({
        name: company.name,
        legal_name: company.legal_name ?? '',
        phone: company.phone ?? '',
        email: company.email ?? '',
        address: company.address ?? '',
        tax_number: company.tax_number ?? '',
        timezone: company.timezone,
        logo: null as File | null,
        diagnostic_fee: String(s.diagnostic_fee ?? ''),
        quote_validity_days: String(s.quote_validity_days ?? ''),
        warranty_days: String(s.warranty_days ?? ''),
        labor_hourly_cost: String(s.labor_hourly_cost ?? ''),
        commission: String((s.commission_rate_bps ?? 0) / 100),
        sms: !!s.messaging?.sms,
        whatsapp: !!s.messaging?.whatsapp,
        online_payment: !!s.online_payment,
        allow_negative: !!s.stock?.allow_negative,
        hours: Object.fromEntries(
            days.map((day) => [
                day,
                {
                    open: !!s.business_hours?.[day],
                    from: s.business_hours?.[day]?.[0] ?? '08:00',
                    to: s.business_hours?.[day]?.[1] ?? '18:00',
                },
            ]),
        ) as Record<string, Day>,
        sla: Object.fromEntries(
            priorities.map(([key]) => [key, String(s.sla_hours?.[key] ?? '')]),
        ) as Record<string, string>,
        numbering: Object.fromEntries(
            documentTypes.map(([key]) => [key, s.numbering?.[key] ?? '']),
        ) as Record<string, string>,
        checklists: Object.fromEntries(
            categories.map((c) => [
                c.id,
                (s.checklists?.[c.id] ?? []).join('\n'),
            ]),
        ) as Record<string, string>,
        documents: Object.fromEntries(
            documentTexts.map(([key]) => [key, s.documents?.[key] ?? '']),
        ) as Record<string, string>,
        notifications: Object.fromEntries(
            mails.map(([key]) => [
                key,
                {
                    subject: s.notifications?.[key]?.subject ?? '',
                    intro: s.notifications?.[key]?.intro ?? '',
                },
            ]),
        ) as Record<string, Mail>,
    });
    // Un champ laissé vide n'est pas envoyé : le serveur garde la valeur habituelle.
    const filled = <T,>(
        values: Record<string, string>,
        read: (v: string) => T,
    ) =>
        Object.fromEntries(
            Object.entries(values)
                .filter(([, v]) => v.trim() !== '')
                .map(([k, v]) => [k, read(v.trim())]),
        );
    const errors = form.errors as Record<string, string | undefined>;
    const toggle = (
        key: 'sms' | 'whatsapp' | 'online_payment' | 'allow_negative',
        label: string,
    ) => (
        <label className="flex min-h-11 items-center gap-3">
            <input
                type="checkbox"
                className="size-5 accent-ebony-700"
                checked={form.data[key]}
                onChange={(e) => form.setData(key, e.target.checked)}
            />
            {label}
        </label>
    );

    return (
        <>
            <Head title="Paramètres" />
            <PageHeader
                title="Paramètres"
                description="Ce qui apparaît sur vos documents et règle le fonctionnement."
            />
            <div className="mb-5 flex flex-wrap gap-2" role="tablist">
                {tabs.map((name) => (
                    <button
                        key={name}
                        type="button"
                        role="tab"
                        aria-selected={tab === name}
                        onClick={() => setTab(name)}
                        className={cn(
                            'min-h-11 rounded-full border px-4 transition-all',
                            tab === name
                                ? 'border-amber bg-amber font-semibold text-ink'
                                : 'bg-card hover:-translate-y-0.5',
                        )}
                    >
                        {name}
                    </button>
                ))}
            </div>
            <form
                noValidate
                className="flex flex-col items-start gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform(
                        ({
                            diagnostic_fee,
                            quote_validity_days,
                            warranty_days,
                            labor_hourly_cost,
                            commission,
                            sms,
                            whatsapp,
                            online_payment,
                            allow_negative,
                            logo,
                            hours,
                            sla,
                            numbering,
                            checklists,
                            documents,
                            notifications,
                            ...data
                        }) =>
                            ({
                                ...data,
                                ...(logo ? { logo } : {}),
                                // Un fichier impose un POST ; Laravel le traite comme un PUT.
                                _method: 'put',
                                settings: {
                                    ...Object.fromEntries(
                                        Object.entries({
                                            diagnostic_fee,
                                            quote_validity_days,
                                            warranty_days,
                                            labor_hourly_cost,
                                        })
                                            .filter(([, v]) => v !== '')
                                            .map(([k, v]) => [k, Number(v)]),
                                    ),
                                    commission_rate_bps: Math.round(
                                        Number(commission) * 100,
                                    ),
                                    messaging: { sms, whatsapp },
                                    online_payment,
                                    stock: { allow_negative },
                                    business_hours: Object.fromEntries(
                                        Object.entries(hours)
                                            .filter(([, d]) => d.open)
                                            .map(([day, d]) => [
                                                day,
                                                [d.from, d.to],
                                            ]),
                                    ),
                                    sla_hours: filled(sla, Number),
                                    numbering: filled(numbering, String),
                                    checklists: Object.fromEntries(
                                        Object.entries(checklists).map(
                                            ([id, lines]) => [
                                                id,
                                                lines
                                                    .split('\n')
                                                    .map((l) => l.trim())
                                                    .filter(Boolean),
                                            ],
                                        ),
                                    ),
                                    documents,
                                    notifications,
                                },
                            }) as never,
                    );
                    form.post('/company', { preserveScroll: true });
                }}
            >
                <div
                    className={cn(
                        'enter w-full max-w-3xl',
                        tab !== 'Entreprise' && 'hidden',
                    )}
                >
                    <Panel title="Identité">
                        <div className="flex flex-wrap gap-3">
                            {identity.map(([key, label]) => (
                                <Field
                                    key={key}
                                    label={label}
                                    error={errors[key]}
                                    className="flex-[1_1_220px]"
                                >
                                    <input
                                        className={control}
                                        value={form.data[key]}
                                        onChange={(e) =>
                                            form.setData(key, e.target.value)
                                        }
                                    />
                                </Field>
                            ))}
                            <Field
                                label="Logo des documents (PNG ou JPG)"
                                error={errors.logo}
                                className="w-full"
                            >
                                {logoUrl && (
                                    <img
                                        src={logoUrl}
                                        alt="Logo actuel"
                                        className="mb-2 h-16"
                                    />
                                )}
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg"
                                    onChange={(e) =>
                                        form.setData(
                                            'logo',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                    </Panel>
                </div>
                <div
                    className={cn(
                        'enter flex w-full max-w-xl flex-col gap-5',
                        tab !== 'Fonctionnement' && 'hidden',
                    )}
                >
                    <Panel title="Fonctionnement">
                        <div className="flex flex-col gap-3">
                            {numbers.map(([key, label]) => (
                                <Field
                                    key={key}
                                    label={label}
                                    error={errors[`settings.${key}`]}
                                >
                                    <input
                                        type="number"
                                        min={0}
                                        className={control}
                                        value={form.data[key]}
                                        onChange={(e) =>
                                            form.setData(key, e.target.value)
                                        }
                                    />
                                </Field>
                            ))}
                            <Field
                                label="Commission commerciale (%)"
                                error={errors['settings.commission_rate_bps']}
                            >
                                <input
                                    type="number"
                                    min={0}
                                    step="0.1"
                                    className={control}
                                    value={form.data.commission}
                                    onChange={(e) =>
                                        form.setData(
                                            'commission',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                    </Panel>
                    <Panel title="Options">
                        {toggle(
                            'online_payment',
                            'Proposer le paiement en ligne',
                        )}
                        {toggle('sms', 'Envoyer des SMS')}
                        {toggle('whatsapp', 'Envoyer des messages WhatsApp')}
                        {toggle('allow_negative', 'Autoriser le stock négatif')}
                    </Panel>
                </div>
                {tab === 'Horaires et délais' && (
                    <div className="enter flex w-full flex-wrap items-start gap-5">
                        <div className="flex-[2_1_380px]">
                            <Hours
                                value={form.data.hours}
                                onChange={(v) => form.setData('hours', v)}
                                errors={errors}
                            />
                        </div>
                        <div className="flex-[1_1_260px]">
                            <Delays
                                value={form.data.sla}
                                onChange={(v) => form.setData('sla', v)}
                                errors={errors}
                            />
                        </div>
                    </div>
                )}
                {tab === 'Documents' && (
                    <div className="enter flex w-full max-w-3xl flex-col gap-5">
                        <Numbering
                            value={form.data.numbering}
                            onChange={(v) => form.setData('numbering', v)}
                            defaults={defaultPrefixes}
                            errors={errors}
                        />
                        <Checklists
                            value={form.data.checklists}
                            onChange={(v) => form.setData('checklists', v)}
                            categories={categories}
                            errors={errors}
                        />
                        <Texts
                            value={form.data.documents}
                            onChange={(v) => form.setData('documents', v)}
                            errors={errors}
                        />
                    </div>
                )}
                {tab === 'E-mails' && (
                    <div className="enter w-full max-w-3xl">
                        <Mails
                            value={form.data.notifications}
                            onChange={(v) => form.setData('notifications', v)}
                            errors={errors}
                        />
                    </div>
                )}
                <Action disabled={form.processing}>
                    {form.recentlySuccessful
                        ? 'Paramètres enregistrés'
                        : 'Enregistrer'}
                </Action>
            </form>
        </>
    );
}
