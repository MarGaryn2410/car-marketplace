@php
    $price = $listing->exists ? sprintf('%d.%02d', intdiv($listing->price_cents, 100), $listing->price_cents % 100) : '';
    $formValue = function (string $name, mixed $default = null): string {
        $value = old($name, $default);
        return is_scalar($value) ? (string) $value : '';
    };
@endphp
<form method="POST" action="{{ $listing->exists ? route('listings.update', $listing->slug) : route('listings.store') }}"
    class="flex flex-col gap-6" x-data="{ makeId: @js($formValue('make_id', $listing->make_id)), modelId: @js($formValue('car_model_id', $listing->car_model_id)), fuelType: @js($formValue('fuel_type', $listing->fuel_type?->value)) }">
    @csrf
    @if($listing->exists) @method('PUT') @endif

    @if($errors->any())
        <div role="alert" class="rounded-md bg-red-50 p-4 text-sm text-red-700">
            <p class="font-semibold">Please correct the following:</p>
            <ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if($carModels->isEmpty())
        <p class="rounded-md bg-amber-50 p-4 text-sm text-amber-900">No vehicle models are available yet. Please ask an administrator to add a model.</p>
    @endif

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <x-input-label for="make_id" value="Make" />
            <select id="make_id" name="make_id" required x-model="makeId" @change="modelId = ''" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Choose a make</option>
                @foreach($makes as $make)<option value="{{ $make->id }}" @selected($formValue('make_id', $listing->make_id) == $make->id)>{{ $make->name }}{{ $make->is_active ? '' : ' (inactive)' }}</option>@endforeach
            </select>
        </div>
        <div>
            <x-input-label for="car_model_id" value="Model" />
            <select id="car_model_id" name="car_model_id" required x-model="modelId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Choose a model</option>
                @foreach($carModels as $model)
                    <option value="{{ $model->id }}" x-show="makeId === '{{ $model->make_id }}'" :disabled="makeId !== '{{ $model->make_id }}'" @selected($formValue('car_model_id', $listing->car_model_id) == $model->id)>{{ $model->name }}{{ $model->is_active ? '' : ' (inactive)' }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="price" value="Asking price (€)" />
            <x-text-input id="price" name="price" type="text" inputmode="decimal" required :value="$formValue('price', $price)" class="mt-1 block w-full" placeholder="12999.50" />
        </div>
        @foreach(['production_year' => 'Production year', 'mileage' => 'Mileage (km)', 'engine_power_kw' => 'Engine power (kW, optional)'] as $name => $label)
            <div>
                <x-input-label :for="$name" :value="$label" />
                <x-text-input :id="$name" :name="$name" type="number" step="1" min="{{ $name === 'mileage' ? 0 : 1 }}" :required="in_array($name, ['production_year', 'mileage'])" :value="$formValue($name, $listing->{$name})" class="mt-1 block w-full" />
            </div>
        @endforeach
        <div x-show="fuelType !== 'electric'">
            <x-input-label for="engine_capacity_litres" value="Engine capacity (litres, optional)" />
            <x-text-input id="engine_capacity_litres" name="engine_capacity_litres" type="text" inputmode="decimal" :value="$formValue('engine_capacity_litres', $listing->engineCapacityLitres())" x-bind:disabled="fuelType === 'electric'" class="mt-1 block w-full" placeholder="1.6" />
            <p class="mt-1 text-xs text-gray-500">For example, 1.6 litres. You can enter 1.598 for an exact 1598 cm³ engine.</p>
        </div>
        @foreach(['fuel_type' => ['Fuel type', $fuelTypes], 'transmission' => ['Transmission', $transmissions], 'body_type' => ['Body type', $bodyTypes], 'condition' => ['Condition', $conditions], 'region' => ['County', $regions]] as $name => [$label, $options])
            <div>
                <x-input-label :for="$name" :value="$label" />
                <select id="{{ $name }}" name="{{ $name }}" @if($name === 'fuel_type') x-model="fuelType" @endif required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Choose {{ strtolower($label) }}</option>
                    @foreach($options as $option)<option value="{{ $option->value }}" @selected($formValue($name, $listing->{$name}?->value) === $option->value)>{{ \Illuminate\Support\Str::headline($option->value) }}</option>@endforeach
                </select>
            </div>
        @endforeach
        <div>
            <x-input-label for="contact_phone" value="Contact phone" />
            <x-text-input id="contact_phone" name="contact_phone" type="tel" required :value="$formValue('contact_phone', $listing->contact_phone)" class="mt-1 block w-full" placeholder="+37060000000" />
        </div>
        <div>
            <x-input-label for="vin" value="VIN (optional, 17 characters)" />
            <x-text-input id="vin" name="vin" type="text" maxlength="17" :value="$formValue('vin', $listing->vin)" class="mt-1 block w-full" />
        </div>
        <div>
            <x-input-label for="technical_inspection_valid_until" value="Technical inspection valid until (optional)" />
            <x-text-input id="technical_inspection_valid_until" name="technical_inspection_valid_until" type="date" :value="$formValue('technical_inspection_valid_until', $listing->technical_inspection_valid_until?->format('Y-m-d'))" class="mt-1 block w-full" />
        </div>
    </div>
    <div>
        <x-input-label for="description" value="Description" />
        <x-input-textarea id="description" name="description" rows="6" required maxlength="20000" class="mt-1 block w-full">{{ $formValue('description', $listing->description) }}</x-input-textarea>
    </div>
    <div class="flex flex-wrap items-center gap-4">
        <x-primary-button :disabled="$carModels->isEmpty()">{{ $listing->exists ? 'Save changes' : 'Save draft' }}</x-primary-button>
        <a href="{{ route('listings.mine') }}" class="text-sm text-indigo-600 underline">My listings</a>
    </div>
</form>
