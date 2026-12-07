<?php

namespace Tests\Feature;

use App\Models\ActivityType;
use App\Models\Family;
use App\Models\Member;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JemaatApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    private function h(string $username = 'sekretariat'): array
    {
        $token = $this->postJson('/api/login', ['username' => $username, 'password' => 'password'])->assertOk()->json('token');
        // Tes memakai satu aplikasi: lupakan user login sebelumnya agar token baru yang dipakai.
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_akses_per_peran(): void
    {
        $this->getJson('/api/me', $this->h())->assertJsonPath('akses.jemaat', true)->assertJsonPath('akses.tambah_jemaat', true)
            ->assertJsonPath('akses.laporan', true)->assertJsonStructure(['opsi' => ['kelamin', 'hubungan', 'keanggotaan', 'wilayah']]);

        $p = $this->h('absensi');
        $this->getJson('/api/me', $p)->assertJsonPath('akses.jemaat', false)->assertJsonPath('akses.laporan', false);
        $this->getJson('/api/jemaat', $p)->assertForbidden();
        $this->getJson('/api/laporan', $p)->assertForbidden();
        $this->postJson('/api/jemaat', ['name' => 'X'], $p)->assertForbidden();
    }

    public function test_daftar_per_keluarga(): void
    {
        $h = $this->h();
        // Data demo acak: pilih KK yang kepalanya masih tercatat (bukan meninggal/keluar), agar ikut tampil.
        $f = Family::whereNotNull('head_member_id')->has('members', '>=', 2)
            ->whereHas('head', fn ($q) => $q->tercatat())->firstOrFail();
        $anggota = Member::where('family_id', $f->id)->where('id', '!=', $f->head_member_id)->tercatat()->firstOrFail();
        // Kepala tetap di atas walau kolom hubungannya bukan "kepala" (data lama) dan ada anggota lebih tua.
        Member::whereKey($f->head_member_id)->update(['family_relation' => 'lainnya', 'birth_date' => '2010-01-01']);
        $anggota->update(['birth_date' => '1940-01-01']);

        $res = $this->getJson('/api/jemaat/keluarga?q='.urlencode($anggota->name), $h)->assertOk()->json();
        $kk = collect($res['data'])->firstWhere('id', $f->id);
        $this->assertNotNull($kk);
        // Kepala keluarga di urutan pertama, anggota lain ikut tampil walau tidak cocok pencarian.
        $this->assertSame($f->head_member_id, $kk['members'][0]['id']);
        $this->assertTrue($kk['members'][0]['is_head']);
        $this->assertContains($anggota->id, array_column($kk['members'], 'id'));

        $this->getJson("/api/jemaat/{$anggota->id}", $h)->assertOk()->assertJsonPath("family.members.0.id", $f->head_member_id);
        $this->getJson('/api/jemaat/keluarga', $this->h('absensi'))->assertForbidden();
    }

    public function test_laporan_ibadah_umum_per_minggu(): void
    {
        $h = $this->h();
        $type = ActivityType::where('is_general_worship', true)->where('is_active', true)->firstOrFail();
        // Dua Minggu di masa depan agar tidak tercampur data demo.
        $m1 = today()->addYears(2)->next('Sunday');
        $m2 = $m1->copy()->addWeek();
        $sesi = fn ($tgl, $k) => $this->postJson('/api/sesi', ['activity_type_id' => $type->id, 'date' => $tgl->toDateString(), 'kebaktian' => $k], $h)->json('id');
        [$a, $b] = Member::aktif()->orderBy('id')->take(2)->get()->all();

        // Minggu 1: A di KU I, B di KU II. Minggu 2: A di KU I saja.
        $this->postJson('/api/sesi/'.$sesi($m1, 'KU I').'/sync', ['items' => [['member_id' => $a->id]]], $h)->assertOk();
        $this->postJson('/api/sesi/'.$sesi($m1, 'KU II').'/sync', ['items' => [['member_id' => $b->id]]], $h)->assertOk();
        $this->postJson('/api/sesi/'.$sesi($m2, 'KU I').'/sync', ['items' => [['member_id' => $a->id]]], $h)->assertOk();
        $sesi($m2, 'KU II');
        // Sesi kosong di hari biasa (mis. uji coba) tidak dihitung sebagai Minggu ibadah.
        $sesi($m1->copy()->addDays(3), 'KU I');

        $periode = 'dari='.$m1->toDateString().'&sampai='.$m2->toDateString();
        $lap = $this->getJson('/api/laporan?'.$periode, $h)->assertOk()->json();
        $this->assertCount(2, $lap['minggu']); // KU I & KU II satu baris per Minggu
        $this->assertSame($m2->toDateString(), $lap['minggu'][0]['date']);
        $this->assertSame(2, $lap['minggu'][1]['jemaat']);
        $this->assertSame(['KU I', 'KU II'], array_column($lap['minggu'][1]['kebaktian'], 'nama'));

        $tgl = $this->getJson('/api/laporan/tanggal/'.$m1->toDateString(), $h)->assertOk()->json();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($tgl['jemaat'], 'id'));

        // A hadir 2 dari 2 Minggu (100%), B 1 dari 2.
        $res = $this->getJson('/api/laporan/jemaat?'.$periode, $h)->assertOk()->json();
        $this->assertSame(2, $res['n']);
        $rows = collect($res['rows'])->keyBy('id');
        $this->assertSame(100, $rows[$a->id]['pct']);
        $this->assertSame(1, $rows[$b->id]['hadir']);

        $this->getJson("/api/jemaat/{$a->id}", $h)->assertOk()->assertJsonPath('riwayat.0.date', $m2->toDateString());
    }


    public function test_daftar_tambah_jemaat_dan_ganti_kepala(): void
    {
        $h = $this->h();
        $this->getJson('/api/jemaat?q=a', $h)->assertOk()->assertJsonStructure(['data' => [['id', 'name', 'kk']], 'next']);

        // Jemaat baru dengan KK baru: otomatis jadi kepala.
        $id = $this->postJson('/api/jemaat', ['name' => 'Budi  Uji Android', 'gender' => 'L', 'address' => 'Jl. Uji 1'], $h)
            ->assertCreated()->json('id');
        $budi = Member::findOrFail($id);
        $this->assertSame('Budi Uji Android', $budi->name);
        $this->assertSame('kepala', $budi->family_relation);
        $this->assertSame($id, $budi->family->head_member_id);

        // Gabung ke KK itu sebagai istri.
        $kk = $this->getJson('/api/kk?q=Uji Android', $h)->assertOk()->json('0');
        $this->assertSame($budi->family_id, $kk['id']);
        $sid = $this->postJson('/api/jemaat', ['name' => 'Sari Uji', 'family_id' => $kk['id'], 'family_relation' => 'istri'], $h)
            ->assertCreated()->json('id');

        // Ganti kepala: Sari jadi kepala, Budi jadi suami.
        $this->postJson("/api/kk/{$kk['id']}/kepala", ['member_id' => $sid, 'hubungan_lama' => 'suami'], $h)->assertOk();
        $f = Family::findOrFail($kk['id']);
        $this->assertSame($sid, $f->head_member_id);
        $this->assertSame('suami', $budi->fresh()->family_relation);
        $this->assertSame('kepala', Member::find($sid)->family_relation);

        // Jemaat dari KK lain tidak bisa dijadikan kepala KK ini.
        $lain = Member::where('family_id', '!=', $f->id)->firstOrFail();
        $this->postJson("/api/kk/{$f->id}/kepala", ['member_id' => $lain->id], $h)->assertNotFound();

        $this->getJson("/api/jemaat/{$sid}", $h)->assertOk()->assertJsonPath('family.head_id', $sid)->assertJsonCount(2, 'family.members');
    }

    public function test_edit_jemaat_hanya_peran_pengelola(): void
    {
        $h = $this->h();
        $m = Member::aktif()->whereHas('family', fn ($f) => $f->whereColumn('head_member_id', '!=', 'members.id'))->firstOrFail();
        $edit = $this->getJson("/api/jemaat/{$m->id}", $h)->assertOk()->json('edit');
        $this->assertSame($m->name, $edit['name']);

        $this->putJson("/api/jemaat/{$m->id}", [
            'name' => 'Nama Baru Uji', 'alias' => 'Uji', 'gender' => 'P', 'birth_date' => '1990-05-01', 'phone' => '0812 3456 7890',
            'membership_status' => 'sidi', 'activity_status' => 'pasif', 'family_relation' => 'anak',
            'kk_address' => 'Jl. Baru 9', 'kk_region_id' => null,
        ], $h)->assertOk();
        $m->refresh();
        $this->assertSame(['Nama Baru Uji', 'P', 'sidi', 'pasif', 'anak', '1990-05-01'],
            [$m->name, $m->gender, $m->membership_status, $m->activity_status, $m->family_relation, $m->birth_date->toDateString()]);
        $this->assertSame('Jl. Baru 9', $m->family->address);
        $this->assertNull($m->family->region_id);

        // Kepala keluarga tetap "kepala" walau form mengirim hubungan lain.
        $kepala = $m->family->head;
        $this->putJson("/api/jemaat/{$kepala->id}", ['name' => $kepala->name, 'membership_status' => 'sidi', 'activity_status' => 'aktif', 'family_relation' => 'anak'], $h)->assertOk();
        $this->assertSame('kepala', $kepala->fresh()->family_relation);

        // Penyambut & petugas absensi tidak boleh mengubah.
        foreach (['penyambut', 'absensi'] as $peran) {
            $p = $this->h($peran);
            $this->putJson("/api/jemaat/{$m->id}", ['name' => 'X', 'membership_status' => 'sidi', 'activity_status' => 'aktif'], $p)->assertForbidden();
        }
        $this->assertSame('Nama Baru Uji', $m->fresh()->name);
    }

    public function test_ulang_tahun_dan_daftar_perhatian(): void
    {
        $h = $this->h();
        [$a, $b] = Member::tercatat()->orderBy('id')->take(2)->get()->all();
        $a->update(['birth_date' => today()->subYears(30)->addDays(2)]);
        $b->update(['birth_date' => today()->subYears(40)->addDays(10)]);

        $ultah = collect($this->getJson('/api/ulang-tahun', $h)->assertOk()->json())->keyBy('id');
        $this->assertSame(30, $ultah[$a->id]['umur']);
        $this->assertSame(today()->addDays(2)->toDateString(), $ultah[$a->id]['date']);
        $this->assertFalse($ultah->has($b->id));

        $this->getJson('/api/perhatian', $h)->assertOk();
        $this->getJson('/api/me', $h)->assertJsonPath('akses.perhatian', true);
        $p = $this->h('absensi');
        $this->getJson('/api/perhatian', $p)->assertForbidden();
        $this->getJson('/api/ulang-tahun', $p)->assertForbidden();
    }

    public function test_sesi_kosong_dari_absen_dihapus_setelah_lewat_hari(): void
    {
        $h = $this->h();
        $type = ActivityType::where('is_general_worship', true)->where('is_active', true)->firstOrFail();
        $buka = fn ($tgl, $k) => $this->postJson('/api/sesi', ['activity_type_id' => $type->id, 'date' => $tgl, 'kebaktian' => $k], $h)->json('id');

        $kemarin = today()->subDays(400)->toDateString();
        $kosong = $buka($kemarin, 'KU I');
        $terisi = $buka($kemarin, 'KU II');
        $this->postJson("/api/sesi/{$terisi}/sync", ['items' => [['member_id' => Member::aktif()->value('id')]]], $h)->assertOk();
        $hariIni = $buka(today()->toDateString(), 'KU I'); // membuka sesi memicu pembersihan

        $this->assertDatabaseMissing('activity_sessions', ['id' => $kosong]);
        $this->assertDatabaseHas('activity_sessions', ['id' => $terisi]);
        $this->assertDatabaseHas('activity_sessions', ['id' => $hariIni]); // hari ini belum lewat: tetap ada
    }

    public function test_tamu_langsung_jadi_jemaat(): void
    {
        $h = $this->h();
        $type = ActivityType::where('is_general_worship', true)->where('is_active', true)->firstOrFail();
        $sesi = $this->postJson('/api/sesi', ['activity_type_id' => $type->id, 'date' => today()->toDateString(), 'kebaktian' => 'KU I'], $h)->json('id');

        $code = $this->postJson("/api/sesi/{$sesi}/tamu", ['name' => 'Tamu Jadi Jemaat', 'city' => 'Bandung', 'jadikan_jemaat' => true], $h)
            ->assertOk()->json('member_code');
        $m = Member::where('code', $code)->firstOrFail();
        $this->assertSame('simpatisan', $m->membership_status);
        $this->assertSame('Bandung', $m->family->address);
        // Kehadiran tamu di sesi ini pindah menjadi kehadiran jemaat.
        $this->assertDatabaseHas('attendances', ['activity_session_id' => $sesi, 'member_id' => $m->id, 'guest_id' => null]);

        // Petugas absensi (tanpa hak tambah jemaat) tidak bisa memakai centang ini.
        $this->postJson("/api/sesi/{$sesi}/tamu", ['name' => 'Tamu Lain', 'jadikan_jemaat' => true], $this->h('absensi'))->assertForbidden();
    }

    public function test_pindah_pecah_gabung_kk_dan_riwayat(): void
    {
        $h = $this->h();
        $id = fn (string $nama, array $extra = []) => $this->postJson('/api/jemaat', ['name' => $nama, 'gender' => 'L'] + $extra, $h)->assertCreated()->json('id');
        $ayah = $id('AYAH API');
        $kk = Member::find($ayah)->family_id;
        $ibu = $id('IBU API', ['family_id' => $kk, 'family_relation' => 'istri']);
        $anak = $id('ANAK API', ['family_id' => $kk, 'family_relation' => 'anak']);
        $mantu = $id('MANTU API', ['family_id' => $kk, 'family_relation' => 'lainnya']);

        // Pecah: tidak boleh semua anggota; kepala harus di antara yang dipilih.
        $this->postJson("/api/kk/{$kk}/pecah", ['member_ids' => [$ayah, $ibu, $anak, $mantu], 'kepala_id' => $anak], $h)->assertStatus(422);
        $this->postJson("/api/kk/{$kk}/pecah", ['member_ids' => [$anak], 'kepala_id' => $ibu], $h)->assertStatus(422);
        $baru = $this->postJson("/api/kk/{$kk}/pecah", ['member_ids' => [$anak, $mantu], 'kepala_id' => $anak, 'address' => 'Jl. API', 'catatan' => 'Menikah'], $h)
            ->assertOk()->json('family_id');
        $this->assertSame($baru, Member::find($mantu)->family_id);
        $this->assertSame($anak, Family::find($baru)->head_member_id);

        // Pindah: ibu ke KK anak sebagai orang tua.
        $this->postJson("/api/jemaat/{$ibu}/pindah-kk", ['family_id' => $baru, 'family_relation' => 'orang_tua'], $h)->assertOk();
        $this->assertSame('orang_tua', Member::find($ibu)->family_relation);

        // Gabung: KK ayah ke KK anak, KK ayah dihapus.
        $this->postJson("/api/kk/{$kk}/gabung", ['tujuan_id' => $baru, 'hubungan_kepala' => 'orang_tua'], $h)->assertOk();
        $this->assertNull(Family::find($kk));
        $this->assertSame($baru, Member::find($ayah)->family_id);

        $r = $this->getJson("/api/jemaat/{$anak}", $h)->assertOk()->json('riwayat_kk');
        $this->assertSame('Pecah KK', $r[0]['jenis']);
        $this->assertSame('Menikah', $r[0]['catatan']);
        $this->assertSame('Pindah KK', $this->getJson("/api/jemaat/{$ibu}", $h)->json('riwayat_kk.0.jenis'));
        $this->assertSame('Gabung KK', $this->getJson("/api/jemaat/{$ayah}", $h)->json('riwayat_kk.0.jenis'));

        // Peran tanpa hak ubah ditolak.
        $this->postJson("/api/kk/{$baru}/gabung", ['tujuan_id' => $baru], $this->h('absensi'))->assertForbidden();
    }

    public function test_link_pemutakhiran_dari_hp(): void
    {
        $h = $this->h();
        $id = $this->postJson('/api/jemaat', ['name' => 'KEPALA LINK', 'phone' => '081311112222'], $h)->assertCreated()->json('id');
        $kk = Member::find($id)->family_id;

        $a = $this->postJson("/api/kk/{$kk}/pemutakhiran", [], $h)->assertOk()
            ->assertJsonPath('status', 'Belum diisi')->assertJsonPath('nomor', '+6281311112222')->json();
        $this->assertStringContainsString('/perbarui/', $a['url']);
        $this->assertStringContainsString('wa.me/6281311112222', $a['wa_url']);
        $this->assertStringContainsString($a['url'], $a['pesan']);
        $this->assertSame($a['id'], $this->postJson("/api/kk/{$kk}/pemutakhiran", [], $h)->json('id'), 'Link aktif dipakai ulang');
        $this->assertNotNull(\App\Models\DataUpdate::find($a['id'])->sent_at);

        $this->postJson("/api/kk/{$kk}/pemutakhiran", [], $this->h('absensi'))->assertForbidden();
    }
}
