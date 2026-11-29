<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use Audited, UsesCentralConnection;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['features' => 'array', 'is_active' => 'boolean', 'monthly_price_pence' => 'integer', 'per_order_fee_pence' => 'integer'];
    }
}
