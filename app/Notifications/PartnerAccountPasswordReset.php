<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;

class PartnerAccountPasswordReset extends ResetPassword
{
    protected function resetUrl($notifiable): string
    {
        return route('agent.password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
    }
}
