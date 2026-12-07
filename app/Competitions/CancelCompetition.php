<?php

namespace App\Competitions;

use App\Jobs\FinishCancellingCompetition;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\OrderLine;
use App\Models\Tenant\PostalEntry;
use App\Orders\RefundOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;
use Throwable;

/**
 * Cancels a competition before its draw and gives everyone their money back.
 *
 * start(): stops sales at once (the competition is marked cancelled, so it leaves the site and checkout refuses
 * it) and queues the refunds. finish() (the queued job, safe to run again): refunds every entered order line
 * (to the card, or as site credit; a refused card refund falls back to site credit so nobody is left out),
 * withdraws postal entries, and once no entries are left voids the competition in Verity with the public reason.
 *
 * Only while the competition is still open: once it has closed its entries are frozen for the draw. And not
 * once any of its instant wins have been played, because played entries can't be withdrawn.
 */
class CancelCompetition
{
    public function __construct(private RefundOrder $refund) {}

    public function start(Operator $operator, Competition $competition, string $reason, string $method): void
    {
        if (! $competition->isPublished()) {
            throw ValidationException::withMessages(['competition' => 'A draft can simply be deleted.']);
        }
        if ($competition->cancelled_at) {
            throw ValidationException::withMessages(['competition' => 'This competition is already cancelled.']);
        }
        $v = Verity::competition($competition->verity_ref);
        if (! in_array($v->status, ['draft', 'live', 'paused'], true) || ($v->closes_at && $v->closes_at->isPast())) {
            throw ValidationException::withMessages(['competition' => 'It has closed, so its entries are locked for the draw and it can’t be cancelled. Refund individual orders instead if you need to.']);
        }
        if ($this->playedEntries($v->id) > 0) {
            throw ValidationException::withMessages(['competition' => 'Some instant wins have already been played, so those entries can’t be withdrawn and it can’t be cancelled. You can close it early instead.']);
        }

        $competition->forceFill([
            'cancelled_at' => now(), 'cancel_reason' => $reason, 'cancel_refund_method' => $method,
            'cancel_report' => ['state' => 'refunding', 'refunded_lines' => 0, 'to_card_pence' => 0, 'to_credit_pence' => 0, 'fell_back' => 0, 'problems' => []],
        ])->save();

        FinishCancellingCompetition::dispatch($operator->id, $competition->id);
    }

    public function finish(Competition $competition): void
    {
        $report = $competition->cancel_report ?? [];
        $method = $competition->cancel_refund_method ?: 'original';
        $reason = 'Competition cancelled: '.$competition->cancel_reason;

        $lines = OrderLine::with('order')->where('competition_id', $competition->id)->where('status', 'entered')->whereNull('refunded_at')->orderBy('id')->get();
        foreach ($lines as $line) {
            try {
                $done = ($this->refund)($line->order, [$line->id], $method, $reason);
            } catch (ValidationException $e) {
                // The card refund was refused: give it as site credit instead, so nobody goes without.
                try {
                    $done = ($this->refund)($line->order, [$line->id], 'credit', $reason);
                    $report['fell_back'] = ($report['fell_back'] ?? 0) + 1;
                } catch (Throwable $e) {
                    $report['problems'][] = $line->order->reference.': '.$e->getMessage();

                    continue;
                }
            } catch (Throwable $e) {
                $report['problems'][] = $line->order->reference.': '.$e->getMessage();
                Log::error('Cancelling competition: refund failed', ['competition' => $competition->id, 'line' => $line->id, 'error' => $e->getMessage()]);

                continue;
            }
            $report['refunded_lines'] = ($report['refunded_lines'] ?? 0) + 1;
            $report['to_card_pence'] = ($report['to_card_pence'] ?? 0) + $done['card'];
            $report['to_credit_pence'] = ($report['to_credit_pence'] ?? 0) + $done['credit'];
        }

        foreach (PostalEntry::where('competition_id', $competition->id)->whereNotNull('entry_reference')->get() as $entry) {
            try {
                Verity::withdrawEntries('postal:'.$entry->id, $reason);
            } catch (Throwable $e) {
                $report['problems'][] = 'Postal entry '.$entry->name().': '.$e->getMessage();
            }
        }

        $voided = false;
        try {
            $voided = Verity::void($competition->verity_ref, mb_substr($reason, 0, 300));
        } catch (VerityException $e) {
            $report['problems'][] = $e->getMessage();
        }
        $report['state'] = $voided ? 'done' : 'needs_attention';
        $report['problems'] = array_values(array_unique($report['problems'] ?? []));
        $competition->forceFill(['cancel_report' => $report])->save();
    }

    private function playedEntries(int $verityId): int
    {
        // Reading Verity's tables is allowed; only writing to them is not (INTEGRATION.md §16).
        return DB::table('verity_entries')->where('competition_id', $verityId)->whereNotNull('revealed_at')->count();
    }
}
