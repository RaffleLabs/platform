<?php

namespace App\Storefront;

use App\Tenancy\CurrentOperator;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails to an operator's customers: from the operator's name (on the platform's sending address) with
 * replies going to the operator. Sent after the surrounding transaction commits; a mail failure is logged
 * and never undoes an order or a win.
 */
class Mailer
{
    public function __construct(private CurrentOperator $current) {}

    public function send(string $to, Mailable $mail): void
    {
        $operator = $this->current->get();
        if ($operator !== null) {
            $mail->from(config('mail.from.address'), $operator->name);
            if ($operator->contact_email) {
                $mail->replyTo($operator->contact_email, $operator->name);
            }
        }
        DB::afterCommit(function () use ($to, $mail) {
            try {
                Mail::to($to)->send($mail);
            } catch (\Throwable $e) {
                Log::error('Customer email not sent', ['to' => $to, 'mail' => $mail::class, 'error' => $e->getMessage()]);
            }
        });
    }
}
