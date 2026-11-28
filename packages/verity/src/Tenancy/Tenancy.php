<?php

namespace RaffleLabs\Verity\Tenancy;

/**
 * Verity on a multi-operator platform: one installation, one database per operator (spec §19).
 *
 * Everything Verity stores is in the operator's own database, so each operator has its own competitions,
 * guards and audit chain, and nothing about the draw changes. What this class adds is what lives outside the
 * database:
 *
 * - which operator is active (for cache keys, the anchor log file, alerts and queued jobs);
 * - per-operator settings (alert and anchor emails, verify URL, ref prefix…), applied over config('verity')
 *   while that operator is active and restored afterwards;
 * - running the scheduled commands once per operator (see RunsForEachTenant).
 *
 * Without a runner (a single site), every method here is a no-op and Verity behaves exactly as before.
 */
final class Tenancy
{
    private static ?TenantRunner $runner = null;

    /** @var (\Closure(string): array<string, mixed>)|null */
    private static ?\Closure $configurator = null;

    /** @var list<array{key:string, saved:array<string, mixed>|null}> */
    private static array $stack = [];

    public static function use(?TenantRunner $runner): void
    {
        self::$runner = $runner;
    }

    public static function runner(): ?TenantRunner
    {
        return self::$runner;
    }

    public static function enabled(): bool
    {
        return self::$runner !== null;
    }

    /**
     * Per-operator settings: a callable given the operator's key that returns config('verity') keys to override,
     * in dot notation (for example ['alert_recipients' => ['ops@operator.co.uk'], 'verify_url' => 'https://…/verify']).
     *
     * @param  (callable(string): array<string, mixed>)|null  $configurator
     */
    public static function configureUsing(?callable $configurator): void
    {
        self::$configurator = $configurator === null ? null : \Closure::fromCallable($configurator);
    }

    /** The active operator's key, or null on a single site or in the central context. */
    public static function key(): ?string
    {
        if (self::$stack !== []) {
            return self::$stack[array_key_last(self::$stack)]['key'];
        }

        return self::$runner?->current();
    }

    /**
     * Run $callback with $key marked as the active operator and its settings applied; restore afterwards. The
     * database connection is the runner's job: forEach() and run() call this inside the runner's switch.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function within(string $key, callable $callback): mixed
    {
        self::$stack[] = ['key' => $key, 'saved' => self::apply($key)];
        try {
            return $callback();
        } finally {
            $frame = array_pop(self::$stack);
            if ($frame['saved'] !== null) {
                config(['verity' => $frame['saved']]);
            }
        }
    }

    /**
     * For a web request the platform has already switched to an operator: mark it active and apply its
     * settings for the rest of the request (call from the platform's tenancy middleware or bootstrapper).
     */
    public static function enter(string $key): void
    {
        self::$stack[] = ['key' => $key, 'saved' => self::apply($key)];
    }

    /** Undo enter() (end of request, or the platform leaving the operator). */
    public static function leave(): void
    {
        $frame = array_pop(self::$stack);
        if ($frame !== null && $frame['saved'] !== null) {
            config(['verity' => $frame['saved']]);
        }
    }

    /**
     * Run $callback once for every operator (each with its database and settings), or once as it is on a
     * single site or when an operator is already active.
     *
     * @param  callable(?string): void  $callback
     */
    public static function forEach(callable $callback): void
    {
        if (self::$runner === null || self::key() !== null) {
            $callback(self::key());

            return;
        }
        self::$runner->each(fn (string $key) => self::within($key, fn () => $callback($key)));
    }

    /**
     * Run $callback for one operator (its database and settings), or directly on a single site.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(?string $key, callable $callback): mixed
    {
        if ($key === null || self::$runner === null || self::key() === $key) {
            return $callback();
        }

        return self::$runner->run($key, fn () => self::within($key, $callback));
    }

    /** A cache key that can't collide between operators sharing one cache. */
    public static function cacheKey(string $key): string
    {
        $tenant = self::key();

        return $tenant === null ? $key : 'verity.tenant.'.self::slug($tenant).':'.$key;
    }

    /** The default anchor log for the active operator (each operator anchors its own chain). */
    public static function defaultAnchorLog(): string
    {
        $tenant = self::key();

        return storage_path($tenant === null ? 'logs/verity-anchors.log' : 'logs/verity-anchors-'.self::slug($tenant).'.log');
    }

    /** Back to a single site (tests). */
    public static function reset(): void
    {
        while (self::$stack !== []) {
            self::leave();
        }
        self::$runner = null;
        self::$configurator = null;
    }

    private static function slug(string $key): string
    {
        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', $key) ?? '';

        return $slug === '' || $slug !== $key ? substr($slug, 0, 48).'-'.substr(hash('sha256', $key), 0, 12) : $slug;
    }

    /** @return array<string, mixed>|null the settings before, when something was overridden */
    private static function apply(string $key): ?array
    {
        if (self::$configurator === null) {
            return null;
        }
        $overrides = (self::$configurator)($key);
        if ($overrides === []) {
            return null;
        }
        $saved = (array) config('verity');
        foreach ($overrides as $path => $value) {
            config(['verity.'.$path => $value]);
        }

        return $saved;
    }
}
