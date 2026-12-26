<?php

namespace App\Domains\OnlinePayments\Gateways;

use App\Domains\OnlinePayments\Models\OnlinePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Prestataire simulé, pour le développement et les tests. Refusé en production. */
class FakePaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    /** @return array{reference: string, url: string} */
    public function checkout(int $amount, string $label, string $returnUrl): array
    {
        $reference = 'SIM-'.Str::ulid();

        return ['reference' => $reference, 'url' => $returnUrl.'?simulation='.$reference];
    }

    public function referenceFromWebhook(Request $request): ?string
    {
        $expected = hash_hmac('sha256', $request->getContent(), (string) config('techcare.payments.secret'));

        return hash_equals($expected, (string) $request->header('X-Signature'))
            ? (string) $request->input('reference') : null;
    }

    /** @return array{status: 'paid'|'pending'|'failed', amount: int} */
    public function verify(OnlinePayment $payment): array
    {
        return Cache::get('fake-payment:'.$payment->provider_reference, ['status' => 'pending', 'amount' => 0]);
    }
}
