import { control, Field, Panel } from '@/components/field';

export const days = [
    'lundi',
    'mardi',
    'mercredi',
    'jeudi',
    'vendredi',
    'samedi',
    'dimanche',
] as const;
export const priorities = [
    ['urgente', 'Urgente', 8],
    ['haute', 'Haute', 24],
    ['normale', 'Normale', 72],
    ['basse', 'Basse', 168],
] as const;
export const documentTypes = [
    ['ticket', 'Dossier'],
    ['quote', 'Devis'],
    ['invoice', 'Facture'],
    ['credit_note', 'Avoir'],
    ['payment', 'Reçu'],
    ['reception', 'Bon de dépôt'],
    ['contract', 'Contrat'],
] as const;
export const documentTexts = [
    ['quote_terms', 'Conditions du devis'],
    ['invoice_footer', 'Bas de facture'],
    ['receipt_footer', 'Bas de reçu'],
    ['deposit_terms', 'Conditions de dépôt'],
    ['privacy_notice', 'Notice de confidentialité'],
] as const;
export const mails = [
    ['received', 'Demande reçue'],
    ['status', 'Changement d’étape'],
    ['ready', 'Appareil prêt'],
    ['appointment', 'Rendez-vous'],
    ['quote', 'Devis à valider'],
    ['receipt', 'Reçu de paiement'],
    ['balance', 'Solde à payer'],
    ['survey', 'Demande d’avis'],
    ['message', 'Nouveau message'],
] as const;

export type Day = { open: boolean; from: string; to: string };
export type Mail = { subject: string; intro: string };
export type Errors = Record<string, string | undefined>;

export function Hours({
    value,
    onChange,
    errors,
}: {
    value: Record<string, Day>;
    onChange: (next: Record<string, Day>) => void;
    errors: Errors;
}) {
    const set = (day: string, change: Partial<Day>) =>
        onChange({ ...value, [day]: { ...value[day], ...change } });

    return (
        <Panel title="Horaires d’ouverture">
            <p className="mb-3 text-muted-foreground">
                Les délais ne comptent que ces heures. Aucun jour coché : ils
                comptent jour et nuit.
            </p>
            {days.map((day) => (
                <div
                    key={day}
                    className="flex min-h-13 flex-wrap items-center gap-3 border-b py-1 last:border-0"
                >
                    <label className="flex min-h-11 w-32 items-center gap-3 capitalize">
                        <input
                            type="checkbox"
                            className="size-5 accent-ebony-700"
                            checked={value[day].open}
                            onChange={(e) =>
                                set(day, { open: e.target.checked })
                            }
                        />
                        {day}
                    </label>
                    {value[day].open ? (
                        <span className="enter flex items-center gap-2">
                            <input
                                type="time"
                                aria-label={`Ouverture du ${day}`}
                                required
                                className={control}
                                value={value[day].from}
                                onChange={(e) =>
                                    set(day, { from: e.target.value })
                                }
                            />
                            à
                            <input
                                type="time"
                                aria-label={`Fermeture du ${day}`}
                                required
                                className={control}
                                value={value[day].to}
                                onChange={(e) =>
                                    set(day, { to: e.target.value })
                                }
                            />
                        </span>
                    ) : (
                        <span className="text-muted-foreground">Fermé</span>
                    )}
                    {errors[`settings.business_hours.${day}`] && (
                        <span className="w-full text-[13px] text-destructive">
                            {errors[`settings.business_hours.${day}`]}
                        </span>
                    )}
                </div>
            ))}
        </Panel>
    );
}

export function Delays({
    value,
    onChange,
    errors,
}: {
    value: Record<string, string>;
    onChange: (next: Record<string, string>) => void;
    errors: Errors;
}) {
    return (
        <Panel title="Délais selon l’urgence">
            <p className="mb-3 text-muted-foreground">
                Nombre d’heures pour traiter un dossier. Un champ vide garde la
                valeur habituelle.
            </p>
            <div className="flex flex-col gap-3">
                {priorities.map(([key, label, usual]) => (
                    <Field
                        key={key}
                        label={`${label} (heures)`}
                        error={errors[`settings.sla_hours.${key}`]}
                    >
                        <input
                            type="number"
                            min={1}
                            max={2000}
                            placeholder={String(usual)}
                            className={control}
                            value={value[key]}
                            onChange={(e) =>
                                onChange({ ...value, [key]: e.target.value })
                            }
                        />
                    </Field>
                ))}
            </div>
        </Panel>
    );
}

