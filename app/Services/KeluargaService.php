<?php

namespace App\Services;

use App\Models\Family;
use App\Models\FamilyChange;
use App\Models\Member;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Merapikan susunan keluarga: ganti kepala KK, pindah/pecah/gabung KK. Setiap perubahan dicatat di riwayat KK. */
class KeluargaService
{
    /** Jadikan $baru kepala KK-nya sendiri; kepala lama (bila masih di KK ini) diberi hubungan baru. */
    public function jadikanKepala(Member $baru, string $hubunganKepalaLama = 'lainnya'): void
    {
        $family = $baru->family ?? throw new InvalidArgumentException('Jemaat belum masuk KK.');

        DB::transaction(function () use ($family, $baru, $hubunganKepalaLama) {
            $lama = $family->head;
            if ($lama && $lama->id !== $baru->id && $lama->family_id === $family->id) {
                $lama->update(['family_relation' => $hubunganKepalaLama]);
            }
            $baru->update(['family_relation' => 'kepala']);
            $family->update(['head_member_id' => $baru->id]);
            $this->catat($baru, 'kepala', $family, $family, $lama && $lama->id !== $baru->id ? "Menggantikan {$lama->name}" : null);
        });
    }

    /**
     * Pindahkan satu/beberapa jemaat ke KK lain, atau ke KK baru bila $tujuan null.
     *
     * Opsi:
     *  - hubungan: hubungan baru di KK tujuan (untuk yang bukan kepala); null = tetap.
     *  - kepala_id: jemaat (di antara yang dipindah) yang menjadi kepala KK tujuan. Wajib untuk KK baru.
     *  - kepala_pengganti: [family_id lama => member_id] kepala baru untuk KK yang ditinggal kepalanya.
     *  - data_kk: [address, region_id, phone] untuk KK baru.
     *  - jenis: 'pindah' (default) atau 'pecah', untuk riwayat KK.
     *  - catatan: keterangan riwayat, mis. "Menikah".
     *
     * @param  Collection<int, Member>  $members
     * @return array{family: Family, catatan: list<string>}
     */
    public function pindah(Collection $members, ?Family $tujuan, array $opsi = []): array
    {
        if ($members->isEmpty()) {
            throw new InvalidArgumentException('Tidak ada jemaat yang dipilih.');
        }
        $ids = $members->pluck('id');
        $kepalaId = $opsi['kepala_id'] ?? null;
        if ($kepalaId && ! $ids->contains($kepalaId)) {
            throw new InvalidArgumentException('Kepala KK harus salah satu jemaat yang dipindah.');
        }
        if (! $tujuan && ! $kepalaId) {
            $kepalaId = $members->count() === 1 ? $members->first()->id : throw new InvalidArgumentException('Pilih kepala untuk KK baru.');
        }
        $jenis = ($opsi['jenis'] ?? 'pindah') === 'pecah' ? 'pecah' : 'pindah';

        return DB::transaction(function () use ($members, $ids, $tujuan, $opsi, $kepalaId, $jenis) {
            $catatan = [];
            $kkLama = Family::whereIn('id', $members->pluck('family_id')->filter()->unique())
                ->when($tujuan, fn ($q) => $q->whereKeyNot($tujuan->id))->get();
            $asal = Family::whereIn('id', $members->pluck('family_id')->filter()->unique())->get()->keyBy('id');

            $tujuan ??= Family::create(collect($opsi['data_kk'] ?? [])->only(['address', 'region_id', 'phone'])->all());

            foreach ($members as $m) {
                $dari = $asal->get($m->family_id);
                $hubungan = $m->id === $kepalaId ? 'kepala' : ($opsi['hubungan'] ?? $m->family_relation);
                if ($hubungan === 'kepala' && $m->id !== $kepalaId) {
                    $hubungan = 'lainnya'; // hanya satu kepala per KK
                }
                $m->update(['family_id' => $tujuan->id, 'family_relation' => $hubungan]);
                if ($dari?->id !== $tujuan->id) {
                    $this->catat($m, $jenis, $dari, $tujuan, $opsi['catatan'] ?? null);
                }
            }

            if ($kepalaId) {
                $lama = $tujuan->head;
                if ($lama && $lama->id !== $kepalaId && $lama->family_id === $tujuan->id && $lama->family_relation === 'kepala') {
                    $lama->update(['family_relation' => 'lainnya']);
                }
                $tujuan->update(['head_member_id' => $kepalaId]);
            }

            // KK yang ditinggalkan: cari kepala pengganti, hapus bila kosong.
            foreach ($kkLama as $f) {
                if ($f->head_member_id && $ids->contains($f->head_member_id)) {
                    $pengganti = Member::where('family_id', $f->id)->find($opsi['kepala_pengganti'][$f->id] ?? null);
                    $f->update(['head_member_id' => $pengganti?->id]);
                    $pengganti?->update(['family_relation' => 'kepala']);
                    if ($pengganti) {
                        $this->catat($pengganti, 'kepala', $f, $f, 'Kepala sebelumnya pindah KK');
                    }
                    $catatan[] = $pengganti
                        ? "{$f->code}: kepala keluarga sekarang {$pengganti->name}."
                        : "{$f->code}: belum ada kepala keluarga, mohon ditentukan.";
                }
                if (! $f->members()->exists()) {
                    if ($f->visits()->exists()) {
                        $catatan[] = "{$f->code} sekarang kosong (tidak dihapus karena punya riwayat visitasi).";
                    } else {
                        $catatan[] = "{$f->code} kosong dan dihapus.";
                        $f->delete();
                    }
                }
            }

            return ['family' => $tujuan->refresh(), 'catatan' => $catatan];
        });
    }

