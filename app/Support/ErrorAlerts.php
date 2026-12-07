<?php

namespace App\Support;

use App\Tenancy\CurrentOperator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emails RaffleLabs when something breaks (config platform.error_alert_emails), so problems on an operator's
 * site are known about before the operator rings. Each distinct error is emailed at most once every 30 minutes,
 * and sending the alert can never cause a second error.
 */
final class ErrorAlerts
{
    public const QUIET_MINUTES = 30;

    public static function report(Throwable $e): void
    {
        try {
            $to = config('platform.error_alert_emails', []);
            if ($to === [] || app()->runningUnitTests() && ! config('platform.error_alerts_in_tests', false)) {
                return;
            }
            $signature = sha1($e::class.'|'.$e->getFile().'|'.$e->getLine());
            if (! Cache::add('error-alert:'.$signature, true, now()->addMinutes(self::QUIET_MINUTES))) {
                return;
            }

            $operator = app(CurrentOperator::class)->has() ? app(CurrentOperator::class)->get() : null;
            $request = app()->bound('request') && ! app()->runningInConsole() ? request() : null;
            $lines = [
                class_basename($e).': '.Str::limit($e->getMessage(), 500),
                '',
                'Where: '.str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine(),
                'Site: '.($operator ? $operator->name.' ('.$operator->slug.')' : 'platform'),
                'Address: '.($request ? $request->method().' '.$request->fullUrl() : 'background job or command'),
                'When: '.now()->timezone('Europe/London')->format('j M Y H:i:s'),
                'Server: '.gethostname().' ('.app()->environment().')',
                '',
                'Repeats of this error are not emailed for '.self::QUIET_MINUTES.' minutes. The full details are in the log.',
                '',
                Str::limit($e->getTraceAsString(), 4000),
            ];

            Mail::raw(implode("\n", $lines), function ($m) use ($to, $e) {
                $m->to($to)->subject('[RaffleLabs '.app()->environment().'] '.class_basename($e).': '.Str::limit($e->getMessage(), 90));
            });
        } catch (Throwable) {
            // Never let the alert itself break anything.
        }
    }
}
