import { useForm } from '@inertiajs/react';
import { LoaderCircle, Lock } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ScrollArea } from '@/components/ui/scroll-area';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import admin from '@/routes/admin';
import type { PermissionGroup, RoleRow } from '@/types/admin';

/**
 * Crear (role = null), editar un rol propio o consultar un rol del sistema
 * (solo lectura).
 */
export function RoleSheet({
    open,
    onOpenChange,
    role,
    catalog,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    role: RoleRow | null;
    catalog: PermissionGroup[];
}) {
    const readOnly = role?.is_system ?? false;
    const form = useForm({
        name: role?.name ?? '',
        permissions: role?.permissions ?? ([] as string[]),
    });

    const close = () => {
        onOpenChange(false);
        form.clearErrors();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: close };

        if (role) {
            form.put(admin.roles.update.url(role.id), options);
        } else {
            form.post(admin.roles.store.url(), options);
        }
    };

    const has = (permission: string) =>
        form.data.permissions.includes(permission);

    const setMany = (permissions: string[], checked: boolean) => {
        const current = new Set(form.data.permissions);
        permissions.forEach((permission) =>
            checked ? current.add(permission) : current.delete(permission),
        );
        form.setData('permissions', [...current]);
    };

    return (
        <Sheet
            open={open}
            onOpenChange={(value) => (value ? onOpenChange(true) : close())}
        >
            <SheetContent className="flex w-full flex-col gap-0 sm:max-w-xl">
                <form
                    onSubmit={submit}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <SheetHeader>
                        <SheetTitle className="flex items-center gap-2">
                            {readOnly && (
                                <Lock className="size-4" aria-hidden />
                            )}
                            {role ? role.name : 'Nuevo rol'}
                        </SheetTitle>
                        <SheetDescription>
                            {readOnly
                                ? 'Rol del sistema: sus permisos se actualizan con cada versión y no se pueden editar. Crea un rol propio si necesitas otra combinación.'
                                : 'Marca los permisos que tendrán los usuarios con este rol en esta empresa.'}
                        </SheetDescription>
                    </SheetHeader>

                    <div className="space-y-2 px-4">
                        <Label htmlFor="role-name">Nombre del rol</Label>
                        <Input
                            id="role-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            disabled={readOnly}
                            required
                        />
                        <InputError message={form.errors.name} />
                        <InputError
                            message={
                                (form.errors as Record<string, string>).role
                            }
                        />
                    </div>

                    <ScrollArea className="mt-4 min-h-0 flex-1 px-4">
                        <div className="space-y-5 pb-4">
                            {catalog.map((group) => {
                                const names = group.permissions.map(
                                    (p) => p.name,
                                );
                                const all = names.every(has);
                                const some = !all && names.some(has);

                                return (
                                    <fieldset
                                        key={group.key}
                                        className="space-y-2"
                                    >
                                        <legend className="flex w-full items-center justify-between text-sm font-medium">
                                            {group.label}
                                            {!readOnly && (
                                                <label className="flex items-center gap-2 text-xs font-normal text-muted-foreground">
                                                    <Checkbox
                                                        checked={
                                                            all
                                                                ? true
                                                                : some
                                                                  ? 'indeterminate'
                                                                  : false
                                                        }
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            setMany(
                                                                names,
                                                                checked ===
                                                                    true,
                                                            )
                                                        }
                                                        aria-label={`Todos los permisos de ${group.label}`}
                                                    />
                                                    Todos
                                                </label>
                                            )}
                                        </legend>
                                        <div className="grid gap-1.5 rounded-lg bg-muted/40 p-3">
                                            {group.permissions.map(
                                                (permission) => (
                                                    <label
                                                        key={permission.name}
                                                        className="flex items-start gap-2 text-sm"
                                                    >
                                                        <Checkbox
                                                            className="mt-0.5"
                                                            checked={has(
                                                                permission.name,
                                                            )}
                                                            disabled={readOnly}
                                                            onCheckedChange={(
                                                                checked,
                                                            ) =>
                                                                setMany(
                                                                    [
                                                                        permission.name,
                                                                    ],
                                                                    checked ===
                                                                        true,
                                                                )
                                                            }
                                                        />
                                                        <span>
                                                            {permission.label}
                                                        </span>
                                                    </label>
                                                ),
                                            )}
                                        </div>
                                    </fieldset>
                                );
                            })}
                        </div>
                    </ScrollArea>

                    <SheetFooter className="flex-row justify-end border-t">
                        <Button type="button" variant="outline" onClick={close}>
                            {readOnly ? 'Cerrar' : 'Cancelar'}
                        </Button>
                        {!readOnly && (
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && (
                                    <LoaderCircle className="size-4 animate-spin" />
                                )}
                                {role ? 'Guardar cambios' : 'Crear rol'}
                            </Button>
                        )}
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>
    );
}
