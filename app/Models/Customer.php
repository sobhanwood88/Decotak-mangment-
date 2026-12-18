<?php

namespace App\Models;

use App\Concerns\Auditable;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use Auditable;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['follow_up_on' => 'date'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** مدیر فروش فقط مشتریان خودش را می‌بیند؛ مدیر کل و کارخانه همه را */
    public function scopeVisibleTo(Builder $q, ?User $u): Builder
    {
        if (! $u) {
            return $q->whereRaw('1 = 0');
        }

        return match ($u->role) {
            Role::Admin, Role::Factory => $q,
            Role::Sales => $q->where('assigned_user_id', $u->id),
            default => $q->whereRaw('1 = 0'),
        };
    }
}
