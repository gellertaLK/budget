import { Head, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { destroy, move, store, update } from '@/routes/admin/categories';

type CategoryType = 'expense' | 'income' | 'transfer';
type Beneficiary = 'shared' | 'payer';

type CategoryRow = {
    id: number;
    name: string;
    type: CategoryType;
    default_beneficiary: Beneficiary | null;
    is_system: boolean;
    parts_count: number;
    rules_count: number;
};

type TopCategory = CategoryRow & { children: CategoryRow[] };

type Props = {
    categories: TopCategory[];
};

const TYPE_LABEL: Record<CategoryType, string> = {
    expense: 'Kiadás',
    income: 'Bevétel',
    transfer: 'Átvezetés',
};

const BENEFICIARY_LABEL: Record<Beneficiary, string> = {
    shared: 'közös',
    payer: 'aki fizette',
};

const NO_PARENT = 'none';

type Editing = { category: CategoryRow; parentId: number | null } | 'new';

export default function CategoriesIndex({ categories }: Props) {
    const [editing, setEditing] = useState<Editing | null>(null);

    function reorder(id: number, direction: 'up' | 'down') {
        router.patch(move(id).url, { direction }, { preserveScroll: true });
    }

    function row(
        category: CategoryRow,
        parentId: number | null,
        isFirst: boolean,
        isLast: boolean,
    ) {
        return (
            <li
                key={category.id}
                className={`flex items-center gap-2 rounded-lg border p-2 ${parentId !== null ? 'ml-6' : ''}`}
            >
                <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{category.name}</p>
                    <div className="flex flex-wrap gap-1 pt-1">
                        <Badge variant="secondary">
                            {TYPE_LABEL[category.type]}
                        </Badge>
                        {category.default_beneficiary && (
                            <Badge variant="outline">
                                {
                                    BENEFICIARY_LABEL[
                                        category.default_beneficiary
                                    ]
                                }
                            </Badge>
                        )}
                    </div>
                </div>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Feljebb"
                    disabled={isFirst}
                    onClick={() => reorder(category.id, 'up')}
                >
                    <ArrowUp />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Lejjebb"
                    disabled={isLast}
                    onClick={() => reorder(category.id, 'down')}
                >
                    <ArrowDown />
                </Button>
                <Button
                    variant="outline"
                    size="icon"
                    aria-label="Szerkesztés"
                    onClick={() => setEditing({ category, parentId })}
                >
                    <Pencil />
                </Button>
            </li>
        );
    }

    return (
        <>
            <Head title="Kategóriák" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Kategóriák"
                        description="Két szint: főkategória és alkategória"
                    />
                    <Button onClick={() => setEditing('new')}>
                        Új kategória
                    </Button>
                </div>

                <ul className="max-w-2xl space-y-2">
                    {categories.map((parent, index) => (
                        <li key={parent.id} className="space-y-2">
                            <ul>
                                {row(
                                    parent,
                                    null,
                                    index === 0,
                                    index === categories.length - 1,
                                )}
                            </ul>
                            {parent.children.length > 0 && (
                                <ul className="space-y-2">
                                    {parent.children.map((child, childIndex) =>
                                        row(
                                            child,
                                            parent.id,
                                            childIndex === 0,
                                            childIndex ===
                                                parent.children.length - 1,
                                        ),
                                    )}
                                </ul>
                            )}
                        </li>
                    ))}
                </ul>
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    {editing && (
                        <CategoryForm
                            key={
                                editing === 'new' ? 'new' : editing.category.id
                            }
                            editing={editing}
                            categories={categories}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

function CategoryForm({
    editing,
    categories,
    onDone,
}: {
    editing: Editing;
    categories: TopCategory[];
    onDone: () => void;
}) {
    const category = editing === 'new' ? null : editing.category;
    const current = category
        ? categories.find((c) => c.id === category.id)
        : undefined;
    const hasChildren = (current?.children.length ?? 0) > 0;

    const form = useForm({
        name: category?.name ?? '',
        parent_id:
            editing === 'new' || editing.parentId === null
                ? NO_PARENT
                : String(editing.parentId),
        type: category?.type ?? 'expense',
        default_beneficiary: category?.default_beneficiary ?? 'shared',
    });

    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [moveTo, setMoveTo] = useState('');
    const [deleteErrors, setDeleteErrors] = useState<Record<string, string>>(
        {},
    );

    const isChild = form.data.parent_id !== NO_PARENT;
    const parentType = categories.find(
        (c) => String(c.id) === form.data.parent_id,
    )?.type;
    const effectiveType: CategoryType = isChild
        ? (parentType ?? 'expense')
        : form.data.type;
    const isSystem = category?.is_system ?? false;
    const canHaveParent = !isSystem && !hasChildren;
    const parentOptions = categories.filter(
        (c) => !c.is_system && c.id !== category?.id,
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            parent_id: data.parent_id === NO_PARENT ? null : data.parent_id,
        }));
        form.submit(category ? update(category.id) : store(), {
            preserveScroll: true,
            onSuccess: onDone,
        });
    }

    const targets = categories
        .flatMap((c) => [c, ...c.children])
        .filter((c) => c.id !== category?.id && c.type === category?.type);

    function confirmDelete() {
        if (!category) {
            return;
        }

        router.delete(destroy(category.id).url, {
            data: { move_to: moveTo === '' ? null : Number(moveTo) },
            preserveScroll: true,
            onSuccess: onDone,
            onError: setDeleteErrors,
        });
    }

    if (category && confirmingDelete) {
        const used = category.parts_count > 0 || category.rules_count > 0;

        return (
            <>
                <DialogHeader>
                    <DialogTitle>Kategória törlése</DialogTitle>
                    <DialogDescription>
                        {used
                            ? `${category.parts_count} tétel és ${category.rules_count} szabály használja a(z) „${category.name}” kategóriát.`
                            : `Biztosan törlöd a(z) „${category.name}” kategóriát?`}
                    </DialogDescription>
                </DialogHeader>

                {used && (
                    <div className="grid gap-2">
                        <Label>Hová kerüljenek a tételei és a szabályai?</Label>
                        <Select value={moveTo} onValueChange={setMoveTo}>
                            <SelectTrigger className="w-full">
                                <SelectValue placeholder="Válassz kategóriát" />
                            </SelectTrigger>
                            <SelectContent>
                                {targets.map((target) => (
                                    <SelectItem
                                        key={target.id}
                                        value={String(target.id)}
                                    >
                                        {target.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={deleteErrors.move_to} />
                    </div>
                )}
                <InputError message={deleteErrors.category} />

                <DialogFooter className="gap-2">
                    <Button
                        variant="outline"
                        onClick={() => setConfirmingDelete(false)}
                    >
                        Mégse
                    </Button>
                    <Button
                        variant="destructive"
                        disabled={used && moveTo === ''}
                        onClick={confirmDelete}
                    >
                        {used ? 'Áthelyezés és törlés' : 'Törlés'}
                    </Button>
                </DialogFooter>
            </>
        );
    }

    return (
        <form onSubmit={submit} className="space-y-4">
            <DialogHeader>
                <DialogTitle>
                    {category ? 'Kategória szerkesztése' : 'Új kategória'}
                </DialogTitle>
                <DialogDescription>
                    {isSystem
                        ? 'Rendszerkategória: átnevezhető, de a típusa nem változtatható és nem törölhető.'
                        : 'A kategória neve, típusa és az alapértelmezett „kire ment”.'}
                </DialogDescription>
            </DialogHeader>

            <div className="grid gap-2">
                <Label htmlFor="category-name">Név</Label>
                <Input
                    id="category-name"
                    value={form.data.name}
                    maxLength={60}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                />
                <InputError message={form.errors.name} />
            </div>

            {canHaveParent && (
                <div className="grid gap-2">
                    <Label>Főkategória</Label>
                    <Select
                        value={form.data.parent_id}
                        onValueChange={(value) =>
                            form.setData('parent_id', value)
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NO_PARENT}>
                                Nincs (főkategória)
                            </SelectItem>
                            {parentOptions.map((parent) => (
                                <SelectItem
                                    key={parent.id}
                                    value={String(parent.id)}
                                >
                                    {parent.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.parent_id} />
                </div>
            )}

            {!isChild && !isSystem && (
                <div className="grid gap-2">
                    <Label>Típus</Label>
                    <Select
                        value={form.data.type}
                        onValueChange={(value) =>
                            form.setData('type', value as CategoryType)
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {(Object.keys(TYPE_LABEL) as CategoryType[]).map(
                                (type) => (
                                    <SelectItem key={type} value={type}>
                                        {TYPE_LABEL[type]}
                                    </SelectItem>
                                ),
                            )}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.type} />
                </div>
            )}

            {effectiveType === 'expense' && (
                <div className="grid gap-2">
                    <Label>Alapból kire megy</Label>
                    <Select
                        value={form.data.default_beneficiary}
                        onValueChange={(value) =>
                            form.setData(
                                'default_beneficiary',
                                value as Beneficiary,
                            )
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="shared">Közös</SelectItem>
                            <SelectItem value="payer">Aki fizette</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.default_beneficiary} />
                </div>
            )}

            {category && hasChildren && (
                <p className="text-sm text-muted-foreground">
                    Előbb az alkategóriáit helyezd át vagy töröld, ha törölni
                    szeretnéd.
                </p>
            )}

            <DialogFooter className="gap-2">
                {category && !isSystem && !hasChildren && (
                    <Button
                        type="button"
                        variant="destructive"
                        className="sm:mr-auto"
                        onClick={() => setConfirmingDelete(true)}
                    >
                        Törlés
                    </Button>
                )}
                <Button type="button" variant="outline" onClick={onDone}>
                    Mégse
                </Button>
                <Button type="submit" disabled={form.processing}>
                    Mentés
                </Button>
            </DialogFooter>
        </form>
    );
}
