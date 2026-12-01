<?php

namespace App\Http\Controllers;

use App\Models\Operator;
use App\Models\Package;
use App\Models\Plan;
use App\Models\User;
use App\Operators\CreateOperator;
use App\Pricing\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Self-serve sign-up: a business name, a free address, an account and a plan, then straight into setup. */
class SignupController extends Controller
{
    public function show(Request $request, Catalog $catalog): Response
    {
        return Inertia::render('onboarding/start', [
            'plans' => $catalog->public()['plans'],
            'selectedPlan' => $request->string('plan')->toString(),
            'rootDomain' => config('platform.root_domain'),
            'signedIn' => $request->user() !== null,
        ]);
    }

    /** Live check while typing the address. */
    public function address(Request $request): JsonResponse
    {
        $slug = Str::lower(trim($request->string('slug')->toString()));
        $error = $this->slugProblem($slug);

        return response()->json(['slug' => $slug, 'available' => $error === null, 'message' => $error]);
    }

    public function store(Request $request, CreateOperator $create): RedirectResponse
    {
        $central = config('platform.central_connection');
        $signedIn = $request->user();
        $request->merge(['slug' => Str::lower(trim((string) $request->input('slug')))]);
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', function ($attr, $value, $fail) {
                if ($problem = $this->slugProblem($value)) {
                    $fail($problem);
                }
            }],
            'plan' => ['nullable', Rule::exists("{$central}.plans", 'key')->where('is_active', true)],
            'name' => [$signedIn ? 'nullable' : 'required', 'string', 'max:100'],
            'email' => [$signedIn ? 'nullable' : 'required', 'email', 'max:255', Rule::unique("{$central}.users", 'email')],
            'password' => [$signedIn ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'There’s already an account with that email. Sign in first, then add your site.',
            'terms.accepted' => 'Please accept the RaffleLabs terms.',
        ]);

        $operator = $create(
            ['name' => $data['business_name'], 'slug' => $data['slug'], 'billing_model' => 'monthly',
                'plan_id' => Plan::where('key', ($data['plan'] ?? null) ?: 'platform')->where('is_active', true)->value('id')
                    ?? Plan::where('is_active', true)->orderBy('sort_order')->value('id'),
                'package_id' => Package::where('key', 'diy')->value('id'),
                'contact_email' => $signedIn?->email ?? Str::lower($data['email'])],
            $signedIn
                ? ['name' => $signedIn->name, 'email' => $signedIn->email]
                : ['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']],
        );

        if (! $signedIn) {
            Auth::login(User::where('email', Str::lower($data['email']))->firstOrFail());
            $request->session()->regenerate();
        }

        return redirect("/sites/{$operator->slug}/setup")->with('success', "Welcome to RaffleLabs! {$operator->name} is ready to set up.");
    }

    private function slugProblem(string $slug): ?string
    {
        return match (true) {
            strlen($slug) < 3 => 'Use at least 3 characters.',
            strlen($slug) > 40 => 'Use 40 characters or fewer.',
            ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) => 'Use lower-case letters, numbers and single hyphens.',
            in_array($slug, CreateOperator::RESERVED_SLUGS, true) => 'That address is reserved.',
            Operator::withTrashed()->where('slug', $slug)->exists() => 'That address is taken.',
            default => null,
        };
    }
}
