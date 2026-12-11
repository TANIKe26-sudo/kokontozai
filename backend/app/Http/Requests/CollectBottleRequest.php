<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CollectBottleRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->isJson() ? (array) json_decode($this->getContent()) : parent::validationData();
    }

    public function rules(): array
    {
        return ['collect_token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/i']];
    }
}
