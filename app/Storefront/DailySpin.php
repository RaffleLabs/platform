<?php

namespace App\Storefront;

use App\Customers\Wallet;
use App\Models\Tenant\Customer;
use App\Support\LocalTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The free daily spin: once per UK day, a signed-in customer spins a wheel the operator set up and wins site credit
 * (or nothing). It's free, so it's a free prize draw, not a lottery. The server picks the segment with a secure
 * random number weighted by the operator's odds; the wheel on the page only shows the result it is sent.
 * Customers taking a break can't spin.
 */
final class DailySpin
{
    public function __construct(private readonly Wallet $wallet) {}

    /** The last spin today, if there was one. @return array{index: int, label: string, credit_pence: int}|null */
    public function today(Customer $customer, Theme $theme): ?array
    {
        $row = DB::table('daily_spins')->where('customer_id', $customer->id)->where('spun_on', self::day())->first();

        return $row ? ['index' => self::indexOf($theme, $row->label, (int) $row->credit_pence), 'label' => $row->label, 'credit_pence' => (int) $row->credit_pence] : null;
    }

    /**
     * Spins once for today. Returns the result, or null if they've already spun today.
     *
     * @return array{index: int, label: string, credit_pence: int}|null
     */
    public function spin(Customer $customer, Theme $theme): ?array
    {
        if ($this->today($customer, $theme) !== null) {
            return null;
        }
        $prizes = $theme->get('spin_prizes');
        $index = self::pick(array_column($prizes, 'weight'));
        $prize = $prizes[$index];

        try {
            DB::transaction(function () use ($customer, $prize) {
                DB::table('daily_spins')->insert([
                    'customer_id' => $customer->id, 'spun_on' => self::day(), 'label' => $prize['label'],
                    'credit_pence' => $prize['credit_pence'], 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($prize['credit_pence'] > 0) {
                    $this->wallet->credit($customer, $prize['credit_pence'], 'daily_spin', 'spin-'.self::day());
                }
            });
        } catch (QueryException) {
            return null; // already spun today (the unique index caught a second, simultaneous spin)
        }

        return ['index' => $index, 'label' => $prize['label'], 'credit_pence' => $prize['credit_pence']];
    }

    /** @param list<int> $weights */
    public static function pick(array $weights): int
    {
        $roll = random_int(1, max(1, array_sum($weights)));
        foreach ($weights as $i => $w) {
            if (($roll -= $w) <= 0) {
                return $i;
            }
        }

        return array_key_last($weights);
    }

    private static function indexOf(Theme $theme, string $label, int $pence): int
    {
        foreach ($theme->get('spin_prizes') as $i => $p) {
            if ($p['label'] === $label && $p['credit_pence'] === $pence) {
                return $i;
            }
        }

        return 0;
    }

    public static function day(): string
    {
        return now()->setTimezone(LocalTime::zone())->toDateString();
    }
}
