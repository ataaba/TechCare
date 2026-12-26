<?php

namespace App\Domains\Planning\Console;

use App\Domains\Identity\Enums\Role;
use App\Domains\Planning\Notifications\OverdueNotification;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Signale une fois chaque dossier en retard aux responsables de son agence. */
class SlaAlertCommand extends Command
{
    protected $signature = 'sla:alert';

    protected $description = 'Alerte les responsables des dossiers dont le délai est dépassé';

    public function handle(TenantContext $context): int
    {
        $count = 0;

        foreach (Tenant::where('is_active', true)->pluck('id') as $tenantId) {
            $context->run($tenantId, function () use (&$count): void {
                $managers = User::forCurrentTenant()->where('is_active', true)->role([Role::Admin->value, Role::Operations->value])->with('agencies')->get();

                foreach (Ticket::query()->overdue()->whereNull('sla_alerted_at')->get() as $ticket) {
                    $recipients = $managers->filter(fn (User $user) => $user->hasRole(Role::Admin->value)
                        || $user->agencies->contains('id', $ticket->agency_id));

                    Notification::send($recipients, new OverdueNotification($ticket->id, $ticket->reference));
                    $ticket->forceFill(['sla_alerted_at' => now()])->saveQuietly();
                    $count++;
                }
            });
        }

        $this->info("{$count} dossier(s) signalé(s).");

        return self::SUCCESS;
    }
}
