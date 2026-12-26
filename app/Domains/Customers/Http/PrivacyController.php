<?php

namespace App\Domains\Customers\Http;

use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Customers\Actions\AnonymizeCustomer;
use App\Domains\Customers\Models\Customer;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** SEC-03 : droits d'accès et d'effacement d'un client, exercés par l'administrateur. */
class PrivacyController extends Controller
{
    public function export(Customer $customer): StreamedResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $tickets = Ticket::where('customer_id', $customer->id)->with('messages')->orderBy('id')->get();
        $data = [
            'client' => $customer->load(['contacts', 'equipments'])->toArray(),
            'dossiers' => $tickets->map(fn (Ticket $t) => [
                ...$t->only(['reference', 'status', 'contact_name', 'contact_phone', 'contact_email', 'address', 'description', 'consented_at', 'created_at']),
                // Les notes internes sont celles de l'équipe, pas des données fournies par le client.
                'messages' => $t->messages->where('is_internal', false)->map->only(['body', 'created_at'])->values(),
            ]),
            'factures' => Invoice::whereIn('ticket_id', $tickets->modelKeys())->get()->toArray(),
            'encaissements' => Payment::whereIn('ticket_id', $tickets->modelKeys())->get(['amount', 'method', 'created_at'])->toArray(),
        ];
        activity('privacy')->performedOn($customer)->log('customer_data_exported');

        return response()->streamDownload(function () use ($data): void {
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }, "client-{$customer->id}.json", ['Content-Type' => 'application/json']);
    }

    public function anonymize(Customer $customer, AnonymizeCustomer $anonymize): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $anonymize->handle($customer);

        return back();
    }
}
