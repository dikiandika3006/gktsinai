<?php

namespace App\Services;

use App\Models\ActivitySession;
use App\Models\Commission;
use App\Models\Family;
use App\Models\Guest;
use App\Models\Member;
use App\Models\MemberEvent;
use App\Models\Region;
use App\Models\ServiceAssignment;
use App\Models\Visit;
use App\Support\Opsi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Statistik Jemaat Tahunan (bahan laporan ke sinode).
 *
 * Posisi jemaat (jumlah jiwa, umur, wilayah) dihitung dari data saat ini, karena aplikasi tidak menyimpan
 * potret per tanggal. Mutasi, kehadiran, dan pelayanan dihitung untuk tahun yang dipilih.
 */
class StatistikTahunanService
{
    /** Jenis mutasi yang dilaporkan (urutan tampil). */
    public const MUTASI = [
        'baptis_anak' => 'Baptis anak',
        'baptis_dewasa' => 'Baptis dewasa',
        'sidi' => 'Sidi',
        'atestasi_masuk' => 'Atestasi masuk',
        'tamu' => 'Tamu menjadi anggota/simpatisan',
        'nikah' => 'Pernikahan',
        'atestasi_keluar' => 'Atestasi keluar',
        'wafat' => 'Meninggal',
    ];

    /** Umur saat baptis di bawah ini dihitung baptis anak. */
    public const BATAS_BAPTIS_ANAK = 15;

    public function hitung(int $tahun): array
    {
        $awal = Carbon::create($tahun)->startOfYear();
        $akhir = $awal->copy()->endOfYear();
        $jiwa = Member::tercatat()->with('family:id,region_id')->get(['id', 'gender', 'birth_date', 'membership_status', 'activity_status', 'family_id']);

        return [
            'tahun' => $tahun,
            'per_tanggal' => today(),
            'ringkasan' => $this->ringkasan($jiwa),
            'umur' => $this->umur($jiwa),
            'wilayah' => $this->wilayah($jiwa),
            'mutasi' => $this->mutasi($awal, $akhir),
            'kehadiran' => $this->kehadiran($awal, $akhir),
            'pelayanan' => $this->pelayanan($awal, $akhir),
            'kelengkapan' => $this->kelengkapan($jiwa),
        ];
    }

    /** Status keanggotaan untuk laporan: sidi, baptis (belum sidi), anggota tanpa data sakramen, simpatisan. */
    private function golongan(Member $m): string
    {
        return in_array($m->membership_status, ['sidi', 'baptis', 'anggota', 'simpatisan'], true) ? $m->membership_status : 'simpatisan';
    }

    private function ringkasan(Collection $jiwa): array
    {
        return [
            'kk' => Family::whereHas('members', fn ($q) => $q->tercatat())->count(),
            'jiwa' => $jiwa->count(),
            'L' => $jiwa->where('gender', 'L')->count(),
            'P' => $jiwa->where('gender', 'P')->count(),
            'sidi' => $jiwa->where('membership_status', 'sidi')->count(),
            'baptis' => $jiwa->where('membership_status', 'baptis')->count(),
            'anggota' => $jiwa->where('membership_status', 'anggota')->count(),
            'simpatisan' => $jiwa->where('membership_status', 'simpatisan')->count(),
            'aktif' => $jiwa->where('activity_status', '!=', 'pasif')->count(),
            'pasif' => $jiwa->where('activity_status', 'pasif')->count(),
        ];
    }

    /** Kelompok umur × kelamin. */
    private function umur(Collection $jiwa): array
    {
        $baris = collect(Opsi::KELOMPOK_UMUR)->map(fn ($l) => ['label' => $l, 'L' => 0, 'P' => 0, '?' => 0])->all();
        $baris['tidak_diketahui'] = ['label' => 'Tanggal lahir belum ada', 'L' => 0, 'P' => 0, '?' => 0];
        foreach ($jiwa as $m) {
            $k = 'tidak_diketahui';
            if ($m->birth_date) {
                $u = $m->birth_date->age;
                $k = collect(Opsi::RENTANG_UMUR)->search(fn ($r) => $u >= $r[0] && $u <= $r[1]) ?: 'tidak_diketahui';
            }
            $baris[$k][in_array($m->gender, ['L', 'P'], true) ? $m->gender : '?']++;
        }

        return array_values(array_filter($baris, fn ($b, $k) => $k !== 'tidak_diketahui' || $b['L'] + $b['P'] + $b['?'] > 0, ARRAY_FILTER_USE_BOTH));
    }

    /** Per wilayah: KK, jiwa, kelamin, golongan keanggotaan, pasif. */
    private function wilayah(Collection $jiwa): array
    {
        $nama = Region::orderBy('name')->pluck('name', 'id');
        $kk = Family::whereHas('members', fn ($q) => $q->tercatat())->selectRaw('region_id, COUNT(*) n')->groupBy('region_id')->pluck('n', 'region_id');

        $baris = $jiwa->groupBy(fn (Member $m) => $m->family?->region_id ?? 0)
            ->map(fn (Collection $g, $id) => [
                'wilayah' => $nama[$id] ?? 'Belum ditentukan',
                'kk' => (int) ($id ? ($kk[$id] ?? 0) : ($kk[''] ?? 0)),
                'jiwa' => $g->count(),
                'L' => $g->where('gender', 'L')->count(),
                'P' => $g->where('gender', 'P')->count(),
                'sidi' => $g->where('membership_status', 'sidi')->count(),
                'baptis' => $g->where('membership_status', 'baptis')->count(),
                'anggota' => $g->where('membership_status', 'anggota')->count(),
                'simpatisan' => $g->where('membership_status', 'simpatisan')->count(),
                'pasif' => $g->where('activity_status', 'pasif')->count(),
            ]);

        // Urut nama wilayah, "Belum ditentukan" di akhir.
        return $baris->sortBy(fn ($b, $id) => $id ? $b['wilayah'] : "\u{FFFF}")->values()->all();
    }

