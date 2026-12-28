import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { currentPushEnv, pushSupport, urlBase64ToUint8Array } from '@/lib/push';
import type { PushSupport } from '@/lib/push';
import { pushTest } from '@/routes';
import { edit } from '@/routes/notifications';
import { destroy, store } from '@/routes/push-subscriptions';

async function currentSubscription(): Promise<PushSubscription | null> {
    const registration =
        await navigator.serviceWorker.getRegistration('/sw.js');

    return registration ? registration.pushManager.getSubscription() : null;
}

export default function Notifications() {
    const { vapidPublicKey } = usePage<{ vapidPublicKey: string | null }>()
        .props;
    const [support, setSupport] = useState<PushSupport | null>(null);
    const [subscribed, setSubscribed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const result = pushSupport(currentPushEnv());

        setSupport(result);

        if (result === 'supported') {
            void currentSubscription().then((subscription) =>
                setSubscribed(subscription !== null),
            );
        }
    }, []);

    async function enable() {
        setError(null);
        setBusy(true);

        // Once the visit starts, its onFinish clears busy instead.
        let visitStarted = false;

        try {
            if (!vapidPublicKey) {
                throw new Error('Hiányzik a szerver kulcsa.');
            }

            // iOS only allows the prompt within the click's user activation,
            // so ask before awaiting anything else.
            if ((await Notification.requestPermission()) !== 'granted') {
                throw new Error('Az értesítések nincsenek engedélyezve.');
            }

            const registration =
                await navigator.serviceWorker.register('/sw.js');
            await navigator.serviceWorker.ready;

            const subscription =
                (await registration.pushManager.getSubscription()) ??
                (await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
                }));

            const json = subscription.toJSON();
            const encodings = PushManager.supportedContentEncodings ?? [];

            visitStarted = true;
            router.post(
                store(),
                {
                    endpoint: json.endpoint,
                    keys: json.keys,
                    content_encoding: encodings.includes('aes128gcm')
                        ? 'aes128gcm'
                        : 'aesgcm',
                },
                {
                    preserveScroll: true,
                    onSuccess: () => setSubscribed(true),
                    onError: () =>
                        setError('Nem sikerült menteni a feliratkozást.'),
                    onFinish: () => setBusy(false),
                },
            );
        } catch (e) {
            setError(
                e instanceof Error ? e.message : 'A bekapcsolás nem sikerült.',
            );
        } finally {
            if (!visitStarted) {
                setBusy(false);
            }
        }
    }

    async function disable() {
        setError(null);
        setBusy(true);

        try {
            const subscription = await currentSubscription();

            if (subscription) {
                const endpoint = subscription.endpoint;

                await subscription.unsubscribe();
                router.delete(destroy(), {
                    data: { endpoint },
                    preserveScroll: true,
                });
            }

            setSubscribed(false);
        } catch (e) {
            setError(
                e instanceof Error ? e.message : 'A kikapcsolás nem sikerült.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <>
            <Head title="Értesítések" />

            <h1 className="sr-only">Értesítések</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Értesítések"
                    description="Push értesítések ezen az eszközön"
                />

                {support === 'unsupported' && (
                    <p className="text-sm text-muted-foreground">
                        Ez a böngésző nem támogatja a push értesítéseket.
                    </p>
                )}

                {support === 'needs-install' && (
                    <p className="text-sm text-muted-foreground">
                        iPhone-on előbb add hozzá a kezdőképernyőhöz: Megosztás
                        → Főképernyőhöz adás, majd onnan nyisd meg.
                    </p>
                )}

                {support === 'supported' && (
                    <div className="flex flex-wrap items-center gap-4">
                        {subscribed ? (
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={() => void disable()}
                            >
                                Kikapcsolás
                            </Button>
                        ) : (
                            <Button
                                disabled={busy}
                                onClick={() => void enable()}
                            >
                                Bekapcsolás ezen az eszközön
                            </Button>
                        )}

                        <Button
                            variant="secondary"
                            disabled={!subscribed}
                            onClick={() =>
                                router.post(
                                    pushTest(),
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Teszt értesítés
                        </Button>
                    </div>
                )}

                {error && <p className="text-sm text-destructive">{error}</p>}
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [
        {
            title: 'Értesítések',
            href: edit(),
        },
    ],
};
