<?php

namespace App\Storefront;

use Illuminate\Support\Facades\DB;

/**
 * Who's on the site right now, for the operator's live dashboard. The storefront pings once a minute while a
 * page is open; we keep a hash of the session (never who they are), the page and the time, for 15 minutes.
 */
class Presence
{
    public const ONLINE_SECONDS = 150;

    public function seen(string $sessionId, string $path): void
    {
        DB::table('site_presence')->upsert(
            [['visitor' => sha1('presence|'.$sessionId), 'path' => mb_substr($path, 0, 191), 'seen_at' => now()]],
            ['visitor'], ['path', 'seen_at'],
        );
        if (random_int(1, 50) === 1) {
            DB::table('site_presence')->where('seen_at', '<', now()->subMinutes(15))->delete();
        }
    }

    /** @return array{online:int, pages:list<array{path:string, count:int}>} */
    public function now(): array
    {
        $since = now()->subSeconds(self::ONLINE_SECONDS);
        $pages = DB::table('site_presence')->where('seen_at', '>=', $since)->selectRaw('path, COUNT(*) as n')
            ->groupBy('path')->orderByDesc('n')->limit(6)->get();

        return [
            'online' => (int) DB::table('site_presence')->where('seen_at', '>=', $since)->count(),
            'pages' => $pages->map(fn ($p) => ['path' => (string) $p->path, 'count' => (int) $p->n])->all(),
        ];
    }
}
