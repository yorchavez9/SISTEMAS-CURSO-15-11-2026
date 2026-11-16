import type { ReactNode } from 'react';
import { useCan } from '@/hooks/use-can';

export function Can({
    permission,
    any,
    children,
    fallback = null,
}: {
    permission?: string;
    any?: string[];
    children: ReactNode;
    fallback?: ReactNode;
}) {
    const { can, canAny } = useCan();
    const allowed =
        (permission !== undefined && can(permission)) ||
        (any !== undefined && canAny(any));

    return <>{allowed ? children : fallback}</>;
}
