<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Penggabungan Keuangan, Tahap 1: cocokkan akun aplikasi Keuangan (gkt) dengan akun Sistem Jemaat.
 * Tanpa --simpan hanya menampilkan rencana (tidak mengubah apa pun). DB gkt hanya dibaca.
 */
class KeuanganCocokkanUser extends Command
{
    protected $signature = 'keuangan:cocokkan-user
        {--pasangan=* : Pasangan manual "usernameGkt:usernameJemaat", mis. gktsinai:admin}
        {--simpan : Terapkan: buat akun yang belum ada & beri peran}';

    protected $description = 'Cocokkan user aplikasi Keuangan (gkt) dengan user Sistem Jemaat lewat username';

    /** Peran gkt → peran Sistem Jemaat. viewer sengaja tidak dipetakan (majelis/pendeta belum boleh lihat Keuangan). */
    private const PERAN = ['admin' => 'super_admin', 'bendahara' => 'bendahara', 'sekretariat' => 'sekretariat'];

    /** Peran yang boleh dibuat/diberikan otomatis. super_admin selalu manual. */
    private const OTOMATIS = ['bendahara', 'sekretariat'];

    public function handle(): int
    {
        $pasangan = collect($this->option('pasangan'))
            ->mapWithKeys(fn (string $p) => str_contains($p, ':') ? [strtolower(strstr($p, ':', true)) => substr(strstr($p, ':'), 1)] : []);
        $simpan = (bool) $this->option('simpan');

        $gkt = DB::connection('gkt')->table('users')->orderBy('id')
            ->get(['id', 'username', 'name', 'email', 'password', 'role', 'is_active']);

        $rows = [];
        foreach ($gkt as $g) {
            $target = self::PERAN[$g->role] ?? null;
            $cari = $pasangan[strtolower($g->username)] ?? $g->username;
            $u = User::where('username', $cari)->first()
                ?? ($g->email ? User::where('email', $g->email)->first() : null);

            [$aksi, $ket] = match (true) {
                $target === null => ['lewati', 'peran gkt "'.$g->role.'" belum diberi akses Keuangan'],
                ! $g->is_active => ['lewati', 'user gkt nonaktif'],
                $u && $u->peran($target) => ['ok', 'sudah sesuai'],
                $u && in_array($target, self::OTOMATIS, true) => ['beri peran', "tambah peran {$target}"],
                $u => ['manual', "perlu peran {$target} (atur manual di menu Pengguna)"],
                in_array($target, self::OTOMATIS, true) => ['buat akun', "akun baru berperan {$target}, password sama dengan di gkt"],
                default => ['manual', 'tidak ditemukan; pasangkan dengan --pasangan='.$g->username.':<username>'],
            };

            if ($simpan && $aksi === 'beri peran') {
                $u->assignRole($target);
            }
            if ($simpan && $aksi === 'buat akun') {
                $u = User::forceCreate([
                    'name' => $g->name,
                    'username' => User::where('username', $g->username)->exists() ? $g->username.'_keu' : $g->username,
                    'email' => $g->email && ! User::where('email', $g->email)->exists() ? $g->email : null,
                    'password' => str()->random(40),
                    'is_active' => true,
                ]);
                // Hash bcrypt dari gkt dipakai apa adanya (tanpa cast "hashed"): user login dengan password yang sama.
                DB::table('users')->where('id', $u->id)->update(['password' => $g->password]);
                $u->assignRole($target);
            }

            $rows[] = [$g->username, $g->role, $u?->username ?? '-', $u ? $u->getRoleNames()->implode(', ') : '-', $aksi.($simpan && in_array($aksi, ['beri peran', 'buat akun'], true) ? ' ✓' : ''), $ket];
        }

        $this->table(['User gkt', 'Peran gkt', 'User Jemaat', 'Peran Jemaat', 'Aksi', 'Keterangan'], $rows);
        $this->line($simpan ? 'Perubahan diterapkan.' : 'Belum ada yang diubah. Jalankan dengan --simpan untuk menerapkan.');

        return self::SUCCESS;
    }
}
