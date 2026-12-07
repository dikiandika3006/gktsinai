@extends('layouts.mobile')
@section('title', 'Pemutakhiran Data Keluarga')
@section('heading', 'Pemutakhiran Data Keluarga')
@section('subheading', $u->family->code.' · '.($u->family->head?->name ?? config('sij.church_name')))
@php
    $v = fn (string $path, $default = null) => old($path, data_get($isi, $path, $default));
    $tgl = fn (string $path) => $v($path) ? \Illuminate\Support\Str::of($v($path))->substr(0, 10) : '';
    $headId = $u->family->head_member_id;
    $jumlah = count($nama);
@endphp
@push('head')
<meta name="robots" content="noindex, nofollow">
<style>
    /* Pilihan berbentuk tombol (jenis kelamin, keadaan, baptis/sidi) */
    .pil { display: flex; gap: .4rem; flex-wrap: wrap; }
    .pil label { flex: 1 1 0; min-width: max-content; cursor: pointer; }
    .pil input { position: absolute; opacity: 0; pointer-events: none; }
    .pil span { display: block; text-align: center; padding: .7rem .6rem; border-radius: .75rem; background: #fff; border: 1px solid #cbd5e1; font-size: 1rem; font-weight: 500; color: #334155; transition: all .12s; }
    .pil input:checked + span { background: #4f46e5; border-color: #4f46e5; color: #fff; box-shadow: 0 4px 10px -4px #4f46e5; }
    .pil input:focus-visible + span { outline: 3px solid #c7d2fe; }
    /* Kolom yang diubah dari data gereja */
    .ubah .input { border-color: #6366f1; background: #eef2ff; }
    .tanda-ubah { display: none; }
    .ubah .tanda-ubah { display: inline-block; }
    [data-anggota].dicek { --tw-ring-color: #86efac; }
    [data-anggota], #form-perbarui section { scroll-margin-top: 76px; }
    .tersembunyi { display: none !important; }
</style>
@endpush
@section('content')
    <div class="mb-4 rounded-2xl bg-indigo-50 p-4 text-slate-700 ring-1 ring-indigo-100">
        <p class="font-semibold">Shalom! 🙏</p>
        <p class="mt-1 text-sm">Mohon periksa data keluarga di bawah ini, satu per satu.</p>
        <ol class="mt-2 list-decimal space-y-0.5 pl-5 text-sm">
            <li>Buka nama anggota, perbaiki yang kurang tepat. Yang sudah benar <b>biarkan saja</b>.</li>
            <li>Tekan <b>"Data sudah benar"</b> di bawah tiap anggota.</li>
            <li>Isi nama Anda, centang persetujuan, lalu <b>Kirim</b>.</li>
        </ol>
        <p class="mt-2 text-xs text-slate-500">Yang tidak diketahui boleh dikosongkan. Isian tersimpan otomatis di HP ini, jadi aman bila terputus.
            Perubahan diperiksa sekretariat gereja sebelum disimpan.</p>
        @if ($u->status === 'masuk')
            <p class="mt-2 text-sm font-medium text-indigo-700">Formulir ini sudah pernah dikirim ({{ $u->submitted_at->format('d/m/Y H:i') }}). Anda masih bisa memperbaikinya.</p>
        @endif
    </div>

    <div id="dipulihkan" class="tersembunyi mb-4 flex items-center gap-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200">
        <span class="flex-1">Isian Anda sebelumnya dipulihkan.</span>
        <button type="button" id="buang-draf" class="font-semibold underline">Mulai dari awal</button>
    </div>

    <form method="POST" action="{{ route('perbarui.store', $u->token) }}" class="space-y-4 pb-24" id="form-perbarui">
        @csrf
        @if ($errors->any())
            <div class="rounded-xl bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200">
                <p class="font-semibold">Mohon periksa kembali:</p>
                <ul class="mt-1 list-disc pl-5">@foreach (array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="space-y-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <h2 class="flex items-center gap-2 text-lg font-bold">🏠 Rumah</h2>
            <div data-kolom><label class="label">Alamat rumah <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                <textarea name="kk[address]" rows="2" class="input" placeholder="Jalan, nomor, RT/RW, kelurahan">{{ $v('kk.address') }}</textarea></div>
            <div data-kolom><label class="label">No. HP / WA keluarga <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                <input name="kk[phone]" value="{{ $v('kk.phone') }}" type="tel" inputmode="tel" class="input" placeholder="08..."></div>
        </section>

        <div class="flex items-center justify-between px-1">
            <h2 class="text-lg font-bold">👨‍👩‍👧 Anggota keluarga ({{ $jumlah }})</h2>
        </div>

        @foreach ($nama as $id => $namaAsli)
            @php $p = "members.$id"; $kepala = $id === $headId; $rel = $v("$p.family_relation"); @endphp
            <details data-anggota class="group rounded-2xl bg-white shadow-sm ring-2 ring-slate-200 transition" @if ($loop->first || $errors->has("$p.*")) open @endif>
                <summary class="flex cursor-pointer list-none items-center gap-3 p-4">
                    <span data-nomor class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 font-bold text-indigo-700">{{ $loop->iteration }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-lg font-bold">{{ $namaAsli }}</span>
                        <span class="block text-sm text-slate-500">{{ $kepala ? 'Kepala keluarga' : ($hubungan[$rel] ?? 'Anggota keluarga') }}</span>
                    </span>
                    <span data-status class="shrink-0 rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">Perlu dicek</span>
                    <span class="text-2xl text-slate-400 transition group-open:rotate-180">⌄</span>
                </summary>
                <div class="space-y-4 border-t border-slate-100 p-4">
                    <div data-kolom><label class="label">Nama lengkap <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                        <input name="{{ "members[$id][name]" }}" value="{{ $v("$p.name") }}" required class="input" autocomplete="off"></div>

                    <div data-kolom><span class="label">Jenis kelamin <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></span>
                        <div class="pil">
                            @foreach (['L' => 'Laki-laki', 'P' => 'Perempuan'] as $k => $l)
                                <label><input type="radio" name="{{ "members[$id][gender]" }}" value="{{ $k }}" @checked($v("$p.gender") === $k)><span>{{ $l }}</span></label>
                            @endforeach
                        </div></div>

                    @unless ($kepala)
                        <div data-kolom><label class="label">Hubungan dengan kepala keluarga <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                            <select name="{{ "members[$id][family_relation]" }}" class="input" data-hubungan>
                                <option value="">-</option>
                                @foreach ($hubungan as $k => $l)<option value="{{ $k }}" @selected($rel === $k)>{{ $l }}</option>@endforeach
                            </select></div>
                    @endunless

                    <div class="grid grid-cols-2 gap-3">
                        <div data-kolom><label class="label">Tempat lahir <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                            <input name="{{ "members[$id][birth_place]" }}" value="{{ $v("$p.birth_place") }}" class="input" placeholder="mis. Malang"></div>
                        <div data-kolom><label class="label">Tanggal lahir <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                            <input type="date" name="{{ "members[$id][birth_date]" }}" value="{{ $tgl("$p.birth_date") }}" max="{{ now()->toDateString() }}" class="input"></div>
                    </div>
                    <div data-kolom><label class="label">No. HP / WA pribadi <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                        <input name="{{ "members[$id][phone]" }}" value="{{ $v("$p.phone") }}" type="tel" inputmode="tel" class="input" placeholder="08... (boleh kosong)"></div>

                    @include('perbarui.sakramen', ['nama' => "members[$id]", 'path' => $p])

                    <div data-kolom data-nikah @if (! $kepala) data-rel="{{ $rel }}" @endif>
                        <label class="label">Tanggal pernikahan <span class="tanda-ubah text-xs text-indigo-600">· diubah</span></label>
                        <input type="date" name="{{ "members[$id][marriage_date]" }}" value="{{ $tgl("$p.marriage_date") }}" max="{{ now()->toDateString() }}" class="input">
                        <p class="mt-1 text-xs text-slate-500">Kosongkan bila belum menikah.</p></div>

                    <div data-kolom><span class="label">Keadaan sekarang</span>
                        <div class="pil" data-keadaan>
                            @foreach (['ada' => 'Tinggal bersama', 'pindah' => 'Pindah / berkeluarga', 'meninggal' => 'Meninggal'] as $k => $l)
                                <label><input type="radio" name="{{ "members[$id][keadaan]" }}" value="{{ $k }}" @checked($v("$p.keadaan", 'ada') === $k)><span>{{ $l }}</span></label>
                            @endforeach
                        </div></div>
                    <div data-kolom><label class="label" data-label-catatan>Catatan (bila ada)</label>
                        <input name="{{ "members[$id][catatan]" }}" value="{{ $v("$p.catatan") }}" class="input" placeholder="mis. kuliah di Surabaya"></div>

                    <button type="button" data-benar class="btn w-full bg-emerald-600 text-white hover:bg-emerald-700">✓ Data sudah benar{{ $loop->last ? '' : ', lanjut' }}</button>
                </div>
            </details>
        @endforeach

        <section class="space-y-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-lg font-bold">➕ Anggota yang belum tercatat</h2>
            <p class="text-sm text-slate-500">Mis. anak yang baru lahir atau anggota yang tinggal bersama. Lewati bila tidak ada.</p>
            <div id="baru" class="space-y-3">
                @foreach (old('baru', $isi['baru'] ?? []) as $i => $b)
                    @include('perbarui.baru', ['i' => $i, 'b' => $b, 'hubungan' => $hubungan])
                @endforeach
            </div>
            <button type="button" id="tambah" class="btn btn-light w-full">+ Tambah anggota</button>
            <template id="tpl-baru">@include('perbarui.baru', ['i' => '__i__', 'b' => [], 'hubungan' => $hubungan])</template>
        </section>

        <section id="kirim" class="space-y-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-lg font-bold">📨 Kirim</h2>
            <div><label class="label">Catatan lain untuk gereja</label><textarea name="catatan" rows="2" class="input" placeholder="Boleh kosong">{{ $v('catatan') }}</textarea></div>
            <div><label class="label">Nama Anda (yang mengisi) *</label><input name="pengisi" value="{{ old('pengisi', $u->filled_by) }}" required class="input" autocomplete="name"></div>
            <label class="flex items-start gap-3 rounded-xl bg-slate-50 p-3">
                <input type="checkbox" name="setuju" value="1" required class="mt-1 h-6 w-6 shrink-0 rounded" @checked(old('setuju'))>
                <span class="text-sm text-slate-700">Saya menyatakan data ini benar dan setuju data keluarga kami disimpan dan dipakai hanya untuk pelayanan
                    {{ config('sij.church_name') }} (UU No. 27/2022 tentang Pelindungan Data Pribadi).</span>
            </label>
            <p id="belum-dicek" class="tersembunyi rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200"></p>
            <button class="btn btn-primary w-full" id="tombol-kirim">Kirim data</button>
            <p class="text-center text-xs text-slate-400">Link berlaku sampai {{ $u->expires_at->translatedFormat('j F Y') }}.</p>
        </section>
    </form>

    {{-- Bilah kemajuan di bawah layar --}}
    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white/95 backdrop-blur" style="padding-bottom: env(safe-area-inset-bottom)">
        <div class="mx-auto flex max-w-2xl items-center gap-3 px-4 py-2.5">
            <div class="min-w-0 flex-1">
                <div class="text-sm font-semibold" id="kemajuan-teks">0 dari {{ $jumlah }} anggota dicek</div>
                <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-200"><div id="kemajuan-bar" class="h-full rounded-full bg-emerald-500 transition-all" style="width:0%"></div></div>
            </div>
            <a href="#kirim" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white">Ke Kirim ↓</a>
        </div>
    </div>
@endsection
@push('scripts')
<script>
    (() => {
        const form = document.getElementById('form-perbarui');
        const kunci = 'perbarui:{{ $u->token }}';
        const adaError = {{ $errors->any() ? 'true' : 'false' }};
        const anggota = [...document.querySelectorAll('[data-anggota]')];
        const wadah = document.getElementById('baru');
        const tpl = document.getElementById('tpl-baru').innerHTML;
        let n = wadah.children.length + 100;
        let dicek = new Set();
        let kotor = false;

        const tambahBaru = (idx) => {
            wadah.insertAdjacentHTML('beforeend', tpl.replaceAll('__i__', String(idx)));
            return wadah.lastElementChild;
        };
        document.getElementById('tambah').addEventListener('click', () => {
            tambahBaru(n++).querySelector('input')?.focus();
        });
        wadah.addEventListener('click', (e) => {
            if (e.target.closest('[data-hapus]')) { e.target.closest('[data-baru]').remove(); simpanDraf(); }
        });

        // ---- Tandai kolom yang diubah dari data gereja ----
        const nilai = (el) => el.type === 'radio' ? (form.querySelector(`input[name="${CSS.escape(el.name)}"]:checked`)?.value ?? '') : el.value.trim();
        const awal = new Map();
        form.querySelectorAll('[data-anggota] [data-kolom], section:first-of-type [data-kolom]').forEach((k) => {
            const el = k.querySelector('input,select,textarea');
            if (el) awal.set(k, nilai(el));
        });
        const cekUbah = () => awal.forEach((v, k) => {
            const el = k.querySelector('input,select,textarea');
            k.classList.toggle('ubah', nilai(el) !== v);
        });

        // ---- Tampilkan kolom sesuai pilihan ----
        const atur = () => {
            anggota.forEach((d) => {
                d.querySelectorAll('[data-sakramen]').forEach((f) => {
                    const sudah = f.querySelector('input[type=radio][value=sudah]').checked;
                    f.querySelector('[data-detail]').classList.toggle('tersembunyi', !sudah);
                });
                const nikah = d.querySelector('[data-nikah]');
                const sel = d.querySelector('[data-hubungan]');
                if (nikah && sel) {
                    const tampil = ['suami', 'istri', 'kepala', 'orang_tua'].includes(sel.value) || nikah.querySelector('input').value;
                    nikah.classList.toggle('tersembunyi', !tampil);
                }
                const keadaan = d.querySelector('[data-keadaan] input:checked')?.value;
                const lbl = d.querySelector('[data-label-catatan]');
                lbl.textContent = keadaan === 'pindah' ? 'Pindah ke mana? (kota / gereja)' : keadaan === 'meninggal' ? 'Tanggal meninggal (bila tahu)' : 'Catatan (bila ada)';
            });
        };

        // ---- Kemajuan "sudah dicek" ----
        const tampilKemajuan = () => {
            anggota.forEach((d, i) => {
                const ok = dicek.has(i);
                d.classList.toggle('dicek', ok);
                const st = d.querySelector('[data-status]');
                st.textContent = ok ? '✓ Sudah dicek' : 'Perlu dicek';
                st.className = 'shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ' + (ok ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800');
                const no = d.querySelector('[data-nomor]');
                no.textContent = ok ? '✓' : String(i + 1);
                no.className = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-full font-bold ' + (ok ? 'bg-emerald-500 text-white' : 'bg-indigo-100 text-indigo-700');
            });
            const total = anggota.length;
            document.getElementById('kemajuan-teks').textContent = `${dicek.size} dari ${total} anggota dicek` + (dicek.size === total ? ' ✓' : '');
            document.getElementById('kemajuan-bar').style.width = (total ? dicek.size / total * 100 : 100) + '%';
            const sisa = anggota.filter((_, i) => !dicek.has(i)).map((d) => d.querySelector('summary .text-lg').textContent);
            const info = document.getElementById('belum-dicek');
            info.classList.toggle('tersembunyi', sisa.length === 0);
            info.textContent = sisa.length ? `Belum ditandai "sudah benar": ${sisa.join(', ')}. Tetap boleh dikirim.` : '';
        };
        anggota.forEach((d, i) => {
            d.querySelector('[data-benar]').addEventListener('click', () => {
                if (!d.querySelector('input[name$="[name]"]').reportValidity()) return;
                dicek.add(i);
                d.open = false;
                const next = anggota.find((x, j) => j > i && !dicek.has(j));
                if (next) { next.open = true; next.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                else document.getElementById(i === anggota.length - 1 ? 'baru' : 'kirim').closest('section').scrollIntoView({ behavior: 'smooth', block: 'start' });
                tampilKemajuan(); simpanDraf();
            });
        });

        // ---- Draf otomatis di HP ini ----
        const simpanDraf = () => {
            const data = [...new FormData(form)].filter(([k]) => k !== '_token' && k !== 'setuju');
            try { localStorage.setItem(kunci, JSON.stringify({ t: Date.now(), data, dicek: [...dicek] })); } catch (e) {}
        };
        const pulihkan = () => {
            let d; try { d = JSON.parse(localStorage.getItem(kunci) || 'null'); } catch (e) {}
            if (!d || Date.now() - d.t > 30 * 864e5) return;
            // Kosongkan radio dulu agar pilihan draf yang berlaku.
            const baruIdx = new Set(d.data.map(([k]) => (k.match(/^baru\[([^\]]+)\]/) || [])[1]).filter(Boolean));
            wadah.innerHTML = '';
            baruIdx.forEach((i) => { tambahBaru(i); n = Math.max(n, (parseInt(i, 10) || 0) + 1); });
            const radioNames = new Set(d.data.map(([k]) => k));
            form.querySelectorAll('input[type=radio]').forEach((r) => { if (radioNames.has(r.name)) r.checked = false; });
            d.data.forEach(([k, v]) => {
                const els = form.querySelectorAll(`[name="${CSS.escape(k)}"]`);
                els.forEach((el) => { if (el.type === 'radio') el.checked = el.value === v; else el.value = v; });
            });
            dicek = new Set(d.dicek || []);
            const pertama = anggota.findIndex((_, i) => !dicek.has(i));
            anggota.forEach((x, i) => { x.open = i === pertama; });
            document.getElementById('dipulihkan').classList.remove('tersembunyi');
        };
        document.getElementById('buang-draf').addEventListener('click', () => {
            localStorage.removeItem(kunci); kotor = false; location.reload();
        });

        if (!adaError) pulihkan();
        atur(); cekUbah(); tampilKemajuan();

        form.addEventListener('input', () => { kotor = true; atur(); cekUbah(); simpanDraf(); });
        form.addEventListener('change', () => { kotor = true; atur(); cekUbah(); simpanDraf(); });
        window.addEventListener('beforeunload', (e) => { if (kotor) { e.preventDefault(); e.returnValue = ''; } });
        form.addEventListener('submit', () => {
            kotor = false;
            localStorage.removeItem(kunci);
            const b = document.getElementById('tombol-kirim');
            b.disabled = true; b.textContent = 'Mengirim…';
        });
    })();
</script>
@endpush
