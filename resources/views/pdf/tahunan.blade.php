@php
    use App\Services\StatistikTahunanService as S;
    $r = $s['ringkasan'];
    $f = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp
@extends('pdf.layout')
@section('title', 'Statistik Jemaat '.$s['tahun'])
@section('subtitle', 'Laporan Statistik Jemaat Tahun '.$s['tahun'])
@section('content')
    <h2>1. Keadaan jemaat (per {{ $s['per_tanggal']->format('d/m/Y') }})</h2>
    <table>
        <tr><th>Kepala keluarga</th><th class="num">Jiwa</th><th class="num">Laki-laki</th><th class="num">Perempuan</th>
            <th class="num">Anggota sidi</th><th class="num">Anggota baptis</th><th class="num">Anggota (data sakramen belum lengkap)</th><th class="num">Simpatisan</th></tr>
        <tr><td class="num">{{ $f($r['kk']) }}</td><td class="num"><b>{{ $f($r['jiwa']) }}</b></td><td class="num">{{ $f($r['L']) }}</td><td class="num">{{ $f($r['P']) }}</td>
            <td class="num">{{ $f($r['sidi']) }}</td><td class="num">{{ $f($r['baptis']) }}</td><td class="num">{{ $f($r['anggota']) }}</td><td class="num">{{ $f($r['simpatisan']) }}</td></tr>
    </table>
    <p class="muted">Aktif beribadah: {{ $f($r['aktif']) }} · Pasif: {{ $f($r['pasif']) }}</p>

    <h2>2. Komposisi umur</h2>
    <table>
        <tr><th>Kelompok umur</th><th class="num">Laki-laki</th><th class="num">Perempuan</th><th class="num">Jumlah</th></tr>
        @foreach ($s['umur'] as $u)
            <tr><td>{{ $u['label'] }}</td><td class="num">{{ $u['L'] }}</td><td class="num">{{ $u['P'] }}</td><td class="num"><b>{{ $u['L'] + $u['P'] + $u['?'] }}</b></td></tr>
        @endforeach
    </table>

    <h2>3. Per wilayah</h2>
    <table>
        <tr><th>Wilayah</th><th class="num">KK</th><th class="num">Jiwa</th><th class="num">L</th><th class="num">P</th><th class="num">Sidi</th><th class="num">Baptis</th><th class="num">Anggota*</th><th class="num">Simpatisan</th><th class="num">Pasif</th></tr>
        @foreach ($s['wilayah'] as $w)
            <tr><td>{{ $w['wilayah'] }}</td>
                @foreach (['kk', 'jiwa', 'L', 'P', 'sidi', 'baptis', 'anggota', 'simpatisan', 'pasif'] as $k)<td class="num">{{ $w[$k] }}</td>@endforeach</tr>
        @endforeach
        <tr><th>Total</th>
            @foreach (['kk', 'jiwa', 'L', 'P', 'sidi', 'baptis', 'anggota', 'simpatisan', 'pasif'] as $k)<th class="num">{{ collect($s['wilayah'])->sum($k) }}</th>@endforeach</tr>
    </table>
    <p class="muted">* Anggota yang data baptis/sidi-nya belum lengkap.</p>

    <h2>4. Mutasi tahun {{ $s['tahun'] }}</h2>
    <table>
        <tr><th>Jenis</th><th class="num">Jumlah</th><th>Nama</th></tr>
        @foreach (S::MUTASI as $k => $label)
            @php $d = $s['mutasi']['daftar'][$k]; @endphp
            <tr><td>{{ $label }}</td><td class="num">{{ count($d) }}</td>
                <td>{{ collect($d)->map(fn ($x) => $x['nama'].' ('.$x['tanggal']->format('d/m').')')->join(', ') ?: '-' }}</td></tr>
        @endforeach
    </table>
    <p class="muted">Jiwa bertambah {{ $s['mutasi']['masuk'] }} (baptis anak, atestasi masuk, tamu menjadi jemaat) dan berkurang {{ $s['mutasi']['keluar'] }} (atestasi keluar, meninggal).</p>

    <h2>5. Kehadiran Ibadah Umum {{ $s['tahun'] }}</h2>
    @if ($s['kehadiran']['minggu'])
        <table>
            <tr><th>Bulan</th><th class="num">Jumlah Minggu</th><th class="num">Rata-rata hadir</th><th class="num">Tertinggi</th><th class="num">Tamu</th></tr>
            @foreach ($s['kehadiran']['bulan'] as $b)
                <tr><td>{{ $b['bulan'] }}</td><td class="num">{{ $b['minggu'] }}</td><td class="num">{{ $b['rata'] }}</td><td class="num">{{ $b['tertinggi'] }}</td><td class="num">{{ $b['tamu'] }}</td></tr>
            @endforeach
        </table>
        <p class="muted">Rata-rata setahun {{ $s['kehadiran']['rata'] }} orang per Minggu ({{ $s['kehadiran']['minggu'] }} Minggu tercatat); {{ $s['kehadiran']['jemaat_berbeda'] }} jemaat berbeda pernah hadir.</p>
    @else
        <p class="muted">Belum ada data kehadiran tahun ini.</p>
    @endif

    <h2>6. Pelayanan & pastoral {{ $s['tahun'] }}</h2>
    <table class="kv">
        <tr><td>Komisi</td><td>{{ $s['pelayanan']['komisi'] }} komisi, {{ $s['pelayanan']['anggota_komisi'] }} anggota aktif</td></tr>
        <tr><td>Pelayan ibadah</td><td>{{ $s['pelayanan']['pelayan_bertugas'] }} orang, {{ $s['pelayanan']['tugas'] }} tugas</td></tr>
        <tr><td>Visitasi selesai</td><td>{{ $s['pelayanan']['visitasi'] }}</td></tr>
        <tr><td>Tamu baru</td><td>{{ $s['pelayanan']['tamu_baru'] }}</td></tr>
    </table>

    <h2>Catatan kelengkapan data</h2>
    <p class="muted">
        @foreach ($s['kelengkapan'] as $k => $v){{ $k }} terisi {{ $v }}%@if (! $loop->last) · @endif @endforeach.
        Angka keadaan jemaat dihitung dari data per tanggal cetak.
    </p>
@endsection
