<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Outlet extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'address', 'phone', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function registers(): HasMany
    {
        return $this->hasMany(Register::class);
    }

    public function setting(): HasOne
    {
        return $this->hasOne(OutletSetting::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'outlet_user')
            ->withPivot('is_default')
            ->withTimestamps();
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(OutletStock::class);
    }
}
