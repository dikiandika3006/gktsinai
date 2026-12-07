@php
    use App\Services\StatistikTahunanService as S;
    $r = $s['ringkasan'];
    $f = fn ($n) => number_format((int) $n, 0, ',', '.');
    $th = 'padding:.45rem .5rem;text-align:left;border-bottom:2px solid rgba(127,127,127,.3)';
    $td = 'padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.15)';
    $num = 'text-align:right;font-variant-numeric:tabular-nums';
@endphp
<div style="display:flex;flex-wrap:wrap;align-items:center;gap:.75rem">
    <label style="font-weight:600">Tahun</label>
    <x-filament::input.wrapper style="width:9rem">
        <x-filament::input.select wire:model.live="tahun">
            @foreach ($pilihanTahun as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>
    <span style="opacity:.7;font-size:.875rem">Keadaan jemaat dihitung per hari ini ({{ $s['per_tanggal']->format('d/m/Y') }}); mutasi, kehadiran, dan pelayanan untuk tahun {{ $s['tahun'] }}.</span>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem">
    @foreach (['KK' => $r['kk'], 'Jiwa' => $r['jiwa'], 'Laki-laki' => $r['L'], 'Perempuan' => $r['P'], 'Anggota sidi' => $r['sidi'], 'Anggota baptis' => $r['baptis'], 'Anggota (sakramen belum lengkap)' => $r['anggota'], 'Simpatisan' => $r['simpatisan']] as $label => $n)
        <x-filament::section compact>
            <div style="font-size:.8rem;opacity:.7">{{ $label }}</div>
            <div style="font-size:1.5rem;font-weight:700">{{ $f($n) }}</div>
        </x-filament::section>
    @endforeach
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:1rem;align-items:start">
    <x-filament::section heading="Komposisi umur">
        <table style="width:100%;font-size:.875rem;border-collapse:collapse">
            <thead><tr><th style="{{ $th }}">Kelompok</th><th style="{{ $th }};{{ $num }}">L</th><th style="{{ $th }};{{ $num }}">P</th><th style="{{ $th }};{{ $num }}">Jumlah</th></tr></thead>
            <tbody>
                @foreach ($s['umur'] as $u)
                    <tr><td style="{{ $td }}">{{ $u['label'] }}</td><td style="{{ $td }};{{ $num }}">{{ $u['L'] }}</td><td style="{{ $td }};{{ $num }}">{{ $u['P'] }}</td>
                        <td style="{{ $td }};{{ $num }};font-weight:600">{{ $u['L'] + $u['P'] + $u['?'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>

    <x-filament::section heading="Mutasi {{ $s['tahun'] }}" description="Bertambah {{ $s['mutasi']['masuk'] }} jiwa, berkurang {{ $s['mutasi']['keluar'] }} jiwa">
        <table style="width:100%;font-size:.875rem;border-collapse:collapse">
            <tbody>
                @foreach (S::MUTASI as $k => $label)
                    @php $d = $s['mutasi']['daftar'][$k]; @endphp
                    <tr>
                        <td style="{{ $td }}">{{ $label }}</td>
                        <td style="{{ $td }};{{ $num }};font-weight:600;width:3rem">{{ count($d) }}</td>
                        <td style="{{ $td }};opacity:.75;font-size:.8rem">{{ collect($d)->map(fn ($x) => $x['nama'])->join(', ') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>
</div>

<x-filament::section heading="Per wilayah">
    <div style="overflow-x:auto">
        <table style="width:100%;font-size:.875rem;border-collapse:collapse">
            @php $kol = ['kk' => 'KK', 'jiwa' => 'Jiwa', 'L' => 'L', 'P' => 'P', 'sidi' => 'Sidi', 'baptis' => 'Baptis', 'anggota' => 'Anggota*', 'simpatisan' => 'Simpatisan', 'pasif' => 'Pasif']; @endphp
            <thead><tr><th style="{{ $th }}">Wilayah</th>@foreach ($kol as $l)<th style="{{ $th }};{{ $num }}">{{ $l }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($s['wilayah'] as $w)
                    <tr><td style="{{ $td }};font-weight:500">{{ $w['wilayah'] }}</td>@foreach ($kol as $k => $l)<td style="{{ $td }};{{ $num }}">{{ $w[$k] ?: '' }}</td>@endforeach</tr>
                @endforeach
            </tbody>
            <tfoot><tr style="font-weight:700"><td style="padding:.5rem">Total</td>@foreach ($kol as $k => $l)<td style="padding:.5rem;{{ $num }}">{{ collect($s['wilayah'])->sum($k) }}</td>@endforeach</tr></tfoot>
        </table>
    </div>
    <p style="font-size:.8rem;opacity:.7;margin-top:.5rem">* Anggota yang data baptis/sidi-nya belum lengkap. Bisa dilengkapi lewat menu Pemutakhiran Data.</p>
</x-filament::section>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:1rem;align-items:start">
    <x-filament::section heading="Kehadiran Ibadah Umum {{ $s['tahun'] }}"
        description="{{ $s['kehadiran']['minggu'] ? 'Rata-rata '.$s['kehadiran']['rata'].' orang per Minggu · '.$s['kehadiran']['jemaat_berbeda'].' jemaat berbeda pernah hadir' : 'Belum ada data kehadiran' }}">
        @if ($s['kehadiran']['minggu'])
            <table style="width:100%;font-size:.875rem;border-collapse:collapse">
                <thead><tr><th style="{{ $th }}">Bulan</th><th style="{{ $th }};{{ $num }}">Minggu</th><th style="{{ $th }};{{ $num }}">Rata-rata</th><th style="{{ $th }};{{ $num }}">Tertinggi</th><th style="{{ $th }};{{ $num }}">Tamu</th></tr></thead>
                <tbody>
                    @foreach ($s['kehadiran']['bulan'] as $b)
                        <tr><td style="{{ $td }}">{{ $b['bulan'] }}</td><td style="{{ $td }};{{ $num }}">{{ $b['minggu'] }}</td><td style="{{ $td }};{{ $num }};font-weight:600">{{ $b['rata'] }}</td>
                            <td style="{{ $td }};{{ $num }}">{{ $b['tertinggi'] }}</td><td style="{{ $td }};{{ $num }}">{{ $b['tamu'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    <x-filament::section heading="Pelayanan & pastoral {{ $s['tahun'] }}">
        <table style="width:100%;font-size:.875rem;border-collapse:collapse">
            @foreach ([
                'Komisi' => $s['pelayanan']['komisi'].' komisi · '.$s['pelayanan']['anggota_komisi'].' anggota aktif',
                'Pelayan ibadah' => $s['pelayanan']['pelayan_bertugas'].' orang · '.$s['pelayanan']['tugas'].' tugas',
                'Visitasi selesai' => $s['pelayanan']['visitasi'],
                'Tamu baru' => $s['pelayanan']['tamu_baru'],
                'Aktif / pasif' => $f($r['aktif']).' / '.$f($r['pasif']),
            ] as $k => $v)
                <tr><td style="{{ $td }};opacity:.75">{{ $k }}</td><td style="{{ $td }};font-weight:600">{{ $v }}</td></tr>
            @endforeach
        </table>
        <div style="margin-top:.75rem;font-size:.8rem;opacity:.75">
            Kelengkapan data: @foreach ($s['kelengkapan'] as $k => $v){{ $k }} {{ $v }}%@if (! $loop->last) · @endif @endforeach
        </div>
    </x-filament::section>
</div>
