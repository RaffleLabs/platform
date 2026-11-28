<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Model;

/** A done-for-you build that is paid for upfront (Starter, Growth, Bespoke). */
class Package extends Model
{
    use Audited, UsesCentralConnection;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['includes' => 'array', 'is_active' => 'boolean', 'setup_price_pence' => 'integer', 'was_price_pence' => 'integer', 'hosting_monthly_pence' => 'integer', 'per_order_fee_pence' => 'integer'];
    }
}
