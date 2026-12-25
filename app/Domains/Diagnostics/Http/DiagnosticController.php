<?php

namespace App\Domains\Diagnostics\Http;

use App\Domains\Diagnostics\Actions\SaveDiagnostic;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DiagnosticController extends Controller
{
    public function save(Request $request, Ticket $ticket, SaveDiagnostic $save): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::WriteDiagnostics->value), 403);

        $text = ['nullable', 'string', 'max:5000'];
        $save->handle($ticket, $request->validate([
            'findings' => ['required', 'string', 'max:5000'],
            'tests' => $text, 'probable_cause' => $text, 'parts' => $text, 'labour' => $text, 'risks' => $text, 'report' => $text,
            'estimated_days' => ['nullable', 'integer', 'between:0,365'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]), $request->user());

        return back();
    }
}
