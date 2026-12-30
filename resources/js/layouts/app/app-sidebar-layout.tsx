import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { BackToTop } from '@/components/back-to-top';
import { BankAlertBanner } from '@/components/bank-alert-banner';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <BankAlertBanner />
                {children}
                <div
                    aria-hidden
                    className="h-[calc(4rem+env(safe-area-inset-bottom))] shrink-0"
                />
                <BackToTop />
            </AppContent>
        </AppShell>
    );
}
