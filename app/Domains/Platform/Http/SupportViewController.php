<?php

namespace App\Domains\Platform\Http;

use App\Domains\Api\Http\TicketData;
use App\Domains\Platform\Models\SupportGrant;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Domains\Tickets\Models\NotificationLog;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lecture seule, sous autorisation en cours ; chaque consultation est tracée chez l'entreprise. */
class SupportViewController extends Controller
{
    public function __construct(private TenantContext $context) {}

    public function tickets(Request $request, Tenant $company): JsonResponse
    {
        return $this->view($request, $company, fn () => Ticket::latest('id')->limit(100)->get()->map(TicketData::of(...)));
    }

    public function ticket(Request $request, Tenant $company, string $ticketId): JsonResponse
    {
        return $this->view($request, $company, function () use ($ticketId) {
            $ticket = Ticket::whereKey($ticketId)->firstOrFail();

            return [
                ...TicketData::of($ticket),
                'history' => $ticket->statusEvents()->get(['from_status', 'to_status', 'created_at']),
                'notifications' => NotificationLog::where('ticket_id', $ticket->id)->get(['event', 'channel', 'status', 'created_at']),
            ];
        });
    }

    public function users(Request $request, Tenant $company): JsonResponse
    {
        return $this->view($request, $company, fn () => User::forCurrentTenant()->with('roles:id,name')->orderBy('name')->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_active' => $u->is_active, 'roles' => $u->roles->pluck('name')]));
    }

    /** @param  Closure(): mixed  $callback */
    private function view(Request $request, Tenant $company, Closure $callback): JsonResponse
    {
        return $this->context->run($company->id, function () use ($request, $callback): JsonResponse {
            $grant = SupportGrant::query()->active()->latest('id')->first();
            abort_if($grant === null, 403, 'Aucune autorisation de support en cours.');
            activity('support')->causedBy($request->user())->performedOn($grant)->withProperties(['path' => $request->path()])->log('support_access');

            return response()->json(['data' => $callback()]);
        });
    }
}
