@props(['makes', 'carModels', 'selectedMake' => null, 'selectedModels' => [], 'makeInputId' => 'make_id', 'filters' => []])

@php
    $initialMake = is_scalar($selectedMake) ? (string) $selectedMake : '';
    $modelsByMake = $carModels->groupBy('make_id');
    $modelIdsByMake = $modelsByMake->map(fn ($models) => $models->map(fn ($model): string => (string) $model->id)->values()->all())->all();
    $initialAvailable = $modelIdsByMake[$initialMake] ?? [];
    $initialSelected = collect(is_array($selectedModels) ? $selectedModels : [])
        ->filter(fn ($id): bool => is_scalar($id))
        ->map(fn ($id): string => (string) $id)
        ->filter(fn (string $id): bool => in_array($id, $initialAvailable, true))
        ->unique()->values()->all();
    $makeChangeFilters = \Illuminate\Support\Arr::except($filters, ['make_id', 'car_model_ids', 'page']);
@endphp
<div x-data="modelPicker(@js($initialMake), @js($initialSelected), @js($modelIdsByMake))" {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-3']) }}>
    <div x-cloak>
        <x-input-label :for="$makeInputId" value="Make" />
        <select id="{{ $makeInputId }}" name="make_id" x-model="makeId" x-on:change="changeMake($event.target.value)" class="market-input mt-1 w-full">
            <option value="">All makes</option>
            @foreach($makes as $make)
                <option value="{{ $make->id }}" @selected($initialMake === (string) $make->id)>{{ $make->name }}</option>
            @endforeach
        </select>
    </div>
    <noscript>
        <p class="text-xs text-muted">Choose a make below to load its models. Then tick models and apply the search.</p>
        <nav aria-label="Choose make without JavaScript" class="mt-2 flex flex-wrap gap-2">
            <a href="{{ route('listings.index', $makeChangeFilters) }}" class="market-link underline">All makes</a>
            @foreach($makes as $make)
                <a href="{{ route('listings.index', $makeChangeFilters + ['make_id' => $make->id]) }}" @class(['rounded-full border px-3 py-2 text-xs', 'border-ink bg-ink font-bold text-paper' => $initialMake === (string) $make->id, 'border-line bg-paper text-ink' => $initialMake !== (string) $make->id])>{{ $make->name }}</a>
            @endforeach
        </nav>
    </noscript>
    <fieldset class="flex min-w-0 flex-col gap-3" aria-describedby="{{ $makeInputId }}-models-help">
        <legend class="mb-2 text-xs font-semibold text-muted">Models</legend>
        <p id="{{ $makeInputId }}-models-help" class="text-xs leading-5 text-muted">Select up to 10 models. Leave all unticked to search every model of this make.</p>
        <p x-show="!makeId" @if($initialMake !== '') x-cloak @endif class="text-sm text-muted">Choose a make to see its models.</p>
        <p x-show="makeId &amp;&amp; availableIds.length === 0" @if($initialMake === '' || $initialAvailable !== []) x-cloak @endif class="text-sm text-muted">No models are available for this make.</p>
        <div x-cloak x-show="makeId &amp;&amp; availableIds.length > 0" class="flex flex-wrap items-center gap-2">
            <x-secondary-button class="!px-3 !text-xs" x-on:click="selectAll()" x-bind:disabled="availableIds.length === 0 || availableIds.length > limit" :disabled="count($initialAvailable) === 0 || count($initialAvailable) > 10">Select all models</x-secondary-button>
            <x-secondary-button class="!px-3 !text-xs" x-on:click="clear()" x-bind:disabled="selected.length === 0" :disabled="$initialSelected === []">Clear models</x-secondary-button>
            <span aria-live="polite" aria-atomic="true" class="text-xs font-semibold" x-text="selected.length + ' of 10 selected'"></span>
        </div>
        <p x-cloak x-show="makeId &amp;&amp; availableIds.length > limit" class="text-xs text-muted">This make has more than 10 models. Choose up to 10 individually.</p>
        @foreach($modelsByMake as $makeId => $models)
            <div x-show="makeId === '{{ $makeId }}'" @if($initialMake !== (string) $makeId) x-cloak @endif class="flex flex-wrap gap-2">
                @foreach($models as $model)
                    <label class="relative min-w-0 max-w-full cursor-pointer">
                        <input type="checkbox" id="{{ $makeInputId }}-model-{{ $model->id }}" name="car_model_ids[]" value="{{ $model->id }}" class="peer sr-only"
                            @checked(in_array((string) $model->id, $initialSelected, true))
                            @disabled($initialMake !== (string) $makeId)
                            x-bind:checked="selected.includes('{{ $model->id }}')"
                            x-bind:disabled="makeId !== '{{ $makeId }}' || (selected.length >= limit &amp;&amp; !selected.includes('{{ $model->id }}'))"
                            x-on:change="toggle($event.target.value, $event.target.checked)" />
                        <span aria-hidden="true" class="pointer-events-none absolute left-3 top-1/2 hidden -translate-y-1/2 font-bold text-paper peer-checked:block">✓</span>
                        <span class="inline-flex min-h-10 max-w-full items-center break-words rounded-full border border-line bg-paper px-3 py-2 text-sm font-medium text-ink peer-checked:border-ink peer-checked:bg-ink peer-checked:pl-8 peer-checked:font-bold peer-checked:text-paper peer-disabled:cursor-not-allowed peer-disabled:opacity-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ink">
                            {{ $model->name }}
                        </span>
                    </label>
                @endforeach
            </div>
        @endforeach
        <p x-cloak x-show="notice" x-text="notice" aria-live="polite" class="border-l-2 border-ink pl-3 text-xs font-semibold"></p>
    </fieldset>
</div>
