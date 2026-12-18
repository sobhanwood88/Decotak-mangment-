<?php

namespace App\Filament\Support;

use App\Enums\Role;
use App\Models\User;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/** هر منبع صریحاً می‌گوید کدام نقش‌ها ببینند، بسازند و حذف کنند؛ همه‌ی بررسی‌ها سمت سرور است. */
abstract class GuardedResource extends Resource
{
    /** @return array<Role> */
    abstract protected static function viewRoles(): array;

    /** @return array<Role> */
    protected static function editRoles(): array
    {
        return static::viewRoles();
    }

    /** @return array<Role> */
    protected static function deleteRoles(): array
    {
        return [Role::Admin];
    }

    protected static function allows(array $roles): bool
    {
        $u = User::current();

        return $u !== null && $u->active && $u->isRole(...$roles);
    }

    public static function canViewAny(): bool
    {
        return static::allows(static::viewRoles());
    }

    public static function canView(Model $record): bool
    {
        return static::allows(static::viewRoles());
    }

    public static function canCreate(): bool
    {
        return static::allows(static::editRoles());
    }

    public static function canEdit(Model $record): bool
    {
        return static::allows(static::editRoles());
    }

    public static function canDelete(Model $record): bool
    {
        return static::allows(static::deleteRoles());
    }

    public static function canDeleteAny(): bool
    {
        return static::allows(static::deleteRoles());
    }
}
