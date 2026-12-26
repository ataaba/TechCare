<?php

namespace App\Domains\Warranty\Actions;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Warranty\Models\Warranty;

/** SAV-01 : la garantie part de la restitution, une ligne par prestation ou pièce. */
class IssueWarranties
{
    public function handle(Ticket $ticket): void
    {
        // Après une reprise sous garantie, les dates d'origine restent.
        if (Warranty::where('ticket_id', $ticket->id)->exists()
            // Restitué sans réparation : rien à garantir.
            || $ticket->statusEvents()->where('to_status', TicketStatus::Unrepairable->value)->exists()) {
            return;
        }

        $tenant = Tenant::whereKey($ticket->tenant_id)->firstOrFail();
        $default = (int) $tenant->setting('warranty_days', 0);
        $version = Quote::where('ticket_id', $ticket->id)->first()?->versions()->where('status', 'accepted')->with('lines')->first();

        if ($version === null) {
            // Devis refusé : aucun travail. Sans devis (autorisé par un responsable) : durée de l'entreprise.
            if (! $ticket->statusEvents()->where('to_status', TicketStatus::QuoteRefused->value)->exists()) {
                $this->create($ticket, $tenant, 'Intervention', $default);
            }

            return;
        }

        $items = CatalogItem::whereIn('id', $version->lines->pluck('catalog_item_id')->filter())->get()->keyBy('id');

        foreach ($version->lines as $line) {
            $itemId = $line->getAttribute('catalog_item_id');
            $days = $itemId !== null ? ($items->get($itemId)?->getAttribute('warranty_days') ?? $default) : $default;
            $this->create($ticket, $tenant, (string) $line->getAttribute('description'), (int) $days, $itemId);
        }
    }

    private function create(Ticket $ticket, Tenant $tenant, string $label, int $days, ?string $itemId = null): void
    {
        if ($days <= 0) {
            return;
        }

        $start = now($tenant->timezone)->startOfDay();

        Warranty::create([
            'ticket_id' => $ticket->id, 'catalog_item_id' => $itemId, 'label' => $label,
            'starts_on' => $start->toDateString(), 'ends_on' => $start->addDays($days)->toDateString(),
        ]);
    }
}
