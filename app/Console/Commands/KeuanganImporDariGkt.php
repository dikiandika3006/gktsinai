<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Penggabungan Keuangan, Tahap 4: salin seluruh data aplikasi Keuangan lama (koneksi "gkt", hanya dibaca)
 * ke tabel Keuangan di gktsinai. Bisa diulang: isi tabel Keuangan gktsinai DITIMPA salinan terbaru.
 * Tanpa --simpan hanya menampilkan rencana. Cek hasil dengan keuangan:bandingkan.
 */
class KeuanganImporDariGkt extends Command
{
    protected $signature = 'keuangan:impor-dari-gkt
        {--pasangan=* : Pasangan user "usernameGkt:usernameJemaat", mis. gktsinai:admin}
        {--lampiran= : Folder storage/app/private aplikasi gkt, untuk menyalin file lampiran}
        {--simpan : Jalankan impor (menimpa data Keuangan di gktsinai)}';

    protected $description = 'Salin data aplikasi Keuangan lama (DB gkt) ke modul Keuangan gktsinai';

    /** Tabel bawaan framework gkt yang tidak ikut disalin. */
    public const BUKAN_KEUANGAN = ['users', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions',
        'password_reset_tokens', 'personal_access_tokens', 'migrations'];

    /** Kolom yang menunjuk users.id (dipetakan ke user gktsinai lewat username). */
    public const KOLOM_USER = [
        'activity_logs' => 'user_id', 'attachments' => 'uploaded_by', 'bank_reconciliations' => 'reconciled_by',
        'fund_reports' => 'created_by', 'fund_requests' => 'created_by', 'offering_reports' => 'created_by',
        'period_locks' => 'locked_by', 'transactions' => 'created_by',
    ];

    /** Kolom polymorphic berisi nama kelas model (namespace berubah ke App\Keuangan\Models). */
    public const KOLOM_KELAS = ['attachments' => 'attachable_type', 'activity_logs' => 'subject_type'];

    public function handle(): int
    {
        $gkt = DB::connection('gkt');
        $petaUser = $this->petaUser();
        $tabel = self::tabelKeuangan();

        $rows = [];
        foreach ($tabel as $t) {
            $rows[] = [$t, $gkt->table($t)->count(), Schema::hasTable($t) ? DB::table($t)->count() : 'TIDAK ADA'];
        }
        $this->table(['Tabel', 'Baris di gkt', 'Baris di gktsinai (akan ditimpa)'], $rows);

        $hilang = collect($tabel)->reject(fn ($t) => Schema::hasTable($t));
        if ($hilang->isNotEmpty()) {
            $this->error('Tabel belum ada di gktsinai: '.$hilang->implode(', ').'. Jalankan php artisan migrate dulu.');

            return self::FAILURE;
        }

        if (! $this->option('simpan')) {
            $this->line('Belum ada yang diubah. Jalankan dengan --simpan untuk mengimpor.');

            return self::SUCCESS;
        }

        $tanpaPasangan = [];
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use ($gkt, $tabel, $petaUser, &$tanpaPasangan) {
                foreach ($tabel as $t) {
                    DB::table($t)->delete();
                    $kolom = array_values(array_intersect(Schema::connection('gkt')->getColumnListing($t), Schema::getColumnListing($t)));
                    $urut = in_array('id', $kolom, true) ? 'id' : $kolom[0];

                    $gkt->table($t)->orderBy($urut)->select($kolom)->chunk(500, function ($chunk) use ($t, $petaUser, &$tanpaPasangan) {
                        DB::table($t)->insert($chunk->map(function ($r) use ($t, $petaUser, &$tanpaPasangan) {
                            $r = self::ubahBaris($t, (array) $r, $petaUser);
                            if (isset($r['__tanpa_pasangan'])) {
                                $tanpaPasangan[$t] = ($tanpaPasangan[$t] ?? 0) + 1;
                                unset($r['__tanpa_pasangan']);
                            }

                            return $r;
                        })->all());
                    });
                }
            });
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->info('Data Keuangan berhasil disalin dari gkt.');
        foreach ($tanpaPasangan as $t => $n) {
            $this->warn("{$t}: {$n} baris dibuat oleh user gkt tanpa pasangan di gktsinai (kolom pembuat dikosongkan).");
        }

        if ($dir = $this->option('lampiran')) {
            $this->salinLampiran($dir);
        }

        $this->line('Cek hasil: php artisan keuangan:bandingkan'.($this->option('pasangan') ? ' '.collect($this->option('pasangan'))->map(fn ($p) => "--pasangan={$p}")->implode(' ') : ''));

        return self::SUCCESS;
    }

    /** @return list<string> */
    public static function tabelKeuangan(): array
    {
        $db = DB::connection('gkt')->getDatabaseName();

        return collect(DB::connection('gkt')->select('select table_name as t from information_schema.tables where table_schema = ? and table_type = ? order by table_name', [$db, 'BASE TABLE']))
            ->pluck('t')
            ->reject(fn ($t) => in_array($t, self::BUKAN_KEUANGAN, true))
            ->values()
            ->all();
    }

    /**
     * Satu baris gkt → baris gktsinai: id user dipetakan, nama kelas model diganti namespace.
     *
     * @param  array<int, int|null>  $petaUser  id user gkt => id user gktsinai (null = tanpa pasangan)
     */
    public static function ubahBaris(string $tabel, array $r, array $petaUser): array
    {
        if (($k = self::KOLOM_USER[$tabel] ?? null) && $r[$k] !== null) {
            $baru = $petaUser[$r[$k]] ?? null;
            if ($baru === null) {
                $r['__tanpa_pasangan'] = true;
            }
            $r[$k] = $baru;
        }
        if (($k = self::KOLOM_KELAS[$tabel] ?? null) && is_string($r[$k])) {
            $r[$k] = preg_replace('/^App\\\\Models\\\\/', 'App\\Keuangan\\Models\\', $r[$k]);
        }

        return $r;
    }

    /** @return array<int, int|null> id user gkt => id user gktsinai */
    private function petaUser(): array
    {
        $pasangan = collect($this->option('pasangan'))
            ->mapWithKeys(fn (string $p) => str_contains($p, ':') ? [strtolower(strstr($p, ':', true)) => substr(strstr($p, ':'), 1)] : []);

        return self::buatPetaUser($pasangan->all());
    }

    /** @param  array<string, string>  $pasangan  usernameGkt (huruf kecil) => usernameJemaat */
    public static function buatPetaUser(array $pasangan): array
    {
        return DB::connection('gkt')->table('users')->get(['id', 'username', 'email'])
            ->mapWithKeys(function ($g) use ($pasangan) {
                $u = User::where('username', $pasangan[strtolower($g->username)] ?? $g->username)->first()
                    ?? ($g->email ? User::where('email', $g->email)->first() : null);

                return [$g->id => $u?->id];
            })->all();
    }

    private function salinLampiran(string $dir): void
    {
        $disk = Storage::disk('local');
        $ok = 0;
        $hilang = [];
        foreach (DB::table('attachments')->pluck('path') as $path) {
            $src = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$path;
            if (! is_file($src)) {
                $hilang[] = $path;

                continue;
            }
            $disk->put($path, File::get($src));
            $ok++;
        }
        $this->info("Lampiran disalin: {$ok} file.");
        foreach ($hilang as $p) {
            $this->warn("Lampiran tidak ditemukan di gkt: {$p}");
        }
    }
}
