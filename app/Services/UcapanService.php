<?php

namespace App\Services;

use App\Models\Member;
use App\Support\Telepon;

/** Pesan WhatsApp ucapan ulang tahun & ulang tahun pernikahan, siap kirim. */
class UcapanService
{
    /** Nomor tujuan: HP pribadi, lalu HP keluarga / kepala keluarga. */
    public function nomor(Member $m): ?string
    {
        return $m->phone ?? $m->family?->phone ?? $m->family?->head?->phone;
    }

    public function ulangTahun(Member $m, ?int $umur = null): string
    {
        $sapaan = match (true) {
            $umur !== null && $umur < 17 => '',
            $m->gender === 'P' => 'Ibu ',
            $m->gender === 'L' => 'Bapak ',
            default => '',
        };

        return "Shalom {$sapaan}{$m->name},\n\n"
            .'Selamat ulang tahun'.($umur ? " yang ke-{$umur}" : '')."! 🎂\n"
            ."Kiranya kasih dan penyertaan Tuhan Yesus selalu menyertai, memberi kesehatan, sukacita, dan damai sejahtera di tahun yang baru ini.\n\n"
            .'Salam kasih,'."\n".config('sij.church_name');
    }

    public function pernikahan(Member $m, ?int $tahun = null): string
    {
        $kepala = $m->family?->head ?? $m;

        return "Shalom Bapak & Ibu {$kepala->name},\n\n"
            .'Selamat ulang tahun pernikahan'.($tahun ? " yang ke-{$tahun}" : '')."! 💐\n"
            ."Kiranya Tuhan Yesus terus memberkati keluarga, meneguhkan kasih, dan menjadikan rumah tangga Bapak & Ibu menjadi berkat bagi banyak orang.\n\n"
            .'Salam kasih,'."\n".config('sij.church_name');
    }

    /** Link wa.me; tanpa nomor bila HP belum tercatat (pilih kontak sendiri). */
    public function waUrl(?string $nomor, string $pesan): string
    {
        return Telepon::waLink($nomor, $pesan) ?? 'https://wa.me/?text='.rawurlencode($pesan);
    }
}
