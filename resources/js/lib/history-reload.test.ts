import { expect, test, vi } from 'vitest';
import { reloadOnHistoryNavigation } from './history-reload';

function fakeRouter() {
    let listener: ((event: never) => void) | null = null;
    const router = {
        on: vi.fn((_type: 'navigate', callback: (event: never) => void) => {
            listener = callback;

            return () => {
                listener = null;
            };
        }),
        reload: vi.fn(),
    };
    const navigate = (type: string, component: string) =>
        listener?.({ detail: { type, page: { component } } } as never);

    return { router, navigate };
}

test('reloads a listed page restored from history', () => {
    const { router, navigate } = fakeRouter();
    reloadOnHistoryNavigation(router, ['home']);

    navigate('history', 'home');

    expect(router.on).toHaveBeenCalledWith('navigate', expect.any(Function));
    expect(router.reload).toHaveBeenCalledTimes(1);
});

test('ignores ordinary visits and other pages', () => {
    const { router, navigate } = fakeRouter();
    reloadOnHistoryNavigation(router, ['home']);

    navigate('visit', 'home');
    navigate('initial', 'home');
    navigate('history', 'other');

    expect(router.reload).not.toHaveBeenCalled();
});

test('returns the unsubscribe function', () => {
    const { router, navigate } = fakeRouter();
    const stop = reloadOnHistoryNavigation(router, ['home']);

    stop();
    navigate('history', 'home');

    expect(router.reload).not.toHaveBeenCalled();
});
