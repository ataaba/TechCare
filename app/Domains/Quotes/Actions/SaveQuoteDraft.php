<?php

namespace App\Domains\Quotes\Actions;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** FIN-01 : un brouillon se modifie ; une version envoyée est figée et donne une nouvelle version. */
class SaveQuoteDraft
{
    private const OPEN = [
        TicketStatus::Diagnosis, TicketStatus::QuotePending, TicketStatus::QuoteRefused,
        TicketStatus::QuoteAccepted, TicketStatus::InProgress,
    ];

    public function __construct(private NumberGenerator $numbers) {}

    public static function accepts(Ticket $ticket): bool
    {
        return in_array($ticket->status, self::OPEN, true) || $ticket->isWaitingOnQuote();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array{delay_days?: int|null, conditions?: string|null}  $terms
     */
    public function handle(Ticket $ticket, array $lines, array $terms, User $actor): QuoteVersion
    {
        return DB::transaction(function () use ($ticket, $lines, $terms, $actor): QuoteVersion {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! self::accepts($locked)) {
                throw ValidationException::withMessages(['ticket' => 'Un devis ne peut pas être préparé à cette étape.']);
            }

            $quote = Quote::where('ticket_id', $ticket->id)->first()
                ?? Quote::create(['ticket_id' => $ticket->id, 'reference' => $this->numbers->next('quote')]);

            $version = $quote->versions()->reorder()->orderByDesc('number')->first();

            if ($version === null || $version->status !== 'draft') {
                $version = QuoteVersion::create(['quote_id' => $quote->id, 'number' => ($version->number ?? 0) + 1, 'status' => 'draft']);
            }

            $version->lines()->delete();
            $totals = ['subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0];

            foreach ($lines as $line) {
                $line = $this->resolve($line, $actor);
                $amounts = Money::line($line['quantity_milli'], $line['unit_price'], $line['discount_bps'], $line['tax_rate_bps']);
                $version->lines()->create([...$line, 'net' => $amounts['net'], 'tax' => $amounts['tax']]);

                $totals['subtotal'] += $amounts['net'];
                $totals['discount_total'] += $amounts['discount'];
                $totals['tax_total'] += $amounts['tax'];
            }

            $tenant = Tenant::findOrFail($ticket->tenant_id);
            $version->update([
                ...$totals,
                'total' => $totals['subtotal'] + $totals['tax_total'],
                'valid_until' => now($tenant->timezone)->addDays((int) $tenant->setting('quote_validity_days', 30))->toDateString(),
                'delay_days' => $terms['delay_days'] ?? null,
                // Absentes : le modèle de l'entreprise ; vides : volontairement aucune.
                'conditions' => array_key_exists('conditions', $terms) ? $terms['conditions'] : $tenant->setting('documents.quote_terms'),
            ]);

            return $version;
        });
    }

    /**
     * La taxe vient du paramétrage, jamais du navigateur ; baisser un prix du catalogue est une remise.
     *
     * @param  array<string, mixed>  $line
     * @return array{catalog_item_id: string|null, description: string, quantity_milli: int, unit_price: int, discount_bps: int, tax_rate_bps: int}
     */
    private function resolve(array $line, User $actor): array
    {
        $item = isset($line['catalog_item_id']) ? CatalogItem::findOrFail((string) $line['catalog_item_id']) : null;
        $taxId = $item->tax_id ?? ($line['tax_id'] ?? null);
        $tax = $taxId !== null ? Tax::findOrFail((string) $taxId) : Tax::where('is_default', true)->where('is_active', true)->first();

        $price = (int) ($line['unit_price'] ?? $item?->unit_price);
        $discount = (int) ($line['discount_bps'] ?? 0);

        if (($discount > 0 || ($item && $price < $item->unit_price)) && ! $actor->can(Permission::DiscountQuotes->value)) {
            throw new AuthorizationException('Vous ne pouvez pas accorder de remise.');
        }

        return [
            'catalog_item_id' => $item?->id,
            'description' => (string) ($line['description'] ?? $item?->name),
            'quantity_milli' => (int) $line['quantity_milli'],
            'unit_price' => $price,
            'discount_bps' => $discount,
            'tax_rate_bps' => $tax->rate_bps ?? 0,
        ];
    }
}
