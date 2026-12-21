type NavigateEvent = {
    detail: { type: string; page: { component: string } };
};

type ReloadingRouter = {
    on: (
        type: 'navigate',
        callback: (event: NavigateEvent) => void,
    ) => () => void;
    reload: () => void;
};

/**
 * Inertia restores Back/Forward pages from history state without asking the server, so their
 * props are as old as the original visit. For the listed page components, fetch fresh props
 * after such a restore. Returns the unsubscribe function.
 */
export function reloadOnHistoryNavigation(
    router: ReloadingRouter,
    components: string[],
): () => void {
    return router.on('navigate', (event) => {
        if (
            event.detail.type === 'history' &&
            components.includes(event.detail.page.component)
        ) {
            router.reload();
        }
    });
}
