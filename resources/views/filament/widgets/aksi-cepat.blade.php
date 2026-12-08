<x-filament-widgets::widget>
    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
        @foreach ($tombol as $b)
            <x-filament::button tag="a" :href="$b['url']" :icon="$b['icon']" :color="$b['color']" size="sm"
                :target="($b['baru'] ?? false) ? '_blank' : null">
                {{ $b['label'] }}
            </x-filament::button>
        @endforeach
    </div>
</x-filament-widgets::widget>
