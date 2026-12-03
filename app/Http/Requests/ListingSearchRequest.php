<?php

namespace App\Http\Requests;

use App\Enums\FuelType;
use App\Enums\Region;
use App\Enums\Transmission;
use App\Models\CarModel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class ListingSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Preserve the original query so redirects can detect legacy and noncanonical input.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $data = parent::validationData();

        if (! array_key_exists('car_model_ids', $data) && isset($data['car_model_id']) && $data['car_model_id'] !== '') {
            $data['car_model_ids'] = [$data['car_model_id']];

            if (! isset($data['make_id']) || $data['make_id'] === '') {
                $legacyModelId = filter_var($data['car_model_id'], FILTER_VALIDATE_INT);

                if ($legacyModelId !== false) {
                    $data['make_id'] = CarModel::whereKey($legacyModelId)->value('make_id');
                }
            }
        }

        if (is_array($data['car_model_ids'] ?? null)) {
            $data['car_model_ids'] = array_values(array_filter(
                $data['car_model_ids'], fn (mixed $value): bool => $value !== null && $value !== '',
            ));
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function canonicalFilters(): array
    {
        $filters = array_filter($this->validated(), fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

        if (isset($filters['car_model_ids'])) {
            $modelIds = array_values(array_unique(array_map(fn (mixed $id): int => (int) $id, $filters['car_model_ids'])));
            sort($modelIds, SORT_NUMERIC);
            $filters['car_model_ids'] = $modelIds;
        }

        if (($filters['sort'] ?? null) === 'newest') {
            unset($filters['sort']);
        }

        if (isset($filters['page']) && (int) $filters['page'] === 1) {
            unset($filters['page']);
        }

        return $filters;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'make_id' => ['required_with:car_model_ids', 'nullable', 'integer', 'exists:makes,id'],
            'car_model_ids' => ['nullable', 'array', 'max:10'],
            'car_model_ids.*' => ['bail', 'required', 'integer', Rule::exists('car_models', 'id')->when($this->filled('make_id'), fn (Exists $rule): Exists => $rule->where('make_id', $this->integer('make_id')))],
            'min_year' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'max_year' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year, Rule::when($this->filled('min_year'), 'gte:min_year')],
            'min_price' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'max_price' => ['nullable', 'integer', 'min:0', 'max:10000000', Rule::when($this->filled('min_price'), 'gte:min_price')],
            'min_mileage' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'max_mileage' => ['nullable', 'integer', 'min:0', 'max:4294967295', Rule::when($this->filled('min_mileage'), 'gte:min_mileage')],
            'fuel_type' => ['nullable', Rule::enum(FuelType::class)],
            'transmission' => ['nullable', Rule::enum(Transmission::class)],
            'region' => ['nullable', Rule::enum(Region::class)],
            'sort' => ['nullable', Rule::in(['newest', 'price_asc', 'price_desc', 'mileage_asc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
