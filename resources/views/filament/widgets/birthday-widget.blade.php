@php
    $ucapan = app(\App\Services\UcapanService::class);
    $waIkon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.5-.6 1.8-1.2.2-.6.2-1.1.1-1.2l-.5-.3Z"/></svg>';
@endphp
<x-filament-widgets::widget>
    <x-filament::section heading="Ulang tahun minggu ini" icon="heroicon-o-cake"
        description="Klik ikon WhatsApp untuk mengirim ucapan yang sudah disiapkan.">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:1.5rem">
            <div>
                <p style="font-weight:600;margin-bottom:.5rem">Ulang tahun ({{ $birthdays->count() }})</p>
                @forelse ($birthdays as $b)
                    @php($nomor = $ucapan->nomor($b['member']))
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.35rem 0;border-bottom:1px solid rgba(127,127,127,.15)">
                        <a href="{{ \App\Filament\Resources\Members\MemberResource::getUrl('view', ['record' => $b['member']]) }}" style="font-weight:500">{{ $b['member']->name }}</a>
                        <span style="display:flex;align-items:center;gap:.6rem">
                            <span style="opacity:.75">{{ $b['date']->translatedFormat('D, d M') }} &middot; {{ $b['years'] }} th</span>
                            <a href="{{ $ucapan->waUrl($nomor, $ucapan->ulangTahun($b['member'], $b['years'])) }}" target="_blank" rel="noopener"
                               title="{{ $nomor ? 'Kirim ucapan ke '.$nomor : 'HP belum tercatat — pilih kontak di WhatsApp' }}"
                               style="color:{{ $nomor ? '#16a34a' : '#9ca3af' }}">{!! $waIkon !!}</a>
                        </span>
                    </div>
                @empty
                    <p style="opacity:.6">Tidak ada.</p>
                @endforelse
            </div>
            <div>
                <p style="font-weight:600;margin-bottom:.5rem">Ulang tahun pernikahan ({{ $anniversaries->count() }})</p>
                @forelse ($anniversaries as $b)
                    @php($nomor = $b['member']->family?->phone ?? $b['member']->family?->head?->phone ?? $b['member']->phone)
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.35rem 0;border-bottom:1px solid rgba(127,127,127,.15)">
                        <span style="font-weight:500">{{ $b['member']->family?->display_name ?? $b['member']->name }}</span>
                        <span style="display:flex;align-items:center;gap:.6rem">
                            <span style="opacity:.75">{{ $b['date']->translatedFormat('D, d M') }} &middot; {{ $b['years'] }} th</span>
                            <a href="{{ $ucapan->waUrl($nomor, $ucapan->pernikahan($b['member'], $b['years'])) }}" target="_blank" rel="noopener"
                               title="{{ $nomor ? 'Kirim ucapan ke '.$nomor : 'HP belum tercatat — pilih kontak di WhatsApp' }}"
                               style="color:{{ $nomor ? '#16a34a' : '#9ca3af' }}">{!! $waIkon !!}</a>
                        </span>
                    </div>
                @empty
                    <p style="opacity:.6">Tidak ada.</p>
                @endforelse
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
