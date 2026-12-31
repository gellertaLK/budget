import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ThresholdBar from '@/components/threshold-bar';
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
import { formatHuf } from '@/lib/money';
import { destroy, edit, store, update, warning } from '@/routes/thresholds';

type Scope = 'household' | 'mine';

type ThresholdRow = {
    id: number;
    category_id: number;
    category_name: string;
    scope: Scope;
    amount_huf_minor: number;
    spent_huf_minor: number;
    is_expense: boolean;
};

type Props = {
    thresholds: ThresholdRow[];
    categories: { id: number; name: string }[];
    warning_percent: number | null;
};

const SCOPE_LABEL: Record<Scope, string> = {
    household: 'háztartás',
    mine: 'csak az enyém',
};

const DEFAULT_PERCENT = 80;

type Editing = ThresholdRow | 'new';

export default function Thresholds({
    thresholds,
    categories,
    warning_percent,
}: Props) {
    const [editing, setEditing] = useState<Editing | null>(null);
    const [deleting, setDeleting] = useState<ThresholdRow | null>(null);

    return (
        <>
            <Head title="Küszöbeim" />

            <h1 className="sr-only">Küszöbeim</h1>

            <div className="space-y-8">
                <Heading
                    variant="small"
                    title="Küszöbeim"
                    description="Havi összeghatár egy kategóriára; értesítünk, ha közelítesz hozzá, és ha túllépted"
                />

                <WarningCard
                    key={warning_percent ?? 'off'}
                    percent={warning_percent}
                />

                <div className="space-y-3">
                    <div className="flex items-center justify-between gap-4">
                        <h2 className="text-base font-medium">Küszöbök</h2>
                        <Button
                            className="min-h-11"
                            disabled={categories.length === 0}
                            onClick={() => setEditing('new')}
                        >
                            Új küszöb
                        </Button>
                    </div>

                    {thresholds.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Még nincs küszöbödöd.
                        </p>
                    )}

                    <ul className="space-y-3">
                        {thresholds.map((threshold) => (
                            <li
                                key={threshold.id}
                                className="space-y-2 rounded-lg border p-3"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">
                                            {threshold.category_name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {SCOPE_LABEL[threshold.scope]}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 gap-1">
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            className="size-11"
                                            aria-label="Szerkesztés"
                                            onClick={() =>
                                                setEditing(threshold)
                                            }
                                        >
                                            <Pencil />
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            className="size-11"
                                            aria-label="Törlés"
                                            onClick={() =>
                                                setDeleting(threshold)
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                </div>

                                {threshold.is_expense ? (
                                    <ThresholdBar
                                        spent={threshold.spent_huf_minor}
                                        amount={threshold.amount_huf_minor}
                                        warningPercent={warning_percent}
                                    />
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        Ez a kategória már nem kiadás, ezért nem
                                        számol semmit (
                                        {formatHuf(threshold.amount_huf_minor)}
                                        ).
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent>
                    {editing && (
                        <ThresholdForm
                            key={editing === 'new' ? 'new' : editing.id}
                            editing={editing}
                            categories={categories}
                            onDone={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Küszöb törlése</DialogTitle>
                        <DialogDescription>
                            Biztosan törlöd a(z) „{deleting?.category_name}”
                            küszöböt ({deleting && SCOPE_LABEL[deleting.scope]}
                            )?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="outline"
                            className="min-h-11"
                            onClick={() => setDeleting(null)}
                        >
                            Mégse
                        </Button>
                        <Button
                            variant="destructive"
                            className="min-h-11"
                            onClick={() =>
                                deleting &&
                                router.delete(destroy(deleting.id).url, {
                                    preserveScroll: true,
                                    onSuccess: () => setDeleting(null),
                                })
                            }
                        >
                            Törlés
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function WarningCard({ percent }: { percent: number | null }) {
    const form = useForm({
        enabled: percent !== null,
        percent: String(percent ?? DEFAULT_PERCENT),
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(warning(), { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="space-y-3 rounded-lg border p-3">
            <div className="flex items-start gap-3">
                <Checkbox
                    id="warning-enabled"
                    className="mt-0.5 size-6"
                    checked={form.data.enabled}
                    onCheckedChange={(checked) =>
                        form.setData('enabled', checked === true)
                    }
                />
                <Label htmlFor="warning-enabled" className="text-base">
                    Előjelzés a küszöb
                </Label>
                <Input
                    type="number"
                    inputMode="numeric"
                    min={50}
                    max={99}
                    aria-label="Előjelzés százaléka"
                    className="h-11 w-20"
                    disabled={!form.data.enabled}
                    value={form.data.percent}
                    onChange={(e) => form.setData('percent', e.target.value)}
                />
                <span className="pt-2 text-base">%-ánál</span>
            </div>
            <InputError message={form.errors.percent} />
            <Button
                type="submit"
                className="min-h-11"
                disabled={form.processing}
            >
                Mentés
            </Button>
        </form>
    );
}

function ThresholdForm({
    editing,
    categories,
    onDone,
}: {
    editing: Editing;
    categories: { id: number; name: string }[];
    onDone: () => void;
}) {
    const threshold = editing === 'new' ? null : editing;

    const form = useForm({
        category_id: threshold ? String(threshold.category_id) : '',
        amount: threshold ? String(threshold.amount_huf_minor / 100) : '',
        scope: threshold?.scope ?? 'household',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(threshold ? update(threshold.id) : store(), {
            preserveScroll: true,
            onSuccess: onDone,
        });
    }

    return (
        <form onSubmit={submit} className="space-y-4">
            <DialogHeader>
                <DialogTitle>
                    {threshold ? 'Küszöb szerkesztése' : 'Új küszöb'}
                </DialogTitle>
                <DialogDescription>
                    Havi határ egy főkategóriára, forintban.
                </DialogDescription>
            </DialogHeader>

            <div className="grid gap-2">
                <Label>Kategória</Label>
                <Select
                    value={form.data.category_id}
                    onValueChange={(value) =>
                        form.setData('category_id', value)
                    }
                >
                    <SelectTrigger className="min-h-11 w-full">
                        <SelectValue placeholder="Válassz kategóriát" />
                    </SelectTrigger>
                    <SelectContent>
                        {categories.map((category) => (
                            <SelectItem
                                key={category.id}
                                value={String(category.id)}
                            >
                                {category.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={form.errors.category_id} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="threshold-amount">Összeg (Ft)</Label>
                <Input
                    id="threshold-amount"
                    type="number"
                    inputMode="numeric"
                    min={1}
                    max={100000000}
                    className="h-11"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                />
                <InputError message={form.errors.amount} />
            </div>

            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">Hatókör</legend>
                {(Object.keys(SCOPE_LABEL) as Scope[]).map((scope) => (
                    <label
                        key={scope}
                        className="flex min-h-11 items-center gap-3 rounded-md border px-3"
                    >
                        <input
                            type="radio"
                            name="scope"
                            className="size-5"
                            checked={form.data.scope === scope}
                            onChange={() => form.setData('scope', scope)}
                        />
                        {scope === 'household'
                            ? 'Háztartás (mindenki költése)'
                            : 'Csak az enyém (rám könyvelt költések)'}
                    </label>
                ))}
                <InputError message={form.errors.scope} />
            </fieldset>

            <DialogFooter className="gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    onClick={onDone}
                >
                    Mégse
                </Button>
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={form.processing}
                >
                    Mentés
                </Button>
            </DialogFooter>
        </form>
    );
}

Thresholds.layout = {
    breadcrumbs: [
        {
            title: 'Küszöbeim',
            href: edit(),
        },
    ],
};
