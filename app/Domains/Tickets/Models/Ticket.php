<?php

namespace App\Domains\Tickets\Models;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Identity\Enums\Role;
use App\Domains\Media\Models\Media;
use App\Domains\Tenancy\Models\TenantModel;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * status, version et technician_id ne sont pas assignables en masse : ils passent par les actions.
 *
 * @property string $id
 * @property string $reference
 * @property string $agency_id
 * @property string $customer_id
 * @property string $contact_name
 * @property string $contact_phone
 * @property string $contact_email
 * @property TicketStatus $status
 * @property TicketStatus|null $status_before_hold
 * @property int $version
 * @property string|null $technician_id
 * @property Carbon|null $appointment_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $closed_at
 */
#[Fillable([
    'customer_id', 'agency_id', 'equipment_id', 'category_id', 'contact_name', 'contact_phone', 'contact_email',
    'channel', 'service_mode', 'description', 'address', 'availability', 'requested_urgency', 'priority',
    'appointment_at', 'due_at', 'consented_at', 'submission_id',
])]
class Ticket extends TenantModel
{
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class, 'status_before_hold' => TicketStatus::class, 'version' => 'integer',
            'appointment_at' => 'datetime', 'due_at' => 'datetime', 'completed_at' => 'datetime', 'sla_paused_at' => 'datetime', 'sla_alerted_at' => 'datetime',
            'closed_at' => 'datetime', 'consented_at' => 'datetime',
        ];
    }

    /**
     * Le technicien ne voit que ses dossiers ; les autres, ceux de leurs agences.
     *
     * @param  Builder<Ticket>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasRole(Role::Admin->value)) {
            return;
        }

        if ($user->hasRole(Role::Technician->value)) {
            $query->where('technician_id', $user->id);

            return;
        }

        $query->whereIn('agency_id', $user->agencies()->pluck('agencies.id'));
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Equipment, $this> */
    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /** @return BelongsTo<ServiceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class);
    }

    /** @return BelongsTo<User, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /** @return HasMany<TicketStatusEvent, $this> */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(TicketStatusEvent::class)->orderBy('id');
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    /** @return HasMany<Media, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    /** Mis en attente alors qu'un devis attendait sa réponse. */
    public function isWaitingOnQuote(): bool
    {
        return $this->status->isHold() && $this->status_before_hold === TicketStatus::QuotePending;
    }

    /** Délai dépassé, hors attentes et dossiers terminés.
     *
     * @param  Builder<Ticket>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->where('due_at', '<', now())->whereNull('completed_at')->whereNull('sla_paused_at')
            ->whereNotIn('status', [TicketStatus::Delivered->value, TicketStatus::Closed->value, TicketStatus::Cancelled->value]);
    }
}
