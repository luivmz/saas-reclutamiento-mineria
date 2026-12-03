import { Head, Link, router } from '@inertiajs/react';
import { UserPlus, UsersRound } from 'lucide-react';
import UserAdministrationController from '@/actions/App/Http/Controllers/Administration/UserAdministrationController';
import { DataTable } from '@/components/data-table';
import { EmptyState } from '@/components/empty-state';
import { FilterChips } from '@/components/filter-chips';
import { PageContainer, PageHeader } from '@/components/page';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import type { ManagedUser, Paginated, Presented } from '@/types';

type Props = {
    users: Paginated<ManagedUser>;
    filters: { estado: string | null };
    statuses: Presented[];
    can: { create: boolean };
};

/**
 * Fase 2A: cuentas internas de la organización del administrador.
 * Los postulantes no aparecen: no pertenecen a ninguna organización.
 */
export default function UsersIndex({ users, filters, statuses, can }: Props) {
    const filter = (estado: string | null) =>
        router.get(
            UserAdministrationController.index.url({
                query: estado ? { estado } : {},
            }),
            {},
            { preserveState: true, replace: true },
        );

    return (
        <>
            <Head title="Usuarios" />
            <PageContainer>
                <PageHeader
                    title="Usuarios de la organización"
                    description="Cuentas internas con acceso al sistema. Cree cuentas de Administrador o de Recursos Humanos, corrija sus datos y desactívelas cuando dejen de necesitar acceso."
                    actions={
                        can.create && (
                            <Button asChild data-cy="new-account">
                                <Link
                                    href={UserAdministrationController.create()}
                                >
                                    <UserPlus aria-hidden="true" />
                                    Nueva cuenta
                                </Link>
                            </Button>
                        )
                    }
                />

                <FilterChips
                    options={statuses}
                    value={filters.estado}
                    onChange={filter}
                    allLabel="Todas"
                    label="Filtrar por estado de la cuenta"
                />

                {users.data.length === 0 ? (
                    <EmptyState
                        icon={UsersRound}
                        title={
                            filters.estado === 'desactivada'
                                ? 'No hay cuentas desactivadas'
                                : 'No hay cuentas para mostrar'
                        }
                        description={
                            filters.estado
                                ? 'Ninguna cuenta está en ese estado. Quite el filtro para ver todas.'
                                : 'Cree la primera cuenta interna de su organización.'
                        }
                    />
                ) : (
                    <DataTable
                        caption="Cuentas internas de su organización"
                        data-cy="accounts-table"
                        rows={users.data}
                        rowKey={(row) => row.id}
                        rowAttributes={(row) => ({
                            'data-cy': 'account-row',
                            'data-email': row.email,
                        })}
                        columns={[
                            {
                                key: 'name',
                                header: 'Nombre',
                                className: 'font-medium',
                                cell: (row) => (
                                    <Link
                                        href={UserAdministrationController.edit(
                                            row.id,
                                        )}
                                        className="hover:underline"
                                        data-cy="account-link"
                                    >
                                        {row.name}
                                        {row.is_self && (
                                            <span className="text-muted-foreground font-normal">
                                                {' '}
                                                (usted)
                                            </span>
                                        )}
                                    </Link>
                                ),
                            },
                            {
                                key: 'email',
                                header: 'Correo',
                                className: 'text-muted-foreground break-all',
                                cell: (row) => row.email,
                            },
                            {
                                key: 'role',
                                header: 'Rol',
                                cell: (row) => (
                                    <span className="flex flex-wrap items-center gap-1.5">
                                        <StatusBadge status={row.role} />
                                        {row.legacy_role && (
                                            <span
                                                className="text-muted-foreground text-xs"
                                                data-cy="legacy-role"
                                            >
                                                heredado
                                            </span>
                                        )}
                                    </span>
                                ),
                            },
                            {
                                key: 'status',
                                header: 'Estado',
                                cell: (row) => (
                                    <StatusBadge status={row.status} />
                                ),
                            },
                            {
                                key: 'created',
                                header: 'Alta',
                                className:
                                    'text-muted-foreground whitespace-nowrap',
                                cell: (row) =>
                                    row.created_at
                                        ? formatDate(row.created_at)
                                        : '—',
                            },
                        ]}
                    />
                )}

                <Pagination meta={users.meta} />

                <p className="text-muted-foreground text-xs leading-relaxed">
                    Los roles marcados como «heredado» (área solicitante,
                    aprobador y evaluador) vienen del software anterior. Se
                    conservan mientras se adapta el proceso y su rol no se
                    cambia desde aquí.
                </p>
            </PageContainer>
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [
        { title: 'Usuarios', href: UserAdministrationController.index() },
    ],
};
