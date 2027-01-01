<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudioInvitation extends Notification
{
    public function __construct(private string $token) {}

    public function via($recipient): array
    {
        return ['mail'];
    }

    public function toMail($recipient): MailMessage
    {
        return (new MailMessage)->subject('Undangan CineKU')->line('Masuk dengan akun terverifikasi untuk bergabung.')->action('Terima undangan', config('app.url').'/invitations/accept#token='.$this->token);
    }
}
