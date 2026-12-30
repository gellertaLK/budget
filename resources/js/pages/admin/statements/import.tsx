import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { filesSignature } from '@/lib/statement-files';
import { index as banksIndex } from '@/routes/banks';
import { preview, store } from '@/routes/admin/statements';

type FileReport = {
    index: number;
    error: string | null;
    period_from: string | null;
    period_to: string | null;
    items: number;
    to_import: number;
    from_bank: number;
    already_loaded: number;
    compared: number;
    matched: number;
    same_key: number;
    same_text: number;
};

type Report = {
    files: FileReport[];
    totals: { to_import: number; from_bank: number; already_loaded: number };
};

type Props = {
    account: { public_id: string; name: string };
    report: Report | null;
};

function day(iso: string | null): string {
    return iso ? `${iso.replaceAll('-', '.')}.` : '';
}

function Row({ label, value }: { label: string; value: number }) {
    return (
        <div className="flex justify-between gap-4">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium tabular-nums">{value}</dd>
        </div>
    );
}

function FileCard({ file, name }: { file: FileReport; name: string }) {
    return (
        <li className="space-y-2 rounded-lg border p-3 text-sm">
            <p className="font-medium break-words">
                {file.index + 1}. fájl
                {name !== '' && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        · {name}
                    </span>
                )}
            </p>
            {file.error !== null ? (
                <p className="text-red-600 dark:text-red-400">{file.error}</p>
            ) : (
                <>
                    <p className="text-muted-foreground">
                        {day(file.period_from)} – {day(file.period_to)}
                    </p>
                    <dl className="space-y-1">
                        <Row label="betöltendő" value={file.to_import} />
                        <Row
                            label="már megvan a bankból"
                            value={file.from_bank}
                        />
                        <Row label="már betöltve" value={file.already_loaded} />
                    </dl>
                    <p className="text-xs text-muted-foreground">
                        összevetés: {file.matched}/{file.compared} megvan, ebből{' '}
                        {file.same_text} szövegre is egyezik, {file.same_key}{' '}
                        partnerkulcsra
                    </p>
                </>
            )}
        </li>
    );
}

export default function StatementImport({ account, report }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [files, setFiles] = useState<File[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    // Which files the shown report was made from; any other choice makes it stale.
    const [previewed, setPreviewed] = useState<string | null>(null);

    // The chosen files stay in state, so the import posts exactly what the preview showed.
    function choose(event: ChangeEvent<HTMLInputElement>) {
        setFiles(Array.from(event.target.files ?? []));
        setErrors({});
    }

    function send(url: string, isPreview: boolean) {
        router.post(
            url,
            { files },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setErrors({});
                    if (isPreview) {
                        setPreviewed(filesSignature(files));
                    }
                },
                onError: setErrors,
            },
        );
    }

    const current = report !== null && previewed === filesSignature(files);
    const hasError = report?.files.some((file) => file.error !== null) ?? false;
    const canImport =
        report !== null &&
        current &&
        !hasError &&
        report.totals.to_import > 0 &&
        files.length === report.files.length &&
        !busy;
    const fileErrors = Object.entries(errors)
        .filter(([key]) => key === 'files' || key.startsWith('files.'))
        .map(([, message]) => message);

    return (
        <>
            <Head title="Kivonat betöltése" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={`Kivonat betöltése – ${account.name}`}
                    description="A CIB netbankból letöltött havi PDF-kivonatok. Csak a banki lekérés kezdete előtti tételek kerülnek be."
                />

                <div className="space-y-2">
                    <Label htmlFor="statement-files">PDF-kivonatok</Label>
                    <Input
                        id="statement-files"
                        ref={input}
                        type="file"
                        multiple
                        accept="application/pdf"
                        onChange={choose}
                    />
                    {fileErrors.map((message, i) => (
                        <InputError key={i} message={message} />
                    ))}
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button
                        disabled={files.length === 0 || busy}
                        onClick={() =>
                            send(preview(account.public_id).url, true)
                        }
                    >
                        Előnézet
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={banksIndex()}>Vissza</Link>
                    </Button>
                </div>

                {report !== null && current && (
                    <section className="space-y-4">
                        <ul className="space-y-2">
                            {report.files.map((file) => (
                                <FileCard
                                    key={file.index}
                                    file={file}
                                    name={files[file.index]?.name ?? ''}
                                />
                            ))}
                        </ul>

                        <dl className="space-y-1 rounded-lg bg-muted p-3 text-sm">
                            <Row
                                label="Összesen betöltendő"
                                value={report.totals.to_import}
                            />
                            <Row
                                label="Már megvan a bankból"
                                value={report.totals.from_bank}
                            />
                            <Row
                                label="Már betöltve"
                                value={report.totals.already_loaded}
                            />
                        </dl>

                        <Button
                            disabled={!canImport}
                            onClick={() =>
                                send(store(account.public_id).url, false)
                            }
                        >
                            Betöltés
                        </Button>
                    </section>
                )}
            </div>
        </>
    );
}