export function Numbering({
    value,
    onChange,
    defaults,
    errors,
}: {
    value: Record<string, string>;
    onChange: (next: Record<string, string>) => void;
    defaults: Record<string, string>;
    errors: Errors;
}) {
    return (
        <Panel title="Numérotation">
            <p className="mb-3 text-muted-foreground">
                Début du numéro, par exemple {defaults.invoice}-2027-00001.
                Lettres majuscules et chiffres, différents d’un document à
                l’autre.
            </p>
            {errors['settings.numbering'] && (
                <p className="mb-2 text-destructive">
                    {errors['settings.numbering']}
                </p>
            )}
            <div className="flex flex-wrap gap-3">
                {documentTypes.map(([key, label]) => (
                    <Field
                        key={key}
                        label={label}
                        error={errors[`settings.numbering.${key}`]}
                        className="flex-[1_1_140px]"
                    >
                        <input
                            maxLength={8}
                            placeholder={defaults[key]}
                            className={control}
                            value={value[key]}
                            onChange={(e) =>
                                onChange({
                                    ...value,
                                    [key]: e.target.value.toUpperCase(),
                                })
                            }
                        />
                    </Field>
                ))}
            </div>
        </Panel>
    );
}

export function Checklists({
    value,
    onChange,
    categories,
    errors,
}: {
    value: Record<string, string>;
    onChange: (next: Record<string, string>) => void;
    categories: { id: string; name: string }[];
    errors: Errors;
}) {
    return (
        <Panel title="Listes de contrôle">
            <p className="mb-3 text-muted-foreground">
                Les points que le technicien coche sur chaque intervention, un
                par ligne.
            </p>
            {errors['settings.checklists'] && (
                <p className="mb-2 text-destructive">
                    {errors['settings.checklists']}
                </p>
            )}
            <div className="flex flex-wrap gap-3">
                {categories.map((category) => (
                    <Field
                        key={category.id}
                        label={category.name}
                        className="flex-[1_1_260px]"
                    >
                        <textarea
                            rows={4}
                            className={control}
                            value={value[category.id] ?? ''}
                            onChange={(e) =>
                                onChange({
                                    ...value,
                                    [category.id]: e.target.value,
                                })
                            }
                        />
                    </Field>
                ))}
            </div>
        </Panel>
    );
}

export function Texts({
    value,
    onChange,
    errors,
}: {
    value: Record<string, string>;
    onChange: (next: Record<string, string>) => void;
    errors: Errors;
}) {
    return (
        <Panel title="Textes des documents">
            <div className="flex flex-col gap-3">
                {documentTexts.map(([key, label]) => (
                    <Field
                        key={key}
                        label={label}
                        error={errors[`settings.documents.${key}`]}
                    >
                        <textarea
                            rows={3}
                            maxLength={2000}
                            className={control}
                            value={value[key]}
                            onChange={(e) =>
                                onChange({ ...value, [key]: e.target.value })
                            }
                        />
                    </Field>
                ))}
            </div>
        </Panel>
    );
}

export function Mails({
    value,
    onChange,
    errors,
}: {
    value: Record<string, Mail>;
    onChange: (next: Record<string, Mail>) => void;
    errors: Errors;
}) {
    const set = (key: string, change: Partial<Mail>) =>
        onChange({ ...value, [key]: { ...value[key], ...change } });

    return (
        <Panel title="E-mails envoyés aux clients">
            <p className="mb-3 text-muted-foreground">
                Laissez vide pour garder le texte habituel.
            </p>
            {mails.map(([key, label]) => (
                <details key={key} className="border-b py-2 last:border-0">
                    <summary className="min-h-9 cursor-pointer content-center font-medium">
                        {label}
                    </summary>
                    <div className="enter flex flex-col gap-3 pt-2 pb-3">
                        <Field
                            label="Objet"
                            error={
                                errors[`settings.notifications.${key}.subject`]
                            }
                        >
                            <input
                                maxLength={150}
                                className={control}
                                value={value[key].subject}
                                onChange={(e) =>
                                    set(key, { subject: e.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label="Première phrase"
                            error={
                                errors[`settings.notifications.${key}.intro`]
                            }
                        >
                            <textarea
                                rows={2}
                                maxLength={500}
                                className={control}
                                value={value[key].intro}
                                onChange={(e) =>
                                    set(key, { intro: e.target.value })
                                }
                            />
                        </Field>
                    </div>
                </details>
            ))}
        </Panel>
    );
}
