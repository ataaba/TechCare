import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Table } from '@/components/crud';
import { Action, control, Field, Panel } from '@/components/field';
import PageHeader from '@/components/page-header';

type User = {
    id: string;
    name: string;
    email: string;
    is_active: boolean;
    email_verified_at: string | null;
    roles: { name: string }[];
    agencies: { id: string; name: string }[];
};
type Props = {
    users: User[];
    roles: string[];
    agencies: { id: string; name: string }[];
};

const roleNames: Record<string, string> = {
    administrateur: 'Administrateur',
    admin: 'Administrateur',
    operations: 'Responsable des opérations',
    assistante: 'Assistante',
    technicien: 'Technicien',
    caisse: 'Caisse',
    caissier: 'Caisse',
    commercial: 'Commercial',
};
const roleName = (role: string) => roleNames[role] ?? role;

function UserForm({
    user,
    roles,
    agencies,
    onDone,
}: Omit<Props, 'users'> & { user: User | null; onDone: () => void }) {
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.roles[0]?.name ?? '',
        agencies: user?.agencies.map((a) => a.id) ?? [],
        is_active: user?.is_active ?? true,
    });

    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();

                if (user) {
                    form.put(`/users/${user.id}`, {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                } else {
                    form.post('/users', {
                        preserveScroll: true,
                        onSuccess: onDone,
                    });
                }
            }}
        >
            <Field
                label="Nom"
                error={form.errors.name}
                className="flex-[1_1_200px]"
            >
                <input
                    className={control}
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
            </Field>
            {!user && (
                <Field
                    label="E-mail"
                    error={form.errors.email}
                    className="flex-[1_1_220px]"
                >
                    <input
                        type="email"
                        className={control}
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
            )}
            <Field
                label="Rôle"
                error={form.errors.role}
                className="flex-[1_1_200px]"
            >
                <select
                    className={control}
                    value={form.data.role}
                    onChange={(e) => form.setData('role', e.target.value)}
                >
                    <option value="">Choisir</option>
                    {roles.map((r) => (
                        <option key={r} value={r}>
                            {roleName(r)}
                        </option>
                    ))}
                </select>
            </Field>
            <fieldset className="flex w-full flex-wrap gap-4">
                <legend className="mb-1 text-[13px] text-muted-foreground">
                    Agences
                </legend>
                {agencies.map((a) => (
                    <label key={a.id} className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="size-5 accent-ebony-700"
                            checked={form.data.agencies.includes(a.id)}
                            onChange={(e) =>
                                form.setData(
                                    'agencies',
                                    e.target.checked
                                        ? [...form.data.agencies, a.id]
                                        : form.data.agencies.filter(
                                              (id) => id !== a.id,
                                          ),
                                )
                            }
                        />
                        {a.name}
                    </label>
                ))}
            </fieldset>
            {user && (
                <label className="flex w-full items-center gap-2">
                    <input
                        type="checkbox"
                        className="size-5 accent-ebony-700"
                        checked={form.data.is_active}
                        onChange={(e) =>
                            form.setData('is_active', e.target.checked)
                        }
                    />
                    Compte actif
                </label>
            )}
            <Action disabled={form.processing}>
                {user ? 'Enregistrer' : 'Envoyer l’invitation'}
            </Action>
        </form>
    );
}

export default function Users({ users, roles, agencies }: Props) {
    const [editing, setEditing] = useState<User | 'new' | null>(null);

    return (
        <>
            <Head title="Utilisateurs" />
            <PageHeader
                title="Utilisateurs"
                description="Qui accède à l’application, avec quel rôle."
            >
                <Action type="button" onClick={() => setEditing('new')}>
                    Inviter une personne
                </Action>
            </PageHeader>
            {editing && (
                <div className="mb-5">
                    <Panel
                        title={
                            editing === 'new'
                                ? 'Inviter une personne'
                                : editing.name
                        }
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
                        <UserForm
                            key={editing === 'new' ? 'new' : editing.id}
                            user={editing === 'new' ? null : editing}
                            roles={roles}
                            agencies={agencies}
                            onDone={() => setEditing(null)}
                        />
                    </Panel>
                </div>
            )}
            <Table
                rows={users}
                columns={[
                    {
                        label: 'Nom',
                        render: (u) => (
                            <>
                                {u.name}
                                <span className="block text-[13px] font-normal text-muted-foreground">
                                    {u.email}
                                </span>
                            </>
                        ),
                    },
                    {
                        label: 'Rôle',
                        render: (u) =>
                            u.roles.map((r) => roleName(r.name)).join(', '),
                    },
                    {
                        label: 'Agences',
                        render: (u) => u.agencies.map((a) => a.name).join(', '),
                    },
                    {
                        label: 'État',
                        render: (u) =>
                            !u.is_active
                                ? 'Désactivé'
                                : u.email_verified_at
                                  ? 'Actif'
                                  : 'Invitation envoyée',
                    },
                ]}
                actions={(u) => (
                    <span className="flex justify-end gap-3 text-[13px]">
                        {!u.email_verified_at && (
                            <button
                                type="button"
                                className="underline"
                                onClick={() =>
                                    router.post(
                                        `/users/${u.id}/invitation`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Renvoyer
                            </button>
                        )}
                        <button
                            type="button"
                            className="underline"
                            onClick={() =>
                                router.delete(`/users/${u.id}/sessions`, {
                                    preserveScroll: true,
                                })
                            }
                        >
                            Fermer ses sessions
                        </button>
                        <button
                            type="button"
                            className="underline"
                            onClick={() => setEditing(u)}
                        >
                            Modifier
                        </button>
                    </span>
                )}
            />
        </>
    );
}
