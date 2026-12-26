import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';
import { cn } from '@/lib/utils';

export type FieldSpec = {
    name: string;
    label: string;
    type?:
        | 'text'
        | 'number'
        | 'email'
        | 'tel'
        | 'date'
        | 'datetime-local'
        | 'checkbox'
        | 'select'
        | 'textarea';
    options?: { value: string; label: string }[];
    /** Valeur à la création. */
    initial?: string | boolean;
};

export type Values = Record<string, string | boolean>;
export type Column<T> = { label: string; render: (row: T) => React.ReactNode };

type FormProps = {
    fields: FieldSpec[];
    values: Values;
    url: string;
    method: 'post' | 'put';
    submit: string;
    transform?: (values: Values) => Record<string, unknown>;
    onDone: () => void;
};

/** Formulaire construit à partir d'une liste de champs ; la validation reste au serveur. */
export function RecordForm({
    fields,
    values,
    url,
    method,
    submit,
    transform,
    onDone,
}: FormProps) {
    const form = useForm<Values>(values);
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform(
                    (data) => (transform ? transform(data) : data) as Values,
                );
                form[method](url, { preserveScroll: true, onSuccess: onDone });
            }}
        >
            {fields.map((field) =>
                field.type === 'checkbox' ? (
                    <label
                        key={field.name}
                        className="flex min-h-11 items-center gap-2"
                    >
                        <input
                            type="checkbox"
                            className="size-5 accent-ebony-700"
                            checked={!!form.data[field.name]}
                            onChange={(e) =>
                                form.setData(field.name, e.target.checked)
                            }
                        />
                        {field.label}
                        {errors[field.name] && (
                            <span className="text-destructive">
                                {errors[field.name]}
                            </span>
                        )}
                    </label>
                ) : (
                    <Field
                        key={field.name}
                        label={field.label}
                        error={errors[field.name]}
                        className={
                            field.type === 'textarea'
                                ? 'w-full'
                                : 'flex-[1_1_200px]'
                        }
                    >
                        {field.type === 'select' ? (
                            <select
                                className={control}
                                value={String(form.data[field.name])}
                                onChange={(e) =>
                                    form.setData(field.name, e.target.value)
                                }
                            >
                                <option value="">Choisir</option>
                                {field.options?.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        ) : field.type === 'textarea' ? (
                            <textarea
                                rows={2}
                                className={control}
                                value={String(form.data[field.name])}
                                onChange={(e) =>
                                    form.setData(field.name, e.target.value)
                                }
                            />
                        ) : (
                            <input
                                type={field.type ?? 'text'}
                                className={control}
                                value={String(form.data[field.name])}
                                onChange={(e) =>
                                    form.setData(field.name, e.target.value)
                                }
                            />
                        )}
                    </Field>
                ),
            )}
            <Action disabled={form.processing}>{submit}</Action>
        </form>
    );
}

export const blank = (fields: FieldSpec[]): Values =>
    Object.fromEntries(
        fields.map((f) => [
            f.name,
            f.initial ?? (f.type === 'checkbox' ? false : ''),
        ]),
    );

/** Reprend d'un enregistrement les valeurs des champs du formulaire. */
export const fill = (fields: FieldSpec[], row: object): Values =>
    Object.fromEntries(
        fields.map((f) => {
            const value = (row as Record<string, unknown>)[f.name];

            return [
                f.name,
                f.type === 'checkbox'
                    ? !!value
                    : value === null || value === undefined
                      ? ''
                      : String(value as string | number),
            ];
        }),
    );

export function Table<T extends { id: string }>({
    rows,
    columns,
    actions,
    empty = 'Rien à afficher pour l’instant.',
}: {
    rows: T[];
    columns: Column<T>[];
    actions?: (row: T) => React.ReactNode;
    empty?: string;
}) {
    if (rows.length === 0) {
        return (
            <p className="panel enter text-center text-muted-foreground">
                {empty}
            </p>
        );
    }

    return (
        <div className="enter overflow-x-auto rounded-2xl border bg-card">
            <table className="w-full text-left">
                <thead>
                    <tr className="text-[13px] text-muted-foreground">
                        {columns.map((c) => (
                            <th
                                key={c.label}
                                className="border-b px-4 py-3 font-medium"
                            >
                                {c.label}
                            </th>
                        ))}
                        {actions && (
                            <th className="border-b px-4 py-3">
                                <span className="sr-only">Actions</span>
                            </th>
                        )}
                    </tr>
                </thead>
                <tbody className="stagger">
                    {rows.map((row) => (
                        <tr
                            key={row.id}
                            className="border-b transition-colors last:border-0 hover:bg-muted"
                        >
                            {columns.map((c, i) => (
                                <td
                                    key={c.label}
                                    className={cn(
                                        'px-4 py-3',
                                        i === 0 && 'font-semibold',
                                    )}
                                >
                                    {c.render(row)}
                                </td>
                            ))}
                            {actions && (
                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                    {actions(row)}
                                </td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

type CrudProps<T> = {
    title: string;
    description?: string;
    rows: T[];
    columns: Column<T>[];
    fields: FieldSpec[];
    /** Champs affichés seulement à la modification. */
    editFields?: FieldSpec[];
    url: string;
    addLabel: string;
    canEdit: boolean;
    transform?: (values: Values) => Record<string, unknown>;
    values?: (row: T) => Values;
    rowActions?: (row: T) => React.ReactNode;
    children?: React.ReactNode;
};

/** Liste avec ajout et modification : le cas courant des écrans de référence. */
export default function Crud<T extends { id: string }>({
    title,
    description,
    rows,
    columns,
    fields,
    editFields = [],
    url,
    addLabel,
    canEdit,
    transform,
    values,
    rowActions,
    children,
}: CrudProps<T>) {
    const [editing, setEditing] = useState<T | 'new' | null>(null);
    const all = editing === 'new' ? fields : [...fields, ...editFields];

    return (
        <>
            <PageHeader title={title} description={description}>
                {canEdit && (
                    <Action type="button" onClick={() => setEditing('new')}>
                        {addLabel}
                    </Action>
                )}
            </PageHeader>
            {editing && (
                <div className="mb-5">
                    <Panel
                        title={editing === 'new' ? addLabel : 'Modifier'}
                        action={
                            <Action
                                tone="ghost"
                                type="button"
                                onClick={() => setEditing(null)}
                            >
                                Fermer
                            </Action>
                        }
                    >
                        <RecordForm
                            key={editing === 'new' ? 'new' : editing.id}
                            fields={all}
                            values={
                                editing === 'new'
                                    ? blank(all)
                                    : (values?.(editing) ?? fill(all, editing))
                            }
                            url={
                                editing === 'new' ? url : `${url}/${editing.id}`
                            }
                            method={editing === 'new' ? 'post' : 'put'}
                            submit="Enregistrer"
                            transform={transform}
                            onDone={() => setEditing(null)}
                        />
                    </Panel>
                </div>
            )}
            {children}
            <Table
                rows={rows}
                columns={columns}
                actions={
                    canEdit
                        ? (row) => (
                              <span className="flex justify-end gap-3 text-[13px]">
                                  {rowActions?.(row)}
                                  <button
                                      type="button"
                                      className="underline"
                                      onClick={() => {
                                          setEditing(row);
                                          window.scrollTo({
                                              top: 0,
                                              behavior: 'smooth',
                                          });
                                      }}
                                  >
                                      Modifier
                                  </button>
                              </span>
                          )
                        : undefined
                }
            />
        </>
    );
}
