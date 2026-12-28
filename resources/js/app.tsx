import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import {
    LAST_RELOAD_KEY,
    shouldReloadAfterFailedVisit,
} from '@/lib/access-recovery';
import { pageTitle } from '@/lib/page-title';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => pageTitle(title, appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('admin/'):
                return AppLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// A visit that fails without any HTTP response (e.g. the Access login redirect
// blocked by CORS) means the session expired: reload so Access can take over.
router.on('networkError', () => {
    const stored = sessionStorage.getItem(LAST_RELOAD_KEY);
    const now = Date.now();

    if (
        !shouldReloadAfterFailedVisit({
            online: navigator.onLine,
            lastReloadAt: stored === null ? null : Number(stored),
            now,
        })
    ) {
        return;
    }

    sessionStorage.setItem(LAST_RELOAD_KEY, String(now));
    window.location.reload();

    return false;
});
