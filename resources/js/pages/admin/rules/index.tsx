import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { Head, Link, router } from '@inertiajs/react';
import { Eye, GripVertical, Pencil, Search } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import ProcessingOverlay from '@/components/processing-overlay';
import RuleSummary from '@/components/rule-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ruleMatchesSearch } from '@/lib/rule-search';
import type { Rule } from '@/lib/rule-text';
import { cn } from '@/lib/utils';
import { create, edit, order } from '@/routes/admin/rules';
import { index as transactionsIndex } from '@/routes/transactions';

type Props = {
    rules: Rule[];
};

export default function RulesIndex({ rules }: Props) {
    // The order shown while a drop is being saved; null means the server's order.
    const [pending, setPending] = useState<Rule[] | null>(null);
    const shown = pending ?? rules;
    const [search, setSearch] = useState('');
    const searching = search.trim() !== '';
    const visible = searching
        ? shown.filter((rule) => ruleMatchesSearch(rule, search))
        : shown;

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );

    function drop({ active, over }: DragEndEvent) {
        if (
            searching ||
            pending !== null ||
            over === null ||
            active.id === over.id
        ) {
            return;
        }

        const from = shown.findIndex((rule) => rule.id === active.id);
        const to = shown.findIndex((rule) => rule.id === over.id);
        const next = arrayMove(shown, from, to);

        setPending(next);
        router.put(
            order().url,
            { ids: next.map((rule) => rule.id) },
            {
                preserveScroll: true,
                onFinish: () => setPending(null),
            },
        );
    }

    return (
        <>
            <Head title="Szabályok" />
            <ProcessingOverlay show={pending !== null} />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Szabályok"
                        description="Fentről lefelé az első egyező szabály dönt. A sorrendet a ⋮⋮ fogantyúval húzva állíthatod."
                    />
                    <Button asChild>
                        <Link href={create()}>Új szabály</Link>
                    </Button>
                </div>

                {shown.length > 0 && (
                    <div className="max-w-2xl space-y-1">
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Keresés a szabályok szövegében…"
                                aria-label="Keresés a szabályok között"
                                autoComplete="off"
                                enterKeyHint="search"
                                className="h-11 pl-9 sm:h-10"
                            />
                        </div>
                        {searching && (
                            <p
                                role="status"
                                className="text-xs text-muted-foreground"
                            >
                                {visible.length} / {shown.length} szabály.
                                Keresés közben a sorrend nem módosítható.
                            </p>
                        )}
                    </div>
                )}

                {shown.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Még nincs szabály.
                    </p>
                )}

                {searching && visible.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Nincs ilyen szabály.
                    </p>
                )}

                <DndContext
                    sensors={sensors}
                    collisionDetection={closestCenter}
                    onDragEnd={drop}
                    accessibility={{
                        screenReaderInstructions: {
                            draggable:
                                'Szóközzel felveszed, a nyilakkal mozgatod, szóközzel leteszed, Esc-kel megszakítod.',
                        },
                    }}
                >
                    <SortableContext
                        items={visible.map((rule) => rule.id)}
                        strategy={verticalListSortingStrategy}
                    >
                        <ul className="max-w-2xl space-y-2">
                            {visible.map((rule) => (
                                <RuleRow
                                    key={rule.id}
                                    rule={rule}
                                    canDrag={!searching}
                                />
                            ))}
                        </ul>
                    </SortableContext>
                </DndContext>
            </div>
        </>
    );
}

function RuleRow({ rule, canDrag }: { rule: Rule; canDrag: boolean }) {
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: rule.id, disabled: !canDrag });

    return (
        <li
            ref={setNodeRef}
            style={{
                transform: CSS.Transform.toString(transform),
                transition,
            }}
            className={cn(
                'relative flex items-center gap-2 rounded-lg border bg-background p-2',
                isDragging && 'z-10 shadow-lg',
            )}
        >
            {canDrag && (
                <button
                    type="button"
                    ref={setActivatorNodeRef}
                    aria-label="Áthelyezés"
                    className="flex size-11 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-muted-foreground hover:bg-accent active:cursor-grabbing sm:size-9"
                    {...attributes}
                    {...listeners}
                >
                    <GripVertical className="size-5" />
                </button>
            )}
            <RuleSummary rule={rule} />
            <Button
                variant="outline"
                size="icon"
                aria-label="Találatok"
                asChild
            >
                <Link
                    href={transactionsIndex({
                        query: { rule: rule.id, month: 'all' },
                    })}
                >
                    <Eye />
                </Link>
            </Button>
            <Button
                variant="outline"
                size="icon"
                aria-label="Szerkesztés"
                asChild
            >
                <Link href={edit(rule.id)}>
                    <Pencil />
                </Link>
            </Button>
        </li>
    );
}
