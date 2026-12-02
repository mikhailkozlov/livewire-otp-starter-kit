<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailVerificationCode extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public readonly int $code)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $formattedCode = str_pad((string) $this->code, 6, '0', STR_PAD_LEFT);

        return (new MailMessage)
            ->subject(__(':code is your verification code', ['code' => $formattedCode]))
            ->greeting(__('Hello!'))
            ->line(__('Your verification code is:'))
            ->line("**{$formattedCode}**")
            ->line(__('This code expires in 10 minutes.'))
            ->line(__('If you did not request this code, no action is needed.'));
    }
}
