<?php

namespace App\Http\Requests;

class OpenBottleRequest extends BottleJsonRequest
{
    public function rules(): array
    {
        return ['open_token' => ['required', 'string', 'regex:/\A[0-9a-fA-F]{64}\z/']];
    }
}
