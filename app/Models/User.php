<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'available_hours'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

        public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

        public function availabilities(): HasMany
    {
        return $this->hasMany(Availability::class);
    }

    public function weeklyHours(): array
    {
        $default = (float) $this->available_hours;
        $saved = $this->availabilities()->pluck('hours', 'weekday');

        $hours = [];
        for ($day = 0; $day <= 6; $day++) {
            $hours[$day] = $saved->has($day) ? (float) $saved[$day] : $default;
        }

        return $hours;
    }
}
