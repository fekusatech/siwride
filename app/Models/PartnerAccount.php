<?php

namespace App\Models;

use App\Notifications\PartnerAccountPasswordReset;
use Database\Factories\PartnerAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class PartnerAccount extends Authenticatable
{
    /** @use HasFactory<PartnerAccountFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function application(): HasOne
    {
        return $this->hasOne(Partner::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PartnerAccountPasswordReset($token));
    }
}
