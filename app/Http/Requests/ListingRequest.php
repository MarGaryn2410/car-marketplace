<?php

namespace App\Http\Requests;

use App\Enums\BodyType;
use App\Enums\FuelType;
use App\Enums\Region;
use App\Enums\Transmission;
use App\Enums\VehicleCondition;
use App\Models\Listing;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class ListingRequest extends FormRequest
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'price.regex' => 'Enter a price in euros with at most two decimal places.',
            'price_cents.required' => 'Enter an asking price.',
            'price_cents.min' => 'The asking price must be at least €0.01.',
            'price_cents.max' => 'The asking price must not exceed €10,000,000.',
            'engine_capacity_litres.regex' => 'Enter engine capacity in litres, for example 1.6 or 1.598.',
            'engine_capacity_cc.min' => 'Engine capacity must be greater than zero.',
            'fuel_type.enum' => 'Choose a valid fuel type.',
            'transmission.enum' => 'Choose a valid transmission.',
            'body_type.enum' => 'Choose a valid body type.',
            'condition.enum' => 'Choose a valid vehicle condition.',
            'region.enum' => 'Choose a valid Lithuanian county.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['price' => 'asking price', 'price_cents' => 'asking price', 'engine_capacity_cc' => 'engine capacity', 'engine_capacity_litres' => 'engine capacity'];
    }

    protected function prepareForValidation(): void
    {
        $price = $this->input('price');

        if (is_string($price) && preg_match('/\A\d{1,8}(?:[.,]\d{1,2})?\z/', $price)) {
            $parts = explode('.', str_replace(',', '.', $price));
            $this->merge(['price_cents' => ((int) $parts[0] * 100) + (int) str_pad($parts[1] ?? '', 2, '0')]);
        }

        if ($this->has('engine_capacity_litres')) {
            $capacity = $this->input('engine_capacity_litres');

            if ($capacity === null || $capacity === '') {
                $this->merge(['engine_capacity_cc' => null]);
            } elseif (is_string($capacity) && preg_match('/\A\d{1,2}(?:[.,]\d{1,3})?\z/', $capacity)) {
                $parts = explode('.', str_replace(',', '.', $capacity));
                $this->merge(['engine_capacity_cc' => ((int) $parts[0] * 1000) + (int) str_pad($parts[1] ?? '', 3, '0')]);
            }
        }

        if ($this->input('fuel_type') === FuelType::Electric->value && ! $this->filled('engine_capacity_cc') && ! $this->filled('engine_capacity_litres')) {
            $this->merge(['engine_capacity_cc' => null]);
        }

        if (is_string($this->input('vin'))) {
            $vin = strtoupper(trim($this->input('vin')));
            $this->merge(['vin' => $vin === '' ? null : $vin]);
        }

        if (is_string($this->input('contact_phone'))) {
            $this->merge(['contact_phone' => preg_replace('/[\s()-]+/', '', $this->input('contact_phone'))]);
        }
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $listing = $this->route('listing');
        $listing = $listing instanceof Listing ? $listing : null;

        return [
            'make_id' => ['bail', 'required', 'integer', Rule::exists('makes', 'id')->where(function (Builder $query) use ($listing): void {
                $query->where('is_active', true);

                if ($listing !== null) {
                    $query->orWhere('id', $listing->make_id);
                }
            })],
            'car_model_id' => ['bail', 'required', 'integer', Rule::exists('car_models', 'id')
                ->where('make_id', $this->integer('make_id'))
                ->where(function (Builder $query) use ($listing): void {
                    $query->where('is_active', true);

                    if ($listing !== null) {
                        $query->orWhere('id', $listing->car_model_id);
                    }
                })],
            'production_year' => ['required', 'integer', 'min:1900', 'max:'.now()->year],
            'mileage' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'price_cents' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'price' => ['sometimes', 'required', 'string', 'regex:/\A\d{1,8}(?:[.,]\d{1,2})?\z/'],
            'fuel_type' => ['required', Rule::enum(FuelType::class)],
            'transmission' => ['required', Rule::enum(Transmission::class)],
            'body_type' => ['required', Rule::enum(BodyType::class)],
            'engine_power_kw' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'engine_capacity_cc' => ['nullable', 'integer', 'min:1', 'max:4294967295', Rule::prohibitedIf($this->input('fuel_type') === FuelType::Electric->value)],
            'engine_capacity_litres' => ['nullable', 'string', 'regex:/\A\d{1,2}(?:[.,]\d{1,3})?\z/', Rule::prohibitedIf($this->input('fuel_type') === FuelType::Electric->value)],
            'condition' => ['required', Rule::enum(VehicleCondition::class)],
            'description' => ['required', 'string', 'max:20000'],
            'region' => ['required', Rule::enum(Region::class)],
            'contact_phone' => ['required', 'string', 'regex:/\A\+[1-9][0-9]{7,14}\z/'],
            'vin' => ['nullable', 'string', 'regex:/\A[A-HJ-NPR-Z0-9]{17}\z/'],
            'technical_inspection_valid_until' => ['nullable', 'date_format:Y-m-d'],
            'seller_id' => ['prohibited'],
            'slug' => ['prohibited'],
            'status' => ['prohibited'],
            'published_at' => ['prohibited'],
            'price_changed_at' => ['prohibited'],
        ];
    }
}
