import { Head, router, useForm } from '@inertiajs/react';
import {
    CornerDownRight,
    FolderTree,
    LoaderCircle,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Can } from '@/components/shared/can';
import { EmptyState } from '@/components/shared/empty-state';
import { PageHeader } from '@/components/shared/page-header';
import { StatusBadge } from '@/components/shared/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import categoriesRoutes from '@/routes/categories';
import type { CategoryNode } from '@/types';

const ROOT = 'raiz';

function CategoryDialog({
    open,
    onOpenChange,
    category,
    defaultParent,
    roots,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    category: CategoryNode | null;
    defaultParent: number | null;
    roots: CategoryNode[];
}) {
    const form = useForm({
        name: category?.name ?? '',
        parent_id: category?.parent_id
            ? String(category.parent_id)
            : defaultParent
              ? String(defaultParent)
              : ROOT,
        is_active: category?.is_active ?? true,
    });
    const isRootWithChildren = (category?.children?.length ?? 0) > 0;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            parent_id: data.parent_id === ROOT ? null : data.parent_id,
        }));
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (category) {
            form.put(categoriesRoutes.update.url(category.id), options);
        } else {
            form.post(categoriesRoutes.store.url(), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {category ? 'Editar categoría' : 'Nueva categoría'}
                        </DialogTitle>
                        <DialogDescription>
                            Las categorías admiten un nivel de subcategorías.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="category-name">Nombre</Label>
                        <Input
                            id="category-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            autoFocus
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="category-parent">Pertenece a</Label>
                        <Select
                            value={form.data.parent_id}
                            onValueChange={(value) =>
                                form.setData('parent_id', value)
                            }
                            disabled={isRootWithChildren}
                        >
                            <SelectTrigger
                                id="category-parent"
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ROOT}>
                                    Ninguna (categoría principal)
                                </SelectItem>
                                {roots
                                    .filter((root) => root.id !== category?.id)
                                    .map((root) => (
                                        <SelectItem
                                            key={root.id}
                                            value={String(root.id)}
                                        >
                                            {root.name}
                                        </SelectItem>
                                    ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.parent_id} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                        />
                        Activa
                    </label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && (
                                <LoaderCircle className="size-4 animate-spin" />
                            )}
                            Guardar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function CategoriesIndex({
    categories,
}: {
    categories: CategoryNode[];
}) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<CategoryNode | null>(null);
    const [parent, setParent] = useState<number | null>(null);

    const openDialog = (
        category: CategoryNode | null,
        parentId: number | null = null,
    ) => {
        setEditing(category);
        setParent(parentId);
        setOpen(true);
    };

    const rows = categories.flatMap((root) => [
        { ...root, level: 0 },
        ...(root.children ?? []).map((child) => ({ ...child, level: 1 })),
    ]);

    return (
        <>
            <Head title="Categorías" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <PageHeader
                    title="Categorías"
                    description="Agrupa tus productos para filtrarlos y para los reportes."
                    actions={
                        <Can permission="products.manage">
                            <Button onClick={() => openDialog(null)}>
                                <Plus /> Nueva categoría
                            </Button>
                        </Can>
                    }
                />
                {rows.length === 0 ? (
                    <EmptyState
                        icon={FolderTree}
                        title="Aún no hay categorías"
                        description="Por ejemplo: Tecnología › Laptops."
                    />
                ) : (
                    <div className="overflow-hidden rounded-xl bg-card shadow-soft">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Categoría</TableHead>
                                    <TableHead className="text-right">
                                        Productos
                                    </TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>
                                        <span className="sr-only">
                                            Acciones
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>
                                            <span
                                                className={
                                                    row.level === 1
                                                        ? 'flex items-center gap-2 pl-6 text-muted-foreground'
                                                        : 'font-medium'
                                                }
                                            >
                                                {row.level === 1 && (
                                                    <CornerDownRight
                                                        className="size-3.5"
                                                        aria-hidden
                                                    />
                                                )}
                                                <span
                                                    className={
                                                        row.level === 1
                                                            ? 'text-foreground'
                                                            : ''
                                                    }
                                                >
                                                    {row.name}
                                                </span>
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {row.products_count}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                tone={
                                                    row.is_active
                                                        ? 'success'
                                                        : 'neutral'
                                                }
                                            >
                                                {row.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell>
                                            <Can permission="products.manage">
                                                <div className="flex justify-end gap-1">
                                                    {row.level === 0 && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                openDialog(
                                                                    null,
                                                                    row.id,
                                                                )
                                                            }
                                                        >
                                                            <Plus />{' '}
                                                            Subcategoría
                                                        </Button>
                                                    )}
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() =>
                                                            openDialog(row)
                                                        }
                                                        aria-label={`Editar ${row.name}`}
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        disabled={
                                                            row.products_count >
                                                                0 ||
                                                            (row.children
                                                                ?.length ?? 0) >
                                                                0
                                                        }
                                                        onClick={() =>
                                                            router.delete(
                                                                categoriesRoutes.destroy.url(
                                                                    row.id,
                                                                ),
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                        aria-label={`Eliminar ${row.name}`}
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </div>
                                            </Can>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>
            <CategoryDialog
                key={`${editing?.id ?? 'new'}-${parent ?? ''}-${open}`}
                open={open}
                onOpenChange={setOpen}
                category={editing}
                defaultParent={parent}
                roots={categories}
            />
        </>
    );
}

CategoriesIndex.layout = {
    breadcrumbs: [{ title: 'Categorías', href: categoriesRoutes.index() }],
};
