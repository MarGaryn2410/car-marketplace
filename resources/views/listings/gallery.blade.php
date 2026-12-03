@php($photos = $listing->getMedia(\App\Models\Listing::PHOTO_COLLECTION)->sortBy('order_column')->values())
<section
    class="min-w-0"
    aria-label="Vehicle photographs"
    x-data="{
        selected: 0,
        total: {{ $photos->count() }},
        opener: null,
        select(index) {
            this.selected = index;
            this.$nextTick(() => {
                if (this.$refs.viewer?.open) {
                    this.$refs.viewerThumbnails.children[this.selected]?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                }
            });
        },
        move(step) {
            if (this.total > 1) {
                this.select((this.selected + step + this.total) % this.total);
            }
        },
        openViewer(event) {
            this.opener = event.currentTarget;
            this.$refs.viewer.showModal();
            document.body.classList.add('overflow-y-hidden');
            this.select(this.selected);
        }
    }"
    x-on:keydown.right.prevent="move(1)"
    x-on:keydown.left.prevent="move(-1)"
>
    @if($photos->isNotEmpty())
        <div class="market-card relative overflow-hidden">
            <div class="relative aspect-[16/10] bg-ink">
                @foreach($photos as $photo)
                    <div x-show="selected === {{ $loop->index }}" @if(!$loop->first) x-cloak @endif class="absolute inset-0 flex items-center justify-center">
                        @if($photo->hasGeneratedConversion('large'))
                            <a href="{{ $photo->getUrl('large') }}" target="_blank" rel="noopener" class="block h-full w-full cursor-zoom-in" aria-label="Open photo {{ $loop->iteration }} in full-screen view" x-on:click.prevent="openViewer($event)">
                                <img src="{{ $photo->getUrl('large') }}" alt="{{ $title }}, photo {{ $loop->iteration }}" class="h-full w-full object-contain" @if(!$loop->first) loading="lazy" @endif />
                            </a>
                        @else
                            <p class="p-6 text-center text-sm text-paper">Photo temporarily unavailable.</p>
                        @endif
                    </div>
                @endforeach
            </div>
            @if($photos->count() > 1)
                <div x-cloak class="pointer-events-none absolute inset-x-3 top-1/2 flex -translate-y-1/2 justify-between">
                    <x-secondary-button class="pointer-events-auto !h-11 !w-11 !border-paper/50 !bg-ink/75 !p-0 !text-paper hover:!bg-ink focus-visible:!outline-paper" x-on:click="move(-1)" aria-label="Previous photo">←</x-secondary-button>
                    <x-secondary-button class="pointer-events-auto !h-11 !w-11 !border-paper/50 !bg-ink/75 !p-0 !text-paper hover:!bg-ink focus-visible:!outline-paper" x-on:click="move(1)" aria-label="Next photo">→</x-secondary-button>
                </div>
            @endif
            <div x-cloak class="pointer-events-none absolute inset-x-3 bottom-3 flex items-center justify-between gap-3">
                <p aria-live="polite" aria-atomic="true" class="rounded-full bg-ink/80 px-3 py-1.5 text-xs font-semibold text-paper"><span x-text="selected + 1">1</span> of {{ $photos->count() }}</p>
                <x-secondary-button x-ref="fullscreenButton" class="pointer-events-auto !h-11 !w-11 !border-paper/50 !bg-ink/75 !p-0 !text-paper hover:!bg-ink focus-visible:!outline-paper" x-on:click="openViewer($event)" aria-label="Full-screen view">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5" /></svg>
                    <span class="sr-only">Full-screen view</span>
                </x-secondary-button>
            </div>
        </div>
        <div x-cloak class="mt-3 flex gap-2 overflow-x-auto pb-2" aria-label="Choose a photograph">
            @foreach($photos as $photo)
                <button type="button" class="h-16 w-24 shrink-0 overflow-hidden rounded-xl border-2 bg-paper" x-bind:class="selected === {{ $loop->index }} ? 'border-ink' : 'border-line'" x-bind:aria-pressed="selected === {{ $loop->index }}" x-on:click="select({{ $loop->index }})" aria-label="Show photo {{ $loop->iteration }}">
                    @if($photo->hasGeneratedConversion('large'))
                        <img src="{{ $photo->getUrl('large') }}" alt="{{ $title }}, thumbnail {{ $loop->iteration }}" loading="lazy" class="h-full w-full object-cover" />
                    @else
                        <span class="px-1 text-xs">Unavailable</span>
                    @endif
                </button>
            @endforeach
        </div>
        <dialog x-ref="viewer" aria-label="Full-screen vehicle photographs" class="fixed inset-0 m-0 h-full h-[100dvh] max-h-none w-full max-w-none bg-ink p-3 text-paper backdrop:bg-ink [&_:focus-visible]:!outline-paper sm:p-5" x-on:close="document.body.classList.remove('overflow-y-hidden'); (opener?.getClientRects().length ? opener : $refs.fullscreenButton).focus()">
            <div class="flex h-full min-h-0 flex-col gap-3">
                <div class="flex shrink-0 items-center justify-between gap-4">
                    <p aria-live="polite" aria-atomic="true" class="text-sm font-semibold"><span x-text="selected + 1">1</span> of {{ $photos->count() }}</p>
                    <x-secondary-button autofocus class="!border-paper" x-on:click="$refs.viewer.close()" aria-label="Close full-screen view">Close</x-secondary-button>
                </div>
                <div class="flex min-h-0 flex-1 flex-col gap-3 lg:flex-row lg:gap-5">
                    <div
                        x-ref="viewerThumbnails"
                        class="order-2 flex h-20 shrink-0 gap-2 overflow-x-auto p-1 lg:order-1 lg:h-auto lg:w-24 lg:flex-col lg:overflow-x-hidden lg:overflow-y-auto"
                        aria-label="Full-screen photo thumbnails"
                        x-on:keydown.up.prevent.stop="move(-1)"
                        x-on:keydown.down.prevent.stop="move(1)"
                        x-on:keydown.home.prevent.stop="select(0)"
                        x-on:keydown.end.prevent.stop="select(total - 1)"
                    >
                        @foreach($photos as $photo)
                            <button type="button" class="h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 bg-ink lg:w-full" x-bind:class="selected === {{ $loop->index }} ? 'border-paper' : 'border-muted'" x-bind:aria-pressed="selected === {{ $loop->index }}" x-on:click="select({{ $loop->index }})" aria-label="Show full-screen photo {{ $loop->iteration }}">
                                @if($photo->hasGeneratedConversion('large'))
                                    <img src="{{ $photo->getUrl('large') }}" alt="{{ $title }}, full-screen thumbnail {{ $loop->iteration }}" loading="lazy" class="h-full w-full object-cover" />
                                @else
                                    <span class="text-xs">Unavailable</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                    <div class="relative order-1 min-h-0 min-w-0 flex-1 lg:order-2">
                        @foreach($photos as $photo)
                            <div x-show="selected === {{ $loop->index }}" class="absolute inset-0 flex items-center justify-center">
                                @if($photo->hasGeneratedConversion('large'))
                                    <img src="{{ $photo->getUrl('large') }}" alt="{{ $title }}, full-screen photo {{ $loop->iteration }}" loading="lazy" class="h-full w-full object-contain" />
                                @else
                                    <p class="p-6 text-center text-sm">Photo temporarily unavailable.</p>
                                @endif
                            </div>
                        @endforeach
                        @if($photos->count() > 1)
                            <div class="pointer-events-none absolute inset-x-2 top-1/2 flex -translate-y-1/2 justify-between">
                                <x-secondary-button class="pointer-events-auto !h-11 !w-11 !border-paper/50 !bg-ink/75 !p-0 !text-paper hover:!bg-ink" x-on:click="move(-1)" aria-label="Previous full-screen photo">←</x-secondary-button>
                                <x-secondary-button class="pointer-events-auto !h-11 !w-11 !border-paper/50 !bg-ink/75 !p-0 !text-paper hover:!bg-ink" x-on:click="move(1)" aria-label="Next full-screen photo">→</x-secondary-button>
                            </div>
                        @endif
                    </div>
                    <aside aria-label="Full-screen advert and seller" class="order-3 flex max-h-36 shrink-0 flex-col gap-4 overflow-y-auto lg:max-h-none lg:w-64">
                        <div class="flex flex-wrap items-start justify-between gap-3 lg:flex-col">
                            <h2 class="min-w-0 break-words text-base font-bold">{{ $title }}</h2>
                            <p class="text-xl font-bold">{{ $price }}</p>
                        </div>
                        <p class="flex items-center gap-2 text-xs text-line"><x-listing-fact-icon name="location" />{{ \Illuminate\Support\Str::headline($listing->region->value) }} county</p>
                        <x-listing-seller-card :listing="$listing" heading-id="gallery-seller-heading" :inverse="true" />
                    </aside>
                </div>
            </div>
        </dialog>
    @else
        <div class="market-card flex aspect-[16/10] items-center justify-center p-6 text-sm text-muted">No photo supplied</div>
    @endif
</section>
