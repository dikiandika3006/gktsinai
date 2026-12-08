<?php

namespace App\Services;

use App\Models\DataUpdate;
use App\Models\Family;
use App\Models\Member;
use App\Models\MemberEvent;
use App\Models\User;
use App\Notifications\DataUpdateMasukNotification;
use App\Support\Opsi;
use App\Support\Telepon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Pemutakhiran data mandiri per KK:
 * link dibuat admin -> dikirim lewat WA -> keluarga mengisi -> sekretariat memeriksa & menyetujui.
 *
 * Isian (payload):
 *  kk:      {address, phone}
 *  members: {member_id: {name, gender, birth_place, birth_date, phone, family_relation, marriage_date,
 *            baptis: {status, date, church}, sidi: {...}, keadaan, catatan}}
 *  baru:    [{name, gender, birth_place, birth_date, phone, family_relation, baptis, sidi}]
 *  catatan: string
 */
class PemutakhiranService
{
    /** Kolom data diri yang boleh diubah keluarga. */
    public const KOLOM = [
        'name' => 'Nama',
        'gender' => 'Kelamin',
        'birth_place' => 'Tempat lahir',
        'birth_date' => 'Tanggal lahir',
        'phone' => 'No. HP',
        'family_relation' => 'Hubungan',
        'marriage_date' => 'Tanggal nikah',
    ];

    public const SAKRAMEN = ['baptis' => 'Baptis', 'sidi' => 'Sidi'];

    public const KEADAAN = [
        'ada' => 'Masih tinggal bersama',
        'pindah' => 'Sudah pindah / berkeluarga sendiri',
        'meninggal' => 'Sudah meninggal',
    ];

    /** Link aktif untuk KK ini; dibuat baru bila belum ada. */
    public function linkUntuk(Family $family): DataUpdate
    {
        return DataUpdate::aktif()->where('family_id', $family->id)->latest('id')->first()
            ?? DataUpdate::create(['family_id' => $family->id]);
    }

    /** Nomor WA tujuan: HP keluarga, kepala, lalu anggota lain. */
    public function nomorWa(Family $family): ?string
    {
        return $family->phone
            ?? $family->head?->phone
            ?? $family->members()->whereNotNull('phone')->orderByRaw('id = ? DESC', [$family->head_member_id ?? 0])->value('phone');
    }

    /** Link sudah dikirim sejak $hari hari lalu tetapi belum diisi keluarga. */
    public function perluDiingatkan(DataUpdate $u, int $hari = DataUpdate::INGATKAN_HARI): bool
    {
        return $u->status === 'menunggu' && $u->sent_at && $u->sent_at->lte(now()->subDays($hari));
    }

    public function pesanWa(DataUpdate $u): string
    {
        $f = $u->family;
        $sapaan = $f->head ? ($f->head->gender === 'P' ? 'Ibu ' : 'Bapak ').$f->head->name : 'Bapak/Ibu';

        $ingat = $this->perluDiingatkan($u, 1)
            ? 'Mengingatkan kembali pesan kami sebelumnya: '
            : '';

        return "Shalom {$sapaan},\n\n"
            .$ingat.config('sij.church_name')." sedang memperbarui data jemaat. Mohon bantuannya memeriksa dan melengkapi data keluarga (tanggal lahir, No. HP, baptis/sidi, dll.) melalui link berikut:\n\n"
            ."{$u->url}\n\n"
            .'Link berlaku sampai '.$u->expires_at->translatedFormat('j F Y').". Data hanya dipakai untuk pelayanan gereja.\n\n"
            .'Terima kasih, Tuhan Yesus memberkati.';
    }

    /** Link wa.me berisi pesan; tanpa nomor bila keluarga belum punya HP (pilih kontak sendiri). */
    public function waUrl(DataUpdate $u): string
    {
        $pesan = $this->pesanWa($u);

        return Telepon::waLink($this->nomorWa($u->family), $pesan) ?? 'https://wa.me/?text='.rawurlencode($pesan);
    }

