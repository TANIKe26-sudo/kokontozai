<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bottle extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    protected $fillable = ['uuid', 'user_id', 'content', 'category', 'ribbon_id', 'return_time'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'ribbon_id' => 'integer', 'return_time' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function ribbon(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'ribbon_id');
    }
}
