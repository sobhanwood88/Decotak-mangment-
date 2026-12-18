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

#[Fillable(['name', 'email', 'password', 'role', 'phone', 'phone_verified_at', 'active'])]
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
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // با عوض‌شدن موبایل، تأیید پیامکی قبلی باطل می‌شود و ورود بعدی دوباره کد می‌خواهد
        static::updating(function (self $u) {
            if ($u->isDirty('phone') && ! $u->isDirty('phone_verified_at')) {
                $u->phone_verified_at = null;
            }
        });
    }

    /** کاربر با موبایل (یا برای حساب‌های قدیمی بدون موبایل، با ایمیل) */
    public static function findForLogin(string $identifier): ?self
    {
        $identifier = trim($identifier);
        if (str_contains($identifier, '@')) {
            return static::where('email', $identifier)->first();
        }
        $phone = \App\Services\SmsService::normalize($identifier);

        return $phone ? static::where('phone', $phone)->first() : null;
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
