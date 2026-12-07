@extends('layouts.mobile')
@section('title', 'Pemutakhiran Data Keluarga')
@section('heading', 'Pemutakhiran Data Keluarga')
@section('subheading', $u->family->code.' · '.($u->family->head?->name ?? config('sij.church_name')))
@php
    $v = fn (string $path, $default = null) => old($path, data_get($isi, $path, $default));
    $tgl = fn (string $path) => $v($path) ? \Illuminate\Support\Str::of($v($path))->substr(0, 10) : '';
    $headId = $u->family->head_member_id;
@endphp
@push('head')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
    <div class="mb-4 rounded-2xl bg-indigo-50 p-4 text-slate-700 ring-1 ring-indigo-100">
        <p class="font-semibold">Shalom! 🙏</p>
        <p class="mt-1 text-sm">Mohon periksa dan lengkapi data keluarga di bawah ini. Yang sudah benar biarkan saja. Data yang tidak diketahui boleh dikosongkan.
            Perubahan akan diperiksa sekretariat gereja sebelum disimpan.</p>
        @if ($u->status === 'masuk')
            <p class="mt-2 text-sm font-medium text-indigo-700">Formulir ini sudah pernah dikirim ({{ $u->submitted_at->format('d/m/Y H:i') }}). Anda masih bisa memperbaikinya.</p>
        @endif
    </div>

    <form method="POST" action="{{ route('perbarui.store', $u->token) }}" class="space-y-4" id="form-perbarui">
        @csrf
        @if ($errors->any())
            <div class="rounded-xl bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200">
                <p class="font-semibold">Mohon periksa kembali:</p>
                <ul class="mt-1 list-disc pl-5">@foreach (array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="space-y-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-lg font-bold">Rumah</h2>
            <div><label class="label">Alamat rumah</label><textarea name="kk[address]" rows="2" class="input">{{ $v('kk.address') }}</textarea></div>
            <div><label class="label">No. HP / WA keluarga</label><input name="kk[phone]" value="{{ $v('kk.phone') }}" type="tel" inputmode="tel" class="input" placeholder="08..."></div>
        </section>

        @foreach ($nama as $id => $namaAsli)
            @php $p = "members.$id"; $kepala = $id === $headId; @endphp
            <details class="group rounded-2xl bg-white shadow-sm ring-1 ring-slate-200" @if ($loop->first || $errors->has("$p.*")) open @endif>
                <summary class="flex cursor-pointer list-none items-center gap-3 p-4">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 font-bold text-indigo-700">{{ $loop->iteration }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-lg font-bold">{{ $namaAsli }}</span>
                        <span class="block text-sm text-slate-500">{{ $kepala ? 'Kepala keluarga' : ($hubungan[$v("$p.family_relation")] ?? 'Anggota keluarga') }} · ketuk untuk buka/tutup</span>
                    </span>
                    <span class="text-2xl text-slate-400 transition group-open:rotate-180">⌄</span>
                </summary>
                <div class="space-y-3 border-t border-slate-100 p-4">
                    <div><label class="label">Nama lengkap</label><input name="{{ "members[$id][name]" }}" value="{{ $v("$p.name") }}" required class="input"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label">Jenis kelamin</label>
                            <select name="{{ "members[$id][gender]" }}" class="input">
                                <option value="">-</option>
                                <option value="L" @selected($v("$p.gender") === 'L')>Laki-laki</option>
                                <option value="P" @selected($v("$p.gender") === 'P')>Perempuan</option>
                            </select></div>
                        @unless ($kepala)
                            <div><label class="label">Hubungan</label>
                                <select name="{{ "members[$id][family_relation]" }}" class="input">
                                    <option value="">-</option>
                                    @foreach ($hubungan as $k => $l)<option value="{{ $k }}" @selected($v("$p.family_relation") === $k)>{{ $l }}</option>@endforeach
                                </select></div>
                        @endunless
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label">Tempat lahir</label><input name="{{ "members[$id][birth_place]" }}" value="{{ $v("$p.birth_place") }}" class="input" placeholder="mis. Malang"></div>
                        <div><label class="label">Tanggal lahir</label><input type="date" name="{{ "members[$id][birth_date]" }}" value="{{ $tgl("$p.birth_date") }}" max="{{ now()->toDateString() }}" class="input"></div>
                    </div>
                    <div><label class="label">No. HP / WA pribadi</label><input name="{{ "members[$id][phone]" }}" value="{{ $v("$p.phone") }}" type="tel" inputmode="tel" class="input" placeholder="08... (boleh kosong)"></div>

                    @include('perbarui.sakramen', ['nama' => "members[$id]", 'path' => $p])

                    <div><label class="label">Tanggal pernikahan (bila sudah menikah)</label><input type="date" name="{{ "members[$id][marriage_date]" }}" value="{{ $tgl("$p.marriage_date") }}" max="{{ now()->toDateString() }}" class="input"></div>
                    <div><label class="label">Keadaan sekarang</label>
                        <select name="{{ "members[$id][keadaan]" }}" class="input">
                            @foreach (\App\Services\PemutakhiranService::KEADAAN as $k => $l)<option value="{{ $k }}" @selected($v("$p.keadaan", 'ada') === $k)>{{ $l }}</option>@endforeach
                        </select></div>
                    <div><label class="label">Catatan (bila ada)</label><input name="{{ "members[$id][catatan]" }}" value="{{ $v("$p.catatan") }}" class="input" placeholder="mis. kuliah di Surabaya"></div>
                </div>
            </details>
        @endforeach

        <section class="space-y-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-lg font-bold">Anggota keluarga yang belum tercatat</h2>
            <p class="text-sm text-slate-500">Mis. anak yang baru lahir atau anggota yang tinggal bersama.</p>
            <div id="baru" class="space-y-3">
                @foreach (old('baru', $isi['baru'] ?? []) as $i => $b)
                    @include('perbarui.baru', ['i' => $i, 'b' => $b, 'hubungan' => $hubungan])
                @endforeach
            </div>
            <button type="button" id="tambah" class="btn btn-light w-full">+ Tambah anggota</button>
            <template id="tpl-baru">@include('perbarui.baru', ['i' => '__i__', 'b' => [], 'hubungan' => $hubungan])</template>
        </section>

        <section class="space-y-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <div><label class="label">Catatan lain untuk gereja</label><textarea name="catatan" rows="2" class="input">{{ $v('catatan') }}</textarea></div>
            <div><label class="label">Nama Anda (yang mengisi) *</label><input name="pengisi" value="{{ old('pengisi', $u->filled_by) }}" required class="input" autocomplete="name"></div>
            <label class="flex items-start gap-3 rounded-xl bg-slate-50 p-3">
                <input type="checkbox" name="setuju" value="1" required class="mt-1 h-6 w-6 shrink-0 rounded" @checked(old('setuju'))>
                <span class="text-sm text-slate-700">Saya menyatakan data ini benar dan setuju data keluarga kami disimpan dan dipakai hanya untuk pelayanan
                    {{ config('sij.church_name') }} (UU No. 27/2022 tentang Pelindungan Data Pribadi).</span>
            </label>
            <button class="btn btn-primary w-full">Kirim data</button>
            <p class="text-center text-xs text-slate-400">Link berlaku sampai {{ $u->expires_at->translatedFormat('j F Y') }}.</p>
        </section>
    </form>
@endsection
@push('scripts')
<script>
    (() => {
        const wadah = document.getElementById('baru');
        const tpl = document.getElementById('tpl-baru').innerHTML;
        let n = wadah.children.length + 100;
        document.getElementById('tambah').addEventListener('click', () => {
            wadah.insertAdjacentHTML('beforeend', tpl.replaceAll('__i__', String(n++)));
            wadah.lastElementChild.querySelector('input')?.focus();
        });
        wadah.addEventListener('click', (e) => {
            if (e.target.closest('[data-hapus]')) e.target.closest('[data-baru]').remove();
        });
    })();
</script>
@endpush
