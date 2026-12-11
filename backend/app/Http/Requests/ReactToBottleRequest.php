<?php

namespace App\Http\Requests;

class ReactToBottleRequest extends BottleJsonRequest
{
    public function rules(): array
    {
        return [
            'reaction_token' => ['required', 'string', 'regex:/\A[0-9a-fA-F]{64}\z/'],
            'decoration_id' => $this->nullableIdRules('decoration_id'),
        ];
    }
}
