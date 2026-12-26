import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Action, control, Field, Panel } from '@/components/field';
import SignaturePad from '@/components/signature-pad';
import { xof } from '@/lib/format';
import type { CatalogItem, Quote, QuoteVersion, Tax, Ticket } from './types';

type Line = {
    key: number;
    catalog_item_id: string;
    description: string;
    quantity: string;
    unit_price: string;
    discount: string;
    tax_id: string;
};

const states: Record<string, string> = {
    draft: 'Brouillon',
    sent: 'Envoyé, en attente de réponse',
    accepted: 'Accepté',
    refused: 'Refusé',
    expired: 'Expiré',
    superseded: 'Remplacé',
};

export default function QuotePanel({
    ticket,
    quote,
    catalogItems,
    taxes,
    canQuote,
}: {
    ticket: Ticket;
    quote: Quote | null;
    catalogItems: CatalogItem[];
    taxes: Tax[];
    canQuote: boolean;
}) {
    const versions = [...(quote?.versions ?? [])].sort(
        (a, b) => b.number - a.number,
    );
    const latest = versions[0];
    const [editing, setEditing] = useState(false);

    return (
        <Panel
            title={quote ? `Devis ${quote.reference}` : 'Devis'}
            action={
                canQuote &&
                !editing && (
                    <Action
                        tone="ghost"
                        type="button"
                        onClick={() => setEditing(true)}
                    >
                        {latest
                            ? latest.status === 'draft'
                                ? 'Modifier'
                                : 'Nouvelle version'
                            : 'Préparer le devis'}
                    </Action>
                )
            }
        >
            {!latest && !editing && (
                <p className="text-muted-foreground">
                    Aucun devis pour ce dossier.
                </p>
            )}
            {editing && (
                <Editor
                    ticket={ticket}
                    from={latest}
                    catalogItems={catalogItems}
                    taxes={taxes}
                    onDone={() => setEditing(false)}
                />
            )}
            {!editing && latest && (
                <Version version={latest} canQuote={canQuote} />
            )}
            {versions.length > 1 && !editing && (
                <p className="mt-3 text-[13px] text-muted-foreground">
                    Versions précédentes :{' '}
                    {versions.slice(1).map((v) => (
                        <a
                            key={v.id}
                            href={`/quotes/versions/${v.id}/pdf`}
                            target="_blank"
                            rel="noreferrer"
                            className="mr-3 underline"
                        >
                            version {v.number} ({states[v.status] ?? v.status})
                        </a>
                    ))}
                </p>
            )}
        </Panel>
    );
}

