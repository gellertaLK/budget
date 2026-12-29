export type BankAlert = {
    connectionPublicId: string;
    aspspName: string;
    ownerName: string;
    kind: 'expiring' | 'expired' | 'failing';
    validUntil: string | null;
    daysLeft: number | null;
};

/** The one-line Hungarian text of an alert; other people's connections are prefixed with the owner's name. */
export function bankAlertText(
    alert: BankAlert,
    currentUserName: string,
): string {
    const prefix =
        alert.ownerName === currentUserName ? '' : `${alert.ownerName} – `;
    const bank = `${prefix}${alert.aspspName}`;

    switch (alert.kind) {
        case 'expired':
            return `${bank}: a hozzáférés lejárt, a lekérés szünetel.`;
        case 'failing':
            return `${bank}: a lekérés többször egymás után nem sikerült.`;
        case 'expiring':
            return alert.daysLeft === 0
                ? `${bank}: a hozzáférés ma lejár.`
                : `${bank}: a hozzáférés ${alert.daysLeft} nap múlva lejár.`;
    }
}
