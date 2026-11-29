<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Model;

class Addon extends Model
{
    use Audited, UsesCentralConnection;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'price_is_from' => 'boolean', 'price_pence' => 'integer'];
    }
}
