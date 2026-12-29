@props(['options', 'makes', 'carModels', 'selectedMake' => '', 'selectedModels' => [], 'inputId' => 'make-model', 'filters' => [], 'inline' => false])

@php
    $initialMake = is_scalar($selectedMake) ? (string) $selectedMake : '';
    $initialModels = collect(is_array($selectedModels) ? $selectedModels : [])
        ->filter(fn ($id): bool => is_scalar($id))->map(fn ($id): string => (string) $id)
        ->intersect($carModels->where('make_id', $initialMake)->pluck('id')->map(fn ($id): string => (string) $id))
        ->unique()->sort(SORT_NUMERIC)->take(10)->values()->all();
    $initialAvailableCount = $carModels->where('make_id', $initialMake)->count();
    $makeChangeFilters = \Illuminate\Support\Arr::except($filters, ['make_id', 'car_model_ids', 'page']);
@endphp
<div {{ $attributes->merge(['class' => 'relative min-w-0']) }} x-data="makeModelPicker(@js($options), @js($initialMake), @js($initialModels))" @keydown.escape="if (open) { $event.stopPropagation(); $event.preventDefault(); close(); }">
    <div x-cloak>
        <x-input-label :for="$inputId.'-trigger'" value="Make and model" />
        <button type="button" id="{{ $inputId }}-trigger" x-ref="trigger" @click="open ? close() : show()" aria-haspopup="dialog" aria-expanded="false" :aria-expanded="open.toString()" aria-controls="{{ $inputId }}-panel" class="market-input mt-1 flex min-h-11 w-full items-center justify-between gap-2 border text-left">
            <span class="truncate" x-text="summary">Any make</span><span aria-hidden="true" x-text="open ? '⌃' : '⌄'">⌄</span>
        </button>
        <input type="hidden" name="make_id" disabled x-bind:disabled="!committedMake" x-bind:value="committedMake" />
        @foreach($carModels as $model)
            <input type="hidden" name="car_model_ids[]" value="{{ $model->id }}" disabled x-bind:disabled="!committedModels.includes('{{ $model->id }}')" />
        @endforeach
        @unless($inline)
            <div x-show="open" @click="close()" class="fixed inset-0 z-[70] bg-black/50 sm:hidden" aria-hidden="true"></div>
        @endunless
        <section id="{{ $inputId }}-panel" x-ref="panel" x-show="open" @click.outside="close()" @keydown.tab.stop="trapFocus($event)" role="dialog" aria-modal="{{ $inline ? 'false' : 'true' }}" aria-labelledby="{{ $inputId }}-heading"
            @class([
                'flex max-h-[85dvh] flex-col border border-line bg-paper shadow-lg',
                'relative mt-2 w-full rounded-2xl sm:max-h-[32rem]' => $inline,
                'fixed inset-x-0 bottom-0 z-[80] rounded-t-2xl sm:absolute sm:inset-x-auto sm:bottom-auto sm:top-full sm:mt-2 sm:max-h-[32rem] sm:w-[min(24rem,80vw)] sm:rounded-2xl' => ! $inline,
            ])>
            <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-4">
                <h2 id="{{ $inputId }}-heading" class="text-base font-bold">Make and model</h2>
                <button type="button" @click="close()" class="market-link min-h-11 px-2 underline">Close</button>
            </div>
            <div class="flex min-h-0 flex-col gap-4 overflow-y-auto p-5">
                <div x-show="step === 'makes'" class="flex flex-col gap-4">
                    <div><x-input-label :for="$inputId.'-make-search'" value="Search make" /><x-text-input :id="$inputId.'-make-search'" x-ref="makeSearch" x-model="makeSearch" @keydown.enter.prevent="void 0" class="mt-1 w-full" type="search" autocomplete="off" /></div>
                    <div x-show="popularMakes.length > 0" class="flex flex-col gap-1">
                        <h3 class="py-2 text-xs font-bold uppercase tracking-wide text-muted">Popular</h3>
                        <template x-for="make in popularMakes" :key="make.id">
                            <button type="button" @click="chooseMake(make.id)" :aria-pressed="makeId === make.id" class="flex min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-left text-sm" :class="makeId === make.id ? 'bg-ink text-paper hover:bg-black' : 'bg-paper text-ink hover:bg-canvas'">
                                <span aria-hidden="true" class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full border border-current"><span x-show="makeId === make.id" class="h-2 w-2 rounded-full bg-current"></span></span>
                                <span class="min-w-0 flex-1 break-words" x-text="make.name"></span><span class="shrink-0 text-xs" :class="makeId === make.id ? 'text-paper' : 'text-muted'" x-text="make.count + ' adverts'"></span>
                            </button>
                        </template>
                    </div>
                    <fieldset class="flex flex-col gap-1">
                        <legend class="py-2 text-xs font-bold uppercase tracking-wide text-muted">All makes</legend>
                        <template x-for="make in filteredMakes" :key="make.id">
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl px-3 py-2 text-sm hover:bg-canvas">
                                <input type="radio" name="{{ $inputId }}-draft-make" form="{{ $inputId }}-draft" :value="make.id" :checked="makeId === make.id" @change="chooseMake(make.id)" />
                                <span class="min-w-0 flex-1 break-words" x-text="make.name"></span><span class="shrink-0 text-xs text-muted" x-text="make.count + ' adverts'"></span>
                            </label>
                        </template>
                    </fieldset>
                    <p x-show="filteredMakes.length === 0" class="text-sm text-muted">No makes match your search.</p>
                </div>
                <div x-show="step === 'models'" class="flex flex-col gap-4">
                    <div class="flex items-center justify-between gap-3"><p class="min-w-0 break-words text-sm font-bold" x-text="currentMake?.name"></p><button type="button" @click="changeStep()" class="market-link shrink-0 underline">Change make</button></div>
                    <div><x-input-label :for="$inputId.'-model-search'" value="Search model" /><x-text-input :id="$inputId.'-model-search'" x-ref="modelSearch" x-model="modelSearch" @keydown.enter.prevent="void 0" class="mt-1 w-full" type="search" autocomplete="off" /></div>
                    <p id="{{ $inputId }}-help" class="text-xs leading-5 text-muted">Select up to 10 models. Leave all unticked to search every model of this make.</p>
                    <label class="flex min-h-11 items-center gap-3 text-sm font-semibold"><input id="{{ $inputId }}-select-all" type="checkbox" @disabled($initialAvailableCount === 0 || $initialAvailableCount > 10) :checked="allSelected" :disabled="availableIds.length === 0 || availableIds.length > limit" @keydown.enter.prevent="apply()" @change="toggleAll($event.target.checked)" />Select all models</label>
                    <p x-show="availableIds.length > limit" class="text-xs text-muted">This make has more than 10 models. Choose up to 10 individually.</p>
                    <p aria-live="polite" aria-atomic="true" class="text-xs font-semibold" x-text="selected.length + ' of 10 selected'"></p>
                    <fieldset aria-describedby="{{ $inputId }}-help" class="flex flex-col gap-1">
                        <legend class="sr-only">Models</legend>
                        <template x-for="model in filteredModels" :key="model.id">
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl px-3 py-2 text-sm hover:bg-canvas">
                                <input type="checkbox" :value="model.id" :checked="selected.includes(model.id)" :disabled="selected.length >= limit && !selected.includes(model.id)" @keydown.enter.prevent="apply()" @change="toggle(model.id, $event.target.checked)" />
                                <span class="min-w-0 flex-1 break-words" x-text="model.name"></span><span class="shrink-0 text-xs text-muted" x-text="model.count + ' adverts'"></span>
                            </label>
                        </template>
                    </fieldset>
                    <p x-show="filteredModels.length === 0" class="text-sm text-muted" x-text="availableIds.length ? 'No models match your search.' : 'No models are available for this make.'"></p>
                    <p x-show="notice" x-text="notice" aria-live="polite" class="border-l-2 border-ink pl-3 text-xs font-semibold"></p>
                </div>
            </div>
            <div class="flex items-center justify-between gap-3 border-t border-line px-5 py-4">
                <button type="button" @click="clearSelection()" class="market-link min-h-11 underline">Clear</button>
                <x-primary-button type="button" @click="apply()">Apply</x-primary-button>
            </div>
        </section>
    </div>
    <noscript>
        <fieldset class="flex min-w-0 flex-col gap-3">
            <legend class="text-xs font-semibold text-muted">Make and model</legend>
            <p class="text-xs text-muted">Choose a make to load its models, then tick models in the catalogue. Select up to 10 models.</p>
            <nav aria-label="Choose make without JavaScript" class="flex flex-wrap gap-2">
                <a href="{{ route('listings.index', $makeChangeFilters) }}" class="market-link underline">All makes</a>
                @foreach($makes as $make)
                    <a href="{{ route('listings.index', $makeChangeFilters + ['make_id' => $make->id]) }}" class="market-link underline">{{ $make->name }}</a>
                @endforeach
            </nav>
            @if($makes->contains('id', $initialMake))<input type="hidden" name="make_id" value="{{ $initialMake }}" />@endif
            @if($initialMake !== '' && $initialAvailableCount === 0)
                <p class="text-sm text-muted">No models are available for this make.</p>
            @endif
            @foreach($carModels as $model)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" id="{{ $inputId }}-model-{{ $model->id }}" name="car_model_ids[]" value="{{ $model->id }}" @checked(in_array((string) $model->id, $initialModels, true)) @disabled($initialMake !== (string) $model->make_id) />
                    {{ $model->name }}
                </label>
            @endforeach
        </fieldset>
    </noscript>
</div>
