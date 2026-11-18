import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import admin from '@/routes/admin';
import type { CompanyUserRow } from '@/types/admin';

type FormData = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    roles: string[];
    is_active: boolean;
    establishments: number[];
};

/**
 * Alta (user = null) o edición de un usuario de la empresa activa.
 * En edición no se cambia correo ni contraseña: eso lo hace cada usuario
 * desde Ajustes o con «¿Olvidaste tu contraseña?».
 */
export function UserFormDialog({
    open,
    onOpenChange,
    user,
    roles,
    establishments,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    user: CompanyUserRow | null;
    roles: string[];
    establishments: { id: number; label: string }[];
}) {
    const editing = user !== null;
    const form = useForm<FormData>({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        password_confirmation: '',
        roles: user?.roles ?? [],
        is_active: user?.is_active ?? true,
        establishments: user?.establishments ?? [],
    });

    const close = () => {
        onOpenChange(false);
        form.reset();
        form.clearErrors();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: close };

        if (user) {
            form.transform((data) => ({
                name: data.name,
                roles: data.roles,
                is_active: data.is_active,
                establishments: data.establishments,
            }));
            form.put(admin.users.update.url(user.id), options);
        } else {
            form.transform((data) => data);
            form.post(admin.users.store.url(), options);
        }
    };

    const toggleRole = (role: string, checked: boolean) =>
        form.setData(
            'roles',
            checked
                ? [...form.data.roles, role]
                : form.data.roles.filter((r) => r !== role),
        );

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => (value ? onOpenChange(true) : close())}
        >
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Editar usuario' : 'Nuevo usuario'}
                        </DialogTitle>
                        <DialogDescription>
                            {editing
                                ? 'Cambia el nombre, los roles o el acceso a esta empresa.'
                                : 'El usuario podrá ingresar con este correo y contraseña. Su correo queda verificado.'}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="user-name">Nombre</Label>
                        <Input
                            id="user-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            autoFocus
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>

                    {!editing && (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="user-email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="user-email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    required
                                />
                                <InputError message={form.errors.email} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="user-password">
                                        Contraseña
                                    </Label>
                                    <Input
                                        id="user-password"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.data.password}
                                        onChange={(e) =>
                                            form.setData(
                                                'password',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="user-password-confirmation">
                                        Confirmar contraseña
                                    </Label>
                                    <Input
                                        id="user-password-confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        value={form.data.password_confirmation}
                                        onChange={(e) =>
                                            form.setData(
                                                'password_confirmation',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <InputError message={form.errors.password} />
                        </>
                    )}

                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            Roles
                        </legend>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {roles.map((role) => (
                                <label
                                    key={role}
                                    className="flex items-center gap-2 rounded-lg bg-muted/40 px-3 py-2 text-sm"
                                >
                                    <Checkbox
                                        checked={form.data.roles.includes(role)}
                                        onCheckedChange={(checked) =>
                                            toggleRole(role, checked === true)
                                        }
                                    />
                                    {role}
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.roles} />
                    </fieldset>

                    {establishments.length > 1 && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">
                                Sucursales
                            </legend>
                            <p className="text-xs text-muted-foreground">
                                Donde puede abrir caja y vender. Sin marcar
                                ninguna, puede operar en todas.
                            </p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {establishments.map((e) => (
                                    <label
                                        key={e.id}
                                        className="flex items-center gap-2 rounded-lg bg-muted/40 px-3 py-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={form.data.establishments.includes(
                                                e.id,
                                            )}
                                            onCheckedChange={(checked) =>
                                                form.setData(
                                                    'establishments',
                                                    checked === true
                                                        ? [
                                                              ...form.data
                                                                  .establishments,
                                                              e.id,
                                                          ]
                                                        : form.data.establishments.filter(
                                                              (id) =>
                                                                  id !== e.id,
                                                          ),
                                                )
                                            }
                                        />
                                        {e.label}
                                    </label>
                                ))}
                            </div>
                            <InputError message={form.errors.establishments} />
                        </fieldset>
                    )}

                    {editing && (
                        <div className="flex items-center justify-between rounded-lg bg-muted/40 px-3 py-2">
                            <div>
                                <Label htmlFor="user-active">
                                    Acceso a la empresa
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    Sin acceso, el usuario no puede ingresar a
                                    esta empresa. Su historial se conserva.
                                </p>
                            </div>
                            <Switch
                                id="user-active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked)
                                }
                            />
                        </div>
                    )}
                    <InputError message={form.errors.is_active} />

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <LoaderCircle className="size-4 animate-spin" />
                            )}
                            {editing ? 'Guardar cambios' : 'Crear usuario'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
