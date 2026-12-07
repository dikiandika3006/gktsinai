<?php

namespace App\Keuangan\Services;

use App\Keuangan\Models\GiverAlias;
use App\Keuangan\Models\TitheMember;
use App\Models\Member;
use App\Support\Opsi;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penandaan nama pemberi/pihak di Keuangan (Mutasi & Rekap Persembahan) ke jemaat.
 *
 * Sumber kebenaran: ejaan yang dikonfirmasi bendahara (giver_aliases) dan nomor perpuluhan yang ditautkan
 * ke jemaat (tithe_members.member_id; nama "088/OPAW" atau "005 - Ida" ikut lewat nomornya).
 * Kolom member_id di transactions & offering_report_lines hanya penanda turunan: diisi ulang oleh terapkan(),
 * tanpa menyentuh kolom lain (nominal, tanggal, teks nama, updated_at, log aktivitas).
 */
class PenandaNamaService
{
    /** Sapaan/gelar yang diabaikan saat mencari kemiripan. */
    private const SAPAAN = ['bpk', 'bapak', 'pak', 'ibu', 'bu', 'ny', 'nyonya', 'tn', 'tuan', 'sdr', 'sdri', 'saudara', 'saudari',
        'kel', 'keluarga', 'klg', 'lz', 'pdt', 'ev', 'dr', 'drs', 'ir', 'hj', 'alm', 'almh', 'mr', 'mrs', 'ms', 'oma', 'opa', 'tante', 'om'];

    /** Urutan penting: ejaan lama dulu, lalu penyederhanaan bunyi (sama dengan pencarian aplikasi Android). */
    private const BUNYI = ['tj' => 'c', 'dj' => 'j', 'sj' => 'sy', 'oe' => 'u', 'ph' => 'f', 'ch' => 'k', 'kh' => 'k', 'th' => 't',
        'gh' => 'g', 'ck' => 'k', 'q' => 'k', 'x' => 'ks', 'z' => 's', 'v' => 'f', 'c' => 'k', 'j' => 'y', 'y' => 'i', 'h' => ''];

    /** Skor minimal agar jemaat ditampilkan sebagai saran. */
    public const SARAN_MIN = 0.6;

    /** @var array<string, ?int>|null nama normal => member_id (null = diabaikan) */
    private ?array $alias = null;

    /** @var array<int, ?int>|null kode perpuluhan => member_id */
    private ?array $perpuluhan = null;

    private ?Collection $jemaat = null;

    // ---------- Normalisasi & kemiripan ----------

