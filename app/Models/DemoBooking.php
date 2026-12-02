<?php

namespace App\Models;

use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A live demo booked on rafflelabs.co.uk (see App\Demos\DemoCalendar). */
class DemoBooking extends Model
{
    use UsesCentralConnection;

    protected $guarded = ['id', 'status', 'slot', 'token', 'cancelled_at', 'cancelled_by'];

    protected $hidden = ['token', 'ip_address'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'answers' => 'array'];
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', 'confirmed');
    }

    public function name(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** Frees the time for someone else. */
    public function cancel(string $by): void
    {
        $this->forceFill(['status' => 'cancelled', 'slot' => null, 'cancelled_at' => now(), 'cancelled_by' => $by])->save();
    }
}
