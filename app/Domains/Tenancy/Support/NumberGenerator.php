<?php

namespace App\Domains\Tenancy\Support;

use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Numérotation par entreprise, type et année. L'incrément fait partie de la transaction
 * appelante : si elle échoue, le numéro n'est pas consommé (aucun trou).
 */
class NumberGenerator
{
    public const PREFIXES = [
        'ticket' => 'TK', 'quote' => 'DV', 'invoice' => 'FA',
        'credit_note' => 'AV', 'payment' => 'RC', 'reception' => 'BD', 'contract' => 'CT',
    ];

    public function __construct(private TenantContext $context) {}

    public function next(string $type): string
    {
        throw_if(DB::transactionLevel() === 0, LogicException::class, 'Une numérotation exige une transaction.');

        $tenant = Tenant::findOrFail($this->context->requireId());
        $year = now($tenant->timezone)->year;

        $row = DB::selectOne(
            'insert into sequences (tenant_id, type, year, value) values (?, ?, ?, 1)
             on conflict (tenant_id, type, year) do update set value = sequences.value + 1
             returning value',
            [$tenant->id, $type, $year],
        );

        $prefix = $tenant->setting("numbering.{$type}", self::PREFIXES[$type]);

        return sprintf('%s-%d-%05d', $prefix, $year, $row->value);
    }
}
