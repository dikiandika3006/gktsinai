<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivitySession;
use App\Models\ActivityType;
use App\Models\Attendance;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use App\Services\KeluargaService;
use App\Support\HakAkses;
use App\Support\Opsi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * API aplikasi Android: laporan kehadiran, data jemaat, tambah jemaat, dan ganti kepala keluarga.
 * Hak akses mengikuti panel admin (policy + matriks Hak Akses).
 */
class JemaatApiController extends Controller
{
    /** Hak akses fitur yang ditampilkan di aplikasi. */
    public static function akses(User $u): array
    {
        return [
            'laporan' => HakAkses::boleh('laporan-kehadiran', HakAkses::LIHAT, $u),
            'jemaat' => $u->can('viewAny', Member::class),
            'tambah_jemaat' => $u->can('create', Member::class),
        ];
    }

    /** Pilihan isian form jemaat. */
    public static function opsi(): array
    {
        $pasangan = fn (array $a) => collect($a)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values();

        return [
            'kelamin' => $pasangan(Opsi::KELAMIN),
            'hubungan' => $pasangan(collect(Opsi::HUBUNGAN)->except('kepala')->all()),
            'keanggotaan' => $pasangan(collect(Opsi::KEANGGOTAAN)->only(Opsi::MASIH_TERCATAT)->all()),
            'wilayah' => \App\Models\Region::orderBy('name')->get(['id', 'name'])->map(fn ($r) => ['key' => (string) $r->id, 'label' => $r->name])->values(),
        ];
    }

    // ---------------- Laporan kehadiran ----------------

    private function periode(Request $request): array
    {
        $data = $request->validate([
            'dari' => 'nullable|date',
            'sampai' => 'nullable|date',
            'jenis' => 'nullable|integer',
        ]);

        return [
            $data['dari'] ?? today()->subWeeks(4)->toDateString(),
            $data['sampai'] ?? today()->toDateString(),
            isset($data['jenis']) ? (int) $data['jenis'] : null,
        ];
    }

    private function bolehLaporan(Request $request): void
    {
        abort_unless(HakAkses::boleh('laporan-kehadiran', HakAkses::LIHAT, $request->user()), 403, 'Anda tidak memiliki akses laporan kehadiran.');
    }

    /** Daftar sesi dalam periode + jumlah hadir (jemaat, tamu). */
    public function laporan(Request $request)
    {
        $this->bolehLaporan($request);
        [$dari, $sampai, $jenis] = $this->periode($request);

        $sesi = ActivitySession::query()->whereBetween('date', [$dari, $sampai])
            ->when($jenis, fn ($q) => $q->where('activity_type_id', $jenis))
            ->with('activityType:id,name')
            ->withCount([
                'attendances as jemaat' => fn ($q) => $q->whereNotNull('member_id'),
                'attendances as tamu' => fn ($q) => $q->whereNotNull('guest_id'),
            ])
            ->orderByDesc('date')->orderBy('kebaktian')->get()
            ->map(fn (ActivitySession $s) => [
                'id' => $s->id,
                'date' => $s->date->toDateString(),
                'ibadah' => $s->activityType?->name,
                'kebaktian' => $s->kebaktian,
                'jemaat' => $s->jemaat,
                'tamu' => $s->tamu,
                'manual' => $s->manual_count,
                'total' => $s->manual_count ?? ($s->jemaat + $s->tamu),
            ]);

        return response()->json([
            'dari' => $dari,
            'sampai' => $sampai,
            'sesi' => $sesi,
            'rata' => $sesi->isEmpty() ? 0 : round($sesi->avg('total'), 1),
            'tamu' => $sesi->sum('tamu'),
        ]);
    }

    /** Siapa saja yang hadir di satu sesi. */
    public function laporanSesi(Request $request, ActivitySession $session)
    {
        $this->bolehLaporan($request);
        $hadir = $session->attendances()->with(['member:id,code,name,family_id', 'member.family:id,region_id', 'member.family.region:id,name', 'guest:id,name'])
            ->orderBy('checked_in_at')->get();

        return response()->json([
            'id' => $session->id,
            'date' => $session->date->toDateString(),
            'ibadah' => $session->activityType?->name,
            'kebaktian' => $session->kebaktian,
            'manual' => $session->manual_count,
            'jemaat' => $hadir->whereNotNull('member_id')->filter(fn (Attendance $a) => $a->member)->sortBy(fn (Attendance $a) => $a->member->name)
                ->map(fn (Attendance $a) => [
                    'id' => $a->member_id, 'code' => $a->member->code, 'name' => $a->member->name,
                    'region' => $a->member->family?->region?->name, 'at' => $a->checked_in_at?->toIso8601String(),
                ])->values(),
            'tamu' => $hadir->whereNotNull('guest_id')
                ->map(fn (Attendance $a) => ['name' => $a->guest?->name, 'at' => $a->checked_in_at?->toIso8601String()])->values(),
        ]);
    }

