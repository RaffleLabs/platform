<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One record of the hash-chained audit log (spec §6). Append-only: written by AuditLog::record()
 * only; updates and deletes are refused here and by the database guards.
 *
 * @property int $id
 * @property int $seq
 * @property int|null $competition_id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property string $occurred_at
 * @property string $prev_hash
 * @property string $hash
 */
class AuditEvent extends Model
{
    protected $table = 'verity_audit_events';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'seq' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit events are append-only.'));
        static::deleting(fn () => throw new \LogicException('Audit events are append-only.'));
    }
}
