const DISPLAY_TIME_ZONE = 'Europe/Budapest';

/** Formats an ISO timestamp as a Hungarian calendar date in Budapest time, e.g. `2027. 06. 20.`. */
export function formatDate(iso: string | null): string {
    if (!iso) {
        return '-';
    }

    return new Date(iso).toLocaleDateString('hu-HU', {
        timeZone: DISPLAY_TIME_ZONE,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    });
}