    /** Persentase kehadiran per jemaat (jemaat aktif), sama seperti Laporan Kehadiran di web. */
    public function laporanJemaat(Request $request)
    {
        $this->bolehLaporan($request);
        [$dari, $sampai, $jenis] = $this->periode($request);
        $sesiIds = ActivitySession::query()->whereBetween('date', [$dari, $sampai])
            ->when($jenis, fn ($q) => $q->where('activity_type_id', $jenis))->pluck('id');
        $n = $sesiIds->count();
        $hadir = Attendance::whereIn('activity_session_id', $sesiIds)->whereNotNull('member_id')
            ->select('member_id', DB::raw('COUNT(*) as total'))->groupBy('member_id')->pluck('total', 'member_id');

        $type = $jenis ? ActivityType::find($jenis) : null;
        $q = Member::query()->visibleTo($request->user())->aktif()->with('family.region:id,name')->search($request->query('q'));
        if ($type?->commission_id) {
            $q->whereHas('commissions', fn ($c) => $c->where('commissions.id', $type->commission_id));
        }

        $rows = $q->orderBy('name')->get(['id', 'code', 'name', 'family_id'])->map(fn (Member $m) => [
            'id' => $m->id, 'code' => $m->code, 'name' => $m->name, 'region' => $m->family?->region?->name,
            'hadir' => (int) ($hadir[$m->id] ?? 0),
            'pct' => $n ? (int) round(($hadir[$m->id] ?? 0) / $n * 100) : 0,
        ]);
        $urut = $request->query('urut') === 'tinggi' ? $rows->sortByDesc('pct') : $rows->sortBy('pct');

        return response()->json(['n' => $n, 'rows' => $urut->take(300)->values()]);
    }

    // ---------------- Jemaat ----------------

    public function members(Request $request)
    {
        abort_unless($request->user()->can('viewAny', Member::class), 403, 'Anda tidak memiliki akses data jemaat.');
        $page = $request->query('page', 1);
        $p = Member::query()->visibleTo($request->user())->tercatat()->search($request->query('q'))
            ->with(['family:id,code,head_member_id,region_id', 'family.region:id,name', 'family.head:id,name'])
            ->orderBy('name')->simplePaginate(50, ['id', 'code', 'name', 'alias', 'family_id', 'family_relation', 'membership_status', 'activity_status'], 'page', $page);

        return response()->json([
            'data' => collect($p->items())->map(fn (Member $m) => [
                'id' => $m->id, 'code' => $m->code, 'name' => $m->name, 'alias' => $m->alias,
                'kk' => $m->family?->code, 'kepala' => $m->family?->head?->name,
                'is_head' => $m->family && $m->family->head_member_id === $m->id,
                'region' => $m->family?->region?->name,
                'status' => $m->membership_label, 'pasif' => $m->activity_status === 'pasif',
            ]),
            'next' => $p->hasMorePages(),
        ]);
    }

    public function member(Request $request, Member $member)
    {
        $u = $request->user();
        abort_unless($u->can('view', $member), 403, 'Anda tidak memiliki akses ke jemaat ini.');
        $kontak = $u->lihatKontak();
        $member->load(['family.region:id,name', 'family.members' => fn ($q) => $q->orderByRaw("family_relation = 'kepala' DESC")->orderBy('birth_date')]);
        $f = $member->family;

        $riwayat = Attendance::query()->where('member_id', $member->id)
            ->join('activity_sessions', 'activity_sessions.id', '=', 'attendances.activity_session_id')
            ->leftJoin('activity_types', 'activity_types.id', '=', 'activity_sessions.activity_type_id')
            ->orderByDesc('activity_sessions.date')->orderByDesc('attendances.checked_in_at')->limit(100)
            ->get(['activity_sessions.date', 'activity_sessions.kebaktian', 'activity_types.name as ibadah', 'attendances.checked_in_at']);

        // Ringkasan 3 bulan: hari Ibadah Umum yang dihadiri dari semua hari Ibadah Umum.
        $batas = today()->subMonths(3);
        $umum = ActivitySession::query()->whereBetween('date', [$batas, today()])
            ->whereHas('activityType', fn ($q) => $q->where('is_general_worship', true));
        $hariUmum = (clone $umum)->distinct()->count('date');
        $hariHadir = Attendance::where('member_id', $member->id)->whereIn('activity_session_id', (clone $umum)->select('id'))
            ->join('activity_sessions', 'activity_sessions.id', '=', 'attendances.activity_session_id')
            ->distinct()->count('activity_sessions.date');

        return response()->json([
            'id' => $member->id,
            'code' => $member->code,
            'name' => $member->name,
            'alias' => $member->alias,
            'gender' => Opsi::label(Opsi::KELAMIN, $member->gender),
            'birth_date' => $member->birth_date?->toDateString(),
            'age' => $member->age,
            'phone' => $kontak ? $member->phone : null,
            'status' => $member->membership_label,
            'pasif' => $member->activity_status === 'pasif',
            'relation' => Opsi::label(Opsi::HUBUNGAN, $member->family_relation),
            'family' => $f ? [
                'id' => $f->id,
                'code' => $f->code,
                'address' => $kontak ? $f->address : null,
                'region' => $f->region?->name,
                'head_id' => $f->head_member_id,
                'bisa_ubah' => $u->can('update', $f),
                'members' => $f->members->map(fn (Member $m) => [
                    'id' => $m->id, 'name' => $m->name, 'age' => $m->age,
                    'relation' => Opsi::label(Opsi::HUBUNGAN, $m->family_relation),
                    'is_head' => $m->id === $f->head_member_id,
                ])->values(),
            ] : null,
            'ringkas' => ['hadir' => $hariHadir, 'dari' => $hariUmum, 'terakhir' => $riwayat->isEmpty() ? null : substr((string) $riwayat->first()->date, 0, 10)],
            'riwayat' => $riwayat->map(fn ($r) => [
                'date' => substr((string) $r->date, 0, 10), 'ibadah' => $r->ibadah, 'kebaktian' => $r->kebaktian,
                'at' => $r->checked_in_at ? \Illuminate\Support\Carbon::parse($r->checked_in_at)->toIso8601String() : null,
            ]),
        ]);
    }

