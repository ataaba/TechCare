<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Quotes\Actions\DecideQuote;
use App\Domains\Quotes\Actions\SaveQuoteDraft;
use App\Domains\Quotes\Actions\SendQuote;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Support\Signature;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Http\ClientSession;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class QuoteController extends Controller
{
    public function save(Request $request, Ticket $ticket, SaveQuoteDraft $save): RedirectResponse
    {
        $this->authorizeQuoting($request, $ticket);

        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.catalog_item_id' => ['nullable', TenantRule::exists('catalog_items')->where('is_active', true)],
            'lines.*.tax_id' => ['nullable', TenantRule::exists('taxes')->where('is_active', true)],
            'lines.*.description' => ['required_without:lines.*.catalog_item_id', 'nullable', 'string', 'max:255'],
            'lines.*.unit_price' => ['required_without:lines.*.catalog_item_id', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'lines.*.quantity_milli' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.discount_bps' => ['nullable', 'integer', 'between:0,10000'],
            'delay_days' => ['nullable', 'integer', 'between:0,365'],
            'conditions' => ['nullable', 'string', 'max:2000'],
        ]);

        $lines = array_values(array_map(fn (array $line) => array_filter($line, fn ($v) => $v !== null), $data['lines']));
        $terms = ['delay_days' => $data['delay_days'] ?? null];

        if ($request->has('conditions')) {
            $terms['conditions'] = $data['conditions'] ?? null;
        }

        $save->handle($ticket, $lines, $terms, $request->user());

        return back();
    }

    public function send(Request $request, QuoteVersion $version, SendQuote $send): RedirectResponse
    {
        $this->authorizeQuoting($request, $this->ticketOf($version));
        $send->handle($version, $request->user());

        return back();
    }

    /** À l'accueil : la signature du client est obligatoire pour accepter. */
    public function decide(Request $request, QuoteVersion $version, DecideQuote $decide): RedirectResponse
    {
        $this->authorizeQuoting($request, $this->ticketOf($version));

        $request->validate(['accept' => ['required', 'boolean'], 'signature' => ['required_if_accepted:accept', 'nullable', 'string']]);
        $decide->handle($version, $request->boolean('accept'), $request->user(), $request->input('signature'));

        return back();
    }

    public function decideAsClient(Request $request, Ticket $ticket, QuoteVersion $version, DecideQuote $decide): RedirectResponse
    {
        ClientSession::ensure($request, $ticket);
        abort_unless($this->ticketOf($version)->is($ticket), 404);

        $request->validate(['accept' => ['required', 'boolean']]);
        $decide->handle($version, $request->boolean('accept'));

        return back();
    }

    public function pdf(QuoteVersion $version): Response
    {
        $ticket = $this->ticketOf($version);
        Gate::authorize('view', $ticket);

        return $this->render($version, $ticket);
    }

    public function pdfForClient(Request $request, Ticket $ticket, QuoteVersion $version): Response
    {
        ClientSession::ensure($request, $ticket);
        abort_unless($this->ticketOf($version)->is($ticket) && $version->status !== 'draft', 404);

        return $this->render($version, $ticket);
    }

    private function render(QuoteVersion $version, Ticket $ticket): Response
    {
        $quote = Quote::findOrFail($version->quote_id);
        $tenant = Tenant::findOrFail($ticket->tenant_id);

        return Pdf::loadView('pdf.document', [
            'issuer' => $tenant->issuer(),
            'logo' => $tenant->logoDataUri(),
            'title' => "Devis {$quote->reference} — version {$version->number}".($version->status === 'draft' ? ' (brouillon)' : ''),
            'ticket' => $ticket,
            'lines' => $version->lines,
            'subtotal' => $version->subtotal, 'tax' => $version->tax_total, 'total' => $version->total,
            'notes' => array_filter([
                $version->valid_until ? 'Valable jusqu’au '.$version->valid_until->format('d/m/Y') : null,
                $version->getAttribute('delay_days') !== null ? 'Délai estimé : '.$version->getAttribute('delay_days').' jour(s)' : null,
                $version->getAttribute('conditions'),
                // Preuve de la réponse reportée sur le document.
                in_array($version->status, ['accepted', 'refused'], true)
                    ? ($version->status === 'accepted' ? 'Accepté' : 'Refusé').' le '.$tenant->localTime($version->getAttribute('decided_at'))
                        .($version->getAttribute('decided_via') === 'client' ? ' depuis le suivi en ligne' : ' à l’accueil')
                    : null,
            ]),
            'signature' => $version->getAttribute('signature_path') ? Signature::dataUri($version->getAttribute('signature_path')) : null,
        ])->stream("{$quote->reference}-v{$version->number}.pdf");
    }

    private function ticketOf(QuoteVersion $version): Ticket
    {
        return Ticket::findOrFail(Quote::findOrFail($version->quote_id)->ticket_id);
    }

    private function authorizeQuoting(Request $request, Ticket $ticket): void
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::CreateQuotes->value), 403);
    }
}
