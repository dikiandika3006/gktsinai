<?php

namespace App\Http\Controllers;

use App\Models\DataUpdate;
use App\Services\PemutakhiranService;
use App\Support\Opsi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Formulir publik pemutakhiran data per KK (link dari WA, tanpa login). */
class PemutakhiranController extends Controller
{
    public function show(string $token, PemutakhiranService $svc)
    {
        $u = DataUpdate::with(['family.head', 'family.region'])->where('token', $token)->firstOrFail();
        if (! $u->bisaDiisi() || (session('terkirim') && ! request()->boolean('ubah'))) {
            return view('perbarui.selesai', ['u' => $u, 'tutup' => ! $u->bisaDiisi()]);
        }
        $members = $u->family->members()->kepalaDulu()->get(['id', 'name', 'family_id']);

        return response()->view('perbarui.form', [
            'u' => $u,
            'isi' => $svc->isianAwal($u),
            'nama' => $members->pluck('name', 'id'),
            'hubungan' => collect(Opsi::HUBUNGAN)->except('kepala')->all(),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request, string $token, PemutakhiranService $svc)
    {
        $u = DataUpdate::with('family')->where('token', $token)->firstOrFail();
        abort_unless($u->bisaDiisi(), 410, 'Link sudah tidak berlaku.');

        $tgl = 'nullable|date|before_or_equal:today|after:1900-01-01';
        $sakramen = fn (string $p) => [
            "{$p}.status" => 'nullable|in:sudah,belum',
            "{$p}.date" => $tgl,
            "{$p}.church" => 'nullable|string|max:150',
        ];
        $data = $request->validate([
            'pengisi' => 'required|string|max:100',
            'setuju' => 'accepted',
            'kk.address' => 'nullable|string|max:1000',
            'kk.phone' => 'nullable|string|max:20',
            'members' => 'array',
            'members.*.name' => 'required|string|max:255',
            'members.*.gender' => ['nullable', Rule::in(array_keys(Opsi::KELAMIN))],
            'members.*.birth_place' => 'nullable|string|max:100',
            'members.*.birth_date' => $tgl,
            'members.*.phone' => 'nullable|string|max:20',
            'members.*.family_relation' => 'nullable|string|max:20',
            'members.*.marriage_date' => $tgl,
            'members.*.keadaan' => 'nullable|in:ada,pindah,meninggal',
            'members.*.catatan' => 'nullable|string|max:500',
            ...$sakramen('members.*.baptis'),
            ...$sakramen('members.*.sidi'),
            'baru' => 'array|max:10',
            'baru.*.name' => 'nullable|string|max:255',
            'baru.*.gender' => ['nullable', Rule::in(array_keys(Opsi::KELAMIN))],
            'baru.*.birth_place' => 'nullable|string|max:100',
            'baru.*.birth_date' => $tgl,
            'baru.*.phone' => 'nullable|string|max:20',
            'baru.*.family_relation' => 'nullable|string|max:20',
            ...$sakramen('baru.*.baptis'),
            ...$sakramen('baru.*.sidi'),
            'catatan' => 'nullable|string|max:1000',
        ], [
            'setuju.accepted' => 'Mohon centang persetujuan penggunaan data.',
            'pengisi.required' => 'Mohon isi nama Anda (yang mengisi formulir).',
            '*.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
        ]);

        // Hanya anggota KK ini yang diterima.
        $ids = $u->family->members()->pluck('id')->all();
        $isian = [
            'kk' => $data['kk'] ?? [],
            'members' => collect($data['members'] ?? [])->only($ids)->all(),
            'baru' => collect($data['baru'] ?? [])->filter(fn ($b) => filled($b['name'] ?? null))->values()->all(),
            'catatan' => $data['catatan'] ?? null,
        ];
        $svc->simpan($u, $isian, $data['pengisi']);

        return redirect()->route('perbarui.show', $token)->with('terkirim', true);
    }
}
