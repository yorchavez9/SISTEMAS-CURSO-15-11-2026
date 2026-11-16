import {
    Check,
    ChevronsUpDown,
    LoaderCircle,
    Search,
    UserPlus,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { getJson, HttpError, postJson } from '@/lib/http';
import { cn } from '@/lib/utils';
import customers from '@/routes/customers';
import type { LookupResult, PosCustomer } from '@/types';

/**
 * Selector de cliente del POS: búsqueda por documento o nombre y alta
 * rápida con consulta DNI/RUC (si el usuario puede administrar clientes).
 */
export function CustomerPicker({
    value,
    onChange,
    finalConsumer,
    canCreate,
    preferRuc,
}: {
    value: PosCustomer;
    onChange: (customer: PosCustomer) => void;
    finalConsumer: PosCustomer;
    canCreate: boolean;
    preferRuc: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [term, setTerm] = useState('');
    const [results, setResults] = useState<PosCustomer[]>([]);
    const [loading, setLoading] = useState(false);
    const [creating, setCreating] = useState<string | null>(null);

    useEffect(() => {
        if (term.trim().length < 2) {
            setResults([]);

            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(() => {
            setLoading(true);
            getJson<{ results: PosCustomer[] }>(
                customers.search.url({ query: { q: term.trim() } }),
                controller.signal,
            )
                .then((data) => setResults(data.results))
                .catch(() => undefined)
                .finally(() => setLoading(false));
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [term]);

    const pick = (customer: PosCustomer) => {
        onChange(customer);
        setOpen(false);
        setTerm('');
    };

    return (
        <>
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <Button
                        type="button"
                        variant="outline"
                        role="combobox"
                        aria-expanded={open}
                        aria-label="Cliente"
                        className="h-auto w-full justify-between py-2 text-left"
                    >
                        <span className="min-w-0">
                            <span className="block truncate font-medium">
                                {value.name}
                            </span>
                            <span className="block text-xs font-normal text-muted-foreground">
                                {value.document_label} {value.document_number}
                            </span>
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
                            placeholder="DNI, RUC o nombre…"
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
                                    {term.trim().length < 2
                                        ? 'Escribe al menos 2 caracteres.'
                                        : 'Sin resultados.'}
                                </CommandEmpty>
                            )}
                            <CommandGroup>
                                {term.trim() === '' && (
                                    <CommandItem
                                        value="final"
                                        onSelect={() => pick(finalConsumer)}
                                    >
                                        <Check
                                            className={cn(
                                                value.id === finalConsumer.id
                                                    ? 'opacity-100'
                                                    : 'opacity-0',
                                            )}
                                        />
                                        {finalConsumer.name}
                                    </CommandItem>
                                )}
                                {results.map((customer) => (
                                    <CommandItem
                                        key={customer.id}
                                        value={String(customer.id)}
                                        onSelect={() => pick(customer)}
                                    >
                                        <Check
                                            className={cn(
                                                value.id === customer.id
                                                    ? 'opacity-100'
                                                    : 'opacity-0',
                                            )}
                                        />
                                        <div className="min-w-0 flex-1">
                                            <div className="truncate">
                                                {customer.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {customer.document_label}{' '}
                                                {customer.document_number}
                                            </div>
                                        </div>
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                            {canCreate && (
                                <CommandGroup>
                                    <CommandItem
                                        value="nuevo"
                                        onSelect={() => {
                                            setOpen(false);
                                            setCreating(term.trim());
                                        }}
                                    >
                                        <UserPlus /> Registrar cliente nuevo
                                    </CommandItem>
                                </CommandGroup>
                            )}
                        </CommandList>
                    </Command>
                </PopoverContent>
            </Popover>
            {creating !== null && (
                <QuickCustomerDialog
                    initialNumber={creating}
                    preferRuc={preferRuc}
                    onClose={() => setCreating(null)}
                    onCreated={(customer) => {
                        setCreating(null);
                        onChange(customer);
                    }}
                />
            )}
        </>
    );
}

function QuickCustomerDialog({
    initialNumber,
    preferRuc,
    onClose,
    onCreated,
}: {
    initialNumber: string;
    preferRuc: boolean;
    onClose: () => void;
    onCreated: (customer: PosCustomer) => void;
}) {
    const digits = initialNumber.replace(/\D/g, '');
    const [type, setType] = useState(
        digits.length === 11 || preferRuc ? '6' : '1',
    );
    const [number, setNumber] = useState(digits);
    const [name, setName] = useState('');
    const [address, setAddress] = useState<string | null>(null);
    const [source, setSource] = useState<'manual' | 'consulta_api'>('manual');
    const [looking, setLooking] = useState(false);
    const [saving, setSaving] = useState(false);
    const [warnings, setWarnings] = useState<string[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const lookup = async () => {
        setLooking(true);
        setErrors({});
        setWarnings([]);

        try {
            const result = await postJson<LookupResult>(
                customers.lookup.url(),
                {
                    document_type: type,
                    document_number: number,
                },
            );
            setWarnings(result.warnings);

            if (result.data) {
                setName(result.data.name);
                setAddress(result.data.address);
                setSource('consulta_api');
            }
        } catch (e) {
            setErrors({
                document_number:
                    e instanceof HttpError
                        ? e.firstError()
                        : 'No se pudo consultar.',
            });
        } finally {
            setLooking(false);
        }
    };

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setSaving(true);
        setErrors({});

        try {
            const response = await postJson<{ customer: PosCustomer }>(
                customers.store.url(),
                {
                    document_type: type,
                    document_number: number,
                    name,
                    source,
                    addresses: address
                        ? [{ address, ubigeo: null, is_fiscal: true }]
                        : [],
                },
            );
            onCreated(response.customer);
        } catch (e) {
            if (e instanceof HttpError) {
                setErrors(
                    Object.fromEntries(
                        Object.entries(e.errors).map(([k, v]) => [k, v[0]]),
                    ),
                );

                if (Object.keys(e.errors).length === 0) {
                    setErrors({ name: e.message });
                }
            }
        } finally {
            setSaving(false);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Nuevo cliente</DialogTitle>
                        <DialogDescription>
                            Consulta el DNI o RUC para completar los datos
                            automáticamente.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-[8rem_1fr]">
                        <div className="grid gap-2">
                            <Label htmlFor="qc-type">Documento</Label>
                            <Select value={type} onValueChange={setType}>
                                <SelectTrigger id="qc-type" className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="1">DNI</SelectItem>
                                    <SelectItem value="6">RUC</SelectItem>
                                    <SelectItem value="4">
                                        Carné ext.
                                    </SelectItem>
                                    <SelectItem value="7">Pasaporte</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="qc-number">Número</Label>
                            <div className="flex gap-2">
                                <Input
                                    id="qc-number"
                                    value={number}
                                    onChange={(e) => setNumber(e.target.value)}
                                    inputMode="numeric"
                                    autoFocus
                                    required
                                />
                                {(type === '1' || type === '6') && (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        onClick={lookup}
                                        disabled={looking || number.length < 8}
                                    >
                                        {looking ? (
                                            <LoaderCircle className="animate-spin" />
                                        ) : (
                                            <Search />
                                        )}
                                        Consultar
                                    </Button>
                                )}
                            </div>
                            <InputError message={errors.document_number} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="qc-name">
                            {type === '6' ? 'Razón social' : 'Nombre completo'}
                        </Label>
                        <Input
                            id="qc-name"
                            value={name}
                            onChange={(e) => {
                                setName(e.target.value);
                                setSource('manual');
                            }}
                            required
                        />
                        <InputError message={errors.name} />
                    </div>
                    {address && (
                        <p className="text-sm text-muted-foreground">
                            Dirección fiscal: {address}
                        </p>
                    )}
                    {warnings.length > 0 && (
                        <Alert>
                            <AlertDescription>
                                {warnings.join(' ')}
                            </AlertDescription>
                        </Alert>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={saving}>
                            {saving && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Registrar y usar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
