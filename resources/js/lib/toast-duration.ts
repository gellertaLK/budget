import type { FlashToast } from '@/types/ui';

export function toastDuration(type: FlashToast['type']): number {
    return type === 'error' ? 5000 : 1500;
}
