import { Cell, Pie, PieChart, ResponsiveContainer } from 'recharts';
import type { Slice } from '@/lib/overview';
import { formatHuf } from '@/lib/money';

export const SLICE_COLORS = [1, 2, 3, 4, 5, 6, 7].map(
    (n) => `var(--chart-${n})`,
);

/** The month's spending as a donut; the legend list underneath is its text equivalent. */
export default function SpendingDonut({ slices }: { slices: Slice[] }) {
    const total = slices.reduce((sum, s) => sum + s.value, 0);

    return (
        <div className="flex flex-col items-center gap-4 sm:flex-row sm:items-start">
            <div className="relative size-48 shrink-0" aria-hidden="true">
                <ResponsiveContainer width="100%" height="100%">
                    <PieChart>
                        <Pie
                            data={slices}
                            dataKey="value"
                            nameKey="name"
                            innerRadius="62%"
                            outerRadius="100%"
                            paddingAngle={slices.length > 1 ? 1 : 0}
                            stroke="none"
                            isAnimationActive={false}
                        >
                            {slices.map((slice, i) => (
                                <Cell
                                    key={slice.name}
                                    fill={SLICE_COLORS[i % SLICE_COLORS.length]}
                                />
                            ))}
                        </Pie>
                    </PieChart>
                </ResponsiveContainer>
                <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span className="text-xs text-muted-foreground">
                        Kiadás
                    </span>
                    <span className="text-sm font-semibold tabular-nums">
                        {formatHuf(total)}
                    </span>
                </div>
            </div>
            <ul className="w-full min-w-0 flex-1 space-y-1.5 text-sm">
                {slices.map((slice, i) => (
                    <li key={slice.name} className="flex items-center gap-2">
                        <span
                            className="size-3 shrink-0 rounded-sm"
                            style={{
                                background:
                                    SLICE_COLORS[i % SLICE_COLORS.length],
                            }}
                        />
                        <span className="min-w-0 flex-1 truncate">
                            {slice.name}
                        </span>
                        <span className="w-10 text-right text-muted-foreground tabular-nums">
                            {Math.round((slice.value / total) * 100)}%
                        </span>
                        <span className="w-24 text-right tabular-nums">
                            {formatHuf(slice.value)}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
