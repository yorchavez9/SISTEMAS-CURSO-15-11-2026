import { Monitor, Moon, Sun } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

const MODES: { value: Appearance; icon: LucideIcon; label: string }[] = [
    { value: 'light', icon: Sun, label: 'Modo claro' },
    { value: 'dark', icon: Moon, label: 'Modo oscuro' },
    { value: 'system', icon: Monitor, label: 'Según el sistema' },
];

/** Selector de tema en el header: claro, oscuro o según el sistema. */
export function AppearanceToggle({ className }: { className?: string }) {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <div
            role="radiogroup"
            aria-label="Tema"
            className={cn(
                'inline-flex items-center gap-0.5 rounded-full bg-muted p-0.5',
                className,
            )}
        >
            {MODES.map(({ value, icon: Icon, label }) => {
                const active = appearance === value;

                return (
                    <Tooltip key={value}>
                        <TooltipTrigger asChild>
                            <button
                                type="button"
                                role="radio"
                                aria-checked={active}
                                aria-label={label}
                                onClick={() => updateAppearance(value)}
                                className={cn(
                                    'flex size-7 items-center justify-center rounded-full text-muted-foreground transition-colors outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/40',
                                    active &&
                                        'bg-card text-primary shadow-soft hover:text-primary',
                                )}
                            >
                                <Icon className="size-4" aria-hidden />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent>{label}</TooltipContent>
                    </Tooltip>
                );
            })}
        </div>
    );
}
