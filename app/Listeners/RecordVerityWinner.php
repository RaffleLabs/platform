<?php

namespace App\Listeners;

use App\Customers\CashWallet;
use App\Customers\Wallet;
use App\Growth\Webhooks;
use App\Mail\PrizeWon;
use App\Models\Tenant\CashTransaction;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Models\Tenant\CreditTransaction;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Winner;
use App\Storefront\Mailer;
use App\Storefront\Push;
use App\Storefront\Trustpilot;
use App\Tenancy\CurrentOperator;
use RaffleLabs\Verity\Events\InstantWinRevealed;
use RaffleLabs\Verity\Events\PrizeForfeited;
use RaffleLabs\Verity\Events\WinnerDrawn;
use RaffleLabs\Verity\Models\EndPrize;
use RaffleLabs\Verity\Models\InstantPrize;
use RaffleLabs\Verity\Models\Winner as VerityWinner;

/**
 * Mirrors Verity's winners into the operator's winners list (claims, payment, what the site shows), pays
 * site-credit prizes straight into the winner's wallet, and emails the winner. Verity dispatches these
 * inside the operator's database, after its transaction commits.
 */
class RecordVerityWinner
{
    public function __construct(private Wallet $wallet, private Mailer $mailer) {}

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

        $record = Winner::firstOrCreate(['verity_winner_id' => $winner->id], [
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
        if (! $record->wasRecentlyCreated) {
            return;
        }

        app(Webhooks::class)->winner($record);
        $customer = $record->customer_id ? Customer::find($record->customer_id) : null;
        $credited = false;
        if ($customer !== null && $this->prizeType($winner) === 'credit' && $record->prize_value_pence > 0) {
            $reference = 'win:'.$winner->id;
            if (! CreditTransaction::where('reference', $reference)->exists()) {
                $this->wallet->credit($customer, $record->prize_value_pence, 'instant_win', $reference, $record->prize_name);
            }
            $record->update(['claim_status' => 'paid']);
            $credited = true;
        } elseif ($customer !== null && $this->prizeType($winner) === 'cash' && $record->kind === 'instant' && $record->prize_value_pence > 0
            && app(CurrentOperator::class)->get()?->cash_wallet) {
            // Cash wallet on: instant cash wins are paid into it, ready to withdraw.
            $reference = 'win:'.$winner->id;
            if (! CashTransaction::where('reference', $reference)->exists()) {
                app(CashWallet::class)->credit($customer, $record->prize_value_pence, 'instant_win', $reference, $record->prize_name);
            }
            $record->update(['claim_status' => 'paid']);
            $credited = true;
        }
        if ($customer !== null) {
            app(Push::class)->toCustomer($customer, 'You’ve won! 🎉', $record->prize_name.' in '.($competition->title ?? 'a competition'), (string) app(CurrentOperator::class)->get()?->url('/account'));
            $this->mailer->send($customer->email, Trustpilot::invite(app(CurrentOperator::class)->get(), new PrizeWon($record->load('competition'), $credited), 'win'));
        }
    }

    /** The host prize behind a Verity winner (its id is in the Verity prize's meta), for its type. */
    private function prizeType(VerityWinner $winner): string
    {
        $meta = $winner->type === 'instant'
            ? InstantPrize::where('competition_id', $winner->competition_id)->where('key', $winner->prize_key)->value('meta')
            : EndPrize::where('competition_id', $winner->competition_id)->where('position', $winner->position)->value('meta');
        $meta = is_string($meta) ? json_decode($meta, true) : $meta;
        $id = $meta['prize_id'] ?? null;

        return $id ? (string) CompetitionPrize::whereKey($id)->value('prize_type') : 'item';
    }
}
