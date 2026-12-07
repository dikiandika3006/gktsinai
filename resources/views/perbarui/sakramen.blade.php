{{-- Isian baptis & sidi. $nama = prefix name (mis. members[12]), $path = prefix old()/isian (mis. members.12). --}}
@foreach (\App\Services\PemutakhiranService::SAKRAMEN as $jenis => $label)
    @php $s = old("$path.$jenis", data_get($isi ?? [], "$path.$jenis", [])); @endphp
    <fieldset class="rounded-xl bg-slate-50 p-3">
        <legend class="sr-only">{{ $label }}</legend>
        <div class="flex items-center justify-between gap-2">
            <span class="font-medium">Sudah {{ strtolower($label) }}?</span>
            <span class="flex gap-1">
                @foreach (['sudah' => 'Sudah', 'belum' => 'Belum', '' => 'Tidak tahu'] as $k => $l)
                    <label class="cursor-pointer">
                        <input type="radio" name="{{ $nama }}[{{ $jenis }}][status]" value="{{ $k }}" class="peer sr-only" @checked(($s['status'] ?? '') === $k)>
                        <span class="block rounded-lg px-2.5 py-1.5 text-sm ring-1 ring-slate-300 peer-checked:bg-indigo-600 peer-checked:text-white peer-checked:ring-indigo-600">{{ $l }}</span>
                    </label>
                @endforeach
            </span>
        </div>
        <div class="mt-2 grid grid-cols-2 gap-2">
            <div><label class="label">Tanggal {{ strtolower($label) }}</label><input type="date" name="{{ $nama }}[{{ $jenis }}][date]" value="{{ isset($s['date']) ? substr($s['date'], 0, 10) : '' }}" max="{{ now()->toDateString() }}" class="input !py-2.5 !text-base"></div>
            <div><label class="label">Di gereja</label><input name="{{ $nama }}[{{ $jenis }}][church]" value="{{ $s['church'] ?? '' }}" class="input !py-2.5 !text-base" placeholder="mis. GKT Sinai"></div>
        </div>
    </fieldset>
@endforeach
