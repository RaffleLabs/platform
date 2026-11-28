<?php

namespace RaffleLabs\Verity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use RaffleLabs\Verity\Casts\SealedSeed;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Services\Beacon;

/**
 * One competition: its terms, its commitments and, once drawn, its result.
 *
 * Status flow: draft → live (→ paused) → closed → drawn; live → carried (closed below its minimum,
 * spec §13.3); live → void (closed with no entries and nothing to draw). Never backwards (guarded).
 *
 * @property int $id
 * @property bool $prize_choice spec §21: winners get prizes by their ranking
 * @property string $ref
 * @property string $slug
 * @property string $title
 * @property string $status
 * @property string $spec
 * @property string $draw_method verity | external (spec §16)
 * @property string|null $external_tool_name an external draw's random number tool (spec §16.2)
 * @property string|null $external_tool_url
 * @property string $ticket_allocation
 * @property int $ticket_price_pence
 * @property int $max_tickets
 * @property int|null $max_per_person
 * @property int $tickets_sold
 * @property int $winner_count
 * @property int|null $min_entries
 * @property int|null $carry_days
 * @property int|null $carried_into
 * @property Carbon|null $carried_at
 * @property Carbon|null $carry_done_at
 * @property Carbon|null $publish_at
 * @property Carbon|null $opens_at
 * @property Carbon $closes_at
 * @property string $server_seed
 * @property string $commitment
 * @property string|null $instant_table_hash
 * @property string|null $entries_hash
 * @property int|null $entries_count
 * @property string|null $beacon_source
 * @property int|null $beacon_planned_round
 * @property int|null $beacon_round
 * @property bool $beacon_late
 * @property string|null $beacon_randomness
 * @property string|null $beacon_signature
 * @property string|null $draw_seed
 * @property string|null $revealed_seed
 * @property Carbon|null $closed_at
 * @property Carbon|null $drawn_at
 * @property string|null $public_notice
 * @property array<string, mixed>|null $meta
 */
class Competition extends Model
{
    protected $table = 'verity_competitions';

    /** Spec §16: the engine draws on a drand round (the default). */
    public const METHOD_VERITY = 'verity';

    /** Spec §16: Verity seals the entries; the host draws on a livestream and records the winning ticket. */
    public const METHOD_EXTERNAL = 'external';

    protected $guarded = ['id'];

    public function isExternalDraw(): bool
    {
        return ($this->draw_method ?? self::METHOD_VERITY) === self::METHOD_EXTERNAL;
    }

    /** @return array{name:string, url:string}|null an external draw's random number tool (spec §16.2) */
    public function externalTool(): ?array
    {
        return $this->external_tool_name && $this->external_tool_url
            ? ['name' => (string) $this->external_tool_name, 'url' => (string) $this->external_tool_url] : null;
    }

    protected $hidden = ['server_seed'];

    protected function casts(): array
    {
        return [
            'server_seed' => SealedSeed::class,
            'prize_choice' => 'boolean',
            'beacon_late' => 'boolean',
            'meta' => 'array',
            'publish_at' => 'datetime',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'closed_at' => 'datetime',
            'drawn_at' => 'datetime',
            'carried_at' => 'datetime',
            'carry_done_at' => 'datetime',
            'tickets_sold' => 'integer',
            'max_tickets' => 'integer',
            'winner_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // The drand round a draw will use follows its closing time until entries close (spec §4.2).
        static::updating(function (Competition $c) {
            if ($c->isDirty('closes_at') && $c->beacon_planned_round !== null && in_array($c->getOriginal('status'), ['draft', 'live', 'paused'], true)) {
                $c->beacon_planned_round = app(Beacon::class)->plannedRound($c->closes_at);
            }
        });
    }

    /** @return HasMany<InstantPrize, $this> */
    public function instantPrizes(): HasMany
    {
        return $this->hasMany(InstantPrize::class, 'competition_id')->orderBy('sort');
    }

    /** @return HasMany<InstantTicket, $this> */
    public function instantTickets(): HasMany
    {
        return $this->hasMany(InstantTicket::class, 'competition_id');
    }

    /** @return HasMany<EndPrize, $this> */
    public function endPrizes(): HasMany
    {
        return $this->hasMany(EndPrize::class, 'competition_id')->orderBy('position');
    }

    /** @return HasMany<EntryGroup, $this> */
    public function entryGroups(): HasMany
    {
        return $this->hasMany(EntryGroup::class, 'competition_id');
    }

    /** @return HasMany<Entry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'competition_id');
    }

    /** @return HasMany<Winner, $this> */
    public function winners(): HasMany
    {
        return $this->hasMany(Winner::class, 'competition_id');
    }

    /** @return BelongsTo<Competition, $this> */
    public function carriedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'carried_into');
    }

    public function hasInstantWins(): bool
    {
        return $this->instant_table_hash !== null || $this->instantPrizes()->exists();
    }

    /** VERITY-3: a ticket label may carry several entries (label #1, #2 …), and entries record their origin. */
    public function takesSeveralPerLabel(): bool
    {
        return Specs::hasOrigins($this->spec);
    }

    public function isOpenForEntries(): bool
    {
        return $this->status === 'live'
            && $this->closes_at->isFuture()
            && ($this->opens_at === null || ! $this->opens_at->isFuture())
            && $this->tickets_sold < $this->max_tickets;
    }

    public function remainingTickets(): int
    {
        return max(0, $this->max_tickets - $this->tickets_sold);
    }
}
