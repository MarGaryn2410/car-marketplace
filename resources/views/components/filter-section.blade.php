@props(['title', 'expanded' => true])
<section x-data="{ expanded: @js($expanded) }" class="border-b border-line py-4">
    <h3><button type="button" @click="expanded = !expanded" :aria-expanded="expanded.toString()" aria-controls="filter-{{ \Illuminate\Support\Str::slug($title) }}" class="flex min-h-11 w-full items-center justify-between gap-3 text-left text-sm font-semibold"><span>{{ $title }}</span><span aria-hidden="true" x-text="expanded ? '−' : '+'"></span></button></h3>
    <div id="filter-{{ \Illuminate\Support\Str::slug($title) }}" x-show="expanded" class="flex flex-col gap-3 pt-3">{{ $slot }}</div>
</section>
