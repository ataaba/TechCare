<?php

namespace App\Domains\Platform\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\OnlinePayments\Gateways\DexPay;
use App\Domains\Platform\Actions\ConfirmSaasCheckout;
use App\Domains\Platform\Actions\StartSaasCheckout;
use App\Domains\Platform\Models\SaasCheckout;
use App\Domains\Platform\Models\SaasInvoice;
use App\Domains\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Paiement en ligne de l'abonnement. Le montant vient toujours de la facture. */
class SubscriptionPaymentController extends Controller
{
    public function start(Request $request, SaasInvoice $saasInvoice, StartSaasCheckout $start, DexPay $dexpay): Response
    {
        $tenant = $this->authorizeFor($request, $saasInvoice);
        abort_unless($dexpay->configured(), 404);
        abort_unless($saasInvoice->status === 'due', 409, 'Cette facture n’est plus à régler.');

        try {
            $url = $start->handle($saasInvoice, $tenant->name);
        } catch (RequestException|ConnectionException|RuntimeException $e) {
            report($e);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Le paiement en ligne est indisponible. Réessayez dans un instant.']);

            return back();
        }

        return $url === null ? to_route('subscription.show') : Inertia::location($url);
    }

    /**
     * Retour depuis DexPay : l'adresse ne prouve rien, l'état est redemandé. La session peut manquer
     * (expirée, ou autre nom d'hôte en développement) : la page d'abonnement, elle, exige la connexion.
     */
    public function returned(string $reference, ConfirmSaasCheckout $confirm): RedirectResponse
    {
        $checkout = SaasCheckout::where('reference', $reference)->firstOrFail();

        try {
            $confirm->handle($checkout);
        } catch (RequestException|ConnectionException $e) {
            report($e);
        }

        return redirect()->away(rtrim((string) config('app.url'), '/').'/subscription?retour='.rawurlencode($reference));
    }

    /** Notification DexPay : signature vérifiée, puis état confirmé auprès de DexPay. */
    public function webhook(Request $request, DexPay $dexpay, ConfirmSaasCheckout $confirm): JsonResponse
    {
        abort_unless($dexpay->signedByProvider($request), 401);
        $checkout = SaasCheckout::where('reference', (string) $request->input('reference'))->first();

        // Référence inconnue : rien à faire, et inutile que DexPay recommence.
        if ($checkout !== null) {
            $confirm->handle($checkout);
        }

        return response()->json(['received' => true]);
    }

    private function authorizeFor(Request $request, SaasInvoice $invoice): Tenant
    {
        Gate::authorize(Permission::ManageSettings->value);
        abort_unless($invoice->tenant_id === $request->user()->tenant_id, 404);

        return Tenant::whereKey($invoice->tenant_id)->firstOrFail();
    }
}