    /** Isian awal formulir: isian terakhir keluarga bila sudah pernah mengisi, kalau belum dari data sekarang. */
    public function isianAwal(DataUpdate $u): array
    {
        if ($u->payload) {
            return $u->payload;
        }
        $f = $u->family;
        $members = $f->members()->kepalaDulu()->with('events')->get();

        return [
            'kk' => ['address' => $f->address, 'phone' => $f->phone],
            'members' => $members->mapWithKeys(fn (Member $m) => [$m->id => [
                'name' => $m->name,
                'gender' => $m->gender,
                'birth_place' => $m->birth_place,
                'birth_date' => $m->birth_date?->toDateString(),
                'phone' => $m->phone,
                'family_relation' => $m->id === $f->head_member_id ? 'kepala' : $m->family_relation,
                'marriage_date' => $m->marriage_date?->toDateString(),
                'baptis' => $this->sakramenAwal($m, 'baptis'),
                'sidi' => $this->sakramenAwal($m, 'sidi'),
                'keadaan' => 'ada',
                'catatan' => null,
            ]])->all(),
            'baru' => [],
            'catatan' => null,
        ];
    }

    private function sakramenAwal(Member $m, string $jenis): array
    {
        $e = $m->events->firstWhere('type', $jenis);
        $sudah = ($e && $e->data_status === 'lengkap')
            || ($jenis === 'baptis' && in_array($m->membership_status, ['baptis', 'sidi'], true))
            || ($jenis === 'sidi' && $m->membership_status === 'sidi');

        return ['status' => $sudah ? 'sudah' : null, 'date' => $e?->date?->toDateString(), 'church' => $e?->church];
    }

    /** Simpan isian keluarga (boleh diisi ulang selama belum diperiksa) dan kabari sekretariat. */
    public function simpan(DataUpdate $u, array $isian, string $pengisi): void
    {
        $pertama = $u->status === 'menunggu';
        $u->update([
            'payload' => $isian,
            'filled_by' => $pengisi,
            'status' => 'masuk',
            'submitted_at' => now(),
            'consent_at' => now(),
        ]);

        if ($pertama) {
            $penerima = User::role(['sekretariat', 'super_admin'])->where('is_active', true)->get();
            Notification::send($penerima, new DataUpdateMasukNotification($u));
        }
    }

