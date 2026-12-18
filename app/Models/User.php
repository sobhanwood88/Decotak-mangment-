<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'phone', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** مقدار پیش‌فرض روی خود مدل هم هست تا حساب تازه‌ساخته‌شده هرگز بدون نقش یا وضعیت نماند */
    protected $attributes = ['role' => 'sales', 'active' => true];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->active;
    }

    public function isRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isManager(): bool
    {
        return $this->role?->isManager() ?? false;
    }

    public function seesMoney(): bool
    {
        return $this->role?->seesMoney() ?? false;
    }

    /** کاربر وارد شده (یا null) */
    public static function current(): ?self
    {
        $u = auth()->user();

        return $u instanceof self ? $u : null;
    }
}
