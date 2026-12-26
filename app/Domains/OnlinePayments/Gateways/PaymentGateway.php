<?php

namespace App\Domains\OnlinePayments\Gateways;

use App\Domains\OnlinePayments\Models\OnlinePayment;
use Illuminate\Http\Request;

/** Agrégateur de paiement. Une implémentation par prestataire agréé. */
interface PaymentGateway
{
    public function name(): string;

    /**
     * Ouvre un paiement chez le prestataire.
     *
     * @return array{reference: string, url: string}
     */
    public function checkout(int $amount, string $label, string $returnUrl): array;

    /** La notification vient-elle bien du prestataire ? Renvoie la référence concernée. */
    public function referenceFromWebhook(Request $request): ?string;

    /**
     * État demandé au serveur du prestataire : la notification seule ne prouve rien.
     *
     * @return array{status: 'paid'|'pending'|'failed', amount: int}
     */
    public function verify(OnlinePayment $payment): array;
}
