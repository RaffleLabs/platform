<?php

namespace App\Http\Controllers\Operator;

use App\Domains\DomainVerifier;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\OperatorDomain;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The operator's own web address(es), checked against DNS before they go live. */
class DomainController extends Controller
{
    public function index(Operator $operator): Response
    {
        return Inertia::render('operator/settings/domains', [
            'freeHost' => $operator->freeHost(),
            'domains' => $operator->domains()->orderByDesc('is_primary')->orderBy('host')->get()->map(fn (OperatorDomain $d) => [
                'id' => $d->id, 'host' => $d->host, 'is_primary' => $d->is_primary, 'verified' => $d->verified_at !== null,
                'check_error' => $d->check_error, 'last_checked_at' => LocalTime::iso($d->last_checked_at),
                'records' => DomainVerifier::records($d->host),
            ]),
        ]);
    }

    public function store(Request $request, Operator $operator, DomainVerifier $verifier): RedirectResponse
    {
        $request->merge(['host' => $this->normalise((string) $request->input('host'))]);
        $root = (string) config('platform.root_domain');
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
                Rule::unique(config('platform.central_connection').'.operator_domains', 'host'),
                function ($attr, $value, $fail) use ($root) {
                    if ($value === $root || str_ends_with($value, '.'.$root)) {
                        $fail('That’s a RaffleLabs address. Add your own domain, like www.yourprizes.co.uk.');
                    }
                }],
        ], ['host.regex' => 'Enter a domain like www.yourprizes.co.uk.', 'host.unique' => 'That domain is already connected to a site.']);

        $domain = $operator->domains()->create(['host' => $data['host'], 'is_primary' => ! $operator->domains()->exists()]);
        $verifier->check($domain);

        return back()->with('success', $domain->verified_at ? "{$domain->host} is connected." : "Added {$domain->host}. Set the DNS records below, then check again.");
    }

    public function verify(Operator $operator, OperatorDomain $domain, DomainVerifier $verifier): RedirectResponse
    {
        abort_unless($domain->operator_id === $operator->id, 404);
        $error = $verifier->check($domain);

        return back()->with('success', $error === null ? "{$domain->host} is connected." : 'Not connected yet: '.$error);
    }

    public function primary(Operator $operator, OperatorDomain $domain): RedirectResponse
    {
        abort_unless($domain->operator_id === $operator->id, 404);
        abort_unless($domain->verified_at !== null, 422, 'Connect the domain before making it the main address.');
        $operator->domains()->update(['is_primary' => false]);
        $domain->update(['is_primary' => true]);

        return back()->with('success', "{$domain->host} is now your main address.");
    }

    public function destroy(Operator $operator, OperatorDomain $domain): RedirectResponse
    {
        abort_unless($domain->operator_id === $operator->id, 404);
        $domain->delete();

        return back()->with('success', 'Domain removed.');
    }

    private function normalise(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('#^https?://#', '', $host);

        return rtrim(explode('/', (string) $host)[0], '.');
    }
}
