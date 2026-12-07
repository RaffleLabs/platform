<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/** An address the operator's own systems receive events at (App\Growth\Webhooks). */
class Webhook extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['events' => 'array', 'is_active' => 'boolean', 'last_success_at' => 'datetime', 'last_failure_at' => 'datetime'];
    }
}
