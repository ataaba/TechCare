<?php

namespace App\Domains\Tenancy\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tenancy\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCompanyRequest extends FormRequest
{
    public const DAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    public const NOTIFICATIONS = ['received', 'status', 'ready', 'appointment', 'quote', 'receipt', 'balance', 'survey', 'message'];

    public const DOCUMENT_TEXTS = ['quote_terms', 'invoice_footer', 'receipt_footer', 'deposit_terms', 'privacy_notice'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageSettings->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'timezone' => ['required', 'timezone'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],

            'settings' => ['sometimes', 'array:numbering,business_hours,sla_hours,quote_validity_days,diagnostic_fee,warranty_days,checklists,notifications,documents,stock,commission_rate_bps,labor_hourly_cost,messaging,online_payment'],
            'settings.messaging' => ['array:sms,whatsapp'],
            'settings.messaging.*' => ['boolean'],
            'settings.online_payment' => ['boolean'],
            'settings.labor_hourly_cost' => ['integer', 'min:0', 'max:1000000'],
            'settings.commission_rate_bps' => ['integer', 'between:0,5000'],
            'settings.stock' => ['array:allow_negative'],
            'settings.stock.allow_negative' => ['boolean'],
            'settings.numbering' => ['array:'.implode(',', array_keys(NumberGenerator::PREFIXES))],
            'settings.numbering.*' => ['string', 'regex:/^[A-Z0-9]{1,8}$/'],
            // Un jour absent est un jour fermé.
            'settings.business_hours' => ['array:'.implode(',', self::DAYS)],
            'settings.business_hours.*' => ['array', 'list', 'size:2'],
            'settings.business_hours.*.*' => ['date_format:H:i'],
            'settings.sla_hours' => ['array:basse,normale,haute,urgente'],
            'settings.sla_hours.*' => ['integer', 'between:1,2000'],
            'settings.quote_validity_days' => ['integer', 'between:1,365'],
            'settings.diagnostic_fee' => ['integer', 'min:0', 'max:100000000'],
            'settings.warranty_days' => ['integer', 'between:0,3650'],
            'settings.checklists' => ['array'],
            'settings.checklists.*' => ['array', 'list', 'max:50'],
            'settings.checklists.*.*' => ['string', 'max:200'],
            'settings.notifications' => ['array:'.implode(',', self::NOTIFICATIONS)],
            'settings.notifications.*' => ['array:subject,intro'],
            'settings.notifications.*.subject' => ['nullable', 'string', 'max:150'],
            'settings.notifications.*.intro' => ['nullable', 'string', 'max:500'],
            'settings.documents' => ['array:'.implode(',', self::DOCUMENT_TEXTS)],
            'settings.documents.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ((array) $this->input('settings.business_hours', []) as $day => [$open, $close]) {
                if ($open >= $close) {
                    $validator->errors()->add("settings.business_hours.{$day}", "L'ouverture doit précéder la fermeture.");
                }
            }

            $categories = array_keys((array) $this->input('settings.checklists', []));

            if ($categories !== [] && validator(['ids' => $categories], ['ids.*' => [TenantRule::exists('service_categories')]])->fails()) {
                $validator->errors()->add('settings.checklists', 'Catégorie inconnue.');
            }
        }];
    }
}
