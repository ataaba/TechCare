<?php

namespace Tests\Feature\Tenancy;

use App\Domains\Billing\Models\CashSession;
use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Crm\Models\Commission;
use App\Domains\Crm\Models\Prospect;
use App\Domains\Customers\Models\Contact;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Identity\Enums\Role;
use App\Domains\Media\Models\Media;
use App\Domains\Planning\Models\PlannedSlot;
use App\Domains\Platform\Models\SaasCheckout;
use App\Domains\Platform\Models\SaasInvoice;
use App\Domains\Platform\Models\SupportGrant;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockReservation;
use App\Domains\Stock\Models\Supplier;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Actions\CreateRequest;
use App\Domains\Warranty\Models\WarrantyClaim;
use App\Domains\WorkOrders\Models\ChecklistItem;
use App\Domains\WorkOrders\Models\Consumable;
use App\Domains\WorkOrders\Models\TimeEntry;
use App\Domains\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTickets;
use Tests\TestCase;

/** REC-04 : chaque route du personnel recevant un identifiant, appelée avec ceux d'une autre entreprise. */
class RouteIsolationTest extends TestCase
{
    use CreatesTickets, RefreshDatabase;

    public function test_no_staff_route_reaches_another_tenant(): void
    {
        $this->setUpTickets();
        $admin = $this->member(Role::Admin);
        $other = Tenant::factory()->create();
        $stranger = $this->member(Role::Admin, $other);

        $foreign = $this->inTenant(function () use ($stranger) {
            $agency = Agency::factory()->create();
            $category = ServiceCategory::create(['name' => 'X']);
            $ticket = app(CreateRequest::class)->handle($this->requestData(['category_id' => $category->id, 'agency_id' => $agency->id]));
            $quote = Quote::create(['ticket_id' => $ticket->id, 'reference' => 'DV-X']);
            $order = WorkOrder::create(['ticket_id' => $ticket->id]);
            $invoice = Invoice::create(['reference' => 'FA-X', 'ticket_id' => $ticket->id, 'issued_by_id' => $stranger->id, 'customer' => [], 'issuer' => [], 'subtotal' => 1, 'tax_total' => 0, 'total' => 1]);

            $location = StockLocation::create(['agency_id' => $agency->id, 'name' => 'x']);
            $part = CatalogItem::create(['type' => 'part', 'name' => 'S', 'unit_price' => 1]);

            $subscription = SaasInvoice::create(['tenant_id' => $stranger->tenant_id, 'reference' => 'AB-X', 'plan_code' => 'pro', 'amount' => 1, 'period_start' => now(), 'period_end' => now()]);
            SaasCheckout::create(['saas_invoice_id' => $subscription->id, 'reference' => 'AB-X-1', 'amount' => 1, 'payment_url' => 'x', 'expires_at' => now()]);

            return [
                'saasInvoice' => $subscription->id,
                'reference' => 'AB-X-1',
                'grant' => SupportGrant::create(['granted_by_id' => $stranger->id, 'reason' => 'x', 'expires_at' => now()->addHour()])->id,
                'prospect' => Prospect::create(['type' => 'company', 'name' => 'x', 'phone' => '1', 'owner_id' => $stranger->id])->id,
                'commission' => Commission::create(['user_id' => $stranger->id, 'month' => '2027-01', 'base' => 1, 'rate_bps' => 1, 'amount' => 1])->id,
                'contract' => Contract::create(['reference' => 'CT-X', 'customer_id' => Customer::sole()->id, 'agency_id' => $agency->id, 'category_id' => $category->id, 'created_by_id' => $stranger->id, 'starts_on' => now(), 'ends_on' => now()->addYear(), 'duration_months' => 12])->id,
                'slot' => PlannedSlot::create(['ticket_id' => $ticket->id, 'technician_id' => $stranger->id, 'created_by_id' => $stranger->id, 'kind' => 'site', 'starts_at' => now(), 'ends_at' => now()->addHour()])->id,
                'claim' => WarrantyClaim::create(['ticket_id' => $ticket->id, 'recorded_by_id' => $stranger->id, 'description' => 'x'])->id,
                'location' => $location->id,
                'supplier' => Supplier::create(['name' => 'x'])->id,
                'reservation' => StockReservation::create(['location_id' => $location->id, 'catalog_item_id' => $part->id, 'ticket_id' => $ticket->id, 'user_id' => $stranger->id, 'quantity_milli' => 1])->id,
                'ticket' => $ticket->id,
                'user' => $stranger->id,
                'agency' => $agency->id,
                'category' => $category->id,
                'customer' => Customer::sole()->id,
                'contact' => Contact::create(['customer_id' => Customer::sole()->id, 'name' => 'x'])->id,
                'equipment' => Equipment::create(['customer_id' => Customer::sole()->id, 'brand' => 'x'])->id,
                'entry' => TimeEntry::create(['work_order_id' => $order->id, 'user_id' => $stranger->id, 'minutes' => 1, 'spent_on' => now()])->id,
                'consumable' => Consumable::create(['work_order_id' => $order->id, 'label' => 'x', 'quantity_milli' => 1])->id,
                'creditNote' => CreditNote::create(['reference' => 'AV-X', 'invoice_id' => $invoice->id, 'issued_by_id' => $stranger->id, 'amount' => 1, 'reason' => 'x'])->id,
                'tax' => Tax::create(['name' => 'T', 'rate_bps' => 0])->id,
                'item' => CatalogItem::create(['type' => 'part', 'name' => 'P', 'unit_price' => 1])->id,
                'checklist' => ChecklistItem::create(['work_order_id' => $order->id, 'label' => 'x'])->id,
                'version' => QuoteVersion::create(['quote_id' => $quote->id, 'number' => 1])->id,
                'invoice' => $invoice->id,
                'payment' => Payment::create(['reference' => 'RC-X', 'ticket_id' => $ticket->id, 'recorded_by_id' => $stranger->id, 'amount' => 1, 'method' => 'wave', 'idempotency_key' => (string) Str::uuid()])->id,
                'session' => CashSession::create(['user_id' => $stranger->id, 'agency_id' => $agency->id, 'opening_float' => 0])->id,
                'medium' => Media::create(['ticket_id' => $ticket->id, 'kind' => 'photo', 'path' => 'x', 'original_name' => 'x', 'mime' => 'image/png', 'size' => 1, 'status' => 'clean'])->id,
                'media' => Media::sole()->id,
            ];
        }, $other);

        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            // Routes métier uniquement : les réglages du compte n'ont pas d'identifiant d'entreprise.
            if (! in_array('tenant.member', $route->gatherMiddleware(), true) || $route->parameterNames() === []) {
                continue;
            }

            $uri = $route->uri();

            foreach ($route->parameterNames() as $name) {
                $key = $name === 'item' && str_starts_with($uri, 'work/') ? 'checklist' : $name;
                $this->assertArrayHasKey($key, $foreign, "Paramètre non couvert : {$name} ({$uri})");
                $uri = str_replace('{'.$name.'}', $foreign[$key], $uri);
            }

            $method = $route->methods()[0];
            $response = $this->actingAs($admin)->call($method, "/{$uri}");
            $this->assertSame(404, $response->status(), "{$method} {$route->uri()}");
            $checked++;
        }

        $this->assertGreaterThan(25, $checked);
    }
}
