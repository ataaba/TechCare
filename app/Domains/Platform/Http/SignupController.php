<?php

namespace App\Domains\Platform\Http;

use App\Domains\Platform\Models\Plan;
use App\Domains\Tenancy\Actions\CreateTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Inscription autonome avec essai. Fermée tant que « SIGNUP_ENABLED » n'est pas activé. */
class SignupController extends Controller
{
    public function create(): Response
    {
        abort_unless((bool) config('techcare.signup.enabled'), 404);

        return Inertia::render('platform/signup', [
            'plans' => Plan::where('is_active', true)->orderBy('monthly_price')->get(),
            'status' => session('status'),
            'trialDays' => (int) config('techcare.signup.trial_days'),
        ]);
    }

    public function store(Request $request, CreateTenant $create): RedirectResponse
    {
        abort_unless((bool) config('techcare.signup.enabled'), 404);
        $request->merge(['admin_email' => mb_strtolower((string) $request->input('admin_email'))]);
        $data = $request->validate([
            // Champ piège invisible : un robot le remplit.
            'website' => ['prohibited'],
            ...CreateTenant::rules(),
            'plan' => ['required', Rule::exists('plans', 'code')->where('is_active', true)],
            'terms' => ['accepted'],
        ]);

        DB::transaction(function () use ($data, $create): void {
            $create->handle($data['name'], $data['slug'], $data['admin_name'], $data['admin_email'], [
                'plan_id' => Plan::where('code', $data['plan'])->firstOrFail()->id,
                'trial_ends_at' => now()->addDays((int) config('techcare.signup.trial_days')),
            ]);
        });

        return back()->with('status', 'Compte créé. Consultez votre e-mail pour choisir votre mot de passe.');
    }
}
