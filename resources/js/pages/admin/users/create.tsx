import { Form, Head, Link } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import UserAdministrationController from '@/actions/App/Http/Controllers/Administration/UserAdministrationController';
import { AccountFields } from '@/components/admin/account-fields';
import { FormField } from '@/components/form-controls';
import { PageContainer, PageHeader, Section } from '@/components/page';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { Presented } from '@/types';

/**
 * Fase 2A: alta de una cuenta interna. La organización es siempre la
 * del administrador; la contraseña inicial se guarda solo con hash y no se
 * vuelve a mostrar.
 *
 * Sin `disableWhileProcessing`: en este build el atributo `inert` que pone
 * quedaba en el formulario tras un error de validación y los campos dejaban de
 * aceptar foco (hallazgo L-09 de la Fase 2A). Durante el envío se desactiva el
 * botón, que sí se restablece.
 */
export default function CreateAccount({
    roles,
    passwordRules,
}: {
    roles: Presented[];
    passwordRules: string;
}) {
    return (
        <>
            <Head title="Nueva cuenta" />
            <PageContainer className="max-w-3xl">
                <PageHeader
                    title="Nueva cuenta interna"
                    description="La cuenta pertenecerá a su organización. Los postulantes crean su propia cuenta desde el portal."
                />

                <Alert>
                    <KeyRound />
                    <AlertTitle>Contraseña inicial</AlertTitle>
                    <AlertDescription>
                        Comuníquela a la persona por un canal seguro: no se
                        envía por correo ni se vuelve a mostrar. Después podrá
                        cambiarla desde «Configuración».
                    </AlertDescription>
                </Alert>

                <Form
                    {...UserAdministrationController.store.form()}
                    resetOnError={['password', 'password_confirmation']}
                >
                    {({ errors, processing }) => (
                        <Section>
                            <AccountFields roles={roles} errors={errors} />

                            <div className="mt-5 grid gap-5 md:grid-cols-2">
                                <FormField
                                    label="Contraseña inicial"
                                    htmlFor="password"
                                    error={errors.password}
                                    required
                                >
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                        data-cy="account-password"
                                    />
                                </FormField>
                                <FormField
                                    label="Confirmar contraseña"
                                    htmlFor="password_confirmation"
                                    error={errors.password_confirmation}
                                    required
                                >
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                        data-cy="account-password-confirmation"
                                    />
                                </FormField>
                            </div>

                            <div className="mt-6 flex flex-wrap justify-end gap-2 border-t pt-5">
                                <Button variant="outline" asChild>
                                    <Link
                                        href={UserAdministrationController.index()}
                                    >
                                        Cancelar
                                    </Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-cy="save-account"
                                >
                                    {processing && <Spinner />}
                                    Crear cuenta
                                </Button>
                            </div>
                        </Section>
                    )}
                </Form>
            </PageContainer>
        </>
    );
}

CreateAccount.layout = {
    breadcrumbs: [
        { title: 'Usuarios', href: UserAdministrationController.index() },
        { title: 'Nueva cuenta', href: UserAdministrationController.create() },
    ],
};
