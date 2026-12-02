<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'must_change_password',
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
            'must_change_password' => 'boolean',
            'current_login_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function favoritos(): HasMany
    {
        return $this->hasMany(UserFavorito::class);
    }

    public function vinculoEmpleado(): HasOne
    {
        return $this->hasOne(UsuarioEmpleado::class);
    }

    public function empleado(): HasOneThrough
    {
        return $this->hasOneThrough(Empleado::class, UsuarioEmpleado::class, 'user_id', 'id', 'id', 'empleado_id');
    }

    /** @return BelongsToMany<Permission, $this> */
    public function viewPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_view_permissions')
            ->withPivot('allowed')
            ->withTimestamps();
    }
}
