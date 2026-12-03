import { Form, Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    History,
    UserRoundCheck,
    UserRoundX,
} from 'lucide-react';
import UserAdministrationController from '@/actions/App/Http/Controllers/Administration/UserAdministrationController';
import { AccountFields } from '@/components/admin/account-fields';
import { EmptyState } from '@/components/empty-state';
import { PageContainer, PageHeader, Section } from '@/components/page';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/format';
import type { AccountHistoryEntry, ManagedUser, Presented } from '@/types';

type Props = {
    user: ManagedUser;
    roles: Presented[];
    history: AccountHistoryEntry[];
    can: { changeRole: boolean; deactivate: boolean; reactivate: boolean };
};

/**
 * Fase 2A: edición, desactivación y reactivación de una cuenta interna,
 * con su historial de administración.
 */
export default function EditAccount({ user, roles, history, can }: Props) {
    const { errors } = usePage().props as { errors?: Record<string, string> };

    const roleLocked = can.changeRole
        ? null
        : user.legacy_role
          ? 'Rol heredado del software anterior. Se revisará junto con sus responsabilidades al adaptar el proceso; mientras tanto no se cambia desde aquí.'
          : 'No puede quitarse su propio rol de administrador. Pida a otro administrador que lo haga.';

    return (
        <>
            <Head title={`Cuenta de ${user.name}`} />
            <PageContainer className="max-w-3xl">
                <PageHeader
                    eyebrow={
                        <>
                            <StatusBadge status={user.role} />
                            <StatusBadge status={user.status} />
                        </>
                    }
                    title={user.is_self ? `${user.name} (usted)` : user.name}
                    description={user.email}
                />

                {errors?.account && (
                    <Alert variant="destructive" data-cy="account-error">
                        <AlertTriangle />
                        <AlertTitle>
                            No se pudo completar la operación
                        </AlertTitle>
                        <AlertDescription>{errors.account}</AlertDescription>
                    </Alert>
                )}

                <Form
                    {...UserAdministrationController.update.form(user.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ errors: formErrors, processing }) => (
                        <Section title="Datos de la cuenta">
                            <AccountFields
                                roles={roles}
                                defaults={user}
                                errors={formErrors}
                                roleLocked={roleLocked}
                            />
                            <div className="mt-6 flex flex-wrap justify-end gap-2 border-t pt-5">
                                <Button variant="outline" asChild>
                                    <Link
                                        href={UserAdministrationController.index()}
                                    >
                                        Volver al listado
                                    </Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-cy="update-account"
                                >
                                    {processing && <Spinner />}
                                    Guardar cambios
                                </Button>
                            </div>
                        </Section>
                    )}
                </Form>

                <Section
                    title="Acceso"
                    description={
                        user.status.value === 'activa'
                            ? 'La cuenta puede iniciar sesión.'
                            : 'La cuenta no puede iniciar sesión. Sus datos y su historial se conservan.'
                    }
                    data-cy="account-access"
                >
                    {can.deactivate && (
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button
                                    variant="destructive"
                                    data-cy="deactivate-account"
                                >
                                    <UserRoundX aria-hidden="true" />
                                    Desactivar cuenta
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogTitle>
                                    ¿Desactivar la cuenta de {user.name}?
                                </DialogTitle>
                                <DialogDescription>
                                    No podrá iniciar sesión y sus sesiones
                                    abiertas terminarán en su próxima acción.
                                    Sus datos y su historial se conservan, y
                                    podrá reactivarla cuando lo necesite.
                                </DialogDescription>
                                <Form
                                    {...UserAdministrationController.deactivate.form(
                                        user.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button variant="secondary">
                                                    Cancelar
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={processing}
                                                data-cy="confirm-deactivate-account"
                                            >
                                                {processing && <Spinner />}
                                                Desactivar
                                            </Button>
                                        </DialogFooter>
                                    )}
                                </Form>
                            </DialogContent>
                        </Dialog>
                    )}

                    {can.reactivate && (
                        <Form
                            {...UserAdministrationController.reactivate.form(
                                user.id,
                            )}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-cy="reactivate-account"
                                >
                                    {processing ? (
                                        <Spinner />
                                    ) : (
                                        <UserRoundCheck aria-hidden="true" />
                                    )}
                                    Reactivar cuenta
                                </Button>
                            )}
                        </Form>
                    )}

                    {!can.deactivate && !can.reactivate && (
                        <p
                            className="text-muted-foreground text-sm"
                            data-cy="self-deactivation-note"
                        >
                            No puede desactivar su propia cuenta. Pida a otro
                            administrador que lo haga.
                        </p>
                    )}
                </Section>

                <Section
                    title="Historial de administración"
                    description="Altas, cambios de datos y de rol, desactivaciones y reactivaciones de esta cuenta."
                    data-cy="account-history"
                >
                    {history.length === 0 ? (
                        <EmptyState
                            icon={History}
                            title="Sin cambios registrados"
                            description="Esta cuenta no se ha modificado desde la administración. Las cuentas cargadas con los datos de demostración no tienen alta registrada."
                            className="border-none py-8"
                        />
                    ) : (
                        <ol className="divide-y">
                            {history.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0"
                                    data-cy="account-history-entry"
                                    data-action={entry.action.value}
                                >
                                    <div className="min-w-0 space-y-1">
                                        <StatusBadge status={entry.action} />
                                        {entry.detail && (
                                            <p className="text-sm">
                                                {entry.detail}
                                            </p>
                                        )}
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        {entry.actor ?? 'Sistema'} ·{' '}
                                        {formatDateTime(entry.created_at)}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    )}
                </Section>
            </PageContainer>
        </>
    );
}

EditAccount.layout = {
    breadcrumbs: [
        { title: 'Usuarios', href: UserAdministrationController.index() },
        { title: 'Cuenta', href: UserAdministrationController.index() },
    ],
};
