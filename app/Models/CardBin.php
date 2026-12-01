<?php

namespace App\Models;

use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Model;

/** What we know about one card number prefix: see App\Payments\Cards\BinLookup. */
class CardBin extends Model
{
    use UsesCentralConnection;

    protected $primaryKey = 'bin';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