    /** Tambah jemaat baru: KK baru (jadi kepala) atau gabung ke KK yang ada. Data lain bisa dilengkapi di web. */
    public function store(Request $request)
    {
        $u = $request->user();
        abort_unless($u->can('create', Member::class), 403, 'Anda tidak boleh menambah jemaat.');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'gender' => ['nullable', Rule::in(array_keys(Opsi::KELAMIN))],
            'birth_date' => 'nullable|date|before_or_equal:today',
            'phone' => 'nullable|string|max:20',
            'membership_status' => ['nullable', Rule::in(Opsi::MASIH_TERCATAT)],
            'family_id' => 'nullable|integer|exists:families,id',
            'family_relation' => ['nullable', Rule::in(array_keys(collect(Opsi::HUBUNGAN)->except('kepala')->all()))],
            'address' => 'nullable|string|max:1000',
            'region_id' => 'nullable|integer|exists:regions,id',
        ]);
        $family = isset($data['family_id']) ? Family::findOrFail($data['family_id']) : null;
        abort_if($family && ! $u->can('update', $family), 403, 'Anda tidak boleh mengubah KK ini.');

        $member = DB::transaction(function () use ($data, $family) {
            $kepala = ! $family;
            $family ??= Family::create([
                'address' => $data['address'] ?? null,
                'region_id' => $data['region_id'] ?? null,
                'phone' => $data['phone'] ?? null,
            ]);
            $m = Member::create([
                'name' => $data['name'],
                'gender' => $data['gender'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'phone' => $data['phone'] ?? null,
                'family_id' => $family->id,
                'family_relation' => $kepala ? 'kepala' : ($data['family_relation'] ?? 'lainnya'),
                'membership_status' => $data['membership_status'] ?? 'simpatisan',
                'activity_status' => 'aktif',
                'joined_at' => today(),
                'notes' => 'Ditambahkan lewat aplikasi Android.',
            ]);
            if ($kepala) {
                $family->update(['head_member_id' => $m->id]);
            }

            return $m;
        });

        return response()->json(['ok' => true, 'id' => $member->id, 'code' => $member->code, 'name' => $member->name], 201);
    }

    /** Cari KK (kode, nama kepala, atau alamat) untuk menggabungkan jemaat baru. */
    public function families(Request $request)
    {
        abort_unless($request->user()->can('viewAny', Family::class), 403);
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        return response()->json(Family::query()->visibleTo($request->user())
            ->where(fn ($w) => $w->where('code', 'like', "%{$q}%")->orWhere('address', 'like', "%{$q}%")
                ->orWhereHas('members', fn ($m) => $m->where('name', 'like', "%{$q}%")))
            ->with(['head:id,name', 'region:id,name'])->withCount('members')->orderBy('code')->limit(20)->get()
            ->map(fn (Family $f) => [
                'id' => $f->id, 'code' => $f->code, 'kepala' => $f->head?->name,
                'region' => $f->region?->name, 'anggota' => $f->members_count,
            ]));
    }

    /** Ganti kepala keluarga; kepala lama diberi hubungan baru (mis. suami/istri). */
    public function setHead(Request $request, Family $family, KeluargaService $keluarga)
    {
        abort_unless($request->user()->can('update', $family), 403, 'Anda tidak boleh mengubah KK ini.');
        $data = $request->validate([
            'member_id' => 'required|integer',
            'hubungan_lama' => ['nullable', Rule::in(array_keys(collect(Opsi::HUBUNGAN)->except('kepala')->all()))],
        ]);
        $baru = Member::where('family_id', $family->id)->findOrFail($data['member_id']);
        $keluarga->jadikanKepala($baru, $data['hubungan_lama'] ?? 'lainnya');

        return response()->json(['ok' => true, 'name' => $baru->name]);
    }
}
