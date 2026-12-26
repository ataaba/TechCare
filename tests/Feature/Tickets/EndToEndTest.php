<?php

namespace Tests\Feature\Tickets;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Identity\Enums\Role;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Reporting\Models\SatisfactionResponse;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** REC-02 : de la demande publique à la clôture, uniquement par les routes. */
class EndToEndTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private string $id;

    private function current(): Ticket
    {
        return $this->inTenant(fn () => Ticket::findOrFail($this->id));
    }

    private function step(User $user, string $method, string $path, array $data = []): void
    {
        $this->actingAs($user)->{$method}("/tickets/{$this->id}{$path}", $data)->assertSessionHasNoErrors()->assertRedirect();
    }

    private function move(User $user, TicketStatus $to): void
    {
        $this->step($user, 'post', '/transition', ['status' => $to->value, 'version' => $this->current()->version]);
    }

    private function asClient(): void
    {
        auth()->logout();
        $this->get(URL::temporarySignedRoute('client.access', now()->addHour(), ['tenant' => 'ataaba', 'ticket' => $this->id]));
    }

    private function assertOpen(User $user, bool $diagnostic, bool $quote): void
    {
        $this->actingAs($user)->get("/tickets/{$this->id}")->assertInertia(fn (Assert $page) => $page
            ->where('diagnosticOpen', $diagnostic)->where('quoteOpen', $quote));
    }

    private function assertCanInvoice(User $user, bool $expected): void
    {
        $this->actingAs($user)->get("/tickets/{$this->id}/billing")->assertInertia(fn (Assert $page) => $page->where('canInvoice', $expected));
    }

    public function test_a_ticket_goes_all_the_way(): void
    {
        $this->setUpTickets();
        Storage::fake('local');
        Notification::fake();
        $ops = $this->member(Role::Operations);
        $desk = $this->member(Role::Assistant);
        $tech = $this->member(Role::Technician);
        $cashier = $this->member(Role::Cashier);

        $this->post('/ataaba/demande', $this->requestData())->assertSessionHasNoErrors();
        $this->id = $this->inTenant(fn () => Ticket::sole()->id);

        $this->step($desk, 'post', '/reception', ['condition' => 'Bon', 'signature' => $this->signature()]);
        $this->step($ops, 'post', '/qualify', [
            'priority' => 'normale', 'category_id' => $this->category->id, 'agency_id' => $this->agency->id,
            'service_mode' => 'atelier', 'version' => 1,
        ]);
        $this->step($ops, 'post', '/assign', ['technician_id' => $tech->id, 'version' => 2]);
        // Les écrans ne proposent que ce que le serveur acceptera.
        $this->assertOpen($ops, diagnostic: false, quote: false);
        $this->move($tech, TicketStatus::Diagnosis);
        $this->assertOpen($ops, diagnostic: true, quote: true);
        $this->step($tech, 'put', '/diagnostic', ['findings' => 'Dalle cassée', 'fee' => 2000]);
        $this->step($desk, 'put', '/quote', ['lines' => [['description' => 'Dalle', 'quantity_milli' => 1000, 'unit_price' => 30000]]]);

        $version = $this->inTenant(fn () => QuoteVersion::sole()->id);
        $this->actingAs($desk)->post("/quotes/versions/{$version}/send")->assertSessionHasNoErrors();

        $this->asClient();
        $this->post("/ataaba/suivi/dossiers/{$this->id}/devis/{$version}", ['accept' => true])->assertSessionHasNoErrors();

        $this->move($tech, TicketStatus::InProgress);
        $this->step($tech, 'post', '/work/time', ['minutes' => 60, 'spent_on' => now()->toDateString()]);
        $this->step($tech, 'post', '/work/complete', ['report' => 'Dalle remplacée']);
        $this->step($ops, 'post', '/quality', ['passed' => true]);

        $this->assertCanInvoice($cashier, true);
        $this->step($cashier, 'post', '/invoices');
        $this->assertCanInvoice($cashier, false);
        $this->step($cashier, 'post', '/payments', [
            'amount' => 30000, 'method' => 'orange_money', 'external_reference' => 'OM-77', 'idempotency_key' => (string) Str::uuid(),
        ]);
        $this->step($desk, 'post', '/handover', ['recipient_name' => 'Fatou', 'signature' => $this->signature()]);
        $this->move($desk, TicketStatus::Closed);

        $this->asClient();
        $this->post("/ataaba/suivi/dossiers/{$this->id}/avis", ['rating' => 5])->assertSessionHasNoErrors();

        $this->assertSame(TicketStatus::Closed, $this->current()->status);
        $this->inTenant(function () {
            $this->assertSame(0, app(Balance::class)->of($this->id)['due']);
            $this->assertSame(30000, Invoice::sole()->total);
            $this->assertSame(1, SatisfactionResponse::count());
        });
    }
}
