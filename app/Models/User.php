<?php

namespace App\Models;

use App\Auth\Role;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

final class User extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'email', 'role', 'password', 'active'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['role' => Role::class, 'active' => 'boolean'];
    }

    public function isDispatcher(): bool
    {
        return $this->role === Role::Dispatcher;
    }
}
