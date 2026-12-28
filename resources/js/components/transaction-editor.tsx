import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { formatDate } from '@/lib/format-date';
import { formatHuf } from '@/lib/money';
import {
    beneficiaryName,
    formatForintInput,
    parseForint,
    remainder,
    type UserOption,
} from '@/lib/parts';
import { cn } from '@/lib/utils';
import { create as createRule } from '@/routes/admin/rules';
import { update } from '@/routes/transactions/parts';

type CategoryLeaf = {
    id: number;
    name: string;
    type: string;
    default_beneficiary: 'shared' | 'payer' | null;
};

export type CategoryOption = CategoryLeaf & { children: CategoryLeaf[] };

export type RowPart = {
    amount_huf_minor: number;
    category_id: number | null;
    category_name: string | null;
    beneficiary_user_id: number | null;
    auto: boolean;
    // Only the admin gets this.
    is_hidden?: boolean;
};

export type EditorRow = {
    public_id: string;
    booked_on: string;
    account_name: string;
    account_owner_id: number;
    counterparty_name: string | null;
    description: string | null;
    note: string | null;
    amount_huf_minor: number;
    parts: RowPart[];
    // Only the admin gets this.
    hideable?: boolean;
};

type Draft = {
    key: number;
    amount: string;
    categoryId: number | null;
    beneficiaryId: number | null;
    // Once the user has picked the beneficiary (or the part was already categorized), a category change leaves it alone.
    beneficiaryTouched: boolean;
    hidden: boolean;
};

const MAX_PARTS = 10;

const controlClass =
    'h-11 w-full min-w-0 rounded-md border border-input bg-background px-3 text-base shadow-xs disabled:cursor-not-allowed disabled:opacity-50';

function findCategory(
    categories: CategoryOption[],
    id: number | null,
): CategoryLeaf | undefined {
    if (id === null) {
        return undefined;
    }

    for (const parent of categories) {
        if (parent.id === id) {
            return parent;
        }

        const child = parent.children.find((c) => c.id === id);

        if (child) {
            return child;
        }
    }

    return undefined;
}

/** Only expenses are "kire ment"; income and transfers have no beneficiary. */
function hasBeneficiary(category: CategoryLeaf | undefined): boolean {
    return category === undefined || category.type === 'expense';
}

/** Amounts are typed in the direction of the transaction: "300" on a debit means -300 Ft, "-300" the opposite. */
function direction(total: number): 1 | -1 {
    return total < 0 ? -1 : 1;
}

function toInput(minor: number, total: number): string {
    return formatForintInput(minor * direction(total));
}

function fromInput(text: string, total: number): number | null {
    const minor = parseForint(text);

    return minor === null ? null : minor * direction(total);
}

function initialDrafts(row: EditorRow): Draft[] {
    const parts: RowPart[] = row.parts.length
        ? row.parts
        : [
              {
                  amount_huf_minor: row.amount_huf_minor,
                  category_id: null,
                  category_name: null,
                  beneficiary_user_id: null,
                  auto: false,
              },
          ];

    return parts.map((part, index) => ({
        key: index,
        amount: toInput(part.amount_huf_minor, row.amount_huf_minor),
        categoryId: part.category_id,
        beneficiaryId: part.beneficiary_user_id,
        beneficiaryTouched: part.category_id !== null,
        hidden: part.is_hidden ?? false,
    }));
}

type Props = {
    row: EditorRow | null;
    categories: CategoryOption[];
    users: UserOption[];
    isAdmin: boolean;
    onClose: () => void;
};

export default function TransactionEditor({
    row,
    categories,
    users,
    isAdmin,
    onClose,
}: Props) {
    const isMobile = useIsMobile();

    return (
        <Sheet open={row !== null} onOpenChange={(open) => !open && onClose()}>
            <SheetContent
                side={isMobile ? 'bottom' : 'right'}
                className={cn(
                    'gap-0',
                    isMobile
                        ? 'max-h-[92dvh]'
                        : 'w-full sm:max-w-lg md:max-w-lg',
                )}
            >
                {row && (
                    <EditorForm
                        key={row.public_id}
                        row={row}
                        categories={categories}
                        users={users}
                        isAdmin={isAdmin}
                        onClose={onClose}
                    />
                )}
            </SheetContent>
        </Sheet>
    );
}