function Version({
    version,
    canQuote,
}: {
    version: QuoteVersion;
    canQuote: boolean;
}) {
    const [signing, setSigning] = useState(false);
    const [signature, setSignature] = useState('');
    const decide = (accept: boolean) =>
        router.post(
            `/quotes/versions/${version.id}/decision`,
            { accept, signature },
            { preserveScroll: true },
        );

    return (
        <>
            <p className="mb-2">
                Version {version.number}.{' '}
                {states[version.status] ?? version.status}.
            </p>
            <ul className="stagger">
                {version.lines.map((line) => (
                    <li
                        key={line.id}
                        className="flex justify-between gap-4 border-b py-2"
                    >
                        <span>
                            {line.description}
                            <span className="text-muted-foreground">
                                {' '}
                                × {line.quantity_milli / 1000}
                            </span>
                        </span>
                        <span className="tabular-nums">{xof(line.net)}</span>
                    </li>
                ))}
            </ul>
            {version.tax_total > 0 && (
                <p className="mt-2 flex justify-between text-muted-foreground">
                    <span>Taxes</span>
                    <span>{xof(version.tax_total)}</span>
                </p>
            )}
            <p className="mt-2 flex justify-between text-[22px] font-semibold">
                <span>Total</span>
                <span className="tabular-nums">{xof(version.total)}</span>
            </p>

            <div className="mt-4 flex flex-wrap gap-2">
                <a
                    href={`/quotes/versions/${version.id}/pdf`}
                    target="_blank"
                    rel="noreferrer"
                    className="rounded-full border border-input px-5 py-2.5"
                >
                    Voir le PDF
                </a>
                {canQuote && version.status === 'draft' && (
                    <Action
                        type="button"
                        onClick={() =>
                            router.post(
                                `/quotes/versions/${version.id}/send`,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Envoyer le devis
                    </Action>
                )}
                {canQuote && version.status === 'sent' && !signing && (
                    <Action
                        tone="secondary"
                        type="button"
                        onClick={() => setSigning(true)}
                    >
                        Réponse au comptoir
                    </Action>
                )}
            </div>
            {signing && version.status === 'sent' && (
                <div className="enter mt-4 flex flex-col gap-3">
                    <SignaturePad
                        label="Signature du client (obligatoire pour accepter)"
                        onChange={setSignature}
                    />
                    <div className="flex gap-2">
                        <Action
                            type="button"
                            disabled={!signature}
                            onClick={() => decide(true)}
                        >
                            Le client accepte
                        </Action>
                        <Action
                            tone="ghost"
                            type="button"
                            onClick={() => decide(false)}
                        >
                            Le client refuse
                        </Action>
                    </div>
                </div>
            )}
        </>
    );
}

function Editor({
    ticket,
    from,
    catalogItems,
    taxes,
    onDone,
}: {
    ticket: Ticket;
    from?: QuoteVersion;
    catalogItems: CatalogItem[];
    taxes: Tax[];
    onDone: () => void;
}) {
    const blank = (key: number): Line => ({
        key,
        catalog_item_id: '',
        description: '',
        quantity: '1',
        unit_price: '',
        discount: '',
        tax_id: taxes.find((t) => t.is_default)?.id ?? '',
    });
    const form = useForm<{ lines: Line[]; delay_days: string }>({
        lines: from?.lines.map((line, key) => ({
            key,
            catalog_item_id: line.catalog_item_id ?? '',
            description: line.description,
            quantity: String(line.quantity_milli / 1000),
            unit_price: String(line.unit_price),
            discount: line.discount_bps ? String(line.discount_bps / 100) : '',
            tax_id:
                taxes.find((t) => t.rate_bps === line.tax_rate_bps)?.id ?? '',
        })) ?? [blank(0)],
        delay_days: '',
    });
    const set = (key: number, patch: Partial<Line>) =>
        form.setData(
            'lines',
            form.data.lines.map((l) =>
                l.key === key ? { ...l, ...patch } : l,
            ),
        );

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((data) => ({
                    delay_days: data.delay_days || null,
                    lines: data.lines.map((l) => ({
                        catalog_item_id: l.catalog_item_id || null,
                        tax_id: l.tax_id || null,
                        description: l.description || null,
                        unit_price:
                            l.unit_price === '' ? null : Number(l.unit_price),
                        quantity_milli: Math.round(
                            Number(l.quantity.replace(',', '.')) * 1000,
                        ),
                        discount_bps: l.discount
                            ? Math.round(
                                  Number(l.discount.replace(',', '.')) * 100,
                              )
                            : null,
                    })),
                }));
                form.put(`/tickets/${ticket.id}/quote`, {
                    preserveScroll: true,
                    onSuccess: onDone,
                });
            }}
        >
            <ul className="flex flex-col gap-3">
                {form.data.lines.map((line) => (
                    <li
                        key={line.key}
                        className="enter flex flex-wrap gap-2 rounded-xl bg-muted p-3"
                    >
                        <Field
                            label="Article du catalogue"
                            className="flex-[1_1_200px]"
                        >
                            <select
                                className={control}
                                value={line.catalog_item_id}
                                onChange={(e) => {
                                    const item = catalogItems.find(
                                        (c) => c.id === e.target.value,
                                    );
                                    set(
                                        line.key,
                                        item
                                            ? {
                                                  catalog_item_id: item.id,
                                                  description: item.name,
                                                  unit_price: String(
                                                      item.unit_price,
                                                  ),
                                                  tax_id:
                                                      item.tax_id ??
                                                      line.tax_id,
                                              }
                                            : { catalog_item_id: '' },
                                    );
                                }}
                            >
                                <option value="">Ligne libre</option>
                                {catalogItems.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Désignation" className="flex-[2_1_220px]">
                            <input
                                className={control}
                                value={line.description}
                                onChange={(e) =>
                                    set(line.key, {
                                        description: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Quantité" className="w-24">
                            <input
                                inputMode="decimal"
                                className={control}
                                value={line.quantity}
                                onChange={(e) =>
                                    set(line.key, { quantity: e.target.value })
                                }
                            />
                        </Field>
                        <Field label="Prix unitaire" className="w-32">
                            <input
                                type="number"
                                min={0}
                                className={control}
                                value={line.unit_price}
                                onChange={(e) =>
                                    set(line.key, {
                                        unit_price: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Remise %" className="w-24">
                            <input
                                inputMode="decimal"
                                className={control}
                                value={line.discount}
                                onChange={(e) =>
                                    set(line.key, { discount: e.target.value })
                                }
                            />
                        </Field>
                        <Field label="Taxe" className="w-32">
                            <select
                                className={control}
                                value={line.tax_id}
                                onChange={(e) =>
                                    set(line.key, { tax_id: e.target.value })
                                }
                            >
                                <option value="">Aucune</option>
                                {taxes.map((tax) => (
                                    <option key={tax.id} value={tax.id}>
                                        {tax.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {form.data.lines.length > 1 && (
                            <button
                                type="button"
                                className="self-end pb-2.5 text-[13px] underline"
                                onClick={() =>
                                    form.setData(
                                        'lines',
                                        form.data.lines.filter(
                                            (l) => l.key !== line.key,
                                        ),
                                    )
                                }
                            >
                                Retirer
                            </button>
                        )}
                    </li>
                ))}
            </ul>
            <div className="mt-3 flex flex-wrap items-end gap-2">
                <Action
                    tone="ghost"
                    type="button"
                    onClick={() =>
                        form.setData('lines', [
                            ...form.data.lines,
                            blank(
                                Math.max(...form.data.lines.map((l) => l.key)) +
                                    1,
                            ),
                        ])
                    }
                >
                    Ajouter une ligne
                </Action>
                <Field label="Délai estimé (jours)" className="w-44">
                    <input
                        type="number"
                        min={0}
                        className={control}
                        value={form.data.delay_days}
                        onChange={(e) =>
                            form.setData('delay_days', e.target.value)
                        }
                    />
                </Field>
                <Action disabled={form.processing}>
                    Enregistrer le brouillon
                </Action>
                <Action tone="ghost" type="button" onClick={onDone}>
                    Annuler
                </Action>
            </div>
        </form>
    );
}
