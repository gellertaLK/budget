export type PushEnv = {
    hasServiceWorker: boolean;
    hasPushManager: boolean;
    isIos: boolean;
    isStandalone: boolean;
};

export type PushSupport = 'supported' | 'needs-install' | 'unsupported';

export function urlBase64ToUint8Array(base64: string) {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const normalized = (base64 + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(normalized);
    const bytes = new Uint8Array(raw.length);

    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

export function pushSupport(env: PushEnv): PushSupport {
    if (!env.hasServiceWorker) {
        return 'unsupported';
    }

    if (env.hasPushManager && (!env.isIos || env.isStandalone)) {
        return 'supported';
    }

    // iOS only exposes push to apps added to the Home Screen.
    if (env.isIos && !env.isStandalone) {
        return 'needs-install';
    }

    return 'unsupported';
}

export function currentPushEnv(): PushEnv {
    const ua = navigator.userAgent;
    const isIpadOs =
        navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;

    return {
        hasServiceWorker: 'serviceWorker' in navigator,
        hasPushManager: 'PushManager' in window,
        isIos: /iPad|iPhone|iPod/.test(ua) || isIpadOs,
        isStandalone:
            window.matchMedia('(display-mode: standalone)').matches ||
            (navigator as Navigator & { standalone?: boolean }).standalone ===
                true,
    };
}
