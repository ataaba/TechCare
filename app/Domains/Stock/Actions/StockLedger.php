<?php

namespace App\Domains\Stock\Actions;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Stock\Models\StockLevel;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockReservation;
use App\Domains\Stock\Models\StockUnit;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * STK-01 : seul endroit qui modifie les quantités. Chaque changement laisse un mouvement.
 * La ligne de stock est verrouillée : deux sorties simultanées passent l'une après l'autre.
 */
class StockLedger
{
    /**
     * @param  int  $delta  positif pour une entrée, négatif pour une sortie
     * @param  array{ticket_id?: ?string, supplier_id?: ?string, unit_cost?: ?int, serial?: ?string, reason?: ?string}  $details
     */
    public function move(StockLocation $location, CatalogItem $item, int $delta, string $kind, User $actor, array $details = []): StockMovement
    {
        return DB::transaction(function () use ($location, $item, $delta, $kind, $actor, $details): StockMovement {
            $this->ensureTracked($item);
            $level = $this->lock($location, $item);
            $ticketId = $details['ticket_id'] ?? null;
            $after = $level->quantity_milli + $delta;

            // Une sortie n'entame pas ce qui est réservé à d'autres dossiers.
            if ($delta < 0 && ! $this->allowsNegative($location)
                && $after < $this->reserved($location, $item, exceptTicket: $ticketId)) {
                $this->fail('Stock insuffisant.');
            }

            if ($item->getAttribute('serialized')) {
                $this->trackUnit($location, $item, $delta, $details['serial'] ?? null, $ticketId);
            }

            $level->update(['quantity_milli' => $after]);

            return StockMovement::create([
                ...$details, 'location_id' => $location->id, 'catalog_item_id' => $item->id,
                'user_id' => $actor->id, 'kind' => $kind, 'quantity_milli' => $delta,
            ]);
        });
    }

    /** Inventaire : on saisit ce qu'on a compté, l'écart est enregistré avec son motif. */
    public function count(StockLocation $location, CatalogItem $item, int $counted, string $reason, User $actor): ?StockMovement
    {
        return DB::transaction(function () use ($location, $item, $counted, $reason, $actor): ?StockMovement {
            if ($item->getAttribute('serialized')) {
                $this->fail('Pièce à numéro de série : corrigez par une entrée ou une sortie motivée.');
            }

            $this->ensureTracked($item);
            $delta = $counted - $this->lock($location, $item)->quantity_milli;

            if ($delta === 0) {
                return null;
            }

            // Le compte réel prime, même sur les réservations.
            $level = $this->lock($location, $item);
            $level->update(['quantity_milli' => $counted]);

            return StockMovement::create([
                'location_id' => $location->id, 'catalog_item_id' => $item->id, 'user_id' => $actor->id,
                'kind' => 'adjustment', 'quantity_milli' => $delta, 'reason' => $reason,
            ]);
        });
    }

    public function transfer(StockLocation $from, StockLocation $to, CatalogItem $item, int $quantity, User $actor, ?string $serial = null): void
    {
        DB::transaction(function () use ($from, $to, $item, $quantity, $actor, $serial): void {
            $this->move($from, $item, -$quantity, 'transfer_out', $actor, ['serial' => $serial]);
            $this->move($to, $item, $quantity, 'transfer_in', $actor, ['serial' => $serial]);
        });
    }

    public function reserve(Ticket $ticket, StockLocation $location, CatalogItem $item, int $quantity, User $actor): StockReservation
    {
        return DB::transaction(function () use ($ticket, $location, $item, $quantity, $actor): StockReservation {
            $this->ensureTracked($item);
            $level = $this->lock($location, $item);

            if ($quantity > $level->quantity_milli - $this->reserved($location, $item)) {
                $this->fail('Quantité disponible insuffisante.');
            }

            return StockReservation::create([
                'location_id' => $location->id, 'catalog_item_id' => $item->id, 'ticket_id' => $ticket->id,
                'user_id' => $actor->id, 'quantity_milli' => $quantity,
            ]);
        });
    }

    /** La pièce posée sort du stock ; la réservation du dossier diminue d'autant. */
    public function consume(Ticket $ticket, StockLocation $location, CatalogItem $item, int $quantity, User $actor, ?string $serial = null): void
    {
        DB::transaction(function () use ($ticket, $location, $item, $quantity, $actor, $serial): void {
            $this->move($location, $item, -$quantity, 'consumption', $actor, ['ticket_id' => $ticket->id, 'serial' => $serial]);
            $left = $quantity;

            foreach (StockReservation::where('ticket_id', $ticket->id)->where('location_id', $location->id)
                ->where('catalog_item_id', $item->id)->where('quantity_milli', '>', 0)->orderBy('id')->get() as $reservation) {
                $used = min($left, $reservation->quantity_milli);
                $reservation->update(['quantity_milli' => $reservation->quantity_milli - $used]);
                $left -= $used;
            }
        });
    }

    /** Dossier terminé : ce qui n'a pas servi redevient disponible. */
    public function release(string $ticketId): void
    {
        StockReservation::where('ticket_id', $ticketId)->where('quantity_milli', '>', 0)->get()
            ->each->update(['quantity_milli' => 0]);
    }

    public function reserved(StockLocation $location, CatalogItem $item, ?string $exceptTicket = null): int
    {
        return (int) StockReservation::where('location_id', $location->id)->where('catalog_item_id', $item->id)
            ->when($exceptTicket, fn ($q, $id) => $q->where('ticket_id', '!=', $id))
            ->sum('quantity_milli');
    }

    private function lock(StockLocation $location, CatalogItem $item): StockLevel
    {
        $keys = ['location_id' => $location->id, 'catalog_item_id' => $item->id];

        // Le premier mouvement crée la ligne ; deux premiers simultanés ne la dupliquent pas.
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["stock|{$location->id}|{$item->id}"]);
        $level = StockLevel::where($keys)->lockForUpdate()->first();

        return $level ?? StockLevel::create([...$keys, 'quantity_milli' => 0]);
    }

    private function trackUnit(StockLocation $location, CatalogItem $item, int $delta, ?string $serial, ?string $ticketId): void
    {
        if ($serial === null || abs($delta) !== 1000) {
            $this->fail('Cette pièce se gère à l’unité, avec son numéro de série.', 'serial');
        }

        $unit = StockUnit::where('catalog_item_id', $item->id)->where('serial', $serial)->first();

        if ($delta > 0) {
            if ($unit?->in_stock) {
                $this->fail('Ce numéro de série est déjà en stock.', 'serial');
            }

            $values = ['location_id' => $location->id, 'in_stock' => true, 'ticket_id' => null];
            $unit ? $unit->update($values) : StockUnit::create([...$values, 'catalog_item_id' => $item->id, 'serial' => $serial]);

            return;
        }

        if (! $unit?->in_stock || $unit->location_id !== $location->id) {
            $this->fail('Ce numéro de série n’est pas en stock à cet emplacement.', 'serial');
        }

        $unit->update(['in_stock' => false, 'ticket_id' => $ticketId]);
    }

    /** « Autorisation explicite » : réglage de l'entreprise, désactivé par défaut. */
    private function allowsNegative(StockLocation $location): bool
    {
        return (bool) Tenant::whereKey($location->getAttribute('tenant_id'))->firstOrFail()->setting('stock.allow_negative', false);
    }

    private function ensureTracked(CatalogItem $item): void
    {
        if (! $item->getAttribute('stock_tracked')) {
            $this->fail('Cet article n’est pas suivi en stock.', 'catalog_item_id');
        }
    }

    private function fail(string $message, string $field = 'quantity_milli'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
