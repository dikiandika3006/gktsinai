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
            'perhatian' => HakAkses::boleh('daftar-perhatian', HakAkses::LIHAT, $u),
        ];
    }

    /** Daftar perhatian: jemaat aktif yang absen beberapa Minggu berturut-turut (sama seperti menu web). */
    public function perhatian(Request $request, \App\Services\AttendanceService $svc)
    {
        $u = $request->user();
        abort_unless(HakAkses::boleh('daftar-perhatian', HakAkses::LIHAT, $u), 403, 'Anda tidak memiliki akses daftar perhatian.');
        $boleh = Member::query()->visibleTo($u)->pluck('id')->flip();

        return response()->json($svc->attentionList()
            ->filter(fn ($r) => $boleh->has($r['member']->id))
            ->sortBy(fn ($r) => [$r['last_seen'] ?? '0000-00-00', $r['member']->name])
            ->map(fn ($r) => [
                'id' => $r['member']->id, 'code' => $r['member']->code, 'name' => $r['member']->name,
                'region' => $r['member']->family?->region?->name,
                'reason' => $r['reason'], 'last_seen' => $r['last_seen'] ? substr((string) $r['last_seen'], 0, 10) : null,
            ])->values());
    }

    /** Jemaat yang berulang tahun hari ini s.d. 6 hari ke depan. */
    public function ulangTahun(Request $request, \App\Services\UcapanService $ucapan)
    {
        $u = $request->user();
        abort_unless($u->can('viewAny', Member::class), 403);
        $today = today();

        return response()->json(Member::query()->visibleTo($u)->tercatat()->whereNotNull('birth_date')
            ->with(['family.region:id,name', 'family.head:id,phone'])->get(['id', 'code', 'name', 'gender', 'phone', 'birth_date', 'family_id'])
            ->map(function (Member $m) use ($today) {
                $ultah = $m->birth_date->copy()->year($today->year);
                if ($m->birth_date->format('m-d') === '02-29' && ! $today->isLeapYear()) {
                    $ultah = $today->copy()->setDate($today->year, 2, 28);
                }
                if ($ultah->lt($today)) {
                    $ultah->addYear();
                }

                return ['m' => $m, 'tgl' => $ultah, 'hari' => (int) $today->diffInDays($ultah)];
            })
            ->filter(fn ($r) => $r['hari'] <= 6)
            ->sortBy(fn ($r) => [$r['hari'], $r['m']->name])
            ->map(fn ($r) => [
                'id' => $r['m']->id, 'code' => $r['m']->code, 'name' => $r['m']->name,
                'region' => $r['m']->family?->region?->name,
                'date' => $r['tgl']->toDateString(), 'umur' => (int) $r['m']->birth_date->diffInYears($r['tgl']),
                'hari_ini' => $r['hari'] === 0,
                'nomor' => $ucapan->nomor($r['m']),
                'wa_url' => $ucapan->waUrl($ucapan->nomor($r['m']), $ucapan->ulangTahun($r['m'], (int) $r['m']->birth_date->diffInYears($r['tgl']))),
            ])->values());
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
        ]);

        return [
            $data['dari'] ?? today()->subWeeks(4)->toDateString(),
            $data['sampai'] ?? today()->toDateString(),
        ];
    }

    private function bolehLaporan(Request $request): void
    {
        abort_unless(HakAkses::boleh('laporan-kehadiran', HakAkses::LIHAT, $request->user()), 403, 'Anda tidak memiliki akses laporan kehadiran.');
    }

    /**
     * Sesi Ibadah Umum (KU I, KU II, Gabungan) dalam periode yang benar-benar terlaksana:
     * sesi kosong (tanpa kehadiran dan tanpa jumlah manual, mis. dibuka saat uji coba) tidak dihitung.
     */
    public static function sesiUmum(string $dari, string $sampai)
    {
        return ActivitySession::query()->whereBetween('date', [$dari, $sampai])
            ->whereHas('activityType', fn ($q) => $q->where('is_general_worship', true))
            ->where(fn ($q) => $q->whereNotNull('manual_count')->orWhereHas('attendances'));
    }

    /**
     * Laporan Ibadah Umum per Minggu: KU I, KU II, dan Gabungan di tanggal yang sama dihitung satu ibadah.
     * Seorang jemaat cukup hadir di salah satu kebaktian.
     */
    public function laporan(Request $request)
    {
        $this->bolehLaporan($request);
        [$dari, $sampai] = $this->periode($request);
        $urutan = array_flip(array_keys(config('sij.kebaktian', [])));

        $minggu = $this->sesiUmum($dari, $sampai)
            ->withCount([
                'attendances as jemaat' => fn ($q) => $q->whereNotNull('member_id'),
                'attendances as tamu' => fn ($q) => $q->whereNotNull('guest_id'),
            ])->get()
            ->groupBy(fn (ActivitySession $s) => $s->date->toDateString())
            ->map(function ($sesi, $tanggal) use ($urutan) {
                $kebaktian = $sesi->sortBy(fn ($s) => $urutan[$s->kebaktian] ?? 99)->map(fn (ActivitySession $s) => [
                    'nama' => $s->kebaktian ?? 'Ibadah Umum',
                    'jemaat' => $s->jemaat,
                    'tamu' => $s->tamu,
                    'total' => $s->manual_count ?? ($s->jemaat + $s->tamu),
                ])->values();

                return [
                    'date' => $tanggal,
                    'kebaktian' => $kebaktian,
                    'jemaat' => $kebaktian->sum('jemaat'),
                    'tamu' => $kebaktian->sum('tamu'),
                    'total' => $kebaktian->sum('total'),
                ];
            })->sortKeysDesc()->values();

        return response()->json([
            'dari' => $dari,
            'sampai' => $sampai,
            'minggu' => $minggu,
            'rata' => $minggu->isEmpty() ? 0 : round($minggu->avg('total'), 1),
            'tamu' => $minggu->sum('tamu'),
        ]);
    }

    /** Siapa saja yang hadir Ibadah Umum di satu tanggal, beserta kebaktiannya. */
    public function laporanTanggal(Request $request, string $tanggal)
    {
        $this->bolehLaporan($request);
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal), 404);
        $sesi = $this->sesiUmum($tanggal, $tanggal)->get();
        $hadir = Attendance::whereIn('activity_session_id', $sesi->pluck('id'))
            ->with(['member:id,code,name,family_id', 'member.family:id,region_id', 'member.family.region:id,name', 'guest:id,name'])
            ->get();
        $kebaktian = $sesi->pluck('kebaktian', 'id');

        return response()->json([
            'date' => $tanggal,
            'manual' => $sesi->every(fn ($s) => $s->manual_count === null) ? null : $sesi->sum('manual_count'),
            'jemaat' => $hadir->whereNotNull('member_id')->filter(fn (Attendance $a) => $a->member)->sortBy(fn (Attendance $a) => $a->member->name)
                ->map(fn (Attendance $a) => [
                    'id' => $a->member_id, 'code' => $a->member->code, 'name' => $a->member->name,
                    'region' => $a->member->family?->region?->name, 'kebaktian' => $kebaktian[$a->activity_session_id] ?? null,
                    'at' => $a->checked_in_at?->toIso8601String(),
                ])->values(),
            'tamu' => $hadir->whereNotNull('guest_id')->sortBy(fn (Attendance $a) => $a->guest?->name)
                ->map(fn (Attendance $a) => [
                    'name' => $a->guest?->name, 'kebaktian' => $kebaktian[$a->activity_session_id] ?? null,
                    'at' => $a->checked_in_at?->toIso8601String(),
                ])->values(),
        ]);
    }

    /** Kehadiran Ibadah Umum per jemaat aktif: jumlah Minggu hadir dari jumlah Minggu ada ibadah. */
    public function laporanJemaat(Request $request)
    {
        $this->bolehLaporan($request);
        [$dari, $sampai] = $this->periode($request);
        $sesi = $this->sesiUmum($dari, $sampai);
        $n = (clone $sesi)->distinct()->count('date');
        $hadir = Attendance::query()->whereNotNull('member_id')
            ->whereIn('activity_session_id', (clone $sesi)->select('id'))
            ->join('activity_sessions', 'activity_sessions.id', '=', 'attendances.activity_session_id')
            ->groupBy('member_id')
            ->selectRaw('member_id, COUNT(DISTINCT activity_sessions.date) as minggu')
            ->pluck('minggu', 'member_id');

        $rows = Member::query()->visibleTo($request->user())->aktif()->with('family.region:id,name')->search($request->query('q'))
            ->orderBy('name')->get(['id', 'code', 'name', 'family_id'])->map(fn (Member $m) => [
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

    /** Daftar jemaat dikelompokkan per keluarga (KK), urut nama kepala keluarga. */
    public function keluarga(Request $request)
    {
        $u = $request->user();
        abort_unless($u->can('viewAny', Member::class), 403, 'Anda tidak memiliki akses data jemaat.');
        $page = $request->query('page', 1);
        $terlihat = fn ($q) => $q->visibleTo($u)->tercatat();
        $p = Family::query()
            ->whereIn('id', Member::query()->tap($terlihat)->search($request->query('q'))->whereNotNull('family_id')->select('family_id'))
            ->with(['region:id,name', 'members' => fn ($q) => $q->tap($terlihat)
                ->kepalaDulu()
                ->select(['id', 'code', 'name', 'family_id', 'family_relation', 'birth_date', 'activity_status'])])
            ->orderBy(Member::select('name')->whereColumn('members.id', 'families.head_member_id')->limit(1))
            ->orderBy('code')
            ->simplePaginate(30, ['id', 'code', 'head_member_id', 'region_id', 'address'], 'page', $page);

        return response()->json([
            'data' => collect($p->items())->map(fn (Family $f) => [
                'id' => $f->id, 'code' => $f->code, 'region' => $f->region?->name, 'address' => $f->address,
                'members' => $f->members->map(fn (Member $m) => [
                    'id' => $m->id, 'code' => $m->code, 'name' => $m->name,
                    'is_head' => $m->id === $f->head_member_id,
                    'relation' => $m->id === $f->head_member_id ? 'Kepala keluarga' : (Opsi::HUBUNGAN[$m->family_relation] ?? $m->family_relation),
                    'age' => $m->birth_date?->age, 'pasif' => $m->activity_status === 'pasif',
                ])->values(),
            ]),
            'next' => $p->hasMorePages(),
        ]);
    }

    public function member(Request $request, Member $member)
    {
        $u = $request->user();
        abort_unless($u->can('view', $member), 403, 'Anda tidak memiliki akses ke jemaat ini.');
        $kontak = $u->lihatKontak();
        $member->load(['family.region:id,name', 'family.members' => fn ($q) => $q->kepalaDulu()]);
        $f = $member->family;

        $riwayat = Attendance::query()->where('member_id', $member->id)
            ->join('activity_sessions', 'activity_sessions.id', '=', 'attendances.activity_session_id')
            ->leftJoin('activity_types', 'activity_types.id', '=', 'activity_sessions.activity_type_id')
            ->orderByDesc('activity_sessions.date')->orderByDesc('attendances.checked_in_at')->limit(100)
            ->get(['activity_sessions.date', 'activity_sessions.kebaktian', 'activity_types.name as ibadah', 'attendances.checked_in_at']);

        // Ringkasan 3 bulan: Minggu Ibadah Umum yang dihadiri dari semua Minggu Ibadah Umum yang terlaksana.
        $batas = today()->subMonths(3);
        $umum = self::sesiUmum($batas->toDateString(), today()->toDateString());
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
                'region_id' => $f->region_id,
                'head_id' => $f->head_member_id,
                'bisa_ubah' => $u->can('update', $f),
                'members' => $f->members->map(fn (Member $m) => [
                    'id' => $m->id, 'name' => $m->name, 'age' => $m->age,
                    'relation' => Opsi::label(Opsi::HUBUNGAN, $m->family_relation),
                    'is_head' => $m->id === $f->head_member_id,
                ])->values(),
            ] : null,
            // Isian form edit (nilai asli, bukan label). Hanya untuk yang boleh mengubah data jemaat.
            'edit' => $u->can('update', $member) ? [
                'name' => $member->name,
                'alias' => $member->alias,
                'gender' => $member->gender,
                'birth_date' => $member->birth_date?->toDateString(),
                'phone' => $member->phone,
                'membership_status' => $member->membership_status,
                'activity_status' => $member->activity_status,
                'family_relation' => $member->family_relation,
                'is_head' => $f && $f->head_member_id === $member->id,
                'kk' => $f && $u->can('update', $f) ? ['address' => $f->address, 'region_id' => $f->region_id] : null,
            ] : null,
            'riwayat_kk' => $member->familyChanges()->with('user:id,name')->limit(20)->get()->map(fn (\App\Models\FamilyChange $c) => [
                'date' => $c->created_at?->toDateString(), 'jenis' => \App\Models\FamilyChange::JENIS[$c->type] ?? $c->type,
                'ringkasan' => $c->ringkasan, 'catatan' => $c->notes, 'oleh' => $c->user?->name,
            ]),
            'ringkas' => ['hadir' => $hariHadir, 'dari' => $hariUmum, 'terakhir' => $riwayat->isEmpty() ? null : substr((string) $riwayat->first()->date, 0, 10)],
            'riwayat' => $riwayat->map(fn ($r) => [
                'date' => substr((string) $r->date, 0, 10), 'ibadah' => $r->ibadah, 'kebaktian' => $r->kebaktian,
                'at' => $r->checked_in_at ? \Illuminate\Support\Carbon::parse($r->checked_in_at)->toIso8601String() : null,
            ]),
        ]);
    }

    /**
     * Ubah data pokok jemaat (+ alamat/wilayah KK-nya). Hanya peran yang boleh mengelola jemaat
     * (admin, sekretariat, koordinator wilayah, atau sesuai matriks Hak Akses); penyambut tidak.
     */
    public function update(Request $request, Member $member)
    {
        $u = $request->user();
        abort_unless($u->can('update', $member), 403, 'Anda tidak boleh mengubah data jemaat ini.');
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'alias' => 'nullable|string|max:100',
            'gender' => ['nullable', Rule::in(array_keys(Opsi::KELAMIN))],
            'birth_date' => 'nullable|date|before_or_equal:today',
            'phone' => 'nullable|string|max:20',
            'membership_status' => ['required', Rule::in(Opsi::MASIH_TERCATAT)],
            'activity_status' => ['required', Rule::in(array_keys(Opsi::KEAKTIFAN))],
            'family_relation' => ['nullable', Rule::in(array_keys(collect(Opsi::HUBUNGAN)->except('kepala')->all()))],
            'kk_address' => 'nullable|string|max:1000',
            'kk_region_id' => 'nullable|integer|exists:regions,id',
        ]);
        $f = $member->family;

        DB::transaction(function () use ($data, $member, $f, $u, $request) {
            $isi = collect($data)->only(['name', 'alias', 'gender', 'birth_date', 'phone', 'membership_status', 'activity_status'])->all();
            // Hubungan kepala diatur lewat "Jadikan kepala", bukan dari form ini.
            if ($request->has('family_relation') && ! ($f && $f->head_member_id === $member->id)) {
                $isi['family_relation'] = $data['family_relation'] ?? 'lainnya';
            }
            $member->update($isi);
            if ($f && $u->can('update', $f) && $request->hasAny(['kk_address', 'kk_region_id'])) {
                $f->update(['address' => $data['kk_address'] ?? null, 'region_id' => $data['kk_region_id'] ?? null]);
            }
        });

        return response()->json(['ok' => true, 'name' => $member->name]);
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

    /**
     * Pindah satu jemaat ke KK lain (family_id) atau ke KK baru (family_id kosong, jemaat jadi kepala).
     * Bila yang pindah adalah kepala dan KK lama masih berisi, kepala_pengganti dipakai.
     */
    public function pindah(Request $request, Member $member, KeluargaService $keluarga)
    {
        $u = $request->user();
        abort_unless($u->can('update', $member), 403, 'Anda tidak boleh mengubah data jemaat ini.');
        $data = $request->validate([
            'family_id' => 'nullable|integer',
            'family_relation' => ['nullable', Rule::in(array_keys(collect(Opsi::HUBUNGAN)->except('kepala')->all()))],
            'jadi_kepala' => 'boolean',
            'kepala_pengganti' => 'nullable|integer',
            'address' => 'nullable|string|max:1000',
            'region_id' => 'nullable|integer|exists:regions,id',
            'catatan' => 'nullable|string|max:255',
        ]);
        $tujuan = null;
        if (! empty($data['family_id'])) {
            $tujuan = Family::visibleTo($u)->find($data['family_id']);
            abort_unless($tujuan && $u->can('update', $tujuan), 422, 'KK tujuan tidak ditemukan.');
            abort_if($tujuan->id === $member->family_id, 422, 'Jemaat sudah di KK ini.');
        }
        $asal = $member->family;
        abort_if($asal && ! $u->can('update', $asal), 403, 'Anda tidak boleh mengubah KK asal.');

        $hasil = $this->jalankan(fn () => $keluarga->pindah(collect([$member]), $tujuan, [
            'hubungan' => $tujuan ? ($data['family_relation'] ?? 'lainnya') : null,
            'kepala_id' => (! $tujuan || ($data['jadi_kepala'] ?? false)) ? $member->id : null,
            'kepala_pengganti' => $asal && ! empty($data['kepala_pengganti']) ? [$asal->id => (int) $data['kepala_pengganti']] : [],
            'data_kk' => collect($data)->only(['address', 'region_id'])->all(),
            'jenis' => $tujuan ? 'pindah' : 'pecah',
            'catatan' => $data['catatan'] ?? null,
        ]));

        return response()->json(['ok' => true, 'family_id' => $hasil['family']->id, 'code' => $hasil['family']->code, 'catatan' => $hasil['catatan']]);
    }

    /** Pecah KK: anggota terpilih keluar membentuk KK baru dengan kepala_id sebagai kepalanya. */
    public function pecah(Request $request, Family $family, KeluargaService $keluarga)
    {
        abort_unless($request->user()->can('update', $family), 403, 'Anda tidak boleh mengubah KK ini.');
        $data = $request->validate([
            'member_ids' => 'required|array|min:1',
            'member_ids.*' => 'integer',
            'kepala_id' => 'required|integer|in_array:member_ids.*',
            'kepala_pengganti' => 'nullable|integer',
            'address' => 'nullable|string|max:1000',
            'region_id' => 'nullable|integer|exists:regions,id',
            'catatan' => 'nullable|string|max:255',
        ]);
        $members = $family->members()->whereIn('id', $data['member_ids'])->get();
        abort_if($members->count() !== count(array_unique($data['member_ids'])), 422, 'Ada jemaat yang bukan anggota KK ini.');
        abort_if($members->count() >= $family->members()->count(), 422, 'Jangan pilih semua anggota; minimal satu orang tetap di KK lama.');

        $hasil = $this->jalankan(fn () => $keluarga->pindah($members, null, [
            'kepala_id' => (int) $data['kepala_id'],
            'kepala_pengganti' => ! empty($data['kepala_pengganti']) ? [$family->id => (int) $data['kepala_pengganti']] : [],
            'data_kk' => collect($data)->only(['address', 'region_id'])->all(),
            'jenis' => 'pecah',
            'catatan' => $data['catatan'] ?? null,
        ]));

        return response()->json(['ok' => true, 'family_id' => $hasil['family']->id, 'code' => $hasil['family']->code, 'catatan' => $hasil['catatan']]);
    }

    /** Gabung KK ini ke KK tujuan; KK ini dihapus. */
    public function gabung(Request $request, Family $family, KeluargaService $keluarga)
    {
        $u = $request->user();
        abort_unless($u->can('update', $family), 403, 'Anda tidak boleh mengubah KK ini.');
        $data = $request->validate([
            'tujuan_id' => 'required|integer',
            'hubungan_kepala' => ['nullable', Rule::in(array_keys(collect(Opsi::HUBUNGAN)->except('kepala')->all()))],
            'catatan' => 'nullable|string|max:255',
        ]);
        $tujuan = Family::visibleTo($u)->find($data['tujuan_id']);
        abort_unless($tujuan && $u->can('update', $tujuan), 422, 'KK tujuan tidak ditemukan.');

        $hasil = $this->jalankan(fn () => $keluarga->gabung($family, $tujuan, $data['hubungan_kepala'] ?? 'lainnya', $data['catatan'] ?? null));

        return response()->json(['ok' => true, 'family_id' => $hasil['family']->id, 'code' => $hasil['family']->code, 'catatan' => $hasil['catatan']]);
    }

    /**
     * Link pemutakhiran data untuk KK ini (dipakai ulang bila masih aktif), untuk dibagikan dari HP.
     * Dianggap terkirim saat diminta, karena aplikasi langsung membuka WhatsApp/bagikan.
     */
    public function pemutakhiran(Request $request, Family $family, \App\Services\PemutakhiranService $svc)
    {
        $u = $request->user();
        abort_unless($u->can('create', \App\Models\DataUpdate::class) && $u->can('update', $family), 403, 'Anda tidak boleh meminta pemutakhiran data KK ini.');
        $d = $svc->linkUntuk($family);
        $pesan = $svc->pesanWa($d);   // sebelum ditandai terkirim, agar kiriman ulang berbunyi "mengingatkan kembali"
        $wa = $svc->waUrl($d);
        $d->update(['sent_at' => now()]);

        return response()->json([
            'id' => $d->id,
            'url' => $d->url,
            'pesan' => $pesan,
            'wa_url' => $wa,
            'nomor' => $svc->nomorWa($family),
            'status' => \App\Models\DataUpdate::STATUS[$d->status],
            'diisi' => $d->submitted_at?->toIso8601String(),
            'berlaku' => $d->expires_at->toDateString(),
        ]);
    }

    /** Pesan InvalidArgumentException dari KeluargaService menjadi error 422. */
    private function jalankan(\Closure $f): array
    {
        try {
            return $f();
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }
}
