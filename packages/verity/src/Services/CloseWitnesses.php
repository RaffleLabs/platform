<?php

namespace RaffleLabs\Verity\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Mail\PlainNotice;
use RaffleLabs\Verity\Models\AuditEvent;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Redraw;

/**
 * Threat model G-8. A close's time is the server's own statement: someone with root could keep
 * entries open past the drand round, look at it, change the entries and write a close dated
 * before the round. So, the moment a drawn competition closes, its close record is witnessed by
 * parties outside the server:
 *
 *  - RFC 3161: a timestamp authority (VERITY_TSA_URL) signs the time it saw the close's imprint.
 *    The signed TimeStampResp is published; anyone can check it with `openssl ts -verify`, and
 *    the verifiers check its time is before the drand round was published.
 *  - Email: the close record goes to the anchor recipients (VERITY_ANCHOR_EMAILS) straight away,
 *    as the daily anchor does; their mail servers date it.
 *
 * imprint = SHA-256("VERITY-close|{ref}|{seq}|{event hash}|{entries_hash}|{beacon_round}") of the
 * competition.closed event. A witness never blocks or changes a draw: a failure is recorded,
 * shown and alerted.
 */
final class CloseWitnesses
{
    public static function imprint(Competition $c, AuditEvent $closed): string
    {
        return hash('sha256', "VERITY-close|{$c->ref}|{$closed->seq}|{$closed->hash}|{$c->entries_hash}|{$c->beacon_round}");
    }

    public function witness(Competition $c): void
    {
        if ((int) $c->winner_count === 0 || DB::table('verity_close_witnesses')->where('competition_id', $c->id)->whereNull('redraw_id')->exists()) {
            return; // nothing is drawn from a round, or already witnessed
        }
        // A draw carried over below its minimum (D2) is witnessed the same way: its frozen list and the time it closed.
        $closed = AuditEvent::query()->where('competition_id', $c->id)->whereIn('type', ['competition.closed', 'competition.carried'])->orderByDesc('seq')->first();
        if (! $closed) {
            return;
        }
        $imprint = self::imprint($c, $closed);
        $rows = [];
        if ($url = config('verity.tsa_url')) {
            $rows[] = ['kind' => 'rfc3161'] + $this->timestamp($url, $imprint);
        }
        if ($to = config('verity.anchor_recipients')) {
            $rows[] = ['kind' => 'email'] + $this->email($to, $c, $closed, $imprint);
        }
        if (! $rows) {
            return; // nothing configured (verity:check warns in production)
        }
        foreach ($rows as $r) {
            DB::table('verity_close_witnesses')->insert($r + ['competition_id' => $c->id, 'imprint' => $imprint, 'created_at' => now(), 'updated_at' => now()]);
        }
        AuditLog::record('close.witnessed', [
            'competition' => $c->ref,
            'imprint' => $imprint,
            'closed_seq' => (int) $closed->seq,
            ...self::outcome($rows),
        ], $c);
        $failed = collect($rows)->where('ok', false)->pluck('detail', 'kind')->all();
        Alerts::track('close-witness', $failed ? ["{$c->ref} close witness" => implode('; ', $failed)] : [], 'A draw\'s close could not be witnessed', 'All clear: draw closes are witnessed again');
    }

    /**
     * The same witnesses for an R2 redraw's schedule (docs/verity/SPEC.md §5.6.1): proof from
     * outside the server that the forfeit and its drand round were fixed before that round was out.
     * imprint = SHA-256("VERITY-redraw|{ref}|{n}|{seq}|{event hash}|{eligible_hash}|{beacon_round}") of
     * the draw.redraw_scheduled event.
     */
    public static function redrawImprint(Competition $c, Redraw $r, AuditEvent $scheduled): string
    {
        return hash('sha256', "VERITY-redraw|{$c->ref}|{$r->number}|{$scheduled->seq}|{$scheduled->hash}|{$r->eligible_hash}|{$r->beacon_round}");
    }

