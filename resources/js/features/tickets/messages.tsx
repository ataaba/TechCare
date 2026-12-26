import { useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';
import { dateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Ticket } from './types';

export default function Messages({ ticket }: { ticket: Ticket }) {
    const form = useForm({ body: '', is_internal: false });

    return (
        <Panel title="Échanges">
            <ul className="stagger mb-4 flex flex-col gap-2">
                {ticket.messages.length === 0 && (
                    <li className="text-muted-foreground">Aucun message.</li>
                )}
                {ticket.messages.map((message) => (
                    <li
                        key={message.id}
                        className={cn(
                            'max-w-[85%] rounded-2xl px-4 py-3',
                            message.author ? 'self-end' : 'self-start',
                            message.is_internal
                                ? 'border border-dashed border-input'
                                : 'bg-muted',
                        )}
                    >
                        <p className="whitespace-pre-line">{message.body}</p>
                        <p className="mt-1 text-[13px] text-muted-foreground">
                            {message.author?.name ?? 'Client'},{' '}
                            {dateTime(message.created_at)}
                            {message.is_internal && ', note interne'}
                        </p>
                    </li>
                ))}
            </ul>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/tickets/${ticket.id}/messages`, {
                        preserveScroll: true,
                        onSuccess: () => form.reset('body'),
                    });
                }}
            >
                <Field label="Votre message" error={form.errors.body}>
                    <textarea
                        rows={2}
                        className={control}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                </Field>
                <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-5 accent-ebony-700"
                            checked={form.data.is_internal}
                            onChange={(e) =>
                                form.setData('is_internal', e.target.checked)
                            }
                        />
                        Note interne, invisible pour le client
                    </label>
                    <Action
                        tone="secondary"
                        disabled={form.processing || !form.data.body.trim()}
                    >
                        {form.data.is_internal
                            ? 'Ajouter la note'
                            : 'Envoyer au client'}
                    </Action>
                </div>
            </form>
        </Panel>
    );
}
