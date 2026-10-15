<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Casts\EmailCast;
use App\Casts\EncryptedPhoneCast;
use App\Models\Concerns\RoutesSmsNotifications;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token', 'email_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, RoutesSmsNotifications;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email' => EmailCast::class,
            'password' => 'hashed',
            'phone' => EncryptedPhoneCast::class,
        ];
    }

    /**
     * Get the clinic staff profile linked to this user.
     */
    public function clinicStaff(): HasOne
    {
        return $this->hasOne(ClinicStaff::class);
    }
}
