{{-- Isian baptis & sidi. $nama = prefix name (mis. members[12]), $path = prefix old()/isian (mis. members.12).
     Tanggal & gereja hanya ditampilkan bila "Sudah" dipilih (diatur skrip formulir). --}}
@foreach (\App\Services\PemutakhiranService::SAKRAMEN as $jenis => $label)
    @php $s = old("$path.$jenis", data_get($isi ?? [], "$path.$jenis", [])); @endphp
    <fieldset data-sakramen data-kolom class="rounded-xl bg-slate-50 p-3">
        <legend class="sr-only">{{ $label }}</legend>
        <span class="label">Sudah {{ strtolower($label) }}? <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></span>
        <div class="pil">
            @foreach (['sudah' => 'Sudah', 'belum' => 'Belum', '' => 'Tidak tahu'] as $k => $l)
                <label><input type="radio" name="{{ $nama }}[{{ $jenis }}][status]" value="{{ $k }}" @checked(($s['status'] ?? '') === $k)><span>{{ $l }}</span></label>
            @endforeach
        </div>
        <div data-detail class="mt-3 grid grid-cols-2 gap-2">
            <div><label class="label">Tanggal {{ strtolower($label) }}</label><input type="date" name="{{ $nama }}[{{ $jenis }}][date]" value="{{ isset($s['date']) ? substr($s['date'], 0, 10) : '' }}" max="{{ now()->toDateString() }}" class="input !py-2.5 !text-base"></div>
            <div><label class="label">Di gereja</label><input name="{{ $nama }}[{{ $jenis }}][church]" value="{{ $s['church'] ?? '' }}" class="input !py-2.5 !text-base" placeholder="mis. GKT Sinai"></div>
            <p class="col-span-2 text-xs text-slate-500">Tanggal tidak ingat? Kosongkan saja.</p>
        </div>
    </fieldset>
@endforeach
