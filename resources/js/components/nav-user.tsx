import { usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';

/**
 * Menú de perfil en la cabecera (a la derecha): avatar y nombre; al abrir,
 * los datos del usuario, la configuración y cerrar sesión.
 */
export function NavUser() {
    const { auth } = usePage().props;

    if (!auth.user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    className="h-10 gap-2 rounded-full px-1.5 data-[state=open]:bg-accent sm:pr-3"
                    data-test="header-user-menu"
                    aria-label="Menú de perfil"
                >
                    {/* En pantallas angostas, solo el avatar. */}
                    <span className="flex items-center gap-2 [&_.grid]:hidden sm:[&_.grid]:grid">
                        <UserInfo user={auth.user} />
                    </span>
                    <ChevronDown className="hidden size-4 text-muted-foreground sm:block" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                className="w-60 rounded-lg"
                align="end"
                sideOffset={8}
            >
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
