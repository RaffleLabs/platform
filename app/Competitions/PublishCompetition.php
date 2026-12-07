<?php

namespace App\Competitions;

use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;

/**
 * Publishes a draft: checks it is complete, then hands its terms and prizes to Verity, which commits to the
 * draw (seed commitment, instant-win table, drand round). From then on the terms can't change.
 *
 * Runs inside the operator's database (the draft and Verity's tables are in the same one, so a failure
 * leaves nothing half-published).
 */
class PublishCompetition
{
    /** @throws ValidationException when the draft isn't ready, with a message per problem */
    public function __invoke(Competition $competition): Competition
    {
        if ($competition->isPublished()) {
            throw ValidationException::withMessages(['competition' => 'This competition is already published.']);
        }
        $competition->load('prizes');
        $this->check($competition);

        $end = [];
        foreach ($competition->endPrizes as $prize) {
            for ($i = 0; $i < $prize->quantity; $i++) {
                $end[] = ['name' => $prize->name, 'value_pence' => $prize->value_pence, 'meta' => ['prize_id' => $prize->id]];
            }
        }
        $instant = $competition->instantPrizes->map(fn (CompetitionPrize $p) => [
            'name' => $p->name, 'quantity' => $p->quantity, 'value_pence' => $p->value_pence, 'meta' => ['prize_id' => $p->id],
        ])->values()->all();

        $terms = array_filter([
            'title' => $competition->title,
            'ticket_price_pence' => $competition->ticket_price_pence,
            'max_tickets' => $competition->max_tickets,
            'max_per_person' => $competition->max_per_person,
            'closes_at' => $competition->closes_at->copy()->utc(),
            'publish_at' => $competition->opens_at?->isFuture() ? $competition->opens_at->copy()->utc() : null,
            'ticket_allocation' => $competition->ticket_allocation,
            'meta' => ['listing_id' => $competition->id],
        ], fn ($v) => $v !== null);

        return DB::transaction(function () use ($competition, $terms, $end, $instant) {
            try {
                $verity = Verity::publish($terms, endPrizes: $end, instantPrizes: $instant);
            } catch (VerityException $e) {
                throw ValidationException::withMessages(['competition' => $e->getMessage()]);
            }
            foreach ($competition->instantPrizes as $i => $prize) {
                $prize->update(['verity_key' => 'p'.($i + 1)]); // Verity numbers instant prizes p1, p2 … in order
            }
            $competition->forceFill(['verity_ref' => $verity->ref, 'published_at' => now()])->save();

            return $competition->refresh();
        });
    }

    /** @throws ValidationException */
    private function check(Competition $c): void
    {
        $errors = [];
        if (trim((string) $c->title) === '') {
            $errors['title'] = 'Give the competition a title.';
        }
        if ($c->max_tickets < 1) {
            $errors['max_tickets'] = 'Set how many tickets are for sale.';
        }
        if ($c->closes_at === null || $c->closes_at->lt(now()->addMinutes(5))) {
            $errors['closes_at'] = 'Set a closing time at least 5 minutes from now.';
        } elseif ($c->opens_at !== null && $c->opens_at->gte($c->closes_at)) {
            $errors['opens_at'] = 'The launch time must be before the closing time.';
        }
        // Voluntary Code 1.9: long enough between opening and the draw to encourage responsible play.
        $hours = (int) config('platform.min_draw_hours', 24);
        if (! isset($errors['closes_at']) && ! isset($errors['opens_at'])
            && ($c->opens_at?->isFuture() ? $c->opens_at : now())->diffInMinutes($c->closes_at) < $hours * 60) {
            $errors['closes_at'] = "Leave at least {$hours} hours between the competition opening and the draw, as the prize draw code asks.";
        }
        if ($c->max_per_person !== null && $c->max_per_person > $c->max_tickets) {
            $errors['max_per_person'] = 'The limit per person can’t be more than the tickets for sale.';
        }
        $end = $c->endPrizes;
        $instant = $c->instantPrizes;
        if ($end->isEmpty() && $instant->isEmpty()) {
            $errors['prizes'] = 'Add at least one prize.';
        }
        if ($instant->isNotEmpty() && $c->ticket_allocation !== 'random') {
            $errors['ticket_allocation'] = 'Instant wins need random ticket numbers, so nobody can work out which number wins.';
        }
        if ($instant->sum('quantity') > $c->max_tickets) {
            $errors['prizes'] = 'There are more instant wins than tickets.';
        } elseif ($c->is_mystery_box && $instant->sum('quantity') !== $c->max_tickets) {
            // Mystery box: every ticket wins one prize from the pool, so the pool must match the tickets exactly.
            $errors['prizes'] = 'In a mystery box every ticket wins, so the instant prizes must add up to exactly '.number_format($c->max_tickets)
                .' (you have '.number_format($instant->sum('quantity')).').';
        }
        // Voluntary Code 1.10: instant-win competitions must never be the majority of what's running.
        if ($instant->isNotEmpty() && config('platform.instant_win_share_rule')) {
            $running = Competition::query()->whereNotNull('published_at')->whereNull('archived_at')->where('closes_at', '>', now())->whereKeyNot($c->id);
            $total = (clone $running)->count() + 1;
            $withInstant = (clone $running)->whereHas('prizes', fn ($q) => $q->where('kind', CompetitionPrize::INSTANT))->count() + 1;
            if ($withInstant * 2 > $total) {
                $errors['prizes'] = 'Competitions with instant wins can’t be more than half of what’s running, as the prize draw code asks. '
                    ."You’d have {$withInstant} of {$total}. Launch a competition without instant wins first.";
            }
        }
        foreach ($c->prizes as $prize) {
            if (trim($prize->name) === '' || $prize->quantity < 1) {
                $errors['prizes'] = 'Every prize needs a name and a quantity of at least 1.';
            }
            // Cash and site credit are paid out by value, so a winner of a £0 cash or credit prize would get nothing.
            if (in_array($prize->prize_type, ['cash', 'credit'], true) && (int) $prize->value_pence < 1) {
                $errors['prizes'] = 'Cash and site credit prizes need a value, so winners know what they get.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
