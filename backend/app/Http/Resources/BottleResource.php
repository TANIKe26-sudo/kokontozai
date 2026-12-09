<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BottleResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'content' => $this->content,
            'category' => $this->category,
            'ribbon_id' => $this->ribbon_id === null ? null : (int) $this->ribbon_id,
            'return_time' => $this->return_time->copy()->setTimezone('Asia/Tokyo')->format(DATE_RFC3339),
        ];
    }
}
