<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RaffleLabs\Verity\Models\Competition as VerityCompetition;

/**
 * A competition on the operator's site. Until it is published it is only a draft here; publishing hands
 * the terms to Verity (App\Competitions\PublishCompetition) and from then on Verity's record decides its
 * status, sales and result, and the terms here can no longer be edited.
 */
class Competition extends Model
{
    public const DRAW_MODES = ['auto', 'live'];

    public const ALLOCATIONS = ['random', 'sequential', 'chosen'];

    /** Fields that become the published terms and are locked once Verity has them. */
    public const TERMS = ['ticket_price_pence', 'max_tickets', 'max_per_person', 'opens_at', 'closes_at', 'ticket_allocation'];

    protected $guarded = ['id', 'verity_ref', 'published_at'];

    /** The same defaults as the table, so a new model has them before it is reloaded. */
    protected $attributes = [
        'ticket_price_pence' => 0,
        'max_tickets' => 0,
        'draw_mode' => 'auto',
        'ticket_allocation' => 'random',
        'is_featured' => false,
        'is_mystery_box' => false,
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'gallery' => 'array',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'is_featured' => 'boolean',
            'ticket_price_pence' => 'integer',
            'max_tickets' => 'integer',
            'max_per_person' => 'integer',
            'cash_alternative_pence' => 'integer',
            'sale_price_pence' => 'integer',
            'sale_ends_at' => 'datetime',
            'bundles' => 'array',
            'cancelled_at' => 'datetime',
            'is_mystery_box' => 'boolean',
            'cancel_report' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function prizes(): HasMany
    {
        return $this->hasMany(CompetitionPrize::class)->orderBy('position');
    }

    public function endPrizes(): HasMany
    {
        return $this->prizes()->where('kind', CompetitionPrize::END);
    }

    public function instantPrizes(): HasMany
    {
        return $this->prizes()->where('kind', CompetitionPrize::INSTANT);
    }

    public function winners(): HasMany
    {
        return $this->hasMany(Winner::class)->orderBy('kind')->orderBy('position')->orderBy('id');
    }

    public function verity(): BelongsTo
    {
        return $this->belongsTo(VerityCompetition::class, 'verity_ref', 'ref');
    }

    public function isPublished(): bool
    {
        return $this->verity_ref !== null;
    }

    /**
     * draft (not published) · scheduled (published, opens later) · live · sold_out · paused · closed (awaiting
     * the draw) · drawn · carried (below its minimum, entries moved on) · void (closed with no entries) ·
     * cancelled (cancelled by the operator before its draw, everyone refunded: App\Competitions\CancelCompetition).
     */
    public function status(): string
    {
        if (! $this->isPublished()) {
            return 'draft';
        }
        if ($this->cancelled_at !== null) {
            return 'cancelled';
        }
        $v = $this->verity;
        if ($v === null) {
            return 'draft';
        }

        return match ($v->status) {
            'draft' => 'scheduled',
            'live' => $v->opens_at?->isFuture() ? 'scheduled' : ($v->remainingTickets() === 0 ? 'sold_out' : ($v->closes_at->isPast() ? 'closed' : 'live')),
            default => $v->status,
        };
    }

    public function ticketsSold(): int
    {
        return (int) ($this->verity?->tickets_sold ?? 0);
    }

    /** Listed on the site: published, not archived. */
    public function scopeListed(Builder $query): void
    {
        $query->whereNotNull('verity_ref')->whereNull('archived_at');
    }
}
