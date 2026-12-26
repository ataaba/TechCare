<?php

namespace App\Domains\Customers\Http;

use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        // Le fichier client n'est pas ouvert aux techniciens.
        Gate::authorize(Permission::CreateCustomers->value);

        $search = trim((string) $request->string('search'));
        $digits = preg_replace('/\D+/', '', $search);

        return Inertia::render('customers/index', [
            'customers' => Customer::query()
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->when(strlen((string) $digits) >= 4, fn ($q) => $q->orWhereLike('phone', "%{$digits}%"))))
                ->orderBy('name')->paginate(30)->withQueryString(),
        ]);
    }

    public function show(Request $request, Customer $customer): Response
    {
        Gate::authorize(Permission::CreateCustomers->value);

        return Inertia::render('customers/show', [
            'customer' => $customer->load(['contacts', 'equipments']),
            'tickets' => Ticket::visibleTo($request->user())->where('customer_id', $customer->id)->latest('id')->get(),
            // Signalement seulement : aucune fusion automatique.
            'possibleDuplicates' => Customer::whereKeyNot($customer->id)
                ->where(fn ($q) => $q->where('email', $customer->getAttribute('email'))->orWhereLike('name', $customer->getAttribute('name')))
                ->get(['id', 'name', 'phone']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize(Permission::CreateCustomers->value);

        return to_route('customers.show', Customer::create($this->validated($request, null)));
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize(Permission::CreateCustomers->value);
        $customer->update($this->validated($request, $customer->id));

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?string $ignore): array
    {
        if ($request->filled('phone')) {
            $request->merge(['phone' => PhoneNumber::normalize((string) $request->input('phone'))]);
        }

        if ($request->filled('email')) {
            $request->merge(['email' => mb_strtolower((string) $request->input('email'))]);
        }

        return $request->validate([
            'type' => ['required', 'in:individual,company'],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20', 'regex:'.PhoneNumber::PATTERN, TenantRule::unique('customers', 'phone')->ignore($ignore)],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_preference' => ['sometimes', 'in:email,phone,sms,whatsapp'],
        ]);
    }
}
