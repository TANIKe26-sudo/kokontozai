<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Item extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'type', 'is_default'];

    protected function casts(): array
    {
        return ['id' => 'integer', 'is_default' => 'boolean'];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_items', 'item_id', 'user_id');
    }
}
