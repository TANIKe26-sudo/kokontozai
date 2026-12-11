<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncHomeRequest extends FormRequest
{
    public function validationData(): array
    {
        // Keep JSON lists distinct from objects and validate category strings as sent.
        $data = $this->isJson() ? (array) json_decode($this->getContent()) : parent::validationData();

        // Laravel skips non-implicit rules for blank strings.
        if (is_string($data['categories'] ?? null) && trim($data['categories']) === '') {
            $data['categories'] = false;
        }

        return $data;
    }

    public function rules(): array
    {
        return [
            'categories' => ['nullable', 'array', 'list'],
            'categories.*' => ['required', 'string', 'distinct:strict', Rule::in(config('bottles.categories'))],
        ];
    }
}
