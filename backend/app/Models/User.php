<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public $timestamps = false;

    // Authentication uses the DB session; the schema has no remember_token column.
    protected $rememberTokenName = '';

    protected $fillable = ['google_sub', 'created_at', 'last_sync_time'];

    protected function casts(): array
    {
        return ['id' => 'integer', 'created_at' => 'datetime', 'last_sync_time' => 'datetime'];
    }

    public function bottles(): HasMany
    {
        return $this->hasMany(Bottle::class, 'user_id');
    }

    public function homeState(): HasOne
    {
        return $this->hasOne(HomeState::class, 'user_id');
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'user_items', 'user_id', 'item_id');
    }
}