    /** Mutasi selama tahun: jumlah + nama, dan neraca jiwa awal/akhir. */
    private function mutasi(Carbon $awal, Carbon $akhir): array
    {
        $daftar = array_fill_keys(array_keys(self::MUTASI), []);
        MemberEvent::with('member:id,name,birth_date')->whereBetween('date', [$awal, $akhir])
            ->whereIn('type', ['baptis', 'sidi', 'atestasi_masuk', 'atestasi_keluar', 'wafat', 'nikah'])
            ->orderBy('date')->get()
            ->each(function (MemberEvent $e) use (&$daftar) {
                $k = $e->type;
                if ($k === 'baptis') {
                    $umur = $e->member?->birth_date ? $e->member->birth_date->diffInYears($e->date) : null;
                    $k = $umur !== null && $umur < self::BATAS_BAPTIS_ANAK ? 'baptis_anak' : 'baptis_dewasa';
                }
                $daftar[$k][] = ['nama' => $e->member?->name ?? '-', 'tanggal' => $e->date, 'gereja' => $e->church];
            });
        Guest::with('convertedMember:id,name')->whereBetween('converted_at', [$awal, $akhir])->orderBy('converted_at')->get()
            ->each(function (Guest $g) use (&$daftar) {
                $daftar['tamu'][] = ['nama' => $g->convertedMember?->name ?? $g->name, 'tanggal' => $g->converted_at, 'gereja' => null];
            });

        // Jiwa masuk/keluar (sidi & nikah tidak mengubah jumlah jiwa).
        $masuk = count($daftar['baptis_anak']) + count($daftar['atestasi_masuk']) + count($daftar['tamu']);
        $keluar = count($daftar['atestasi_keluar']) + count($daftar['wafat']);

        return ['daftar' => $daftar, 'masuk' => $masuk, 'keluar' => $keluar];
    }

    /** Ibadah Umum per bulan: rata-rata hadir per Minggu (KU I + KU II + Gabungan = satu ibadah). */
    private function kehadiran(Carbon $awal, Carbon $akhir): array
    {
        $perTanggal = ActivitySession::query()->whereBetween('date', [$awal, $akhir])
            ->whereHas('activityType', fn ($q) => $q->where('is_general_worship', true))
            ->where(fn ($q) => $q->whereNotNull('manual_count')->orWhereHas('attendances'))
            ->withCount(['attendances as jemaat' => fn ($q) => $q->whereNotNull('member_id'), 'attendances as tamu' => fn ($q) => $q->whereNotNull('guest_id')])
            ->get()
            ->groupBy(fn (ActivitySession $s) => $s->date->toDateString())
            ->map(fn (Collection $s) => [
                'jemaat' => $s->sum('jemaat'),
                'tamu' => $s->sum('tamu'),
                'total' => $s->sum(fn ($x) => $x->manual_count ?? ($x->jemaat + $x->tamu)),
            ]);

        $bulan = $perTanggal->groupBy(fn ($v, $tgl) => substr($tgl, 0, 7))
            ->map(fn (Collection $m, $b) => [
                'bulan' => Carbon::parse("{$b}-01")->translatedFormat('F'),
                'minggu' => $m->count(),
                'rata' => round($m->avg('total')),
                'tertinggi' => $m->max('total'),
                'tamu' => $m->sum('tamu'),
            ])->sortKeys()->values()->all();

        return [
            'bulan' => $bulan,
            'rata' => $perTanggal->isEmpty() ? null : round($perTanggal->avg('total')),
            'minggu' => $perTanggal->count(),
            'jemaat_berbeda' => DB::table('attendances')->join('activity_sessions', 'activity_sessions.id', '=', 'attendances.activity_session_id')
                ->whereBetween('activity_sessions.date', [$awal, $akhir])->whereNotNull('member_id')->distinct()->count('member_id'),
        ];
    }

    private function pelayanan(Carbon $awal, Carbon $akhir): array
    {
        return [
            'komisi' => Commission::count(),
            'anggota_komisi' => DB::table('commission_members')->where('is_active', true)->distinct()->count('member_id'),
            'pelayan_bertugas' => ServiceAssignment::query()->whereNotNull('member_id')
                ->whereHas('schedule', fn ($q) => $q->whereBetween('date', [$awal, $akhir]))->distinct()->count('member_id'),
            'tugas' => ServiceAssignment::query()->whereHas('schedule', fn ($q) => $q->whereBetween('date', [$awal, $akhir]))->count(),
            'visitasi' => Visit::where('status', 'selesai')->whereBetween('realized_date', [$awal, $akhir])->count(),
            'tamu_baru' => Guest::whereBetween('created_at', [$awal, $akhir])->count(),
        ];
    }

    /** Persentase data terisi, sebagai catatan keandalan angka. */
    private function kelengkapan(Collection $jiwa): array
    {
        $n = max(1, $jiwa->count());
        $pct = fn (int $x) => (int) round($x * 100 / $n);
        $sakramenLengkap = MemberEvent::whereIn('member_id', $jiwa->pluck('id'))->whereIn('type', ['baptis', 'sidi'])
            ->where('data_status', 'lengkap')->distinct()->count('member_id');

        return [
            'Tanggal lahir' => $pct($jiwa->whereNotNull('birth_date')->count()),
            'Jenis kelamin' => $pct($jiwa->whereIn('gender', ['L', 'P'])->count()),
            'Data baptis/sidi bertanggal' => $pct($sakramenLengkap),
        ];
    }
}
