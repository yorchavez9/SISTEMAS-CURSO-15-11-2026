import { Form, Head } from '@inertiajs/react';
import { ShieldOff } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { logout } from '@/routes';

export default function CompanyNoAccess() {
    return (
        <>
            <Head title="Sin acceso" />

            <div className="flex flex-col items-center gap-6 text-center">
                <div className="flex size-12 items-center justify-center rounded-full bg-muted">
                    <ShieldOff
                        className="size-6 text-muted-foreground"
                        aria-hidden
                    />
                </div>
                <p className="text-sm text-muted-foreground">
                    Tu usuario no tiene acceso activo a ninguna empresa. Pide al
                    administrador de tu empresa que te dé acceso desde
                    Administración › Usuarios.
                </p>
                <Form {...logout.form()} className="w-full">
                    <Button type="submit" variant="outline" className="w-full">
                        Cerrar sesión
                    </Button>
                </Form>
            </div>
        </>
    );
}

CompanyNoAccess.layout = {
    title: 'Sin acceso a una empresa',
    description: 'Necesitas que un administrador te habilite.',
};
