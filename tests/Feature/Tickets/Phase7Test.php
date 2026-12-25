<?php

namespace Tests\Feature\Tickets;

use App\Domains\Identity\Enums\Role;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\WorkOrders\Models\ChecklistItem;
use App\Domains\WorkOrders\Models\Consumable;
use App\Domains\WorkOrders\Models\TimeEntry;
use App\Domains\WorkOrders\Models\WorkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** Phase 7 : checklist visible, corrections, signature de fin, compte rendu et réouverture. */
class Phase7Test extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    private User $admin;

    private User $tech;

    private Ticket $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTickets();
        Storage::fake('local');
        Notification::fake();
        $this->admin = $this->member(Role::Admin);
        $this->tech = $this->member(Role::Technician);
        $this->tenant->update(['settings' => ['checklists' => [$this->category->id => ['Tester']]]]);
        $this->file = $this->ticket();
        $this->inTenant(fn () => Ticket::findOrFail($this->file->id)
            ->forceFill(['status' => TicketStatus::Diagnosis, 'technician_id' => $this->tech->id])->save());
    }

    private function move(TicketStatus $to, ?string $reason = null)
    {
        $version = $this->inTenant(fn () => Ticket::findOrFail($this->file->id)->version);

        return $this->actingAs($this->admin)->post("/tickets/{$this->file->id}/transition",
            ['status' => $to->value, 'reason' => $reason, 'version' => $version])->assertSessionHasNoErrors();
    }

    private function start(): void
    {
        $this->move(TicketStatus::InProgress, 'Urgence');
    }

    private function checkAll(): void
    {
        foreach ($this->inTenant(fn () => ChecklistItem::all()) as $item) {
            $this->actingAs($this->tech)->put("/work/checklist/{$item->id}", ['done' => true])->assertSessionHasNoErrors();
        }
    }

    private function complete(array $data = [])
    {
        return $this->actingAs($this->tech)->post("/tickets/{$this->file->id}/work/complete", ['report' => 'Fait', ...$data]);
    }

    public function test_the_checklist_exists_as_soon_as_work_starts(): void
    {
        $this->start();

        $this->actingAs($this->tech)->get("/tickets/{$this->file->id}/work")->assertInertia(fn ($page) => $page
            ->where('workOrder.checklist.0.label', 'Tester')->has('catalogItems')->has('qualityChecks', 0));
    }

    public function test_mistakes_can_be_corrected_only_while_working(): void
    {
        $this->start();
        $base = "/tickets/{$this->file->id}/work";
        $this->actingAs($this->admin)->post("{$base}/time", ['minutes' => 30, 'spent_on' => now()->toDateString()]);
        $this->actingAs($this->tech)->post("{$base}/consumables", ['label' => 'Câble', 'quantity_milli' => 1000]);
        $this->actingAs($this->tech)->post("{$base}/checklist", ['label' => 'En plus']);
        [$time, $consumable] = $this->inTenant(fn () => [TimeEntry::sole(), Consumable::sole()]);
        [$template, $added] = $this->inTenant(fn () => ChecklistItem::orderBy('id')->get()->all());

        $this->actingAs($this->tech)->delete("/work/time/{$time->id}")->assertForbidden();
        $this->actingAs($this->admin)->delete("/work/time/{$time->id}")->assertRedirect();
        $this->actingAs($this->tech)->delete("/work/checklist/{$template->id}")->assertStatus(409);
        $this->actingAs($this->tech)->delete("/work/checklist/{$added->id}")->assertRedirect();

        $this->move(TicketStatus::WaitingParts);
        $this->actingAs($this->tech)->delete("/work/consumables/{$consumable->id}")->assertStatus(409);
        $this->actingAs($this->tech)->put("/work/checklist/{$template->id}", ['done' => true])->assertStatus(409);
    }

    public function test_the_end_signature_appears_on_the_report_and_a_failed_control_discards_it(): void
    {
        $this->start();
        $this->checkAll();
        $url = "/tickets/{$this->file->id}/work/pdf";
        $this->actingAs($this->tech)->get($url)->assertNotFound();

        $this->complete(['signature' => 'data:image/png;base64,abc'])->assertSessionHasErrors('signature');
        $this->complete(['signature' => $this->signature()])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame('Fatou Ndiaye', WorkOrder::sole()->getAttribute('signer_name')));
        $this->assertStringStartsWith('%PDF', $this->actingAs($this->tech)->get($url)->assertOk()->getContent());

        $this->actingAs($this->admin)->post("/tickets/{$this->file->id}/quality", ['passed' => false, 'notes' => 'Bruit']);
        $this->inTenant(fn () => $this->assertNull(WorkOrder::sole()->getAttribute('signature_path')));
        $this->actingAs($this->tech)->get($url)->assertNotFound();
    }

    public function test_a_warranty_reopening_requires_the_checks_again(): void
    {
        $this->start();
        $this->checkAll();
        $this->complete()->assertSessionHasNoErrors();
        $this->inTenant(fn () => Ticket::findOrFail($this->file->id)->forceFill(['status' => TicketStatus::Delivered])->save());

        $this->move(TicketStatus::Reopened, 'Panne revenue');

        $this->inTenant(function () {
            $this->assertNull(ChecklistItem::sole()->getAttribute('done_at'));
            $this->assertNull(WorkOrder::sole()->getAttribute('completed_at'));
        });
    }
}
