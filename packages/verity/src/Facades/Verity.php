<?php

namespace RaffleLabs\Verity\Facades;

use Illuminate\Support\Facades\Facade;
use RaffleLabs\Verity\VerityEngine;

/**
 * @method static \RaffleLabs\Verity\Models\Competition publish(array<string, mixed> $terms, array<int, array<string, mixed>> $endPrizes = [], array<int, array<string, mixed>> $instantPrizes = [], bool $live = true)
 * @method static \RaffleLabs\Verity\Models\Competition setExternalTool(\RaffleLabs\Verity\Models\Competition $competition, string $name, string $url, string $by = '')
 * @method static \RaffleLabs\Verity\Models\Competition goLive(\RaffleLabs\Verity\Models\Competition|string $competition)
 * @method static \RaffleLabs\Verity\Models\InstantAddition addInstantPrizes(\RaffleLabs\Verity\Models\Competition|string $competition, array<int, array<string, mixed>> $prizes, string $reason, string $by = '', int $waitSeconds = 30)
 * @method static \RaffleLabs\Verity\Models\InstantAddition sealInstantAddition(\RaffleLabs\Verity\Models\InstantAddition $addition)
 * @method static \RaffleLabs\Verity\Models\Competition|null find(string $refOrSlug)
 * @method static \RaffleLabs\Verity\Models\Competition competition(\RaffleLabs\Verity\Models\Competition|string $competition)
 * @method static \RaffleLabs\Verity\Models\EntryGroup addEntries(\RaffleLabs\Verity\Models\Competition|string $competition, string $ownerRef, int $quantity, array<string, mixed> $options = [])
 * @method static \RaffleLabs\Verity\Models\EntryGroup addPostalEntry(\RaffleLabs\Verity\Models\Competition|string $competition, string $ownerRef, array<string, mixed> $options = [])
 * @method static \RaffleLabs\Verity\Models\EntryGroup withdrawEntries(\RaffleLabs\Verity\Models\EntryGroup|string $group, string $reason)
 * @method static array<int, array<string, mixed>> entriesFor(\RaffleLabs\Verity\Models\Competition|string $competition, string $ownerRef)
 * @method static \RaffleLabs\Verity\Models\Competition close(\RaffleLabs\Verity\Models\Competition|string $competition, ?string $reason = null)
 * @method static bool void(\RaffleLabs\Verity\Models\Competition|string $competition, string $reason = 'no entries')
 * @method static \RaffleLabs\Verity\Models\Competition extend(\RaffleLabs\Verity\Models\Competition|string $competition, \DateTimeInterface $until, string $reason)
 * @method static \RaffleLabs\Verity\Models\Competition draw(\RaffleLabs\Verity\Models\Competition|string $competition)
 * @method static \RaffleLabs\Verity\Models\Redraw|null redraw(\RaffleLabs\Verity\Models\Winner $winner, string $reason, string $by = '', string $approvedBy = '')
 * @method static \RaffleLabs\Verity\Models\Winner forfeit(\RaffleLabs\Verity\Models\Winner $winner, string $reason, string $by = '', string $approvedBy = '')
 * @method static \RaffleLabs\Verity\Models\Redraw runRedraw(\RaffleLabs\Verity\Models\Redraw $redraw)
 * @method static array<string, mixed> play(\RaffleLabs\Verity\Models\Entry|int $entry)
 * @method static array<string, mixed>|null playNext(\RaffleLabs\Verity\Models\Competition|string $competition, string $ownerRef)
 * @method static array<string, mixed> playGroup(\RaffleLabs\Verity\Models\EntryGroup|string $group, int $max = 100)
 * @method static array<string, mixed> verification(\RaffleLabs\Verity\Models\Competition|string $competition, bool $withAudit = true)
 * @method static array<int, array<string, mixed>> auditEvents(\RaffleLabs\Verity\Models\Competition|string|null $competition = null, int $limit = 200)
 * @method static array<string, string> fingerprint()
 * @method static void schedule(\Illuminate\Console\Scheduling\Schedule $schedule)
 *
 * @see VerityEngine
 */
class Verity extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return VerityEngine::class;
    }
}
