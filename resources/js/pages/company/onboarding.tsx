import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/companies';

export default function CompanyOnboarding() {
    return (
        <>
            <Head title="Registra tu empresa" />

            <Form {...store.form()} className="flex flex-col gap-6">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="ruc">RUC</Label>
                            <Input
                                id="ruc"
                                name="ruc"
                                inputMode="numeric"
                                maxLength={11}
                                autoFocus
                                required
                                placeholder="20123456789"
                                className="tabular-nums"
                            />
                            <InputError message={errors.ruc} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="business_name">Razón social</Label>
                            <Input
                                id="business_name"
                                name="business_name"
                                required
                                placeholder="MI EMPRESA S.A.C."
                            />
                            <InputError message={errors.business_name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="trade_name">
                                Nombre comercial{' '}
                                <span className="font-normal text-muted-foreground">
                                    (opcional)
                                </span>
                            </Label>
                            <Input
                                id="trade_name"
                                name="trade_name"
                                placeholder="Mi Empresa"
                            />
                            <InputError message={errors.trade_name} />
                        </div>

                        <p className="text-sm text-muted-foreground">
                            Quedarás como Administrador. La dirección fiscal y
                            el resto de datos tributarios se sincronizan después
                            desde la API SUNAT, en Configuración.
                        </p>

                        <Button type="submit" disabled={processing}>
                            {processing && (
                                <LoaderCircle className="size-4 animate-spin" />
                            )}
                            Registrar empresa
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

CompanyOnboarding.layout = {
    title: 'Registra tu empresa',
    description:
        'Es el primer paso para empezar a vender y emitir comprobantes electrónicos.',
};
