import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title="Megjelenés" />

            <h1 className="sr-only">Megjelenés</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Megjelenés"
                    description="A megjelenés beállítása"
                />
                <AppearanceTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Megjelenés',
            href: editAppearance(),
        },
    ],
};