    public function witnessRedraw(Redraw $r): void
    {
        $c = $r->competition;
        $scheduled = AuditEvent::query()->where('seq', $r->schedule_seq)->where('type', 'draw.redraw_scheduled')->first();
        if (! $scheduled || DB::table('verity_close_witnesses')->where('redraw_id', $r->id)->exists()) {
            return;
        }
        $imprint = self::redrawImprint($c, $r, $scheduled);
        $rows = [];
        if ($url = config('verity.tsa_url')) {
            $rows[] = ['kind' => 'rfc3161'] + $this->timestamp($url, $imprint);
        }
        if ($to = config('verity.anchor_recipients')) {
            $round = $r->beacon_round ? (int) $r->beacon_round : null;
            $rows[] = ['kind' => 'email'] + $this->send($to, (int) $scheduled->seq,
                "Verity: redraw {$r->number} scheduled for {$c->title} ({$c->ref})\n\n"
                ."Forfeited ticket: {$r->forfeited_ticket} (place {$r->position})\n"
                ."Eligible entries: {$r->eligible_count}\nEligible list hash: {$r->eligible_hash}\n"
                ."Audit record: seq {$scheduled->seq}, hash {$scheduled->hash}\n"
                .($round ? "drand round: {$round}, published at ".gmdate('Y-m-d\TH:i:s\Z', Drand::roundTime($round))."\n" : '')
                ."Imprint: {$imprint}\n\n"
                ."Keep this email. It shows the redraw was fixed before the drand round above was published.\n");
        }
        if (! $rows) {
            return;
        }
        foreach ($rows as $row) {
            DB::table('verity_close_witnesses')->insert($row + ['competition_id' => $c->id, 'redraw_id' => $r->id, 'imprint' => $imprint, 'created_at' => now(), 'updated_at' => now()]);
        }
        AuditLog::record('redraw.witnessed', [
            'competition' => $c->ref,
            'redraw' => (int) $r->number,
            'imprint' => $imprint,
            'scheduled_seq' => (int) $scheduled->seq,
            ...self::outcome($rows),
        ], $c);
        $failed = collect($rows)->where('ok', false)->pluck('detail', 'kind')->all();
        Alerts::track('redraw-witness', $failed ? ["{$c->ref} redraw {$r->number} witness" => implode('; ', $failed)] : [], 'A redraw could not be witnessed', 'All clear: redraws are witnessed again');
    }

    /**
     * What a close.witnessed / redraw.witnessed record says about its witnesses.
     *
     * @param  array<int, array{kind: string, ok: bool, witnessed_at?: ?Carbon, token?: ?string, detail?: ?string}>  $rows
     * @return array{tsa_ok: bool, tsa_time: string, mailed: bool}
     */
    private static function outcome(array $rows): array
    {
        $tsa = collect($rows)->firstWhere('kind', 'rfc3161');

        return [
            'tsa_ok' => (bool) ($tsa['ok'] ?? false),
            'tsa_time' => isset($tsa['witnessed_at']) && $tsa['ok'] ? $tsa['witnessed_at']->utc()->format('Y-m-d\TH:i:s\Z') : '',
            'mailed' => (bool) (collect($rows)->firstWhere('kind', 'email')['ok'] ?? false),
        ];
    }