    /** Huruf kecil, tanpa aksen & tanda baca, spasi tunggal. "Lie  Ik-Mei." → "lie ik mei". */
    public static function normal(?string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii((string) $s))));
    }

    /** Nomor perpuluhan di awal nama: "088/OPAW", "005 - Ida Ningsih", "127" → 88, 5, 127. */
    public static function kodePerpuluhan(?string $s): ?int
    {
        return preg_match('/^\s*0*(\d{1,6})\s*([\/-].*)?$/', (string) $s, $m) ? (int) $m[1] : null;
    }

    public static function bunyi(string $kata): string
    {
        // Berurutan (bukan strtr sekaligus): "j"→"y" lalu "y"→"i", sama dengan aplikasi Android.
        foreach (self::BUNYI as $dari => $ke) {
            $kata = str_replace($dari, $ke, $kata);
        }

        return preg_replace('/(.)\1+/', '$1', $kata);
    }

    /** @return list<string> kata nama tanpa sapaan/gelar */
    public static function kata(?string $s): array
    {
        // Gelar di belakang koma diabaikan: "dr. Nadia Ovianti, M.Biomed" → nadia ovianti.
        $s = explode(',', (string) $s)[0];

        return array_values(array_filter(explode(' ', self::normal($s)), fn ($k) => $k !== '' && ! in_array($k, self::SAPAAN, true)));
    }

    /** Kunci pengelompokan: bunyi semua kata. "Lie Ik Mei" & "Lie Ick Mey" → "li ik mei". */
    public static function kunciBunyi(?string $s): string
    {
        return implode(' ', array_map(self::bunyi(...), self::kata($s)));
    }

    /** Kemiripan dua nama 0..1 (per kata: sama, sama bunyi, singkatan/inisial, atau beda sedikit). */
    public static function skor(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $total = 0.0;
        $sisa = $b;
        foreach ($a as $x) {
            $terbaik = 0.0;
            $pakai = null;
            foreach ($sisa as $i => $y) {
                $s = self::skorKata($x, $y);
                if ($s > $terbaik) {
                    [$terbaik, $pakai] = [$s, $i];
                }
            }
            if ($pakai !== null) {
                unset($sisa[$pakai]);
            }
            $total += $terbaik;
        }

        // Dibagi jumlah kata terbanyak: nama depan saja yang sama tidak dianggap mirip.
        return round($total / max(count($a), count($b)), 3);
    }

    /** Skor terhadap nama lengkap atau nama panggilan jemaat, mana yang lebih mirip. */
    private static function skorJemaat(array $kata, array $m): float
    {
        return max(self::skor($kata, $m['kata']), $m['kataAlias'] === [] ? 0.0 : self::skor($kata, $m['kataAlias']));
    }

    private static function skorKata(string $x, string $y): float
    {
        if ($x === $y) {
            return 1.0;
        }
        [$bx, $by] = [self::bunyi($x), self::bunyi($y)];
        if ($bx === $by) {
            return 0.9;
        }
        // Inisial / singkatan: "W" ↔ "Widjaja", "Krisna" ↔ "Krisnawati".
        $pendek = strlen($x) <= strlen($y) ? $x : $y;
        $panjang = $pendek === $x ? $y : $x;
        if (strlen($pendek) === 1 && str_starts_with($panjang, $pendek)) {
            return 0.6;
        }
        if (strlen($pendek) >= 3 && str_starts_with($panjang, $pendek)) {
            return 0.7;
        }
        $maks = max(strlen($bx), strlen($by));
        $mirip = $maks === 0 ? 0 : 1 - levenshtein($bx, $by) / $maks;

        return $mirip >= 0.6 ? round($mirip * 0.75, 3) : 0.0;
    }

    // ---------- Penanda turunan ----------

    /** Jemaat untuk satu tulisan nama, atau null bila belum ditandai. */
    public function resolve(?string $nama): ?int
    {
        if (trim((string) $nama) === '') {
            return null;
        }
        if (($kode = self::kodePerpuluhan($nama)) !== null) {
            return $this->petaPerpuluhan()[$kode] ?? null;
        }

        return $this->petaAlias()[self::normal($nama)] ?? null;
    }

    /**
     * Isi ulang kolom member_id di Mutasi & Rekap dari alias + nomor perpuluhan. Hanya kolom member_id yang ditulis.
     *
     * @return int jumlah baris yang penandanya berubah
     */
    public function terapkan(): int
    {
        $this->lupakan();
        $berubah = 0;
        foreach (['transactions' => 'counterparty', 'offering_report_lines' => 'name'] as $tabel => $kolom) {
            // Per tulisan nama → target; lalu update per target (sedikit query).
            $target = DB::table($tabel)->whereNotNull($kolom)->distinct()->pluck($kolom)
                ->groupBy(fn ($nama) => (string) ($this->resolve($nama) ?? 0));

            foreach ($target as $memberId => $namaList) {
                foreach ($namaList->chunk(500) as $chunk) {
                    $berubah += DB::table($tabel)
                        ->whereIn($kolom, $chunk->all())
                        ->where(fn ($q) => (int) $memberId === 0
                            ? $q->whereNotNull('member_id')
                            : $q->whereNull('member_id')->orWhere('member_id', '!=', (int) $memberId))
                        ->update(['member_id' => (int) $memberId === 0 ? null : (int) $memberId]);
                }
            }
        }

        return $berubah;
    }

    public function lupakan(): void
    {
        $this->alias = null;
        $this->perpuluhan = null;
        $this->jemaat = null;
    }

    private function petaAlias(): array
    {
        return $this->alias ??= GiverAlias::query()->get(['name', 'member_id', 'ignored'])
            ->mapWithKeys(fn (GiverAlias $a) => [$a->name => $a->ignored ? null : $a->member_id])->all();
    }

    private function petaPerpuluhan(): array
    {
        return $this->perpuluhan ??= TitheMember::query()->whereNotNull('member_id')->pluck('member_id', 'code')
            ->map(fn ($id) => (int) $id)->all();
    }

    // ---------- Halaman Penandaan Nama ----------

    /**
     * Daftar untuk bendahara: kelompok nama yang belum ditandai (dengan saran jemaat), yang sudah, dan yang diabaikan.
     * Kunci item: "n:<nama normal>" untuk tulisan bebas, "t:<id>" untuk nomor perpuluhan.
     */
    public function daftar(): array
    {
        $alias = GiverAlias::with('member:id,code,name')->get()->keyBy('name');
        $nama = $this->namaBebas();
        $jemaat = $this->jemaat();

        $belum = collect();
        foreach ($nama as $normal => $n) {
            if (! $alias->has($normal)) {
                $belum->push($this->item('n:'.$normal, $n['contoh'], $n['varian'], $n['jumlah'], $n['contoh'], $jemaat));
            }
        }
        $jumlahKode = $this->jumlahPerKode();
        foreach (TitheMember::query()->orderBy('code')->get() as $t) {
            if ($t->member_id === null) {
                $belum->push($this->item('t:'.$t->id, $t->label, [$t->name], $jumlahKode[$t->code] ?? 0, $t->name, $jemaat, perpuluhan: true));
            }
        }

        // Kelompok: jemaat saran teratas (bila cukup mirip), selain itu kemiripan bunyi.
        $kelompok = $belum
            ->groupBy(fn ($i) => $i['saran'] !== [] ? 'm:'.$i['saran'][0]['id'] : 'b:'.($i['bunyi'] ?: $i['kunci']))
            ->map(fn (Collection $items, string $k) => [
                'kunci' => $k,
                'items' => $items->sortByDesc('jumlah')->values()->all(),
                'saran' => $this->gabungSaran($items),
                'jumlah' => $items->sum('jumlah'),
            ])
            ->sortByDesc(fn ($g) => [$g['saran'] !== [] ? 1 : 0, $g['jumlah']])
            ->values();

        $sudah = $alias->where('ignored', false)->whereNotNull('member_id')
            ->map(fn (GiverAlias $a) => ['kunci' => 'n:'.$a->name, 'label' => $a->example, 'jumlah' => $nama[$a->name]['jumlah'] ?? 0, 'member' => $a->member])
            ->concat(TitheMember::with('member:id,code,name')->whereNotNull('member_id')->orderBy('code')->get()
                ->map(fn (TitheMember $t) => ['kunci' => 't:'.$t->id, 'label' => $t->label.' · '.$t->name, 'jumlah' => $jumlahKode[$t->code] ?? 0, 'member' => $t->member]))
            ->filter(fn ($i) => $i['member'] !== null)
            ->groupBy(fn ($i) => $i['member']->id)
            ->map(fn (Collection $items) => [
                'member' => $this->dataJemaat($items->first()['member']),
                'items' => $items->map(fn ($i) => Arr::except($i, 'member'))->values()->all(),
                'jumlah' => $items->sum('jumlah'),
            ])
            ->sortBy(fn ($g) => Str::lower($g['member']['name']))
            ->values();

        $abaikan = $alias->where('ignored', true)
            ->map(fn (GiverAlias $a) => ['kunci' => 'n:'.$a->name, 'label' => $a->example, 'jumlah' => $nama[$a->name]['jumlah'] ?? 0])
            ->sortByDesc('jumlah')->values();

        return [
            'belum' => $kelompok,
            'sudah' => $sudah,
            'abaikan' => $abaikan,
            'ringkas' => [
                'belum' => $belum->count(),
                'baris_tertandai' => DB::table('transactions')->whereNotNull('member_id')->count() + DB::table('offering_report_lines')->whereNotNull('member_id')->count(),
            ],
        ];
    }

    /**
     * Tandai item ke jemaat ($memberId), atau abaikan (bukan nama orang, mis. "QRIS"). Lalu terapkan ke Mutasi & Rekap.
     *
     * @param  list<string>  $kunci
     */
    public function tandai(array $kunci, ?int $memberId, bool $abaikan, ?int $userId): int
    {
        DB::transaction(function () use ($kunci, $memberId, $abaikan, $userId) {
            $contoh = $this->namaBebas();
            foreach ($kunci as $k) {
                [$jenis, $nilai] = explode(':', $k, 2) + [1 => ''];
                if ($jenis === 'n' && $nilai !== '') {
                    GiverAlias::updateOrCreate(['name' => $nilai], [
                        'example' => $contoh[$nilai]['contoh'] ?? $nilai,
                        'member_id' => $abaikan ? null : $memberId,
                        'ignored' => $abaikan,
                        'created_by' => $userId,
                    ]);
                } elseif ($jenis === 't' && ! $abaikan) {
                    DB::table('tithe_members')->where('id', (int) $nilai)->update(['member_id' => $memberId]);
                }
            }
        });

        return $this->terapkan();
    }

    /** Lepas penanda/abaikan. @param list<string> $kunci */
    public function lepas(array $kunci): int
    {
        foreach ($kunci as $k) {
            [$jenis, $nilai] = explode(':', $k, 2) + [1 => ''];
            if ($jenis === 'n') {
                GiverAlias::where('name', $nilai)->delete();
            } elseif ($jenis === 't') {
                DB::table('tithe_members')->where('id', (int) $nilai)->update(['member_id' => null]);
            }
        }

        return $this->terapkan();
    }

    /** Cari jemaat untuk dipilih (nama, alias, kode; toleran ejaan). */
    public function cariJemaat(string $q, int $limit = 20): array
    {
        $kata = self::kata($q);

        return $this->jemaat()
            ->map(fn ($m) => $m + ['skor' => $kata === [] ? 0 : max(self::skorJemaat($kata, $m), $m['kode'] === Str::lower(trim($q)) ? 1 : 0)])
            ->filter(fn ($m) => $kata === [] || $m['skor'] >= 0.45 || str_contains(self::normal($m['name']), self::normal($q)))
            ->sortByDesc('skor')
            ->take($limit)
            ->map(fn ($m) => Arr::except($m, ['kata', 'kataAlias', 'kode']))
            ->values()
            ->all();
    }

    // ---------- Bantuan ----------

    /** @return array<string, array{contoh: string, varian: list<string>, jumlah: int}> nama normal => info (tanpa nama bernomor perpuluhan) */
    private function namaBebas(): array
    {
        $hasil = [];
        foreach (['transactions' => 'counterparty', 'offering_report_lines' => 'name'] as $tabel => $kolom) {
            $rows = DB::table($tabel)->whereNotNull($kolom)->where($kolom, '!=', '')
                ->select($kolom.' as nama', DB::raw('count(*) as n'))->groupBy($kolom)->get();
            foreach ($rows as $r) {
                if (self::kodePerpuluhan($r->nama) !== null || ($normal = self::normal($r->nama)) === '') {
                    continue;
                }
                $hasil[$normal] ??= ['contoh' => trim($r->nama), 'varian' => [], 'jumlah' => 0];
                $hasil[$normal]['varian'][] = trim($r->nama);
                $hasil[$normal]['jumlah'] += (int) $r->n;
            }
        }
        foreach ($hasil as &$h) {
            $h['varian'] = array_values(array_unique($h['varian']));
        }

        return $hasil;
    }

    /** @return array<int, int> kode perpuluhan => jumlah baris Mutasi & Rekap yang memakai nomor itu */
    private function jumlahPerKode(): array
    {
        $hasil = [];
        foreach (['transactions' => 'counterparty', 'offering_report_lines' => 'name'] as $tabel => $kolom) {
            foreach (DB::table($tabel)->whereNotNull($kolom)->select($kolom.' as nama', DB::raw('count(*) as n'))->groupBy($kolom)->get() as $r) {
                if (($kode = self::kodePerpuluhan($r->nama)) !== null) {
                    $hasil[$kode] = ($hasil[$kode] ?? 0) + (int) $r->n;
                }
            }
        }

        return $hasil;
    }

    /** Semua jemaat (termasuk yang sudah pindah/meninggal: pemberi lama tetap bisa ditandai). */
    private function jemaat(): Collection
    {
        return $this->jemaat ??= Member::query()->with('family.region:id,name')->get(['id', 'code', 'name', 'alias', 'family_id', 'membership_status'])
            ->map(fn (Member $m) => $this->dataJemaat($m) + [
                'kata' => self::kata($m->name),
                'kataAlias' => self::kata($m->alias),
                'kode' => Str::lower((string) $m->code),
            ]);
    }

    private function dataJemaat(Member $m): array
    {
        return [
            'id' => $m->id,
            'code' => $m->code,
            'name' => $m->name,
            'status' => Opsi::KEANGGOTAAN[$m->membership_status] ?? $m->membership_status,
            'tercatat' => in_array($m->membership_status, Opsi::MASIH_TERCATAT, true),
            'wilayah' => $m->relationLoaded('family') ? $m->family?->region?->name : null,
        ];
    }

    private function item(string $kunci, string $label, array $varian, int $jumlah, string $namaUntukSaran, Collection $jemaat, bool $perpuluhan = false): array
    {
        $kata = self::kata($namaUntukSaran);
        $saran = $kata === [] ? collect() : $jemaat
            ->map(fn ($m) => ['skor' => self::skorJemaat($kata, $m)] + Arr::except($m, ['kata', 'kataAlias', 'kode']))
            ->filter(fn ($m) => $m['skor'] >= self::SARAN_MIN)
            ->sortByDesc('skor')
            ->take(3)
            ->values();

        return [
            'kunci' => $kunci,
            'label' => $label,
            'varian' => $varian,
            'jumlah' => $jumlah,
            'perpuluhan' => $perpuluhan,
            'bunyi' => self::kunciBunyi($namaUntukSaran),
            'saran' => $saran->all(),
        ];
    }

    /** Saran kelompok: jemaat dari saran setiap item, skor tertinggi dulu. */
    private function gabungSaran(Collection $items): array
    {
        return $items->flatMap(fn ($i) => $i['saran'])
            ->groupBy('id')
            ->map(fn (Collection $s) => $s->sortByDesc('skor')->first())
            ->sortByDesc('skor')
            ->take(3)
            ->values()
            ->all();
    }
}
