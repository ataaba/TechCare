<?php

namespace App\Domains\Tickets\Enums;

/** INT-02. */
enum TicketStatus: string
{
    case Received = 'recue';
    case Qualified = 'qualifiee';
    case Assigned = 'affectee';
    case Diagnosis = 'diagnostic';
    case QuotePending = 'devis_en_attente';
    case QuoteAccepted = 'devis_accepte';
    case QuoteRefused = 'devis_refuse';
    case InProgress = 'en_intervention';
    case QualityCheck = 'controle_qualite';
    case Ready = 'prete';
    case Delivered = 'livree';
    case Closed = 'cloturee';
    case WaitingParts = 'attente_pieces';
    case WaitingCustomer = 'attente_client';
    case Unrepairable = 'non_reparable';
    case Cancelled = 'annulee';
    case Reopened = 'reouverte_garantie';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Received => [self::Qualified, self::Cancelled],
            self::Qualified => [self::Assigned, self::WaitingCustomer, self::Cancelled],
            self::Assigned => [self::Diagnosis, self::WaitingCustomer, self::Cancelled],
            self::Diagnosis => [self::QuotePending, self::InProgress, self::WaitingParts, self::WaitingCustomer, self::Unrepairable, self::Cancelled],
            self::QuotePending => [self::QuoteAccepted, self::QuoteRefused, self::WaitingCustomer, self::Cancelled],
            self::QuoteAccepted => [self::InProgress, self::WaitingParts, self::QuotePending, self::Cancelled],
            // InProgress : un avenant refusé ne supprime pas le devis déjà accepté.
            self::QuoteRefused => [self::QuotePending, self::InProgress, self::Ready, self::Cancelled],
            self::InProgress => [self::QualityCheck, self::QuotePending, self::WaitingParts, self::WaitingCustomer, self::Unrepairable],
            self::QualityCheck => [self::Ready, self::InProgress],
            self::Ready => [self::Delivered],
            self::Delivered => [self::Closed, self::Reopened],
            self::Closed => [self::Reopened],
            self::Unrepairable => [self::Ready, self::Closed],
            self::Reopened => [self::Qualified, self::Cancelled],
            self::Cancelled, self::WaitingParts, self::WaitingCustomer => [],
        };
    }

    public function isHold(): bool
    {
        return $this === self::WaitingParts || $this === self::WaitingCustomer;
    }

    public function requiresReason(): bool
    {
        return in_array($this, [self::Cancelled, self::Reopened, self::Unrepairable], true);
    }

    /** Statuts produits par une opération métier (qualifier, affecter, devis…), jamais choisis à la main. */
    public function isAutomatic(): bool
    {
        return in_array($this, [self::Qualified, self::Assigned, self::QuotePending, self::QuoteAccepted, self::QuoteRefused, self::QualityCheck, self::Ready, self::Delivered], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Reçue', self::Qualified => 'Qualifiée', self::Assigned => 'Affectée',
            self::Diagnosis => 'Diagnostic', self::QuotePending => 'Devis en attente',
            self::QuoteAccepted => 'Devis accepté', self::QuoteRefused => 'Devis refusé',
            self::InProgress => 'Intervention en cours', self::QualityCheck => 'Contrôle qualité',
            self::Ready => 'Prête', self::Delivered => 'Livrée', self::Closed => 'Clôturée',
            self::WaitingParts => 'En attente de pièces', self::WaitingCustomer => 'En attente du client',
            self::Unrepairable => 'Non réparable', self::Cancelled => 'Annulée',
            self::Reopened => 'Réouverte sous garantie',
        };
    }
}
