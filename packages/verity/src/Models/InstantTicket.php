<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ticket number that carries an instant-win prize: one row of the instant-win table.
 *
 * @property int $id
 * @property int $competition_id
 * @property int $instant_prize_id
 * @property int $ticket_number
 * @property int $slot
 * @property-read InstantPrize $prize
 */
class InstantTicket extends Model
{
    protected $table = 'verity_instant_tickets';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return BelongsTo<InstantPrize, $this> */
    public function prize(): BelongsTo
    {
        return $this->belongsTo(InstantPrize::class, 'instant_prize_id');
    }
}
