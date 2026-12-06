<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kartu QR Jemaat ({{ $cards->count() }})</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Plus Jakarta Sans", Arial, sans-serif; color: #10261b; background: #eef2ef; }
        .bar { position: sticky; top: 0; display: flex; gap: 12px; align-items: center; justify-content: space-between; padding: 10px 16px; background: #14532d; color: #fff; font-size: 14px; }
        .bar button { border: 0; border-radius: 8px; padding: 8px 16px; font-weight: 700; background: #d4a017; color: #10261b; cursor: pointer; }
        .sheet { display: grid; grid-template-columns: repeat(2, 85.6mm); gap: 4mm 6mm; justify-content: center; padding: 10mm 0; }
        .card { width: 85.6mm; height: 54mm; border: 0.3mm dashed #9aa8a0; border-radius: 3mm; background: #fff; display: flex; overflow: hidden; break-inside: avoid; }
        .left { flex: 1; display: flex; flex-direction: column; padding: 3.5mm 3mm 3mm 4mm; min-width: 0; }
        .head { display: flex; align-items: center; gap: 2mm; padding-bottom: 2mm; border-bottom: 0.4mm solid #d4a017; }
        .head img { height: 8mm; }
        .head div { font-size: 2.6mm; line-height: 1.2; font-weight: 700; color: #14532d; }
        .name { margin-top: 3mm; font-size: 4.2mm; font-weight: 800; line-height: 1.15; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .info { margin-top: 1mm; font-size: 2.6mm; color: #5b6b62; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .code { margin-top: auto; font-family: monospace; font-size: 3.6mm; font-weight: 700; letter-spacing: .3mm; color: #14532d; }
        .right { width: 34mm; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2mm; background: #f6f8f6; }
        .right img { width: 30mm; height: 30mm; image-rendering: pixelated; }
        .right span { margin-top: 1mm; font-size: 2.2mm; color: #5b6b62; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { padding: 0; }
            .card { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
<div class="bar">
    <span>{{ $cards->count() }} kartu · ukuran kartu ATM (85,6 × 54 mm), 10 kartu per A4. Potong mengikuti garis putus-putus.</span>
    <button onclick="window.print()">Cetak</button>
</div>
<div class="sheet">
    @foreach ($cards as $c)
        <div class="card">
            <div class="left">
                <div class="head">
                    <img src="{{ asset('logo-gkt.png') }}" alt="">
                    <div>KARTU JEMAAT<br>{{ $church }}</div>
                </div>
                <div class="name">{{ $c['name'] }}</div>
                @if ($c['info'])
                    <div class="info">{{ $c['info'] }}</div>
                @endif
                <div class="code">{{ $c['code'] }}</div>
            </div>
            <div class="right">
                <img src="{{ $c['qr'] }}" alt="QR {{ $c['code'] }}">
                <span>Tunjukkan saat absensi</span>
            </div>
        </div>
    @endforeach
</div>
</body>
</html>
