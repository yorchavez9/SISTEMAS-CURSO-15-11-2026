import { Maximize, Minimize } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/** Botón del header para entrar o salir de pantalla completa. */
export function FullscreenToggle() {
    const [active, setActive] = useState(false);
    const supported =
        typeof document !== 'undefined' && document.fullscreenEnabled;

    useEffect(() => {
        const sync = () => setActive(document.fullscreenElement !== null);
        sync();
        document.addEventListener('fullscreenchange', sync);

        return () => document.removeEventListener('fullscreenchange', sync);
    }, []);

    if (!supported) {
        return null;
    }

    const toggle = () => {
        const action = document.fullscreenElement
            ? document.exitFullscreen()
            : document.documentElement.requestFullscreen();
        // El navegador puede rechazarlo (p. ej. sin gesto del usuario).
        action.catch(() => undefined);
    };
    const label = active ? 'Salir de pantalla completa' : 'Pantalla completa';

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8 rounded-full text-muted-foreground hover:text-foreground"
                    aria-label={label}
                    aria-pressed={active}
                    onClick={toggle}
                >
                    {active ? <Minimize /> : <Maximize />}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