    /** @return array{ok:bool, witnessed_at:?Carbon, token:?string, detail:?string} */
    private function timestamp(string $url, string $imprint): array
    {
        try {
            $res = Http::timeout(8)->withBody(self::request($imprint), 'application/timestamp-query')->post($url);
            $body = $res->body();
            if (! $res->successful() || $body === '') {
                return ['ok' => false, 'witnessed_at' => null, 'token' => null, 'detail' => "TSA answered {$res->status()}"];
            }
            $reply = base64_encode($body); // the TSA's signed reply: public, published for anyone to check
            $time = self::grantedTime($body, $imprint);
            if (! $time) {
                return ['ok' => false, 'witnessed_at' => null, 'token' => $reply, 'detail' => 'TSA reply not granted or not for this imprint'];
            }

            return ['ok' => true, 'witnessed_at' => $time, 'token' => $reply, 'detail' => null];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'witnessed_at' => null, 'token' => null, 'detail' => mb_substr('TSA unreachable: '.$e->getMessage(), 0, 400)];
        }
    }

    /**
     * @param  array<int, string>  $to
     * @return array{ok:bool, witnessed_at:?Carbon, token:null, detail:?string}
     */
    private function email(array $to, Competition $c, AuditEvent $closed, string $imprint): array
    {
        $round = $c->beacon_round ? (int) $c->beacon_round : null;
        $body = "Verity: entries closed for {$c->title} ({$c->ref})\n\n"
            .'Closed at: '.$c->closed_at?->utc()->format('Y-m-d\TH:i:s\Z')."\n"
            ."Entries: {$c->entries_count}\nEntries hash: {$c->entries_hash}\n"
            ."Audit record: seq {$closed->seq}, hash {$closed->hash}\n"
            .($round ? "drand round: {$round}, published at ".gmdate('Y-m-d\TH:i:s\Z', Drand::roundTime($round))."\n" : '')
            ."Imprint: {$imprint}\n\n"
            ."Keep this email. It shows the entry list was fixed before the drand round above was published.\n";

        return $this->send($to, (int) $closed->seq, $body);
    }

    /**
     * @param  array<int, string>  $to
     * @return array{ok:bool, witnessed_at:?Carbon, token:null, detail:?string}
     */
    private function send(array $to, int $seq, string $body): array
    {
        try {
            Mail::to($to)->send(new PlainNotice("Verity audit record {$seq}", $body));

            return ['ok' => true, 'witnessed_at' => now(), 'token' => null, 'detail' => null];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'witnessed_at' => null, 'token' => null, 'detail' => mb_substr('Email failed: '.$e->getMessage(), 0, 400)];
        }
    }

    /** RFC 3161 TimeStampReq (DER): v1, SHA-256 message imprint, a random nonce, certReq true. */
    public static function request(string $imprintHex): string
    {
        $seq = fn (string $c) => "\x30".self::len(strlen($c)).$c;
        $sha256 = "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01"."\x05\x00";
        $imprint = $seq($seq($sha256)."\x04\x20".hex2bin($imprintHex));
        $nonce = "\x00".random_bytes(8); // positive

        return $seq("\x02\x01\x01".$imprint."\x02".self::len(strlen($nonce)).$nonce."\x01\x01\xff");
    }

    /**
     * The genTime of a granted TimeStampResp for this imprint, or null. Granted = PKIStatus 0 or 1;
     * the imprint must appear in the token's TSTInfo, and genTime is the GeneralizedTime after it
     * (TSTInfo: version, policy, messageImprint, serialNumber, genTime). The TSA's signature isn't
     * checked here (no CMS verification in PHP): it's published for anyone to check with openssl.
     */
    public static function grantedTime(string $der, string $imprintHex): ?Carbon
    {
        if (! preg_match('/^\x30/', $der) || ! preg_match('/\x30.{1,3}?\x02\x01([\x00\x01])/s', substr($der, 0, 12), $m)) {
            return null;
        }
        $at = strpos($der, "\x04\x20".hex2bin($imprintHex));
        if ($at === false) {
            return null;
        }
        if (! preg_match('/\x18(.)(\d{14}(?:\.\d+)?Z)/s', substr($der, $at + 34), $t) || ord($t[1]) !== strlen($t[2])) {
            return null;
        }

        return Carbon::createFromFormat('YmdHis', substr($t[2], 0, 14), 'UTC');
    }

    private static function len(int $n): string
    {
        return $n < 128 ? chr(max(0, $n)) : ($n < 256 ? "\x81".chr($n) : "\x82".pack('n', $n));
    }
}
