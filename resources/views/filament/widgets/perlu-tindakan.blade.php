<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-clipboard-document-check" heading="Perlu ditindaklanjuti" compact>
        @if ($butir === [])
            <p style="opacity:.65;font-size:.875rem">Semua beres, tidak ada yang menunggu.</p>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.5rem">
                @foreach ($butir as $b)
                    <a href="{{ $b['url'] }}"
                        style="display:flex;align-items:center;gap:.6rem;padding:.5rem .65rem;border-radius:.5rem;border:1px solid rgba(127,127,127,.2);font-size:.875rem">
                        <x-filament::badge :color="$b['warna']">{{ $b['jumlah'] }}</x-filament::badge>
                        <span style="flex:1">{{ $b['teks'] }}</span>
                        <x-filament::icon icon="heroicon-m-chevron-right" style="width:1rem;height:1rem;opacity:.5" />
                    </a>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
