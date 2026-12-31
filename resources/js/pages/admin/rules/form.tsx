import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ProcessingOverlay from '@/components/processing-overlay';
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
import { destroy, index, store, update } from '@/routes/admin/rules';

type CategoryOption = {
    id: number;
    name: string;
    type: string;
    default_beneficiary: string | null;
};

type RuleValues = {
    field: string;
    operator: string;
    pattern: string;
    account_id: number | null;
    direction: string | null;
    amount_min: string;
    amount_max: string;
    category_id: number | null;
    beneficiary: string | null;
    beneficiary_user_id: number | null;
    hides: boolean;
};

type Props = {
    rule: (RuleValues & { id: number }) | null;
    prefill: Partial<RuleValues> | null;
    categories: (CategoryOption & { children: CategoryOption[] })[];
    accounts: { id: number; name: string }[];
    users: { id: number; name: string }[];
    back?: string | null;
};

/** Select values cannot be empty, so "no choice" gets a word of its own. */
const NONE = 'none';
const USER_PREFIX = 'user:';

const FIELDS = [
    ['counterparty', 'partner'],
    ['description', 'közlemény'],
    ['any', 'bármelyik'],
] as const;

const OPERATORS = [
    ['contains', 'tartalmazza'],
    ['equals', 'pontosan'],
    ['empty', 'üres'],
] as const;

const DIRECTIONS = [
    [NONE, 'mindegy'],
    ['debit', 'kiadás'],
    ['credit', 'bevétel'],
] as const;

