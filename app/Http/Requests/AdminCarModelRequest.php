<?php

namespace App\Http\Requests;

use App\Models\CarModel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminCarModelRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', Rule::unique(CarModel::class, 'name')
                ->where('make_id', $this->route('make')->id)->ignore($this->route('carModel'))],
            'is_active' => ['required', 'boolean'],
            'make_id' => ['prohibited'],
        ];
    }
}
