<?php

namespace RaffleLabs\Verity\Tenancy;

/**
 * How a multi-operator platform tells Verity about its operators (tenants).
 *
 * Verity keeps every operator in its own database: its own competitions, entries, guards and audit chain.
 * The platform's tenancy package (for example stancl/tenancy) switches the database connection; this
 * contract lets Verity's scheduled commands and queued jobs do that for each operator in turn.
 *
 * Register one with Verity::useTenants($runner), or build one from closures with ClosureTenantRunner.
 */
interface TenantRunner
{
    /**
     * Run $callback once for every operator, with that operator's database connection active.
     * The callback receives the operator's key.
     *
     * @param  callable(string): void  $callback
     */
    public function each(callable $callback): void;

    /**
     * Run $callback for one operator, with its database connection active, and return what it returns.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(string $key, callable $callback): mixed;

    /** The operator whose database is active now, or null outside any operator (the central context). */
    public function current(): ?string;
}
