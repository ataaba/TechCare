<?php

namespace App\Domains\Reporting\Http;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Identity\Enums\Role;
use App\Domains\Platform\Support\Quota;
use App\Domains\Reporting\Actions\AdvancedKpis;
use App\Domains\Reporting\Actions\Kpis;
use App\Domains\Reporting\Models\SatisfactionResponse;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Http\ClientSession;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReportingController extends Controller
{
    public function index(Request $request, Kpis $kpis, AdvancedKpis $advanced, Quota $quota): Response
    {
        $user = $request->user();
        abort_unless($user->hasRole([Role::Admin->value, Role::Operations->value]), 403);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'agency_id' => ['nullable', TenantRule::exists('agencies')],
            'technician_id' => ['nullable', TenantRule::exists('users')],
            'category_id' => ['nullable', TenantRule::exists('service_categories')],
        ]);

        // Un responsable des opérations ne voit que ses agences, toutes à défaut de choix.
        $admin = $user->hasRole(Role::Admin->value);
        $own = $admin ? null : $user->agencies()->pluck('agencies.id');
        abort_if($own !== null && isset($data['agency_id']) && ! $own->contains($data['agency_id']), 403);
        $agencies = isset($data['agency_id']) ? [$data['agency_id']] : $own?->all();

        // Les journées sont celles de l'entreprise.
        $timezone = Tenant::whereKey($user->tenant_id)->value('timezone');
        $from = Carbon::parse($data['from'] ?? now($timezone)->startOfMonth()->toDateString(), $timezone)->startOfDay();
        $to = Carbon::parse($data['to'] ?? now($timezone)->toDateString(), $timezone)->endOfDay();

        return Inertia::render('dashboard/kpis', [
            'filters' => [...$data, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'kpis' => $kpis->get($from->utc(), $to->utc(), [...$data, 'agency_ids' => $agencies]),
            // Coûts et marges : réservés à l'administrateur.
            'advanced' => $admin && $quota->allows('reporting') ? $advanced->get($from->utc(), $to->utc(), $agencies === null ? null : array_values($agencies)) : null,
            // Libellés des regroupements et choix des filtres.
            'agencies' => Agency::when($own !== null, fn ($q) => $q->whereIn('id', $own))->orderBy('name')->get(['id', 'name']),
            'categories' => ServiceCategory::orderBy('name')->get(['id', 'name']),
            'technicians' => User::forCurrentTenant()->role(Role::Technician->value)->orderBy('name')->get()->map->only(['id', 'name']),
        ]);
    }

    /** Une seule réponse, une fois le dossier clôturé. */
    public function survey(Request $request, Ticket $ticket): RedirectResponse
    {
        ClientSession::ensure($request, $ticket);

        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);

        DB::transaction(function () use ($ticket, $data): void {
            // Double envoi : le second attend le premier, puis est refusé proprement.
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== TicketStatus::Closed || SatisfactionResponse::where('ticket_id', $ticket->id)->exists()) {
                throw ValidationException::withMessages(['rating' => "Ce questionnaire n'est pas disponible."]);
            }

            SatisfactionResponse::create([...$data, 'ticket_id' => $ticket->id]);
        });

        return back();
    }
}
