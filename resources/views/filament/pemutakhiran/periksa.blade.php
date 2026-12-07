@php
    $status = \App\Models\DataUpdate::STATUS[$u->status] ?? $u->status;
    $hub = \App\Support\Opsi::HUBUNGAN;
@endphp
<div class="space-y-6">
    <div class="grid gap-3 sm:grid-cols-4 text-sm">
        <div><div class="text-gray-500">Status</div><div class="font-semibold">{{ $u->bisaDiisi() || $u->status !== 'menunggu' ? $status : 'Kedaluwarsa' }}</div></div>
        <div><div class="text-gray-500">Diisi oleh</div><div class="font-semibold">{{ $u->filled_by ?? '-' }}{{ $u->submitted_at ? ' · '.$u->submitted_at->format('d/m/Y H:i') : '' }}</div></div>
        <div><div class="text-gray-500">Dikirim WA</div><div class="font-semibold">{{ $u->sent_at?->format('d/m/Y H:i') ?? 'Belum' }}</div></div>
        <div><div class="text-gray-500">{{ $u->reviewed_at ? 'Diperiksa' : 'Berlaku s.d.' }}</div>
            <div class="font-semibold">{{ $u->reviewed_at ? $u->reviewer?->name.' · '.$u->reviewed_at->format('d/m/Y H:i') : $u->expires_at->format('d/m/Y') }}</div></div>
    </div>
    @if ($u->review_note)
        <div class="rounded-lg bg-gray-50 p-3 text-sm dark:bg-white/5">Catatan pemeriksa: {{ $u->review_note }}</div>
    @endif

    @if ($u->status === 'menunggu')
        <div class="rounded-xl border border-dashed border-gray-300 p-6 text-center text-gray-500 dark:border-white/10">
            Keluarga belum mengisi formulir. Kirim link lewat tombol <b>Kirim WA</b> atau <b>Salin link</b>.
            <div class="mt-2 break-all font-mono text-xs">{{ $u->url }}</div>
        </div>
    @else
        @if ($u->status === 'disetujui' && $u->perubahan === null)
            <div class="rounded-xl bg-gray-50 p-4 text-sm text-gray-600 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                Disetujui sebelum riwayat perubahan disimpan, jadi data lama (sebelum diubah) tidak tercatat di sini.
            </div>
        @endif
        @if ($p['perhatian'])
            <div class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/20">
                <div class="mb-1 font-semibold">Perlu perhatian (tidak diubah otomatis)</div>
                <ul class="list-disc space-y-0.5 pl-5">@foreach ($p['perhatian'] as $x)<li>{{ $x }}</li>@endforeach</ul>
            </div>
        @endif

        <div>
            <h3 class="mb-2 text-base font-semibold">Perubahan data ({{ count($p['baris']) }})</h3>
            @if ($p['baris'])
                <div class="overflow-x-auto rounded-xl ring-1 ring-gray-200 dark:ring-white/10">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left text-gray-600 dark:bg-white/5 dark:text-gray-300">
                            <tr><th class="px-3 py-2">Siapa</th><th class="px-3 py-2">Data</th><th class="px-3 py-2">Sekarang</th><th class="px-3 py-2">Usulan keluarga</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($p['baris'] as $b)
                                <tr>
                                    <td class="px-3 py-2 font-medium">{{ $b['siapa'] }}</td>
                                    <td class="px-3 py-2 text-gray-600 dark:text-gray-400">{{ $b['kolom'] }}</td>
                                    <td class="px-3 py-2 text-gray-500 line-through decoration-gray-300">{{ $b['lama'] ?? '—' }}</td>
                                    <td class="px-3 py-2 font-semibold text-emerald-700 dark:text-emerald-400">{{ $b['baru'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-500">Tidak ada perubahan data anggota; keluarga menyatakan data sudah benar.</p>
            @endif
        </div>

        @if ($p['baru'])
            <div>
                <h3 class="mb-2 text-base font-semibold">Anggota baru ({{ count($p['baru']) }})</h3>
                <ul class="space-y-1 text-sm">
                    @foreach ($p['baru'] as $b)
                        <li class="rounded-lg bg-emerald-50 px-3 py-2 dark:bg-emerald-500/10">
                            <b>{{ $b['name'] }}</b>
                            · {{ $hub[$b['family_relation'] ?? 'anak'] ?? '-' }}
                            @if (! empty($b['gender'])) · {{ $b['gender'] }} @endif
                            @if (! empty($b['birth_date'])) · lahir {{ trim(($b['birth_place'] ?? '').' '.\Illuminate\Support\Carbon::parse($b['birth_date'])->format('d/m/Y')) }} @endif
                            @if (! empty($b['phone'])) · {{ $b['phone'] }} @endif
                        </li>
                    @endforeach
                </ul>
                <p class="mt-1 text-xs text-gray-500">Disimpan sebagai simpatisan di KK ini; status keanggotaan bisa disesuaikan setelahnya.</p>
            </div>
        @endif
    @endif
</div>