    /**
     * Daftar perubahan untuk diperiksa.
     *
     * @return array{baris: list<array{siapa: string, kolom: string, lama: ?string, baru: ?string}>, baru: list<array>, perhatian: list<string>}
     */
    public function perubahan(DataUpdate $u): array
    {
        $p = $u->payload ?? [];
        $f = $u->family;
        $baris = [];
        $perhatian = [];

        foreach (['address' => 'Alamat', 'phone' => 'No. HP keluarga'] as $k => $label) {
            $baru = $this->bersih($k, $p['kk'][$k] ?? null);
            if ($baru !== null && $baru !== $this->bersih($k, $f->{$k})) {
                $baris[] = ['siapa' => 'KK '.$f->code, 'kolom' => $label, 'lama' => $f->{$k}, 'baru' => $baru];
            }
        }

        $members = $f->members()->with('events')->get()->keyBy('id');
        foreach ($p['members'] ?? [] as $id => $isi) {
            $m = $members->get((int) $id);
            if (! $m) {
                continue;
            }
            foreach (self::KOLOM as $k => $label) {
                if ($k === 'family_relation' && $m->id === $f->head_member_id) {
                    continue;
                }
                $baru = $this->bersih($k, $isi[$k] ?? null);
                $lama = $this->bersih($k, $k === 'marriage_date' || $k === 'birth_date' ? $m->{$k}?->toDateString() : $m->{$k});
                if ($baru !== null && $baru !== $lama) {
                    $baris[] = ['siapa' => $m->name, 'kolom' => $label, 'lama' => $this->tampil($k, $lama), 'baru' => $this->tampil($k, $baru)];
                }
            }
            foreach (self::SAKRAMEN as $jenis => $label) {
                $s = $isi[$jenis] ?? [];
                $e = $m->events->firstWhere('type', $jenis);
                if (($s['status'] ?? null) === 'sudah') {
                    $lama = $e ? trim(($e->date?->format('d/m/Y') ?? 'tanggal belum diketahui').($e->church ? ', '.$e->church : '')) : 'belum tercatat';
                    $baruTeks = trim((! empty($s['date']) ? Carbon::parse($s['date'])->format('d/m/Y') : 'tanggal belum diketahui').(! empty($s['church']) ? ', '.$s['church'] : ''));
                    if ($lama !== $baruTeks) {
                        $baris[] = ['siapa' => $m->name, 'kolom' => $label, 'lama' => $lama, 'baru' => 'Sudah: '.$baruTeks];
                    }
                } elseif (($s['status'] ?? null) === 'belum' && $e) {
                    $perhatian[] = "{$m->name}: keluarga menyatakan BELUM {$label}, tetapi di data tercatat ada (tidak diubah otomatis).";
                }
            }
            if (($isi['keadaan'] ?? 'ada') !== 'ada') {
                $perhatian[] = "{$m->name}: ".self::KEADAAN[$isi['keadaan']].(! empty($isi['catatan']) ? " ({$isi['catatan']})" : '').'. Ubah status/pindah KK secara manual bila benar.';
            } elseif (! empty($isi['catatan'])) {
                $perhatian[] = "{$m->name}: {$isi['catatan']}";
            }
        }
        if (! empty($p['catatan'])) {
            $perhatian[] = 'Catatan keluarga: '.$p['catatan'];
        }

        return ['baris' => $baris, 'baru' => array_values($p['baru'] ?? []), 'perhatian' => $perhatian];
    }

    /** Terapkan isian ke data jemaat. Keadaan "pindah/meninggal" hanya dicatat, tidak diubah otomatis. */
    public function terapkan(DataUpdate $u, User $oleh, ?string $catatan = null): void
    {
        $p = $u->payload ?? [];
        $f = $u->family;
        $tgl = now()->format('d/m/Y');

        // Simpan daftar perubahan (lama → baru) sebelum diterapkan, sebagai riwayat.
        $riwayat = $this->perubahan($u);

        DB::transaction(function () use ($u, $p, $f, $oleh, $catatan, $tgl, $riwayat) {
            $kk = collect(['address', 'phone'])
                ->mapWithKeys(fn ($k) => [$k => $this->bersih($k, $p['kk'][$k] ?? null)])
                ->filter(fn ($v, $k) => $v !== null && $v !== $this->bersih($k, $f->{$k}))->all();
            if ($kk) {
                $f->update($kk);
            }

            $members = $f->members()->with('events')->get()->keyBy('id');
            foreach ($p['members'] ?? [] as $id => $isi) {
                $m = $members->get((int) $id);
                if (! $m) {
                    continue;
                }
                $ubah = [];
                foreach (['name', 'gender', 'birth_place', 'birth_date', 'phone', 'family_relation'] as $k) {
                    if ($k === 'family_relation' && $m->id === $f->head_member_id) {
                        continue;
                    }
                    $v = $this->bersih($k, $isi[$k] ?? null);
                    if ($v !== null) {
                        $ubah[$k] = $v;
                    }
                }
                $tambahan = [];
                if (($isi['keadaan'] ?? 'ada') !== 'ada') {
                    $tambahan[] = self::KEADAAN[$isi['keadaan']];
                }
                if (! empty($isi['catatan'])) {
                    $tambahan[] = $isi['catatan'];
                }
                if ($tambahan) {
                    $ubah['notes'] = trim(($m->notes ?? '')."\nPemutakhiran {$tgl}: ".implode('. ', $tambahan));
                }
                $m->update($ubah);
                $this->terapkanSakramen($m, $isi);
                if ($nikah = $this->bersih('marriage_date', $isi['marriage_date'] ?? null)) {
                    $e = $m->events->firstWhere('type', 'nikah');
                    $e ? $e->update(['date' => $nikah, 'data_status' => 'lengkap'])
                        : MemberEvent::create(['member_id' => $m->id, 'type' => 'nikah', 'date' => $nikah, 'data_status' => 'lengkap']);
                }
            }

            foreach ($p['baru'] ?? [] as $isi) {
                if (blank($isi['name'] ?? null)) {
                    continue;
                }
                $m = Member::create([
                    'name' => $isi['name'],
                    'gender' => $this->bersih('gender', $isi['gender'] ?? null),
                    'birth_place' => $this->bersih('birth_place', $isi['birth_place'] ?? null),
                    'birth_date' => $this->bersih('birth_date', $isi['birth_date'] ?? null),
                    'phone' => $this->bersih('phone', $isi['phone'] ?? null),
                    'family_id' => $f->id,
                    'family_relation' => $this->bersih('family_relation', $isi['family_relation'] ?? null) ?? 'anak',
                    'membership_status' => 'simpatisan',
                    'activity_status' => 'aktif',
                    'joined_at' => today(),
                    'notes' => "Ditambahkan dari formulir pemutakhiran {$tgl}.",
                ]);
                $this->terapkanSakramen($m->load('events'), $isi);
            }

            $f->forceFill(['dimutakhirkan_at' => now(), 'dimutakhirkan_oleh' => $oleh->id])->save();
            $u->update(['status' => 'disetujui', 'perubahan' => $riwayat, 'reviewed_by' => $oleh->id, 'reviewed_at' => now(), 'review_note' => $catatan]);
        });
    }

