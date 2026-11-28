<?php

namespace App\Listeners;

use App\Models\Tenant\Competition;
use App\Models\Tenant\Winner;
use RaffleLabs\Verity\Events\InstantWinRevealed;
use RaffleLabs\Verity\Events\PrizeForfeited;
use RaffleLabs\Verity\Events\WinnerDrawn;

/**
 * Mirrors Verity's winners into the operator's winners list, where they claim, get paid and are shown on the
 * site. Verity dispatches these inside the operator's database, after its transaction commits.
 */
class RecordVerityWinner
{
    public function handle(WinnerDrawn|InstantWinRevealed|PrizeForfeited $event): void
    {
        $winner = $event->winner;

        if ($event instanceof PrizeForfeited) {
            Winner::where('verity_winner_id', $winner->id)->update(['claim_status' => 'forfeited']);

            return;
        }

        $competition = Competition::where('verity_ref', $winner->competition->ref)->first();
        if ($competition === null) {
            return; // not one of this site's listings
        }

        Winner::firstOrCreate(['verity_winner_id' => $winner->id], [
            'competition_id' => $competition->id,
            'kind' => $winner->type === 'instant' ? 'instant' : 'end',
            'position' => $winner->position,
            'ticket_number' => (int) $winner->entry->number,
            'owner_ref' => $winner->owner_ref,
            'customer_id' => str_starts_with($winner->owner_ref, 'customer:') ? (int) substr($winner->owner_ref, 9) : null,
            'prize_name' => $winner->prize_name,
            'prize_value_pence' => (int) $winner->prize_value_pence,
            'won_at' => now(),
        ]);
    }
}
