<?php

namespace App\Domains\Customers\Http;

use App\Domains\Customers\Actions\ImportCustomers;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Support\Csv;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Import réservé à l'administrateur. Avec « preview », rien n'est enregistré. */
class CustomerImportController extends Controller
{
    public function template(): StreamedResponse
    {
        Gate::authorize(Permission::ManageSettings->value);

        return Csv::download('modele-clients.csv', ImportCustomers::COLUMNS, [['particulier', 'Fatou Ndiaye', 'Fatou Ndiaye', '77 123 45 67', 'fatou@example.com', 'Dakar']]);
    }

    public function store(Request $request, ImportCustomers $import): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $request->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt'], 'preview' => ['boolean']]);

        Inertia::flash('import', $import->handle($request->file('file'), $request->boolean('preview')));

        return back();
    }
}