    /**
     * Gabungkan KK $asal ke $tujuan: semua anggota & riwayat visitasi pindah, lalu $asal dihapus.
     * Kepala $tujuan tetap; kepala $asal diberi $hubunganKepalaAsal (bila $tujuan belum punya kepala, dia yang jadi kepala).
     *
     * @return array{family: Family, jumlah: int, catatan: list<string>}
     */
    public function gabung(Family $asal, Family $tujuan, string $hubunganKepalaAsal = 'lainnya', ?string $keterangan = null): array
    {
        if ($asal->is($tujuan)) {
            throw new InvalidArgumentException('KK tujuan harus berbeda.');
        }

        return DB::transaction(function () use ($asal, $tujuan, $hubunganKepalaAsal, $keterangan) {
            $catatan = [];
            $kepalaTujuan = $tujuan->head_member_id
                && Member::whereKey($tujuan->head_member_id)->where('family_id', $tujuan->id)->exists();
            $anggota = $asal->members()->get();

            foreach ($anggota as $m) {
                $hubungan = match (true) {
                    $m->id === $asal->head_member_id => $kepalaTujuan ? $hubunganKepalaAsal : 'kepala',
                    $m->family_relation === 'kepala' => 'lainnya',
                    default => $m->family_relation,
                };
                $m->update(['family_id' => $tujuan->id, 'family_relation' => $hubungan]);
                $this->catat($m, 'gabung', $asal, $tujuan, $keterangan);
            }
            if (! $kepalaTujuan && $asal->head_member_id && $anggota->contains('id', $asal->head_member_id)) {
                $tujuan->update(['head_member_id' => $asal->head_member_id]);
                $catatan[] = 'Kepala keluarga '.$tujuan->code.' sekarang '.$anggota->firstWhere('id', $asal->head_member_id)->name.'.';
            }

            // Data KK tujuan yang masih kosong dilengkapi dari KK asal.
            $lengkapi = collect(['address', 'region_id', 'phone'])
                ->filter(fn ($k) => blank($tujuan->{$k}) && filled($asal->{$k}))
                ->mapWithKeys(fn ($k) => [$k => $asal->{$k}])->all();
            if ($lengkapi) {
                $tujuan->update($lengkapi);
            }

            $visitasi = $asal->visits()->update(['family_id' => $tujuan->id]);
            if ($visitasi) {
                $catatan[] = "{$visitasi} riwayat visitasi ikut dipindah.";
            }
            $asal->update(['head_member_id' => null]);
            $asal->delete();
            $catatan[] = "{$asal->code} dihapus.";

            return ['family' => $tujuan->refresh(), 'jumlah' => $anggota->count(), 'catatan' => $catatan];
        });
    }

    private function catat(Member $m, string $jenis, ?Family $dari, ?Family $ke, ?string $catatan = null): void
    {
        FamilyChange::create([
            'member_id' => $m->id,
            'type' => $jenis,
            'from_family_id' => $dari?->id,
            'from_code' => $dari?->code,
            'to_family_id' => $ke?->id,
            'to_code' => $ke?->code,
            'notes' => $catatan ? mb_substr($catatan, 0, 255) : null,
            'user_id' => auth()->id(),
        ]);
    }
}
