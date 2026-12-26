import { useForm } from '@inertiajs/react';
import { Action, control, Field, Panel } from '@/components/field';

type Named = { id: string; reference: string };

/** Rattacher le dossier à un contrat applique sa couverture, son plafond et son délai. */
export default function ContractLink({
    ticketId,
    contract,
    contracts,
}: {
    ticketId: string;
    contract: Named | null;
    contracts: Named[];
}) {
    const form = useForm({ contract_id: '' });

    if (!contract && contracts.length === 0) {
        return null;
    }

    return (
        <Panel title="Contrat">
            {contract ? (
                <p>
                    Couvert par le contrat <strong>{contract.reference}</strong>
                    .
                </p>
            ) : (
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`/tickets/${ticketId}/contract`, {
                            preserveScroll: true,
                        });
                    }}
                >
                    <Field
                        label="Rattacher au contrat"
                        error={form.errors.contract_id}
                        className="flex-1"
                    >
                        <select
                            className={control}
                            value={form.data.contract_id}
                            onChange={(e) =>
                                form.setData('contract_id', e.target.value)
                            }
                        >
                            <option value="">Choisir</option>
                            {contracts.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.reference}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Action
                        disabled={!form.data.contract_id || form.processing}
                    >
                        Rattacher
                    </Action>
                </form>
            )}
        </Panel>
    );
}
