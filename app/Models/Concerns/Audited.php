<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use App\Pricing\Catalog;
use Illuminate\Database\Eloquent\Model;

/**
 * Records every change to a priced model (who changed what, from and to)
 * and clears the cached price catalogue so the new price shows everywhere at once.
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::updated(function (Model $model) {
            $changes = [];
            foreach ($model->getChanges() as $field => $new) {
                if ($field === 'updated_at') {
                    continue;
                }
                $changes[$field] = ['from' => $model->getOriginal($field), 'to' => $new];
            }
            if ($changes) {
                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => class_basename($model).'.updated',
                    'subject_type' => $model->getMorphClass(),
                    'subject_id' => $model->getKey(),
                    'changes' => $changes,
                ]);
            }
            Catalog::flush();
        });
        static::created(fn () => Catalog::flush());
        static::deleted(fn () => Catalog::flush());
    }
}
