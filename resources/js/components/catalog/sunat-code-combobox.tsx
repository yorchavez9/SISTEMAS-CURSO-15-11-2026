import { Check, ChevronsUpDown, LoaderCircle, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { getJson, HttpError } from '@/lib/http';
import { cn } from '@/lib/utils';
import catalog from '@/routes/catalog';

type Option = { code: string; description: string };

/**
 * Combobox del catálogo 25 SUNAT (código de producto de 8 dígitos). Busca
 * en la API por texto o código a partir de 2 caracteres.
 */
export function SunatCodeCombobox({
    id,
    value,
    onChange,
    disabled,
}: {
    id?: string;
    value: string;
    onChange: (code: string) => void;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [term, setTerm] = useState('');
    const [options, setOptions] = useState<Option[]>([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [selectedLabel, setSelectedLabel] = useState<string | null>(null);

    useEffect(() => {
        if (term.trim().length < 2) {
            setOptions([]);
            setError(null);

            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(() => {
            setLoading(true);
            getJson<{ results: Option[] }>(
                catalog.sunatCodes.url({ query: { q: term.trim() } }),
                controller.signal,
            )
                .then((data) => {
                    setOptions(data.results);
                    setError(null);
                })
                .catch((e: unknown) => {
                    if (e instanceof HttpError) {
                        setError(e.firstError());
                    }
                })
                .finally(() => setLoading(false));
        }, 350);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [term]);

    return (
        <div className="flex gap-2">
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <Button
                        id={id}
                        type="button"
                        variant="outline"
                        role="combobox"
                        aria-expanded={open}
                        disabled={disabled}
                        className="flex-1 justify-between font-normal"
                    >
                        <span
                            className={cn(
                                'truncate',
                                !value && 'text-muted-foreground',
                            )}
                        >
                            {value
                                ? `${value}${selectedLabel ? ` · ${selectedLabel}` : ''}`
                                : 'Buscar en el catálogo SUNAT…'}
                        </span>
                        <ChevronsUpDown className="opacity-50" />
                    </Button>
                </PopoverTrigger>
                <PopoverContent
                    className="w-(--radix-popover-trigger-width) min-w-80 p-0"
                    align="start"
                >
                    <Command shouldFilter={false}>
                        <CommandInput
                            placeholder="Ej. «portátil» o «4321»"
                            value={term}
                            onValueChange={setTerm}
                        />
                        <CommandList>
                            {loading && (
                                <div className="flex items-center gap-2 p-3 text-sm text-muted-foreground">
                                    <LoaderCircle className="size-4 animate-spin" />
                                    Buscando…
                                </div>
                            )}
                            {!loading && (
                                <CommandEmpty>
                                    {error ??
                                        (term.trim().length < 2
                                            ? 'Escribe al menos 2 caracteres.'
                                            : 'Sin resultados.')}
                                </CommandEmpty>
                            )}
                            <CommandGroup>
                                {options.map((option) => (
                                    <CommandItem
                                        key={option.code}
                                        value={option.code}
                                        onSelect={() => {
                                            onChange(option.code);
                                            setSelectedLabel(
                                                option.description,
                                            );
                                            setOpen(false);
                                        }}
                                    >
                                        <Check
                                            className={cn(
                                                'size-4',
                                                value === option.code
                                                    ? 'opacity-100'
                                                    : 'opacity-0',
                                            )}
                                        />
                                        <span className="font-mono text-xs">
                                            {option.code}
                                        </span>
                                        <span className="truncate">
                                            {option.description}
                                        </span>
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
            {value && !disabled && (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    onClick={() => {
                        onChange('');
                        setSelectedLabel(null);
                    }}
                    aria-label="Quitar código SUNAT"
                >
                    <X />
                </Button>
            )}
        </div>
    );
}
