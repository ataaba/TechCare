export const statusLabels = {
    recue: 'Reçue',
    qualifiee: 'Qualifiée',
    affectee: 'Affectée',
    diagnostic: 'En diagnostic',
    devis_en_attente: 'Devis à accepter',
    devis_accepte: 'Devis accepté',
    devis_refuse: 'Devis refusé',
    en_intervention: 'En intervention',
    controle_qualite: 'Contrôle qualité',
    prete: 'Prête',
    livree: 'Livrée',
    cloturee: 'Clôturée',
    attente_pieces: 'Attente de pièces',
    attente_client: 'Attente du client',
    non_reparable: 'Non réparable',
    annulee: 'Annulée',
    reouverte_garantie: 'Rouverte sous garantie',
} as const;

export type TicketStatus = keyof typeof statusLabels;

/** Étapes du fil : reçu, qualifié, diagnostic, devis, intervention, prêt, remis. */
export const wireSteps = [
    'Reçu',
    'Qualifié',
    'Diagnostic',
    'Devis',
    'Intervention',
    'Prêt',
    'Remis',
];

const positions: Record<TicketStatus, number> = {
    recue: 0,
    qualifiee: 1,
    affectee: 1,
    reouverte_garantie: 1,
    diagnostic: 2,
    devis_en_attente: 3,
    devis_accepte: 3,
    devis_refuse: 3,
    en_intervention: 4,
    controle_qualite: 4,
    attente_pieces: 4,
    attente_client: 2,
    non_reparable: 4,
    prete: 5,
    livree: 6,
    cloturee: 6,
    annulee: 0,
};

export const wirePosition = (status: TicketStatus) => positions[status];

export const isBlocked = (status: TicketStatus) =>
    status === 'attente_pieces' || status === 'attente_client';
