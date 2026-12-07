<div data-baru class="space-y-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
    <div class="flex items-center justify-between"><span class="font-semibold">Anggota baru</span>
        <button type="button" data-hapus class="text-sm text-red-600">Hapus</button></div>
    <div><label class="label">Nama lengkap</label><input name="baru[{{ $i }}][name]" value="{{ $b['name'] ?? '' }}" class="input"></div>
    <div class="grid grid-cols-2 gap-3">
        <div><label class="label">Jenis kelamin</label>
            <select name="baru[{{ $i }}][gender]" class="input"><option value="">-</option>
                <option value="L" @selected(($b['gender'] ?? '') === 'L')>Laki-laki</option>
                <option value="P" @selected(($b['gender'] ?? '') === 'P')>Perempuan</option></select></div>
        <div><label class="label">Hubungan</label>
            <select name="baru[{{ $i }}][family_relation]" class="input">
                @foreach ($hubungan as $k => $l)<option value="{{ $k }}" @selected(($b['family_relation'] ?? 'anak') === $k)>{{ $l }}</option>@endforeach</select></div>
    </div>
    <div class="grid grid-cols-2 gap-3">
        <div><label class="label">Tempat lahir</label><input name="baru[{{ $i }}][birth_place]" value="{{ $b['birth_place'] ?? '' }}" class="input"></div>
        <div><label class="label">Tanggal lahir</label><input type="date" name="baru[{{ $i }}][birth_date]" value="{{ $b['birth_date'] ?? '' }}" max="{{ now()->toDateString() }}" class="input"></div>
    </div>
    <div><label class="label">No. HP / WA</label><input name="baru[{{ $i }}][phone]" value="{{ $b['phone'] ?? '' }}" type="tel" inputmode="tel" class="input"></div>
</div>
