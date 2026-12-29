import { describe, expect, it } from 'vitest';
import { bankAlertText, type BankAlert } from './bank-alert-text';

const base: BankAlert = {
    connectionPublicId: '7b0f5d3e-1c2a-4e6b-9a8d-3f4e5d6c7b8a',
    aspspName: 'CIB Bank',
    ownerName: 'Anna',
    kind: 'expiring',
    validUntil: null,
    daysLeft: 4,
};

describe('bankAlertText', () => {
    it('words the expiring alert with the days left', () => {
        expect(bankAlertText(base, 'Anna')).toBe(
            'CIB Bank: a hozzáférés 4 nap múlva lejár.',
        );
    });

    it('says today when no days are left', () => {
        expect(bankAlertText({ ...base, daysLeft: 0 }, 'Anna')).toBe(
            'CIB Bank: a hozzáférés ma lejár.',
        );
    });

    it('words expired and failing alerts', () => {
        expect(bankAlertText({ ...base, kind: 'expired' }, 'Anna')).toBe(
            'CIB Bank: a hozzáférés lejárt, a lekérés szünetel.',
        );
        expect(bankAlertText({ ...base, kind: 'failing' }, 'Anna')).toBe(
            'CIB Bank: a lekérés többször egymás után nem sikerült.',
        );
    });

    it("prefixes the owner's name on someone else's connection", () => {
        expect(bankAlertText(base, 'Béla')).toBe(
            'Anna – CIB Bank: a hozzáférés 4 nap múlva lejár.',
        );
    });
});
