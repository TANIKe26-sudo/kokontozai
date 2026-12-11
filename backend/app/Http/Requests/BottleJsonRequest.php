<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class BottleJsonRequest extends FormRequest
{
    public function validationData(): array
    {
        // Keep JSON strings intact when validating types, including empty strings for nullable IDs.
        return $this->isJson() ? (array) json_decode($this->getContent(), true) : [];
    }

    protected function nullableIdRules(string $field): array
    {
        return ['present', Rule::requiredIf(isset($this->validationData()[$field])), 'nullable', 'integer:strict'];
    }
}
