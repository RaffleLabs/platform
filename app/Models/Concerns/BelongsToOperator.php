<?php

namespace App\Models\Concerns;

use App\Models\Operator;
use App\Tenancy\CurrentOperator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every table that belongs to one operator (competitions, orders, customers...).
 * When a request has a current operator, queries only ever see that operator's rows,
 * and new rows are stamped with its id.
 */
trait BelongsToOperator
{
    public static function bootBelongsToOperator(): void
    {
        static::addGlobalScope('operator', function (Builder $query) {
            $current = app(CurrentOperator::class);
            if ($current->has()) {
                $query->where($query->getModel()->qualifyColumn('operator_id'), $current->id());
            }
        });

        static::creating(function ($model) {
            $current = app(CurrentOperator::class);
            if (! $model->operator_id && $current->has()) {
                $model->operator_id = $current->id();
            }
        });
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }
}
