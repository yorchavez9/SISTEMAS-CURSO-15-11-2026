import { usePage } from '@inertiajs/react';

/**
 * Comprueba permisos en la interfaz. Es solo para ocultar o deshabilitar
 * acciones: la autorización real la hace siempre el backend.
 */
export function useCan() {
    const { auth } = usePage().props;
    const permissions = new Set(auth.permissions ?? []);

    const can = (permission: string): boolean => permissions.has(permission);
    const canAny = (list: string[]): boolean => list.some(can);

    return { can, canAny };
}
