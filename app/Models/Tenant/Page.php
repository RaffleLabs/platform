<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/** The operator's own wording for an info page, in Markdown. See App\Storefront\InfoPages. */
class Page extends Model
{
    protected $fillable = ['slug', 'body'];
}
