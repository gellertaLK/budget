const RELOAD_COOLDOWN_MS = 60_000;

export const LAST_RELOAD_KEY = 'access-recovery:last-reload-at';

type ReloadState = {
    online: boolean;
    lastReloadAt: number | null;
    now: number;
};

/**
 * A visit that fails without an HTTP response usually means the Cloudflare
 * Access session expired (cross-origin login redirect). A full reload lets
 * Access show its login page. Skip when offline, and at most once a minute
 * so a real outage cannot cause a reload loop.
 */
export function shouldReloadAfterFailedVisit({
    online,
    lastReloadAt,
    now,
}: ReloadState): boolean {
    if (!online) {
        return false;
    }

    return lastReloadAt === null || now - lastReloadAt >= RELOAD_COOLDOWN_MS;
}
