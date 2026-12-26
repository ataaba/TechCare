<?php

namespace App\Domains\Catalog\Http;

use App\Domains\Catalog\Actions\ImportCatalogItems;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Support\Csv;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Import réservé à l'administrateur. Avec « preview », rien n'est enregistré. */
class CatalogImportController extends Controller
{
    public function template(): StreamedResponse
    {
        Gate::authorize(Permission::ManageSettings->value);

        return Csv::download('modele-catalogue.csv', ImportCatalogItems::COLUMNS, [['service', 'Diagnostic', 'DIAG', 5000, '', '']]);
    }

    public function store(Request $request, ImportCatalogItems $import): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $request->validate(['file' => ['required', 'file', 'max:2048', 'extensions:csv,txt'], 'preview' => ['boolean']]);

        Inertia::flash('import', $import->handle($request->file('file'), $request->boolean('preview')));

        return back();
    }
}
