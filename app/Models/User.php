<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'pin_hash',
        'role',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'pin_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'pin_hash' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function outlets(): BelongsToMany
    {
        return $this->belongsToMany(Outlet::class, 'outlet_user')
            ->withPivot('is_default')
            ->withTimestamps();
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    public function openShift(): HasOne
    {
        return $this->hasOne(Shift::class)->where('status', 'open');
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['owner', 'admin'], true);
    }

    public function canAccessOutlet(int $outletId): bool
    {
        return $this->is_active
            && Outlet::whereKey($outletId)->where('is_active', true)->exists();
    }

    public function setDefaultOutlet(int $outletId): void
    {
        DB::transaction(function () use ($outletId) {
            $exists = $this->outlets()->where('outlets.id', $outletId)->exists();

            if (! $exists) {
                $this->outlets()->syncWithoutDetaching([$outletId => ['is_default' => false]]);
            }

            DB::table('outlet_user')
                ->where('user_id', $this->id)
                ->update(['is_default' => false, 'updated_at' => now()]);

            DB::table('outlet_user')
                ->where('user_id', $this->id)
                ->where('outlet_id', $outletId)
                ->update(['is_default' => true, 'updated_at' => now()]);
        });
    }
}
