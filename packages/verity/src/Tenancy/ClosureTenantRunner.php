<?php

namespace RaffleLabs\Verity\Tenancy;

/**
 * A TenantRunner built from three closures, so a platform can connect Verity to its tenancy package in a few
 * lines. With stancl/tenancy, for example:
 *
 *   Verity::useTenants(new ClosureTenantRunner(
 *       keys: fn () => Tenant::query()->pluck('id')->map(fn ($id) => (string) $id)->all(),
 *       run: fn (string $key, callable $fn) => Tenant::findOrFail($key)->run($fn),
 *       current: fn () => tenant()?->getTenantKey(),
 *   ));
 */
final class ClosureTenantRunner implements TenantRunner
{
    /** @var \Closure(): iterable<string> */
    private \Closure $keys;

    /** @var \Closure(string, callable): mixed */
    private \Closure $run;

    /** @var \Closure(): ?string */
    private \Closure $current;

    /**
     * @param  callable(): iterable<string>  $keys  every operator's key
     * @param  callable(string, callable): mixed  $run  run a callable with one operator's database active
     * @param  callable(): ?string  $current  the active operator's key, or null
     */
    public function __construct(callable $keys, callable $run, callable $current)
    {
        $this->keys = \Closure::fromCallable($keys);
        $this->run = \Closure::fromCallable($run);
        $this->current = \Closure::fromCallable($current);
    }

    public function each(callable $callback): void
    {
        foreach (($this->keys)() as $key) {
            $key = (string) $key;
            $this->run($key, fn () => $callback($key));
        }
    }

    public function run(string $key, callable $callback): mixed
    {
        return ($this->run)($key, $callback);
    }

    public function current(): ?string
    {
        $key = ($this->current)();

        return $key === null || $key === '' ? null : (string) $key;
    }
}
