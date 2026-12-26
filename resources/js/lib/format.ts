const money = new Intl.NumberFormat('fr-FR');

/** Montants entiers en francs CFA. */
export const xof = (amount: number) => `${money.format(amount)} F`;

export const dateTime = (iso: string) =>
    new Date(iso).toLocaleString('fr-FR', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Africa/Dakar',
    });

export const day = (iso: string) =>
    new Date(iso).toLocaleDateString('fr-FR', {
        day: 'numeric',
        month: 'long',
        timeZone: 'Africa/Dakar',
    });
