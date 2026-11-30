<?php

namespace App\Providers;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AuditQueriesProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! env('AUDIT_QUERIES')) {
            return;
        }
        $n = 0;
        $ms = 0.0;
        $sqls = [];
        DB::listen(function ($q) use (&$n, &$ms, &$sqls) {
            $n++;
            $ms += $q->time;
            $sqls[] = $q->sql;
        });
        Event::listen(RequestHandled::class, function ($e) use (&$n, &$ms, &$sqls) {
            $e->response->headers->set('X-Q', $n);
            $e->response->headers->set('X-Q-Ms', round($ms, 1));
            $dup = collect($sqls)->countBy()->filter(fn ($c) => $c > 2)->sortDesc()->take(3);
            $e->response->headers->set('X-Q-Dup', $dup->map(fn ($c, $s) => $c.'x '.substr($s, 0, 110))->implode(' || '));
        });
    }
}
