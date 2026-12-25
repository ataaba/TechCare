<?php

namespace App\Domains\Customers\Http;

use App\Domains\Customers\Models\Contact;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Interlocuteurs d'une fiche client, surtout pour les entreprises. */
class ContactController extends Controller
{
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize(Permission::CreateCustomers->value);
        $customer->contacts()->create($this->validated($request));

        return back();
    }

    public function update(Request $request, Customer $customer, Contact $contact): RedirectResponse
    {
        $this->authorizeContact($customer, $contact);
        $contact->update($this->validated($request));

        return back();
    }

    public function destroy(Customer $customer, Contact $contact): RedirectResponse
    {
        $this->authorizeContact($customer, $contact);
        $contact->delete();

        return back();
    }

    private function authorizeContact(Customer $customer, Contact $contact): void
    {
        Gate::authorize(Permission::CreateCustomers->value);
        abort_unless($contact->getAttribute('customer_id') === $customer->id, 404);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        if ($request->filled('phone')) {
            $request->merge(['phone' => PhoneNumber::normalize((string) $request->input('phone'))]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:'.PhoneNumber::PATTERN],
            'email' => ['nullable', 'email', 'max:255'],
            'role' => ['nullable', 'string', 'max:60'],
        ]);
    }
}
