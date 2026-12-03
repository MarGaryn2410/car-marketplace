<?php

namespace App\Http\Requests;

use App\Models\Make;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminMakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-admin') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Make::class, 'name')->ignore($this->route('make'))],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
