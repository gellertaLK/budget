import { Spinner } from '@/components/ui/spinner';

/** Covers the screen and swallows every tap while a slow request (re-running the rules) is under way. */
export default function ProcessingOverlay({
    show,
    label = 'Szabályok újrafuttatása…',
}: {
    show: boolean;
    label?: string;
}) {
    if (!show) {
        return null;
    }

    return (
        <div
            role="status"
            aria-live="polite"
            className="fixed inset-0 z-50 flex items-center justify-center bg-background/70 backdrop-blur-sm"
        >
            <div className="flex items-center gap-3 rounded-lg border bg-background px-4 py-3 shadow-sm">
                <Spinner />
                <span className="text-sm">{label}</span>
            </div>
        </div>
    );
}
