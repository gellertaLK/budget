import { describe, expect, it } from 'vitest';
import { pushSupport, urlBase64ToUint8Array } from './push';

describe('urlBase64ToUint8Array', () => {
    it('decodes url-safe base64', () => {
        expect(Array.from(urlBase64ToUint8Array('AQID'))).toEqual([1, 2, 3]);
        expect(Array.from(urlBase64ToUint8Array('-_8'))).toEqual([251, 255]);
    });
});

describe('pushSupport', () => {
    it('is supported with service worker and push manager', () => {
        expect(
            pushSupport({
                hasServiceWorker: true,
                hasPushManager: true,
                isIos: false,
                isStandalone: false,
            }),
        ).toBe('supported');
    });

    it('needs install on iOS outside the home-screen app', () => {
        expect(
            pushSupport({
                hasServiceWorker: true,
                hasPushManager: false,
                isIos: true,
                isStandalone: false,
            }),
        ).toBe('needs-install');
    });

    it('is supported on iOS in standalone mode', () => {
        expect(
            pushSupport({
                hasServiceWorker: true,
                hasPushManager: true,
                isIos: true,
                isStandalone: true,
            }),
        ).toBe('supported');
    });

    it('is unsupported without service worker', () => {
        expect(
            pushSupport({
                hasServiceWorker: false,
                hasPushManager: false,
                isIos: false,
                isStandalone: false,
            }),
        ).toBe('unsupported');
    });
});