    public function tolak(DataUpdate $u, User $oleh, ?string $catatan = null): void
    {
        $u->update(['status' => 'ditolak', 'reviewed_by' => $oleh->id, 'reviewed_at' => now(), 'review_note' => $catatan]);
    }

    /** Baptis/sidi "sudah": perbarui catatan yang ada (termasuk "belum diketahui") atau buat baru. */
    private function terapkanSakramen(Member $m, array $isi): void
    {
        foreach (array_keys(self::SAKRAMEN) as $jenis) {
            $s = $isi[$jenis] ?? [];
            if (($s['status'] ?? null) !== 'sudah') {
                continue;
            }
            $date = $this->bersih('birth_date', $s['date'] ?? null);
            $church = $this->bersih('birth_place', $s['church'] ?? null);
            $e = $m->events->firstWhere('type', $jenis);
            $data = array_filter(['date' => $date, 'church' => $church]) + ['data_status' => $date ? 'lengkap' : ($e?->data_status ?? 'belum_diketahui')];
            $e ? $e->update($data) : MemberEvent::create(['member_id' => $m->id, 'type' => $jenis] + $data);
        }
    }

    /** Rapikan nilai isian; kosong/tidak valid jadi null (artinya: tidak diubah). */
    private function bersih(string $kolom, mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
        if ($v === '') {
            return null;
        }

        return match ($kolom) {
            'phone' => Telepon::e164($v),
            'gender' => array_key_exists($v, Opsi::KELAMIN) ? $v : null,
            'family_relation' => array_key_exists($v, Opsi::HUBUNGAN) && $v !== 'kepala' ? $v : null,
            'birth_date', 'marriage_date' => strtotime($v) ? Carbon::parse($v)->toDateString() : null,
            default => $v,
        };
    }

    private function tampil(string $kolom, ?string $v): ?string
    {
        return match (true) {
            $v === null => null,
            in_array($kolom, ['birth_date', 'marriage_date'], true) => Carbon::parse($v)->format('d/m/Y'),
            $kolom === 'gender' => Opsi::KELAMIN[$v] ?? $v,
            $kolom === 'family_relation' => Opsi::HUBUNGAN[$v] ?? $v,
            default => $v,
        };
    }
}
