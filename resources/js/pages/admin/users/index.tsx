import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { Pencil, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import { DataTable, visitList } from '@/components/tables/data-table';
import { DataTableColumnHeader } from '@/components/tables/data-table-column-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatRelative } from '@/lib/dates';
import admin from '@/routes/admin';
import type { ListQuery, Paginated } from '@/types';
import type { CompanyUserRow } from '@/types/admin';
import { UserFormDialog } from '@/components/admin/user-form-dialog';

type Props = {
    users: Paginated<CompanyUserRow>;
    query: ListQuery;
    roles: string[];
    establishments: { id: number; label: string }[];
};

export default function UsersIndex({
    users,
    query,
    roles,
    establishments,
}: Props) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<CompanyUserRow | null>(null);

    const openCreate = () => {
        setEditing(null);
        setDialogOpen(true);
    };

    const openEdit = (user: CompanyUserRow) => {
        setEditing(user);
        setDialogOpen(true);
    };

    const columns: ColumnDef<CompanyUserRow>[] = [
        {
            accessorKey: 'name',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Usuario"
                    sortKey="name"
                />
            ),
            cell: ({ row }) => (
                <div className="min-w-0">
                    <div className="font-medium">
                        {row.original.name}
                        {row.original.is_current && (
                            <span className="ml-2 text-xs font-normal text-muted-foreground">
                                (tú)
                            </span>
                        )}
                    </div>
                    <div className="truncate text-xs text-muted-foreground">
                        {row.original.email}
                    </div>
                </div>
            ),
        },
        {
            id: 'roles',
            header: 'Roles',
            cell: ({ row }) =>
                row.original.roles.length === 0 ? (
                    <span className="text-sm text-muted-foreground">
                        Sin rol
                    </span>
                ) : (
                    <div className="flex flex-wrap gap-1">
                        {row.original.roles.map((role) => (
                            <Badge key={role} variant="secondary">
                                {role}
                            </Badge>
                        ))}
                    </div>
                ),
        },
        {
            id: 'status',
            header: 'Acceso',
            cell: ({ row }) =>
                row.original.is_active ? (
                    <StatusBadge tone="success">Activo</StatusBadge>
                ) : (
                    <StatusBadge tone="neutral">Sin acceso</StatusBadge>
                ),
        },
        {
            accessorKey: 'last_login_at',
            header: ({ table }) => (
                <DataTableColumnHeader
                    table={table}
                    title="Último ingreso"
                    sortKey="last_login_at"
                />
            ),
            cell: ({ row }) => (
                <span className="text-sm text-muted-foreground">
                    {row.original.last_login_at
                        ? formatRelative(row.original.last_login_at)
                        : 'Nunca'}
                </span>
            ),
        },
        {
            id: 'actions',
            header: () => <span className="sr-only">Acciones</span>,
            cell: ({ row }) => (
                <div className="flex justify-end">
                    <Button
                        variant="ghost"
                        size="icon"
                        onClick={() => openEdit(row.original)}
                        aria-label={`Editar a ${row.original.name}`}
                    >
                        <Pencil />
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Usuarios" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Usuarios"
                    description="Personas con acceso a esta empresa y sus roles."
                    actions={
                        <Button onClick={openCreate}>
                            <UserPlus />
                            Nuevo usuario
                        </Button>
                    }
                />

                <DataTable
                    columns={columns}
                    paginator={users}
                    query={query}
                    only={['users', 'query']}
                    searchPlaceholder="Buscar por nombre o correo…"
                    emptyTitle="No se encontraron usuarios"
                    toolbar={
                        <Select
                            value={String(query.status ?? 'todos')}
                            onValueChange={(value) =>
                                visitList(
                                    query,
                                    {
                                        status:
                                            value === 'todos'
                                                ? undefined
                                                : value,
                                        page: undefined,
                                    },
                                    ['users', 'query'],
                                )
                            }
                        >
                            <SelectTrigger
                                className="w-40"
                                aria-label="Filtrar por acceso"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="todos">Todos</SelectItem>
                                <SelectItem value="activos">
                                    Con acceso
                                </SelectItem>
                                <SelectItem value="inactivos">
                                    Sin acceso
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    }
                />
            </div>

            <UserFormDialog
                key={editing?.id ?? 'new'}
                open={dialogOpen}
                onOpenChange={setDialogOpen}
                user={editing}
                roles={roles}
                establishments={establishments}
            />
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [
        { title: 'Administración', href: admin.users.index() },
        { title: 'Usuarios', href: admin.users.index() },
    ],
};
