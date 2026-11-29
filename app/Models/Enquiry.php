<?php

namespace App\Models;

use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Model;

class Enquiry extends Model
{
    use UsesCentralConnection;

    public const TYPES = ['contact' => 'Contact', 'demo' => 'Live demo', 'payments' => 'Payment gateway', 'licensing' => 'RMG licensing', 'funding' => 'Funding'];

    protected $guarded = ['id', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}
