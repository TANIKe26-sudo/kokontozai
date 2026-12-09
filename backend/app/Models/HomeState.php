<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeState extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'int';

    protected $fillable = ['user_id', 'slot1', 'slot2', 'slot3', 'slot4'];

    protected function casts(): array
    {
        return ['user_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function slot1Bottle(): BelongsTo
    {
        return $this->belongsTo(Bottle::class, 'slot1', 'uuid');
    }

    public function slot2Bottle(): BelongsTo
    {
        return $this->belongsTo(Bottle::class, 'slot2', 'uuid');
    }

    public function slot3Bottle(): BelongsTo
    {
        return $this->belongsTo(Bottle::class, 'slot3', 'uuid');
    }

    public function slot4Bottle(): BelongsTo
    {
        return $this->belongsTo(Bottle::class, 'slot4', 'uuid');
    }
}
