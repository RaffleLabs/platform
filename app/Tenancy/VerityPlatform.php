<?php

namespace App\Tenancy;

use App\Models\Operator;
use RaffleLabs\Verity\Facades\Verity;
use RaffleLabs\Verity\Tenancy\ClosureTenantRunner;

/**
 * Tells Verity how to find every operator and switch to its database (INTEGRATION.md §17), so one
 * installation runs every operator's draws and the scheduled commands run once per operator.
 */
class VerityPlatform
{
    public static function register(): void
    {
        Verity::useTenants(new ClosureTenantRunner(
            keys: fn () => Operator::query()->whereNotNull('database_provisioned_at')->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all(),
            run: fn (string $key, callable $callback) => app(OperatorDatabase::class)->run(Operator::findOrFail($key), $callback, withVerity: false),
            current: function () {
                $id = app(CurrentOperator::class)->id();

                return $id === null ? null : (string) $id;
            },
        ), fn (string $key) => self::settingsFor($key));
    }

    /** @return array<string, mixed> */
    public static function settingsFor(string $key): array
    {
        $operator = Operator::find($key);
        if ($operator === null) {
            return [];
        }
        $alerts = array_values(array_unique(array_filter([
            ...(array) config('verity.alert_recipients', []),
            $operator->contact_email,
        ])));

        return [
            'verify_url' => 'https://'.$operator->primaryHost().'/verify',
            'alert_recipients' => $alerts,
        ];
    }
}
