import { Link, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { Alert } from '@/components/ui/alert';
import { bankAlertText, type BankAlert } from '@/lib/bank-alert-text';
import { index } from '@/routes/banks';

export function BankAlertBanner() {
    const { bankAlerts, auth } = usePage<{
        bankAlerts?: BankAlert[];
        auth: { user: { name: string } };
    }>().props;

    if (!bankAlerts || bankAlerts.length === 0) {
        return null;
    }

    return (
        <div role="status" className="flex flex-col gap-2 px-4 pt-4 md:px-6">
            {bankAlerts.map((alert) => (
                <Alert
                    key={alert.connectionPublicId}
                    role="presentation"
                    variant={
                        alert.kind === 'expiring' ? 'default' : 'destructive'
                    }
                >
                    <TriangleAlert />
                    <Link
                        href={index()}
                        className="col-start-2 font-medium underline-offset-4 hover:underline"
                    >
                        {bankAlertText(alert, auth.user.name)}
                    </Link>
                </Alert>
            ))}
        </div>
    );
}
