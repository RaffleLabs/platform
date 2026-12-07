<?php

namespace App\Console\Commands;

use App\Http\Controllers\Storefront\UnsubscribeController;
use App\Mail\CustomerNotice;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\SavedBasket;
use App\Models\Tenant\Winner;
use App\Storefront\Emails;
use App\Storefront\Listing;
use App\Storefront\Mailer;
use App\Storefront\Push;
use App\Support\LocalTime;
use App\Tenancy\OperatorDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RaffleLabs\Verity\Facades\Verity;
use Throwable;

/**
 * The automatic customer emails (App\Storefront\Emails), every 10 minutes for every live site:
 * draw results after each draw, closing-soon (at most once a day each), and basket reminders.
 */
class SendCustomerEmails extends Command
{
    protected $signature = 'emails:customers {--operator= : One site (its slug)}';

    protected $description = 'Send draw results, closing-soon and basket reminder emails';

    public function handle(OperatorDatabase $databases, Mailer $mailer): int
    {
        $sent = 0;
        Operator::query()->whereNotNull('database_provisioned_at')->where('status', 'live')
            ->when($this->option('operator'), fn ($q, $slug) => $q->where('slug', $slug))
            ->each(function (Operator $operator) use ($databases, $mailer, &$sent) {
                try {
                    $sent += $databases->run($operator, fn () => $this->drawResults($operator, $mailer)
                        + $this->closingSoon($operator, $mailer)
                        + $this->basketReminders($operator, $mailer));
                } catch (Throwable $e) {
                    report($e);
                }
            });
        $this->info("Sent {$sent} email(s).");

        return self::SUCCESS;
    }

    private function drawResults(Operator $operator, Mailer $mailer): int
    {
        $sent = 0;
        $drawn = Competition::with('verity')->whereNotNull('verity_ref')->whereNull('results_emailed_at')->whereNull('cancelled_at')
            ->where('closes_at', '>=', now()->subDays(3))->get()->filter(fn (Competition $c) => $c->status() === 'drawn');
        foreach ($drawn as $competition) {
            if (! Emails::on($operator, 'draw_results')) {
                $competition->forceFill(['results_emailed_at' => now()])->save();

                continue;
            }
            $winners = Winner::where('competition_id', $competition->id)->where('kind', 'end')->orderBy('position')->get();
            $winnerIds = $winners->pluck('customer_id')->filter()->all();
            $shown = $winners->map(fn (Winner $w) => ['prize' => $w->prize_name, 'ticket' => $w->ticket_number, 'name' => $w->display_name])->all();
            $next = Competition::with('verity')->listed()->whereNull('cancelled_at')->orderBy('closes_at')->get()
                ->first(fn (Competition $c) => $c->status() === 'live')?->title;

            // Everyone holding entries (read from Verity; never written).
            $verityId = Verity::competition($competition->verity_ref)->id;
            $ids = DB::table('verity_entry_groups')->where('competition_id', $verityId)->whereNull('withdrawn_at')
                ->where('owner_ref', 'like', 'customer:%')->distinct()->pluck('owner_ref')->map(fn ($r) => (int) substr($r, 9))->all();
            Customer::whereIn('id', $ids)->each(function (Customer $customer) use ($competition, $operator, $shown, $winnerIds, $next, $mailer, &$sent) {
                if ($customer->isClosed() || ! Emails::claim($customer, 'draw_results', (string) $competition->id)) {
                    return;
                }
                $won = in_array($customer->id, $winnerIds, true);
                app(Push::class)->toCustomer($customer, $won ? 'You’ve won! 🎉' : 'Draw result', $won ? "Your ticket won in {$competition->title}" : "{$competition->title} has been drawn. See the winning ticket.", $operator->url('/competitions/'.$competition->slug));
                $mailer->send($customer->email, new CustomerNotice('draw_results', $won ? "You’ve won {$competition->title}!" : "Draw result: {$competition->title}", [
                    'competition' => $competition, 'winners' => $shown, 'won' => $won, 'next' => $next,
                    'verifyUrl' => $operator->url('/verify/'.$competition->verity_ref),
                ]));
                $sent++;
            });
            $competition->forceFill(['results_emailed_at' => now()])->save();
        }

        return $sent;
    }

    private function closingSoon(Operator $operator, Mailer $mailer): int
    {
        if (! Emails::on($operator, 'closing_soon')) {
            return 0;
        }
        $closing = Competition::with('verity', 'prizes')->listed()->whereNull('cancelled_at')
            ->whereBetween('closes_at', [now()->addMinutes(20), now()->addHours(3)])->orderBy('closes_at')->get()
            ->filter(fn (Competition $c) => $c->status() === 'live')->take(6);
        if ($closing->isEmpty()) {
            return 0;
        }
        $list = $closing->map(fn (Competition $c) => [
            'title' => $c->title, 'url' => $operator->url('/competitions/'.$c->slug),
            'price' => (new Listing($c))->price(), 'closes' => LocalTime::human($c->closes_at),
        ])->values()->all();
        $day = now()->timezone('Europe/London')->toDateString();
        $sent = 0;
        Customer::where('marketing_opt_in', true)->each(function (Customer $customer) use ($list, $day, $mailer, &$sent) {
            if (! $customer->canBeMarketedTo() || ! Emails::claim($customer, 'closing_soon', $day)) {
                return;
            }
            $mailer->send($customer->email, new CustomerNotice('closing_soon', 'Closing soon: '.$list[0]['title'].(count($list) > 1 ? ' and more' : ''), ['competitions' => $list], UnsubscribeController::url($customer)));
            $sent++;
        });

        return $sent;
    }

    private function basketReminders(Operator $operator, Mailer $mailer): int
    {
        if (! Emails::on($operator, 'basket_reminder')) {
            return 0;
        }
        $sent = 0;
        SavedBasket::with('customer')->whereNull('reminded_at')->whereBetween('updated_at', [now()->subDay(), now()->subHour()])
            ->each(function (SavedBasket $basket) use ($mailer, &$sent) {
                $basket->forceFill(['reminded_at' => now()])->save();
                $customer = $basket->customer;
                if (! $customer?->canBeMarketedTo() || Order::where('customer_id', $customer->id)->where('created_at', '>=', $basket->updated_at)->exists()) {
                    return;
                }
                $lines = Competition::with('verity')->listed()->whereNull('cancelled_at')->whereIn('id', array_keys($basket->lines))->get()
                    ->filter(fn (Competition $c) => $c->status() === 'live')
                    ->map(fn (Competition $c) => ['title' => $c->title, 'quantity' => (int) ($basket->lines[$c->id]['quantity'] ?? 1), 'closes' => LocalTime::human($c->closes_at)])
                    ->values()->all();
                if ($lines === [] || ! Emails::claim($customer, 'basket_reminder', (string) $basket->updated_at?->timestamp)) {
                    return;
                }
                $mailer->send($customer->email, new CustomerNotice('basket_reminder', 'Your tickets are waiting', ['lines' => $lines], UnsubscribeController::url($customer)));
                $sent++;
            });

        return $sent;
    }
}