export default function RuleForm({
    rule,
    prefill,
    categories,
    accounts,
    users,
    back = null,
}: Props) {
    const start = rule ?? prefill;

    // One select carries the beneficiary and, for a named user, the user too.
    const beneficiaryChoice = (
        beneficiary: string | null | undefined,
        userId: number | null | undefined,
    ) =>
        beneficiary === 'user' && userId !== null && userId !== undefined
            ? `${USER_PREFIX}${userId}`
            : (beneficiary ?? NONE);

    const form = useForm({
        field: start?.field ?? 'counterparty',
        operator: start?.operator ?? 'contains',
        pattern: start?.pattern ?? '',
        account_id: String(start?.account_id ?? NONE),
        direction: start?.direction ?? NONE,
        amount_min: rule?.amount_min ?? '',
        amount_max: rule?.amount_max ?? '',
        category_id: start?.category_id ? String(start.category_id) : '',
        beneficiary: beneficiaryChoice(
            start?.beneficiary,
            start?.beneficiary_user_id,
        ),
        hides: rule?.hides ?? false,
    });
    const [confirmingDelete, setConfirmingDelete] = useState(false);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => {
            const isUser = data.beneficiary.startsWith(USER_PREFIX);

            return {
                ...data,
                // Only an update returns to where the editor was opened from.
                ...(rule && back ? { back } : {}),
                account_id: data.account_id === NONE ? null : data.account_id,
                direction: data.direction === NONE ? null : data.direction,
                beneficiary:
                    data.beneficiary === NONE
                        ? null
                        : isUser
                          ? 'user'
                          : data.beneficiary,
                beneficiary_user_id: isUser
                    ? data.beneficiary.slice(USER_PREFIX.length)
                    : null,
            };
        });
        form.submit(rule ? update(rule.id) : store());
    }

    const title = rule ? 'Szabály szerkesztése' : 'Új szabály';
    const isEmpty = form.data.operator === 'empty';
    const errors = form.errors as Record<string, string | undefined>;
    const [deleting, setDeleting] = useState(false);

    return (
        <>
            <Head title={title} />
            <ProcessingOverlay show={form.processing || deleting} />

            <form onSubmit={submit} className="max-w-xl space-y-6 p-4">
                <Heading title={title} />

                <div className="grid gap-2">
                    <Label>Mit vizsgáljon</Label>
                    <Select
                        value={form.data.field}
                        onValueChange={(value) => form.setData('field', value)}
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {FIELDS.map(([value, label]) => (
                                <SelectItem key={value} value={value}>
                                    {isEmpty && value === 'any'
                                        ? 'mindkettő'
                                        : label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.field} />
                </div>

                <div className="grid gap-2">
                    <Label>Egyezés</Label>
                    <Select
                        value={form.data.operator}
                        onValueChange={(value) =>
                            form.setData('operator', value)
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {OPERATORS.map(([value, label]) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.operator} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="pattern">Szöveg</Label>
                    <Input
                        id="pattern"
                        value={form.data.pattern}
                        maxLength={100}
                        onChange={(e) =>
                            form.setData('pattern', e.target.value)
                        }
                        autoFocus={!rule && !prefill}
                        disabled={isEmpty}
                        required={!isEmpty}
                    />
                    <p className="text-xs text-muted-foreground">
                        {isEmpty
                            ? 'Üresnél csak azokra a tételekre illik, ahol a kiválasztott szöveg hiányzik.'
                            : 'Az ékezetet és a kis-nagybetűt nem veszi figyelembe.'}
                    </p>
                    <InputError message={errors.pattern} />
                </div>

                <div className="grid gap-2">
                    <Label>Számla</Label>
                    <Select
                        value={form.data.account_id}
                        onValueChange={(value) =>
                            form.setData('account_id', value)
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE}>mindegyik</SelectItem>
                            {accounts.map((account) => (
                                <SelectItem
                                    key={account.id}
                                    value={String(account.id)}
                                >
                                    {account.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.account_id} />
                </div>

                <div className="grid gap-2">
                    <Label>Irány</Label>
                    <Select
                        value={form.data.direction}
                        onValueChange={(value) =>
                            form.setData('direction', value)
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {DIRECTIONS.map(([value, label]) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.direction} />
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="amount_min">Legalább (Ft)</Label>
                        <Input
                            id="amount_min"
                            inputMode="decimal"
                            value={form.data.amount_min}
                            onChange={(e) =>
                                form.setData('amount_min', e.target.value)
                            }
                        />
                        <InputError message={errors.amount_min} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="amount_max">Legfeljebb (Ft)</Label>
                        <Input
                            id="amount_max"
                            inputMode="decimal"
                            value={form.data.amount_max}
                            onChange={(e) =>
                                form.setData('amount_max', e.target.value)
                            }
                        />
                        <InputError message={errors.amount_max} />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label>Kategória</Label>
                    <Select
                        value={form.data.category_id}
                        onValueChange={(value) =>
                            form.setData('category_id', value)
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue placeholder="Válassz kategóriát" />
                        </SelectTrigger>
                        <SelectContent>
                            {categories.flatMap((parent) => [
                                <SelectItem
                                    key={parent.id}
                                    value={String(parent.id)}
                                >
                                    {parent.name}
                                </SelectItem>,
                                ...parent.children.map((child) => (
                                    <SelectItem
                                        key={child.id}
                                        value={String(child.id)}
                                    >
                                        {parent.name} › {child.name}
                                    </SelectItem>
                                )),
                            ])}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.category_id} />
                </div>

                <div className="grid gap-2">
                    <Label>Kire megy</Label>
                    <Select
                        value={form.data.beneficiary}
                        onValueChange={(value) =>
                            form.setData('beneficiary', value)
                        }
                    >
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE}>
                                a kategória alapértelmezése
                            </SelectItem>
                            <SelectItem value="shared">közös</SelectItem>
                            <SelectItem value="payer">aki fizette</SelectItem>
                            {users.map((user) => (
                                <SelectItem
                                    key={user.id}
                                    value={`${USER_PREFIX}${user.id}`}
                                >
                                    {user.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        message={
                            errors.beneficiary ?? errors.beneficiary_user_id
                        }
                    />
                </div>

                <div className="grid gap-2">
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="hides"
                            checked={form.data.hides}
                            onCheckedChange={(checked) =>
                                form.setData('hides', checked === true)
                            }
                        />
                        <Label htmlFor="hides">Elrejtés</Label>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Csak a te számláid tételeire hat.
                    </p>
                    <InputError message={errors.hides} />
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        disabled={form.processing || !form.data.category_id}
                    >
                        Mentés
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={back ?? index()}>Mégse</Link>
                    </Button>
                    {rule && (
                        <Button
                            type="button"
                            variant="destructive"
                            className="sm:ml-auto"
                            onClick={() => setConfirmingDelete(true)}
                        >
                            Törlés
                        </Button>
                    )}
                </div>
            </form>

            {rule && (
                <Dialog
                    open={confirmingDelete}
                    onOpenChange={setConfirmingDelete}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Szabály törlése</DialogTitle>
                            <DialogDescription>
                                Biztosan törlöd a szabályt? Az eddig beállított
                                tételek besorolása újraszámolódik.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter className="gap-2">
                            <Button
                                variant="outline"
                                onClick={() => setConfirmingDelete(false)}
                            >
                                Mégse
                            </Button>
                            <Button
                                variant="destructive"
                                disabled={deleting}
                                onClick={() =>
                                    router.delete(destroy(rule.id).url, {
                                        onStart: () => setDeleting(true),
                                        onFinish: () => setDeleting(false),
                                    })
                                }
                            >
                                Törlés
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
