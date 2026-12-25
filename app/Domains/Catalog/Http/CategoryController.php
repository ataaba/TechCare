<?php

namespace App\Domains\Catalog\Http;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('catalog/categories', ['categories' => ServiceCategory::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);

        ServiceCategory::create($request->validate([
            'name' => ['required', 'string', 'max:80', TenantRule::unique('service_categories', 'name')],
        ]));

        return back();
    }

    public function update(Request $request, ServiceCategory $category): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);

        $category->update($request->validate([
            'name' => ['required', 'string', 'max:80', TenantRule::unique('service_categories', 'name')->ignore($category->id)],
            'is_active' => ['required', 'boolean'],
        ]));

        return back();
    }
}
