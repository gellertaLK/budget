import { Head } from '@inertiajs/react';

export default function Home() {
    return (
        <>
            <Head title="Budget" />
            <div className="p-4">
                <h1 className="text-2xl font-semibold">Budget</h1>
                <p className="mt-2 text-muted-foreground">
                    Itt lesz az áttekintés.
                </p>
            </div>
        </>
    );
}
