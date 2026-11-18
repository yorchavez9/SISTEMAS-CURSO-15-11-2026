import { format, isValid, parse } from 'date-fns';
import { es as dateFnsEs } from 'date-fns/locale';
import { CalendarDays, X } from 'lucide-react';
import { useState } from 'react';
import { es } from 'react-day-picker/locale';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

const ISO = 'yyyy-MM-dd';

/** 'YYYY-MM-DD' → Date local (sin desfase por zona horaria). */
function toDate(value: string | null | undefined): Date | undefined {
    if (!value) {
        return undefined;
    }

    const date = parse(value.slice(0, 10), ISO, new Date());

    return isValid(date) ? date : undefined;
}

/**
 * Selector de fecha del sistema (calendario en un popover, en español).
 * Reemplaza a `<Input type="date">`: recibe y entrega 'YYYY-MM-DD'
 * ('' al limpiar), así el backend no cambia.
 */
export function DatePicker({
    value,
    onChange,
    id,
    min,
    max,
    placeholder = 'dd/mm/aaaa',
    clearable = false,
    disabled = false,
    className,
    'aria-label': ariaLabel,
    'aria-invalid': ariaInvalid,
}: {
    value: string | null | undefined;
    onChange: (value: string) => void;
    id?: string;
    min?: string;
    max?: string;
    placeholder?: string;
    /** Muestra la «x» y el botón «Limpiar» (filtros opcionales). */
    clearable?: boolean;
    disabled?: boolean;
    className?: string;
    'aria-label'?: string;
    'aria-invalid'?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const selected = toDate(value);
    const from = toDate(min);
    const to = toDate(max);
    const today = new Date();

    const pick = (date: Date | undefined) => {
        if (date) {
            onChange(format(date, ISO));
            setOpen(false);
        }
    };

    const disabledDays = [
        ...(from ? [{ before: from }] : []),
        ...(to ? [{ after: to }] : []),
    ];
    const todayAllowed =
        (!from || format(today, ISO) >= format(from, ISO)) &&
        (!to || format(today, ISO) <= format(to, ISO));

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <div className={cn('relative w-full', className)}>
                <PopoverTrigger asChild>
                    <Button
                        id={id}
                        type="button"
                        variant="outline"
                        disabled={disabled}
                        aria-label={ariaLabel}
                        aria-invalid={ariaInvalid}
                        className={cn(
                            'h-9 w-full justify-start px-3 font-normal aria-invalid:border-destructive',
                            !selected && 'text-muted-foreground',
                            clearable && selected && 'pr-8',
                        )}
                    >
                        <CalendarDays className="text-muted-foreground" />
                        <span className="truncate">
                            {selected
                                ? format(selected, 'dd/MM/yyyy')
                                : placeholder}
                        </span>
                    </Button>
                </PopoverTrigger>
                {clearable && selected && !disabled && (
                    <button
                        type="button"
                        aria-label="Quitar fecha"
                        onClick={() => onChange('')}
                        className="absolute top-1/2 right-2 flex size-5 -translate-y-1/2 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <X className="size-3.5" />
                    </button>
                )}
            </div>
            <PopoverContent className="w-auto p-0" align="start">
                <Calendar
                    mode="single"
                    locale={es}
                    captionLayout="dropdown"
                    selected={selected}
                    defaultMonth={selected ?? to ?? today}
                    startMonth={new Date(today.getFullYear() - 15, 0)}
                    endMonth={new Date(today.getFullYear() + 15, 11)}
                    disabled={disabledDays}
                    onSelect={pick}
                    formatters={{
                        formatMonthDropdown: (date) =>
                            format(date, 'LLL', { locale: dateFnsEs }),
                    }}
                />
                <div className="flex items-center justify-between gap-2 border-t border-border/60 px-3 py-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={!todayAllowed}
                        onClick={() => pick(today)}
                    >
                        Hoy
                    </Button>
                    {clearable && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled={!selected}
                            onClick={() => {
                                onChange('');
                                setOpen(false);
                            }}
                        >
                            Limpiar
                        </Button>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}
