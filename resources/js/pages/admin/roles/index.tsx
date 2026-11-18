import { Head, router } from '@inertiajs/react';
import { Lock, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { RoleSheet } from '@/components/admin/role-sheet';
import { PageHeader } from '@/components/shared/page-header';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import admin from '@/routes/admin';
import type { PermissionGroup, RoleRow } from '@/types/admin';

type Props = {
    roles: RoleRow[];
    catalog: PermissionGroup[];
};

export default function RolesIndex({ roles, catalog }: Props) {
    const [sheetOpen, setSheetOpen] = useState(false);
    const [selected, setSelected] = useState<RoleRow | null>(null);
    const [toDelete, setToDelete] = useState<RoleRow | null>(null);
    const totalPermissions = catalog.reduce(
        (sum, group) => sum + group.permissions.length,
        0,
    );

    const open = (role: RoleRow | null) => {
        setSelected(role);
        setSheetOpen(true);
    };

    const confirmDelete = () => {
        if (!toDelete) {
            return;
        }

        router.delete(admin.roles.destroy.url(toDelete.id), {
            preserveScroll: true,
            onFinish: () => setToDelete(null),
        });
    };

    return (
        <>
            <Head title="Roles y permisos" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Roles y permisos"
                    description="Los roles del sistema sirven para la mayoría de los casos. Crea roles propios si necesitas otra combinación de permisos."
                    actions={
                        <Button onClick={() => open(null)}>
                            <Plus />
                            Nuevo rol
                        </Button>
                    }
                />

                <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Rol</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead className="text-right">
                                    Permisos
                                </TableHead>
                                <TableHead className="text-right">
                                    Usuarios
                                </TableHead>
                                <TableHead>
                                    <span className="sr-only">Acciones</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {roles.map((role) => (
                                <TableRow key={role.id}>
                                    <TableCell>
                                        <button
                                            type="button"
                                            onClick={() => open(role)}
                                            className="flex items-center gap-2 font-medium hover:underline"
                                        >
                                            {role.is_system && (
                                                <Lock
                                                    className="size-3.5 text-muted-foreground"
                                                    aria-hidden
                                                />
                                            )}
                                            {role.name}
                                        </button>
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                role.is_system
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {role.is_system
                                                ? 'Del sistema'
                                                : 'Propio'}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {role.permissions.length} /{' '}
                                        {totalPermissions}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {role.users_count}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {!role.is_system && (
                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <span>
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            disabled={
                                                                role.users_count >
                                                                0
                                                            }
                                                            onClick={() =>
                                                                setToDelete(
                                                                    role,
                                                                )
                                                            }
                                                            aria-label={`Eliminar el rol ${role.name}`}
                                                        >
                                                            <Trash2 />
                                                        </Button>
                                                    </span>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    {role.users_count > 0
                                                        ? 'Quita el rol de sus usuarios para poder eliminarlo'
                                                        : 'Eliminar rol'}
                                                </TooltipContent>
                                            </Tooltip>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>

            <RoleSheet
                key={selected?.id ?? 'new'}
                open={sheetOpen}
                onOpenChange={setSheetOpen}
                role={selected}
                catalog={catalog}
            />

            <AlertDialog
                open={toDelete !== null}
                onOpenChange={(value) => !value && setToDelete(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            ¿Eliminar el rol «{toDelete?.name}»?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Esta acción no se puede deshacer.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancelar</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={confirmDelete}
                            className="bg-destructive text-white hover:bg-destructive/90"
                        >
                            Eliminar
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

RolesIndex.layout = {
    breadcrumbs: [
        { title: 'Administración', href: admin.roles.index() },
        { title: 'Roles y permisos', href: admin.roles.index() },
    ],
};
