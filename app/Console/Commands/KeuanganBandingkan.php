<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penggabungan Keuangan, Tahap 4: pastikan salinan di gktsinai sama persis dengan DB gkt.
 * Setiap tabel dibandingkan baris per baris (sidik jari seluruh kolom, setelah pemetaan user & nama kelas),
 * lalu saldo per kas dihitung dari kedua database. Hanya membaca.
 */
class KeuanganBandingkan extends Command
{
    protected $signature = 'keuangan:bandingkan
        {--pasangan=* : Pasangan user "usernameGkt:usernameJemaat", sama dengan saat impor}';

    protected $description = 'Bandingkan data Keuangan gktsinai dengan DB gkt (jumlah baris, isi, saldo per kas)';

    public function handle(): int
    {
        $gkt = DB::connection('gkt');
        $pasangan = collect($this->option('pasangan'))
            ->mapWithKeys(fn (string $p) => str_contains($p, ':') ? [strtolower(strstr($p, ':', true)) => substr(strstr($p, ':'), 1)] : [])
            ->all();
        $petaUser = KeuanganImporDariGkt::buatPetaUser($pasangan);

        $beda = 0;
        $rows = [];
        foreach (KeuanganImporDariGkt::tabelKeuangan() as $t) {
            if (! Schema::hasTable($t)) {
                $rows[] = [$t, $gkt->table($t)->count(), '-', 'TABEL TIDAK ADA'];
                $beda++;

                continue;
            }
            $kolom = array_values(array_intersect(Schema::connection('gkt')->getColumnListing($t), Schema::getColumnListing($t)));
            $urut = in_array('id', $kolom, true) ? 'id' : $kolom[0];

            $a = $gkt->table($t)->orderBy($urut)->get($kolom)
                ->map(fn ($r) => self::normal(array_diff_key(KeuanganImporDariGkt::ubahBaris($t, (array) $r, $petaUser), ['__tanpa_pasangan' => 1])));
            $b = DB::table($t)->orderBy($urut)->get($kolom)->map(fn ($r) => self::normal((array) $r));

            $sama = md5(json_encode($a->all())) === md5(json_encode($b->all()));
            $beda += $sama ? 0 : 1;
            $rows[] = [$t, $a->count(), $b->count(), $sama ? 'sama' : 'BEDA'.$this->contohBeda($a->all(), $b->all())];
        }
        $this->table(['Tabel', 'gkt', 'gktsinai', 'Isi'], $rows);

        $saldoGkt = $this->saldo($gkt);
        $saldoSinai = $this->saldo(DB::connection());
        $this->table(['Kas', 'Saldo gkt', 'Saldo gktsinai', ''], collect($saldoGkt)->map(function ($s, $kas) use ($saldoSinai, &$beda) {
            $lain = $saldoSinai[$kas] ?? null;
            $sama = $lain !== null && abs($lain - $s) < 0.005;
            $beda += $sama ? 0 : 1;

            return [$kas, number_format($s, 2, ',', '.'), $lain === null ? '-' : number_format($lain, 2, ',', '.'), $sama ? 'sama' : 'BEDA'];
        })->values()->all());

        if ($beda > 0) {
            $this->error("{$beda} perbedaan ditemukan.");

            return self::FAILURE;
        }
        $this->info('Semua tabel & saldo kas sama persis.');

        return self::SUCCESS;
    }

    /** Saldo per kas = saldo awal + pemasukan − pengeluaran (transaksi yang tidak dihapus). @return array<string, float> */
    private function saldo($db): array
    {
        $mutasi = $db->table('transactions')->whereNull('deleted_at')
            ->selectRaw("cash_account_id, sum(case when type = 'income' then amount else -amount end) as total")
            ->groupBy('cash_account_id')->pluck('total', 'cash_account_id');

        return $db->table('cash_accounts')->orderBy('code')->get(['id', 'code', 'name', 'opening_balance'])
            ->mapWithKeys(fn ($k) => ["{$k->code} {$k->name}" => round((float) $k->opening_balance + (float) ($mutasi[$k->id] ?? 0), 2)])
            ->all();
    }

    /** Kolom JSON dibandingkan isinya (MySQL JSON menyimpan ulang dengan spasi & urutan kunci berbeda). */
    private static function normal(array $r): array
    {
        foreach ($r as $k => $v) {
            if (is_string($v) && ($v[0] ?? '') !== '' && in_array($v[0], ['{', '['], true) && json_validate($v)) {
                $r[$k] = json_encode(self::urutkan(json_decode($v, true)));
            }
        }

        return $r;
    }

    private static function urutkan(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        if (! array_is_list($v)) {
            ksort($v);
        }

        return array_map(self::urutkan(...), $v);
    }

    /** Id baris pertama yang berbeda, untuk ditelusuri. */
    private function contohBeda(array $a, array $b): string
    {
        foreach ($a as $i => $r) {
            if (($b[$i] ?? null) != $r) {
                return ' (mulai baris id '.($r['id'] ?? $i).')';
            }
        }

        return count($b) > count($a) ? ' (baris tambahan di gktsinai)' : '';
    }
}
