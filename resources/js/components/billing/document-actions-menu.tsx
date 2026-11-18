import { Link, router } from '@inertiajs/react';
import {
    Ban,
    Download,
    Eye,
    FileCheck2,
    FileCode2,
    FileMinus2,
    FilePen,
    FilePlus2,
    FileText,
    HandCoins,
    LoaderCircle,
    MoreHorizontal,
    RefreshCw,
    RotateCcw,
    SearchCheck,
    Send,
    Trash2,
    Unlock,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import billing from '@/routes/billing';

export type DocumentAbilities = {
    issue: boolean;
    refresh: boolean;
    send: boolean;
    release: boolean;
    download: boolean;
    credit_note: boolean;
    debit_note: boolean;
    refund: boolean;
    correct: boolean;
    verify: boolean;
    recover_cdr: boolean;
    delete_receipt: boolean;
    void: boolean;
};

export type ActionsRow = {
    id: number;
    type: string;
    number: string;
    can: DocumentAbilities;
    files: { pdf: boolean; xml: boolean; cdr: boolean };
};

/**
 * Menú de acciones de un comprobante en el listado. Solo muestra lo que
 * corresponde a su tipo, estado y a los permisos del usuario (las mismas
 * reglas que el detalle).
 */
export function DocumentActionsMenu({
    row,
    pdfFormats,
}: {
    row: ActionsRow;
    pdfFormats: Record<string, string>;
}) {
    const [busy, setBusy] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const { can, files } = row;
    const file = (kind: string) =>
        billing.download.url({ document: row.id, kind });

    const post = (url: string) =>
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    const isReceipt = row.type === '03';
    const sunatActions =
        can.send ||
        can.refresh ||
        can.verify ||
        can.recover_cdr ||
        can.issue ||
        can.release;
    const relatedActions =
        can.credit_note || can.debit_note || can.correct || can.refund;
    const dangerActions = can.void || can.delete_receipt;

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={`Acciones de ${row.number}`}
                        disabled={busy}
                    >
                        {busy ? (
                            <LoaderCircle className="animate-spin" />
                        ) : (
                            <MoreHorizontal />
                        )}
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-60">
                    <DropdownMenuLabel className="font-mono text-xs text-muted-foreground">
                        {row.number}
                    </DropdownMenuLabel>
                    <Item icon={<Eye />} href={billing.show(row.id).url}>
                        Ver detalle
                    </Item>

                    {(files.pdf || files.xml || files.cdr) && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuGroup>
                                {files.pdf && (
                                    <DropdownMenuSub>
                                        <DropdownMenuSubTrigger>
                                            <FileText className="size-4 text-muted-foreground" />
                                            Descargar PDF
                                        </DropdownMenuSubTrigger>
                                        <DropdownMenuSubContent>
                                            {Object.entries(pdfFormats).map(
                                                ([value, label]) => (
                                                    <DropdownMenuItem
                                                        key={value}
                                                        asChild
                                                    >
                                                        <a
                                                            href={file(
                                                                `pdf_${value}`,
                                                            )}
                                                            download
                                                        >
                                                            {label}
                                                        </a>
                                                    </DropdownMenuItem>
                                                ),
                                            )}
                                        </DropdownMenuSubContent>
                                    </DropdownMenuSub>
                                )}
                                {files.xml && (
                                    <Item
                                        icon={<FileCode2 />}
                                        download={file('xml')}
                                    >
                                        Descargar XML
                                    </Item>
                                )}
                                {files.cdr && (
                                    <Item
                                        icon={<FileCheck2 />}
                                        download={file('cdr')}
                                    >
                                        Descargar CDR
                                    </Item>
                                )}
                            </DropdownMenuGroup>
                        </>
                    )}

                    {sunatActions && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuLabel className="text-xs text-muted-foreground">
                                SUNAT
                            </DropdownMenuLabel>
                            {can.send && (
                                <Item
                                    icon={<Send />}
                                    onSelect={() =>
                                        post(billing.send.url(row.id))
                                    }
                                >
                                    Enviar a SUNAT
                                </Item>
                            )}
                            {can.issue && (
                                <Item
                                    icon={<RotateCcw />}
                                    onSelect={() =>
                                        post(billing.issue.url(row.id))
                                    }
                                >
                                    Emitir / reintentar
                                </Item>
                            )}
                            {can.refresh && (
                                <Item
                                    icon={<RefreshCw />}
                                    onSelect={() =>
                                        post(billing.refresh.url(row.id))
                                    }
                                >
                                    Consultar estado
                                </Item>
                            )}
                            {can.verify && (
                                <Item
                                    icon={<SearchCheck />}
                                    onSelect={() =>
                                        post(billing.verify.own.url(row.id))
                                    }
                                >
                                    Verificar en SUNAT
                                </Item>
                            )}
                            {can.recover_cdr && (
                                <Item
                                    icon={<Download />}
                                    onSelect={() =>
                                        post(billing.cdr.url(row.id))
                                    }
                                >
                                    Recuperar CDR de SUNAT
                                </Item>
                            )}
                            {can.release && (
                                <Item
                                    icon={<Unlock />}
                                    onSelect={() =>
                                        post(billing.release.url(row.id))
                                    }
                                >
                                    Liberar para reenviar
                                </Item>
                            )}
                        </>
                    )}

                    {relatedActions && (
                        <>
                            <DropdownMenuSeparator />
                            {can.credit_note && (
                                <Item
                                    icon={<FileMinus2 />}
                                    href={
                                        billing.notes.create({
                                            document: row.id,
                                            kind: 'credito',
                                        }).url
                                    }
                                >
                                    Nota de crédito
                                </Item>
                            )}
                            {can.debit_note && (
                                <Item
                                    icon={<FilePlus2 />}
                                    href={
                                        billing.notes.create({
                                            document: row.id,
                                            kind: 'debito',
                                        }).url
                                    }
                                >
                                    Nota de débito
                                </Item>
                            )}
                            {can.correct && (
                                <Item
                                    icon={<FilePen />}
                                    href={billing.correct.edit(row.id).url}
                                >
                                    Corregir y reenviar
                                </Item>
                            )}
                            {can.refund && (
                                <Item
                                    icon={<HandCoins />}
                                    href={billing.show(row.id).url}
                                >
                                    Registrar devolución de dinero
                                </Item>
                            )}
                        </>
                    )}

                    {dangerActions && (
                        <>
                            <DropdownMenuSeparator />
                            {can.void && (
                                <Item
                                    icon={<Ban />}
                                    destructive
                                    href={`${billing.show(row.id).url}#anular`}
                                >
                                    {isReceipt
                                        ? 'Anular (resumen de anulación)'
                                        : 'Anular (comunicación de baja)'}
                                </Item>
                            )}
                            {can.delete_receipt && (
                                <Item
                                    icon={<Trash2 />}
                                    destructive
                                    onSelect={() => setConfirmDelete(true)}
                                >
                                    Eliminar boleta
                                </Item>
                            )}
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            ¿Eliminar la boleta {row.number}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Solo se pueden eliminar boletas rechazadas o aún no
                            enviadas a SUNAT. Se elimina en la API y no se puede
                            deshacer.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancelar</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-white hover:bg-destructive/90"
                            onClick={() =>
                                router.delete(billing.destroy.url(row.id), {
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                })
                            }
                        >
                            Eliminar
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

/** Elemento del menú: acción, enlace o descarga, con su ícono. */
function Item({
    icon,
    children,
    href,
    download,
    onSelect,
    destructive = false,
}: {
    icon: ReactNode;
    children: ReactNode;
    href?: string;
    download?: string;
    onSelect?: () => void;
    destructive?: boolean;
}) {
    const iconEl = (
        <span
            className={
                destructive
                    ? '[&_svg]:size-4 [&_svg]:text-destructive'
                    : '[&_svg]:size-4 [&_svg]:text-muted-foreground'
            }
        >
            {icon}
        </span>
    );

    if (href !== undefined) {
        return (
            <DropdownMenuItem
                asChild
                variant={destructive ? 'destructive' : 'default'}
            >
                <Link href={href}>
                    {iconEl}
                    {children}
                </Link>
            </DropdownMenuItem>
        );
    }

    if (download !== undefined) {
        return (
            <DropdownMenuItem asChild>
                <a href={download} download>
                    {iconEl}
                    {children}
                </a>
            </DropdownMenuItem>
        );
    }

    return (
        <DropdownMenuItem
            variant={destructive ? 'destructive' : 'default'}
            onSelect={onSelect}
        >
            {iconEl}
            {children}
        </DropdownMenuItem>
    );
}
