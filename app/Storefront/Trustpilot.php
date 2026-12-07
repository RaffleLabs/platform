<?php

namespace App\Storefront;

use App\Models\Operator;
use Illuminate\Mail\Mailable;

/**
 * Trustpilot review invitations through Trustpilot's Automatic Feedback Service: a copy of the order or win email
 * goes (BCC) to the operator's unique Trustpilot address, and Trustpilot invites the customer to review.
 * Settings in operators.emails: trustpilot_bcc (the address from Trustpilot) and trustpilot_when (off | wins | orders).
 */
class Trustpilot
{
    public const WHEN = ['off' => 'Off', 'wins' => 'After a win', 'orders' => 'After every order'];

    /** @return array{bcc:string, when:string} */
    public static function settings(Operator $operator): array
    {
        $e = $operator->emails ?? [];

        return ['bcc' => (string) ($e['trustpilot_bcc'] ?? ''), 'when' => in_array($e['trustpilot_when'] ?? 'off', array_keys(self::WHEN), true) ? ($e['trustpilot_when'] ?? 'off') : 'off'];
    }

    /** Adds the BCC when this kind of email ('order' or 'win') should invite a review. */
    public static function invite(?Operator $operator, Mailable $mail, string $kind): Mailable
    {
        if ($operator === null) {
            return $mail;
        }
        $s = self::settings($operator);
        $on = $s['bcc'] !== '' && ($s['when'] === 'orders' || ($s['when'] === 'wins' && $kind === 'win'));
        if ($on && filter_var($s['bcc'], FILTER_VALIDATE_EMAIL)) {
            $mail->bcc($s['bcc']);
        }

        return $mail;
    }
}