function EditorForm({
    row,
    categories,
    users,
    isAdmin,
    onClose,
}: Omit<Props, 'row'> & { row: EditorRow }) {
    const total = row.amount_huf_minor;
    const [drafts, setDrafts] = useState<Draft[]>(() => initialDrafts(row));
    const [nextKey, setNextKey] = useState(drafts.length);
    const [note, setNote] = useState(row.note ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const otherAmounts = drafts.slice(1).map((d) => fromInput(d.amount, total));
    const othersValid = otherAmounts.every((amount) => amount !== null);
    const firstAmount = othersValid
        ? remainder(total, otherAmounts as number[])
        : null;
    const canSplit = total !== 0 && drafts.length < MAX_PARTS;

    const change = (index: number, patch: Partial<Draft>) =>
        setDrafts((current) =>
            current.map((d, i) => (i === index ? { ...d, ...patch } : d)),
        );

    const pickCategory = (index: number, value: string) => {
        const categoryId = value === '' ? null : Number(value);
        const category = findCategory(categories, categoryId);
        const patch: Partial<Draft> = { categoryId };

        if (!hasBeneficiary(category)) {
            patch.beneficiaryId = null;
        } else if (
            !drafts[index].beneficiaryTouched &&
            category?.default_beneficiary
        ) {
            patch.beneficiaryId =
                category.default_beneficiary === 'payer'
                    ? row.account_owner_id
                    : null;
        }

        change(index, patch);
    };

    const addPart = () => {
        setDrafts((current) => [
            ...current,
            {
                key: nextKey,
                amount: '',
                categoryId: null,
                beneficiaryId: null,
                beneficiaryTouched: false,
                hidden: false,
            },
        ]);
        setNextKey(nextKey + 1);
    };

    const save = (thenRule = false) => {
        if (firstAmount === null) {
            setErrors({ parts: 'Az összegek nem érvényesek.' });

            return;
        }

        const amounts = [firstAmount, ...(otherAmounts as number[])];

        router.put(
            update(row.public_id).url,
            {
                parts: drafts.map((draft, index) => {
                    const category = findCategory(categories, draft.categoryId);

                    return {
                        amount_huf_minor: amounts[index],
                        category_id: draft.categoryId,
                        beneficiary_user_id: hasBeneficiary(category)
                            ? draft.beneficiaryId
                            : null,
                        ...(isAdmin ? { is_hidden: draft.hidden } : {}),
                    };
                }),
                // A missing note clears it, so the current text goes along every time.
                note: note.trim() === '' ? null : note,
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                onError: (bag) => setErrors(bag as Record<string, string>),
                onSuccess: () => {
                    if (thenRule) {
                        // Saved first: the rule form prefills from the stored item.
                        router.visit(
                            createRule({ query: { from: row.public_id } }).url,
                        );

                        return;
                    }

                    onClose();
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const title = row.counterparty_name || row.description || '-';

    return (
        <>
            <SheetHeader className="pr-12">
                <SheetTitle className="break-words">{title}</SheetTitle>
                <SheetDescription className="break-words">
                    {formatDate(row.booked_on)} · {row.account_name}
                    {row.description && row.counterparty_name
                        ? ` · ${row.description}`
                        : ''}
                </SheetDescription>
                <div className="text-lg font-semibold tabular-nums">
                    {formatHuf(total)}
                </div>
            </SheetHeader>

            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(event) => {
                    event.preventDefault();
                    save();
                }}
            >
                <div className="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 pb-4">
                    {drafts.map((draft, index) => {
                        const category = findCategory(
                            categories,
                            draft.categoryId,
                        );
                        const known = users.some(
                            (user) => user.id === draft.beneficiaryId,
                        );
                        const error = (field: string) =>
                            errors[`parts.${index}.${field}`];

                        return (
                            <fieldset
                                key={draft.key}
                                className="min-w-0 space-y-3 rounded-lg border p-3"
                            >
                                <legend className="px-1 text-sm font-medium">
                                    {drafts.length > 1
                                        ? `${index + 1}. rész`
                                        : 'Tétel'}
                                </legend>

                                <div className="space-y-1.5">
                                    <Label htmlFor={`amount-${draft.key}`}>
                                        Összeg (Ft)
                                    </Label>
                                    <div className="flex items-center gap-2">
                                        <Input
                                            id={`amount-${draft.key}`}
                                            className="h-11 text-base md:text-base"
                                            inputMode="decimal"
                                            autoComplete="off"
                                            readOnly={index === 0}
                                            aria-readonly={index === 0}
                                            value={
                                                index === 0
                                                    ? firstAmount === null
                                                        ? ''
                                                        : toInput(
                                                              firstAmount,
                                                              total,
                                                          )
                                                    : draft.amount
                                            }
                                            onChange={(e) =>
                                                change(index, {
                                                    amount: e.target.value,
                                                })
                                            }
                                            aria-invalid={
                                                index > 0 &&
                                                draft.amount !== '' &&
                                                otherAmounts[index - 1] === null
                                            }
                                        />
                                        {index > 0 && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-11 shrink-0"
                                                aria-label="Rész törlése"
                                                onClick={() =>
                                                    setDrafts((current) =>
                                                        current.filter(
                                                            (_, i) =>
                                                                i !== index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </div>
                                    {index === 0 && drafts.length > 1 && (
                                        <p className="text-xs text-muted-foreground">
                                            A maradék, magától számolódik.
                                        </p>
                                    )}
                                    <InputError
                                        message={error('amount_huf_minor')}
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor={`category-${draft.key}`}>
                                        Kategória
                                    </Label>
                                    <select
                                        id={`category-${draft.key}`}
                                        className={controlClass}
                                        value={draft.categoryId ?? ''}
                                        onChange={(e) =>
                                            pickCategory(index, e.target.value)
                                        }
                                    >
                                        <option value="">Besorolatlan</option>
                                        {categories.map((parent) =>
                                            parent.children.length === 0 ? (
                                                <option
                                                    key={parent.id}
                                                    value={parent.id}
                                                >
                                                    {parent.name}
                                                </option>
                                            ) : (
                                                <optgroup
                                                    key={parent.id}
                                                    label={parent.name}
                                                >
                                                    <option value={parent.id}>
                                                        {parent.name}
                                                    </option>
                                                    {parent.children.map(
                                                        (child) => (
                                                            <option
                                                                key={child.id}
                                                                value={child.id}
                                                            >
                                                                {child.name}
                                                            </option>
                                                        ),
                                                    )}
                                                </optgroup>
                                            ),
                                        )}
                                    </select>
                                    <InputError
                                        message={error('category_id')}
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor={`beneficiary-${draft.key}`}>
                                        Kire ment
                                    </Label>
                                    <select
                                        id={`beneficiary-${draft.key}`}
                                        className={controlClass}
                                        disabled={!hasBeneficiary(category)}
                                        value={
                                            hasBeneficiary(category)
                                                ? (draft.beneficiaryId ?? '')
                                                : ''
                                        }
                                        onChange={(e) =>
                                            change(index, {
                                                beneficiaryId:
                                                    e.target.value === ''
                                                        ? null
                                                        : Number(
                                                              e.target.value,
                                                          ),
                                                beneficiaryTouched: true,
                                            })
                                        }
                                    >
                                        <option value="">Közös</option>
                                        {users
                                            .filter(
                                                (user) =>
                                                    user.is_active ||
                                                    user.id ===
                                                        draft.beneficiaryId,
                                            )
                                            .map((user) => (
                                                <option
                                                    key={user.id}
                                                    value={user.id}
                                                >
                                                    {user.name}
                                                </option>
                                            ))}
                                        {draft.beneficiaryId !== null &&
                                            !known && (
                                                <option
                                                    value={draft.beneficiaryId}
                                                >
                                                    {beneficiaryName(
                                                        draft.beneficiaryId,
                                                        users,
                                                    )}
                                                </option>
                                            )}
                                    </select>
                                    <InputError
                                        message={error('beneficiary_user_id')}
                                    />
                                </div>

                                {isAdmin && row.hideable && (
                                    <div className="flex min-h-11 items-center gap-3">
                                        <Checkbox
                                            id={`hidden-${draft.key}`}
                                            className="size-6"
                                            checked={draft.hidden}
                                            onCheckedChange={(checked) =>
                                                change(index, {
                                                    hidden: checked === true,
                                                })
                                            }
                                        />
                                        <Label
                                            htmlFor={`hidden-${draft.key}`}
                                            className="flex min-h-11 flex-1 items-center text-base"
                                        >
                                            Elrejtve
                                        </Label>
                                    </div>
                                )}
                                <InputError message={error('is_hidden')} />
                            </fieldset>
                        );
                    })}

                    <InputError message={errors.parts} />

                    {canSplit && (
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11 w-full"
                            onClick={addPart}
                        >
                            <Plus /> Rész hozzáadása
                        </Button>
                    )}

                    <div className="space-y-1.5">
                        <Label htmlFor="note">Megjegyzés</Label>
                        <textarea
                            id="note"
                            rows={3}
                            maxLength={500}
                            className="w-full min-w-0 rounded-md border border-input bg-background px-3 py-2 text-base shadow-xs"
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                        />
                        <InputError message={errors.note} />
                    </div>
                </div>

                <div className="flex flex-wrap gap-2 border-t p-4">
                    <Button
                        type="submit"
                        className="h-11 flex-1"
                        disabled={processing}
                    >
                        Mentés
                    </Button>
                    {isAdmin && (
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11 flex-1"
                            disabled={processing}
                            onClick={() => save(true)}
                        >
                            Mindig így
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="ghost"
                        className="h-11"
                        onClick={onClose}
                    >
                        Mégse
                    </Button>
                </div>
            </form>
        </>
    );
}
