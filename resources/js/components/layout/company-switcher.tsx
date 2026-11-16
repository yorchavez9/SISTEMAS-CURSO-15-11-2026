import { Link, router, usePage } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { switchMethod } from '@/routes/companies';

function CompanyLabel({ name, ruc }: { name: string; ruc: string }) {
    return (
        <>
            <div className="flex aspect-square size-8 shrink-0 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground">
                <Building2 className="size-4" aria-hidden />
            </div>
            <div className="grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold">{name}</span>
                <span className="truncate text-xs text-muted-foreground tabular-nums">
                    RUC {ruc}
                </span>
            </div>
        </>
    );
}

export function CompanySwitcher() {
    const { company, companies } = usePage().props;
    const { isMobile } = useSidebar();

    if (!company) {
        return null;
    }

    if (companies.length <= 1) {
        return (
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" asChild>
                        <Link href={dashboard()} prefetch>
                            <CompanyLabel
                                name={company.name}
                                ruc={company.ruc}
                            />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        );
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="data-[state=open]:bg-sidebar-accent"
                            aria-label="Cambiar de empresa"
                        >
                            <CompanyLabel
                                name={company.name}
                                ruc={company.ruc}
                            />
                            <ChevronsUpDown className="ml-auto size-4" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-64"
                        align="start"
                        side={isMobile ? 'bottom' : 'right'}
                    >
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            Empresas
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        {companies.map((item) => (
                            <DropdownMenuItem
                                key={item.id}
                                disabled={item.id === company.id}
                                onSelect={() =>
                                    router.post(switchMethod.url(), {
                                        company_id: item.id,
                                    })
                                }
                                className="gap-2"
                            >
                                <div className="grid flex-1 leading-tight">
                                    <span className="truncate">
                                        {item.name}
                                    </span>
                                    <span className="text-xs text-muted-foreground tabular-nums">
                                        {item.ruc}
                                    </span>
                                </div>
                                {item.id === company.id && (
                                    <Check className="size-4" aria-hidden />
                                )}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
