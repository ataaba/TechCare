<?php

namespace App\Domains\Billing\Actions;

use App\Domains\Billing\Models\Invoice;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** FIN-02. Les lignes viennent du devis accepté ; sans devis, seuls des frais saisis sont facturables. */
class IssueInvoice
{
    private const BILLABLE = [
        TicketStatus::Ready, TicketStatus::Delivered, TicketStatus::Closed,
        TicketStatus::Unrepairable, TicketStatus::QuoteRefused, TicketStatus::Cancelled,
    ];

    /** Sans réparation, le devis accepté n'est plus dû en entier : on saisit ce qui l'est. */
    private const WITHOUT_QUOTE = [TicketStatus::Unrepairable, TicketStatus::QuoteRefused, TicketStatus::Cancelled];

    public function __construct(private NumberGenerator $numbers, private Balance $balance) {}

    public static function accepts(Ticket $ticket): bool
    {
        return in_array($ticket->status, self::BILLABLE, true);
    }

    /** @param  list<array{description: string, quantity_milli: int, unit_price: int}>  $manualLines */
    public function handle(Ticket $ticket, User $actor, array $manualLines = []): Invoice
    {
        return DB::transaction(function () use ($ticket, $actor, $manualLines): Invoice {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! self::accepts($locked)) {
                $this->fail("Ce dossier n'est pas encore facturable.");
            }

            $balance = $this->balance->of($locked->id);

            if ($balance['invoiced'] - $balance['credited'] > 0) {
                $this->fail('Ce dossier a déjà une facture : faites un avoir avant de la refaire.');
            }

            // Un appareil non réparable restitué repasse à « prête » : le devis n'est pas dû pour autant.
            $unrepaired = in_array($locked->status, self::WITHOUT_QUOTE, true)
                || $locked->statusEvents()->where('to_status', TicketStatus::Unrepairable->value)->exists();

            $quoted = $unrepaired ? null
                : Quote::where('ticket_id', $locked->id)->first()?->versions()->where('status', 'accepted')->first();

            if ($quoted !== null && $manualLines !== []) {
                $this->fail('La facture reprend le devis accepté : faites un avenant pour changer le montant.');
            }

            $taxRate = Tax::where('is_default', true)->where('is_active', true)->first()->rate_bps ?? 0;

            $lines = $quoted !== null
                ? $quoted->lines->map->only(['description', 'quantity_milli', 'unit_price', 'discount_bps', 'tax_rate_bps', 'net', 'tax'])->all()
                : array_map(function (array $line) use ($taxRate): array {
                    $amounts = Money::line($line['quantity_milli'], $line['unit_price'], 0, $taxRate);

                    return [...$line, 'discount_bps' => 0, 'tax_rate_bps' => $taxRate, 'net' => $amounts['net'], 'tax' => $amounts['tax']];
                }, $manualLines);

            $subtotal = array_sum(array_column($lines, 'net'));
            $tax = array_sum(array_column($lines, 'tax'));

            if ($subtotal + $tax <= 0) {
                $this->fail('Une facture vide ou nulle ne peut pas être émise.');
            }

            $tenant = Tenant::findOrFail($locked->tenant_id);

            $invoice = Invoice::create([
                'issuer' => [...$tenant->issuer(), 'footer' => $tenant->setting('documents.invoice_footer')],
                'reference' => $this->numbers->next('invoice'),
                'ticket_id' => $locked->id,
                'issued_by_id' => $actor->id,
                // Figé : la fiche client peut changer, pas la facture.
                'customer' => ['name' => $locked->contact_name, 'phone' => $locked->contact_phone, 'email' => $locked->contact_email],
                'subtotal' => $subtotal, 'tax_total' => $tax, 'total' => $subtotal + $tax,
            ]);

            foreach ($lines as $line) {
                $invoice->lines()->create($line);
            }

            return $invoice;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['invoice' => $message]);
    }
}
