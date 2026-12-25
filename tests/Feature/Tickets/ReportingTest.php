<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Reporting\Actions\Kpis;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    public function test_survey_and_indicators(): void
    {
        $this->setUpTickets();
        $done = $this->ticket();
        $this->ticket(['phone' => '78 111 11 11']);
        $cancelled = $this->ticket(['phone' => '76 222 22 22']);
        $url = "/ataaba/suivi/dossiers/{$done->id}/avis";

        $this->get(URL::temporarySignedRoute('client.access', now()->addHour(), ['tenant' => 'ataaba', 'ticket' => $done->id]));
        $this->post($url, ['rating' => 4])->assertSessionHasErrors('rating');

        $this->inTenant(function () use ($done, $cancelled) {
            Ticket::findOrFail($done->id)->forceFill(['status' => TicketStatus::Closed, 'created_at' => now()->subHours(10), 'completed_at' => now()])->save();
            Ticket::findOrFail($done->id)->statusEvents()->create(['to_status' => TicketStatus::Ready->value]);
            Ticket::findOrFail($cancelled->id)->statusEvents()->create(['to_status' => TicketStatus::Ready->value]);
            Ticket::findOrFail($cancelled->id)->forceFill(['status' => TicketStatus::Cancelled])->save();
        });
        $this->post($url, ['rating' => 6])->assertSessionHasErrors('rating');
        $this->post($url, ['rating' => 4])->assertSessionHasNoErrors();
        $this->post($url, ['rating' => 5])->assertSessionHasErrors('rating');

        $kpis = $this->inTenant(fn () => app(Kpis::class)->get(now()->subDay(), now()->addMinute()));
        $this->assertSame(3, (int) $kpis['requests_by_channel']['web']);
        $this->assertSame(1, $kpis['completed']);
        $this->assertEquals(10.0, $kpis['median_hours']);
        $this->assertEquals(4.0, $kpis['satisfaction']['average']);
        $this->assertNull($kpis['quote_conversion']);
        $this->assertSame(0, $kpis['unpaid']);

        $this->actingAs($this->member(Role::Cashier))->get('/reports')->assertForbidden();
        $this->actingAs($this->member(Role::Operations))->get('/reports')->assertOk();
    }
}
