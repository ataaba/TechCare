<?php

namespace App\Domains\Api\Http;

use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Actions\AssignTicket;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    /** Dossiers visibles par la personne connectée, du plus récent au plus ancien. */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = Ticket::visibleTo($request->user())
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->latest('id')
            ->paginate((int) ($filters['per_page'] ?? 30))
            ->withQueryString();

        return response()->json([
            'data' => collect($page->items())->map(TicketData::of(...)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);

        return response()->json(['data' => TicketData::of($ticket)]);
    }

    public function assign(Request $request, Ticket $ticket, AssignTicket $assign): JsonResponse
    {
        Gate::authorize('assign', $ticket);
        $data = $request->validate(['technician_id' => ['required', TenantRule::exists('users')], 'version' => ['required', 'integer']]);

        $assign->handle($ticket, User::forCurrentTenant()->whereKey($data['technician_id'])->firstOrFail(), $request->user(), (int) $data['version']);

        return response()->json(['data' => TicketData::of($ticket->refresh())]);
    }

    public function transition(Request $request, Ticket $ticket, TransitionTicket $transition): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'version' => ['required', 'integer'],
        ]);
        $to = TicketStatus::from($data['status']);

        Gate::authorize('transition', [$ticket, $to]);
        $transition->handle($ticket, $to, $request->user(), $data['reason'] ?? null, (int) $data['version']);

        return response()->json(['data' => TicketData::of($ticket->refresh())]);
    }
}
