<?php

namespace App\Domains\OnlinePayments\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** API DexPay : ouvrir une page de paiement, relire son état, vérifier une notification. */
class DexPay
{
    public function configured(): bool
    {
        return filled(config('techcare.dexpay.public_key')) && filled(config('techcare.dexpay.secret_key'));
    }

    /**
     * Les frais restent à la charge du vendeur.
     *
     * @return string Adresse de la page de paiement.
     */
    public function createSession(string $reference, string $label, int $amount, string $returnUrl, string $webhookUrl, string $expiresAt): string
    {
        $url = $this->client()->post('checkout-sessions', [
            'reference' => $reference,
            'item_name' => $label,
            'amount' => $amount,
            'currency' => 'XOF',
            'success_url' => $returnUrl,
            'failure_url' => $returnUrl,
            'webhook_url' => $webhookUrl,
            'expires_at' => $expiresAt,
            'is_one_shot_payment' => true,
            'client_support_fee' => false,
        ])->throw()->json('data.payment_url');

        throw_unless(is_string($url) && str_starts_with($url, 'https://'), RuntimeException::class, 'DexPay n’a pas renvoyé de page de paiement.');

        return $url;
    }

    /** @return array{status: 'paid'|'pending'|'failed', amount: int|null} */
    public function session(string $reference): array
    {
        $body = (array) $this->client()->get('checkout-sessions/'.rawurlencode($reference))->throw()->json();
        // La documentation montre la réponse tantôt à plat, tantôt sous « data ».
        $session = is_array($body['data'] ?? null) ? $body['data'] : $body;
        $amount = $session['amount'] ?? null;

        return [
            'status' => match ($session['status'] ?? null) {
                'completed' => 'paid',
                'failed', 'cancelled' => 'failed',
                default => 'pending',
            },
            'amount' => is_numeric($amount) && (float) $amount === floor((float) $amount) ? (int) $amount : null,
        ];
    }

    /** Signature HMAC-SHA256 du corps brut, avec la clé secrète. */
    public function signedByProvider(Request $request): bool
    {
        $secret = (string) config('techcare.dexpay.secret_key');

        return $secret !== '' && hash_equals(
            hash_hmac('sha256', $request->getContent(), $secret),
            (string) $request->header('X-Webhook-Signature'),
        );
    }

    private function client(): PendingRequest
    {
        $key = (string) config('techcare.dexpay.public_key');
        $base = config('techcare.dexpay.base_url') ?: (str_starts_with($key, 'pk_test_')
            ? 'https://api-sandbox.dexpay.africa/api/v1'
            : 'https://api.dexpay.africa/api/v1');

        return Http::baseUrl($base)->withHeaders(['x-api-key' => $key])->acceptJson()->asJson()->timeout(15);
    }
}
