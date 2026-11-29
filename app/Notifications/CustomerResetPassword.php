<?php

namespace App\Notifications;

use App\Tenancy\CurrentOperator;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Password reset for a customer, linking back to the operator's own site. */
class CustomerResetPassword extends Notification
{
    public string $host;

    public string $operatorName;

    public function __construct(public string $token)
    {
        // Captured now, while the operator's site is the current request.
        $operator = app(CurrentOperator::class)->get();
        $this->host = $operator?->primaryHost() ?? (string) request()->getHost();
        $this->operatorName = $this->operatorName ?? config('app.name');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = 'https://'.$this->host.'/reset-password/'.$this->token.'?email='.urlencode($notifiable->email);

        return (new MailMessage)
            ->subject('Reset your password')
            ->greeting('Hi '.$notifiable->first_name.',')
            ->line('We got a request to reset the password for your '.$this->operatorName.' account.')
            ->action('Choose a new password', $url)
            ->line('The link works for 60 minutes. If you didn’t ask for this, you can ignore this email.')
            ->salutation('The '.$this->operatorName.' team');
    }
}
