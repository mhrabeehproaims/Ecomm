<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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
            'manage_catalogue' => 'boolean',
            'return_abilities' => 'array',
            'admin_abilities' => 'array',
        ];
    }

    public function hasAdminAbility(string $ability): bool
    {
        if (is_array($this->admin_abilities)) {
            return in_array($ability, $this->admin_abilities, true);
        }
        if ($ability === 'view-dashboard') {
            return true;
        }

        // Preserve full legacy administrator compatibility without granting module access to restricted accounts.
        return $this->manage_catalogue === true && $this->return_abilities === null;
    }
}
