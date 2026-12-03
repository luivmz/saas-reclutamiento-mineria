import { FormField, NativeSelect } from '@/components/form-controls';
import { Input } from '@/components/ui/input';
import type { ManagedUser, Presented } from '@/types';

/**
 * Fase 2A: datos de una cuenta interna (alta y edición).
 *
 * El rol solo ofrece los roles internos del informe (Administrador y RR. HH.).
 * Cuando no se puede cambiar —cuenta heredada o el propio rol de
 * administrador—, se muestra como texto con el motivo y el campo no se envía:
 * el servidor aplica la misma regla aunque alguien lo envíe a mano.
 */
export function AccountFields({
    roles,
    defaults,
    errors,
    roleLocked,
}: {
    roles: Presented[];
    defaults?: ManagedUser;
    errors: Record<string, string>;
    roleLocked?: string | null;
}) {
    return (
        <div className="grid gap-5 md:grid-cols-2">
            <FormField
                label="Nombre completo"
                htmlFor="name"
                error={errors.name}
                required
            >
                <Input
                    id="name"
                    name="name"
                    defaultValue={defaults?.name}
                    maxLength={255}
                    autoComplete="off"
                    placeholder="Ej. Rosa Rojas"
                    data-cy="account-name"
                />
            </FormField>

            <FormField
                label="Correo electrónico"
                htmlFor="email"
                error={errors.email}
                hint="Con este correo iniciará sesión."
                required
            >
                <Input
                    id="email"
                    name="email"
                    type="email"
                    defaultValue={defaults?.email}
                    maxLength={255}
                    autoComplete="off"
                    placeholder="usuario@empresa.test"
                    data-cy="account-email"
                />
            </FormField>

            {roleLocked ? (
                <div
                    className="grid content-start gap-2 md:col-span-2"
                    data-cy="account-role-locked"
                >
                    <span className="text-sm leading-none font-medium">
                        Rol
                    </span>
                    <p className="text-sm">{defaults?.role.label}</p>
                    <p className="text-muted-foreground text-xs leading-relaxed">
                        {roleLocked}
                    </p>
                    {errors.role && (
                        <p className="text-destructive text-sm">
                            {errors.role}
                        </p>
                    )}
                </div>
            ) : (
                <FormField
                    label="Rol"
                    htmlFor="role"
                    error={errors.role}
                    hint="Administrador gestiona las cuentas; Recursos Humanos gestiona el reclutamiento."
                    required
                    className="md:col-span-2"
                >
                    <NativeSelect
                        id="role"
                        name="role"
                        options={roles}
                        placeholder="Seleccione…"
                        defaultValue={defaults?.role.value ?? ''}
                        data-cy="account-role"
                    />
                </FormField>
            )}
        </div>
    );
}
