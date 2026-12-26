import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';

export default function FirstPassword({
    passwordRules,
}: {
    passwordRules: string;
}) {
    return (
        <>
            <Head title="Choisir votre mot de passe" />

            <Form
                action="/premiere-connexion"
                method="put"
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="password">
                                Nouveau mot de passe
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                required
                                autoFocus
                                passwordrules={passwordRules}
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirmer le mot de passe
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                required
                                passwordrules={passwordRules}
                            />
                        </div>

                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Enregistrer et continuer
                        </Button>
                        <Link
                            href={logout()}
                            as="button"
                            className="text-sm text-muted-foreground underline"
                        >
                            Se déconnecter
                        </Link>
                    </div>
                )}
            </Form>
        </>
    );
}

FirstPassword.layout = {
    title: 'Choisissez votre mot de passe',
    description:
        'Le mot de passe reçu est provisoire : remplacez-le avant de continuer.',
};
