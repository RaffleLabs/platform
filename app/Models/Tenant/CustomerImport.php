<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/** A CSV of customers moved across from another platform (App\Customers\ImportCustomers). */
class CustomerImport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['mapping' => 'array', 'problems' => 'array', 'send_invites' => 'boolean'];
    }
}
