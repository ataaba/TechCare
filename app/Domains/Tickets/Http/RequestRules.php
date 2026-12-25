<?php

namespace App\Domains\Tickets\Http;

use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Tenancy\Support\TenantRule;
use Illuminate\Validation\Rule;

class RequestRules
{
    /** @return array<string, mixed> */
    public static function all(): array
    {
        return [
            'customer_type' => ['nullable', 'in:individual,company'],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:25', 'regex:'.PhoneNumber::INPUT_PATTERN],
            'email' => ['required', 'email', 'max:255'],
            'category_id' => ['required', TenantRule::exists('service_categories')->where('is_active', true)],
            'description' => ['required', 'string', 'max:5000'],
            'service_mode' => ['nullable', 'in:atelier,site,distance,collecte'],
            // Adresse obligatoire seulement pour une intervention sur site ou une collecte.
            'address' => ['nullable', Rule::requiredIf(fn () => in_array(request('service_mode'), ['site', 'collecte'], true)), 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'serial_number' => ['nullable', 'string', 'max:80'],
            'requested_urgency' => ['nullable', 'in:basse,normale,haute,urgente'],
            'availability' => ['nullable', 'string', 'max:255'],
            'agency_id' => ['nullable', TenantRule::exists('agencies')->where('is_active', true)],
            'submission_id' => ['nullable', 'uuid'],
            'consent' => ['accepted'],
        ];
    }
}
