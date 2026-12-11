<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreBottleRequest extends BottleJsonRequest
{
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'regex:/(*UCP)\S/u', 'max:'.config('bottles.content_max_length')],
            'category' => ['required', 'string', Rule::in(config('bottles.categories'))],
            'ribbon_id' => $this->nullableIdRules('ribbon_id'),
            'return_duration' => [
                'required',
                'integer:strict',
                'between:'.config('bottles.return_duration_min_hours').','.config('bottles.return_duration_max_hours'),
            ],
        ];
    }
}
