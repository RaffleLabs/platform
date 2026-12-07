<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\AuditLog;
use App\Models\Package;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Pricing\Catalog;
use App\Pricing\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Super-admin: Plans & add-ons. Every price on the platform is edited here. */
class CatalogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/catalog', [
            'plans' => Plan::orderBy('sort_order')->get(),
            'packages' => Package::orderBy('sort_order')->get(),
            'addons' => Addon::orderBy('sort_order')->get(),
            'settings' => ['prices_include_vat' => (bool) PlatformSetting::get('prices_include_vat', true)],
            'history' => AuditLog::with('user:id,name')->latest('id')->limit(20)->get(),
        ]);
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $data = $this->validated($request, ['monthly_price', 'per_order_fee', 'volume_fee'], ['volume_threshold' => 'nullable|integer|min:1|max:10000000']);
        $volumeFee = $this->pence($data, 'volume_fee');
        $threshold = $data['volume_threshold'] ?? null;
        if (($volumeFee === null) !== ($threshold === null)) {
            throw ValidationException::withMessages(['volume_fee' => 'Set both the number of orders and the lower fee, or leave both blank.']);
        }
        $plan->update([
            'volume_threshold_orders' => $threshold,
            'volume_fee_pence' => $volumeFee,
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $data['is_active'],
            'monthly_price_pence' => $this->pence($data, 'monthly_price'),
            'per_order_fee_pence' => $this->pence($data, 'per_order_fee'),
            'features' => $data['features'] ?? [],
        ]);

        return back()->with('success', "{$plan->name} plan saved.");
    }

    public function updatePackage(Request $request, Package $package): RedirectResponse
    {
        $data = $this->validated($request, ['setup_price', 'was_price', 'hosting_monthly', 'per_order_fee']);
        $package->update([
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $data['is_active'],
            'setup_price_pence' => $this->pence($data, 'setup_price'),
            'was_price_pence' => $this->pence($data, 'was_price'),
            'hosting_monthly_pence' => $this->pence($data, 'hosting_monthly'),
            'per_order_fee_pence' => $this->pence($data, 'per_order_fee') ?? 0,
            'includes' => $data['features'] ?? [],
        ]);

        return back()->with('success', "{$package->name} package saved.");
    }

    public function updateAddon(Request $request, Addon $addon): RedirectResponse
    {
        $data = $this->validated($request, ['price'], ['billing' => 'required|in:one_off,monthly', 'price_is_from' => 'boolean']);
        $addon->update([
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $data['is_active'],
            'price_pence' => $this->pence($data, 'price'), 'billing' => $data['billing'], 'price_is_from' => $data['price_is_from'] ?? false,
        ]);

        return back()->with('success', "{$addon->name} saved.");
    }

    public function storeAddon(Request $request): RedirectResponse
    {
        $data = $this->validated($request, ['price'], ['billing' => 'required|in:one_off,monthly', 'key' => 'required|alpha_dash|max:60|unique:addons,key']);
        Addon::create([
            'key' => $data['key'], 'name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $data['is_active'],
            'price_pence' => $this->pence($data, 'price'), 'billing' => $data['billing'], 'sort_order' => (Addon::max('sort_order') ?? 0) + 1,
        ]);

        return back()->with('success', 'Add-on created.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['prices_include_vat' => 'required|boolean']);
        PlatformSetting::put('prices_include_vat', $data['prices_include_vat']);
        Catalog::flush();

        return back()->with('success', 'Settings saved.');
    }

    private function validated(Request $request, array $moneyFields, array $extra = []): array
    {
        $rules = ['name' => 'required|string|max:80', 'description' => 'nullable|string|max:500', 'is_active' => 'required|boolean', 'features' => 'nullable|array|max:20', 'features.*' => 'string|max:120'];
        foreach ($moneyFields as $f) {
            $rules[$f] = ['nullable', 'string', 'max:20', function (string $attr, mixed $value, \Closure $fail) {
                if (! preg_match('/^£?\s*\d{1,3}(,\d{3})*(\.\d{1,2})?$|^£?\s*\d+(\.\d{1,2})?$/u', trim((string) $value))) {
                    $fail('Enter an amount in pounds, e.g. 99 or 2.49. Leave blank if not decided.');
                }
            }];
        }

        return $request->validate($rules + $extra);
    }

    private function pence(array $data, string $field): ?int
    {
        try {
            return Money::parse($data[$field] ?? null);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'Enter an amount in pounds.']);
        }
    }
}
