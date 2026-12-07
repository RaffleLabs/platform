<?php

namespace App\Competitions;

use App\Models\Operator;
use App\Models\Tenant\Competition;
use App\Models\Tenant\CompetitionPrize;
use App\Models\Tenant\PostalEntry;
use App\Models\Tenant\Winner;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Storage;

/** What the operator admin pages get for a competition. */
final class CompetitionPresenter
{
    /** @return array<string, mixed> */
    public static function row(Competition $c): array
    {
        return [
            'id' => $c->id,
            'title' => $c->title,
            'ref' => $c->verity_ref,
            'status' => $c->status(),
            'category' => $c->category?->name,
            'ticket_price_pence' => $c->ticket_price_pence,
            'max_tickets' => $c->max_tickets,
            'sold' => $c->ticketsSold(),
            'closes_at' => LocalTime::iso($c->closes_at),
            'image_url' => self::imageUrl($c->image_path),
            'is_featured' => $c->is_featured,
            'archived' => $c->archived_at !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Competition $c, Operator $operator): array
    {
        $v = $c->verity;

        return self::row($c) + [
            'slug' => $c->slug,
            'subtitle' => $c->subtitle,
            'draw_mode' => $c->draw_mode,
            'ticket_allocation' => $c->ticket_allocation,
            'max_per_person' => $c->max_per_person,
            'opens_at' => LocalTime::iso($c->opens_at),
            'published_at' => LocalTime::iso($c->published_at),
            'cash_alternative_pence' => $c->cash_alternative_pence,
            'commitment' => $v?->commitment,
            'beacon_round' => $v?->beacon_round ? (int) $v->beacon_round : null,
            'drawn_at' => LocalTime::iso($v?->drawn_at),
            'site_url' => $c->isPublished() ? $operator->url('/competitions/'.$c->slug) : null,
            'verify_url' => $c->isPublished() ? $operator->url('/verify/'.$c->verity_ref) : null,
            'prizes' => $c->prizes->map(fn (CompetitionPrize $p) => [
                'id' => $p->id, 'kind' => $p->kind, 'name' => $p->name, 'value_pence' => $p->value_pence, 'quantity' => $p->quantity,
            ])->values(),
            'winners' => $c->winners->map(fn (Winner $w) => self::winner($w))->values(),
            'cancellable' => $c->isPublished() && $c->cancelled_at === null && in_array($c->status(), ['scheduled', 'live', 'sold_out', 'paused'], true),
            'cancellation' => $c->cancelled_at ? [
                'at' => LocalTime::iso($c->cancelled_at),
                'reason' => $c->cancel_reason,
                'method' => $c->cancel_refund_method,
                'report' => $c->cancel_report,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function form(Competition $c, Operator $operator): array
    {
        return [
            'id' => $c->id,
            'published' => $c->isPublished(),
            'status' => $c->status(),
            'title' => $c->title,
            'subtitle' => $c->subtitle,
            'description' => $c->description,
            'category_id' => $c->category_id,
            'ticket_price' => self::pounds($c->ticket_price_pence),
            'max_tickets' => $c->max_tickets ?: '',
            'max_per_person' => $c->max_per_person ?? '',
            'opens_at' => LocalTime::toInput($c->opens_at) ?? '',
            'closes_at' => LocalTime::toInput($c->closes_at) ?? '',
            'draw_mode' => $c->draw_mode,
            'ticket_allocation' => $c->ticket_allocation,
            'cash_alternative' => self::pounds($c->cash_alternative_pence),
            'is_featured' => $c->is_featured,
            'is_mystery_box' => $c->is_mystery_box,
            'instant_game' => $c->instant_game ?? '',
            'instant_game_skin' => $c->instant_game_skin ?? '',
            'sale_price' => self::pounds($c->sale_price_pence),
            'sale_ends_at' => LocalTime::toInput($c->sale_ends_at) ?? '',
            'bundles' => collect($c->bundles ?? [])->map(fn ($b) => ['quantity' => $b['quantity'], 'price' => self::pounds($b['price_pence'])])->values(),
            'image_url' => self::imageUrl($c->image_path),
            'gallery' => collect((array) $c->gallery)->map(fn ($p) => ['path' => $p, 'url' => self::imageUrl($p)])->values(),
            'prizes' => $c->prizes->map(fn (CompetitionPrize $p) => [
                'id' => $p->id, 'kind' => $p->kind, 'name' => $p->name, 'description' => $p->description ?? '',
                'value' => self::pounds($p->value_pence), 'quantity' => $p->quantity, 'prize_type' => $p->prize_type ?? 'item',
            ])->values(),
        ];
    }

    /** @return array<string, mixed> */
    public static function winner(Winner $w): array
    {
        return [
            'id' => $w->id,
            'kind' => $w->kind,
            'position' => $w->position,
            'ticket_number' => $w->ticket_number,
            'prize_name' => $w->prize_name,
            'prize_value_pence' => $w->prize_value_pence,
            'owner_ref' => $w->owner_ref,
            'display_name' => $w->display_name,
            'claim_status' => $w->claim_status,
            'notes' => $w->notes,
            'won_at' => LocalTime::iso($w->won_at),
            'customer' => $w->relationLoaded('customer') && $w->customer
                ? ['id' => $w->customer->id, 'name' => $w->customer->name(), 'email' => $w->customer->email] : null,
            'public_name' => $w->publicName(),
            // A free postal entrant without an account: the name and postcode from their envelope.
            'postal' => str_starts_with((string) $w->owner_ref, 'postal:')
                ? (fn ($p) => $p ? ['name' => $p->name(), 'postcode' => $p->postcode] : null)(PostalEntry::find((int) substr($w->owner_ref, 7)))
                : null,
        ];
    }

    public static function imageUrl(?string $path): ?string
    {
        return $path ? Storage::disk(config('platform.media_disk'))->url($path) : null;
    }

    private static function pounds(?int $pence): string
    {
        if ($pence === null) {
            return '';
        }

        return $pence % 100 === 0 ? (string) intdiv($pence, 100) : number_format($pence / 100, 2, '.', '');
    }
}
