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

    public function test_laporan_sesi_dan_per_jemaat(): void
    {
        $h = $this->h();
        $type = ActivityType::where('is_general_worship', true)->where('is_active', true)->firstOrFail();
        $sesi = $this->postJson('/api/sesi', ['activity_type_id' => $type->id, 'date' => today()->toDateString(), 'kebaktian' => 'KU I'], $h)->json('id');
        $m = Member::aktif()->firstOrFail();
        $this->postJson("/api/sesi/{$sesi}/sync", ['items' => [['member_id' => $m->id]]], $h)->assertOk();

        $lap = $this->getJson('/api/laporan', $h)->assertOk()->json();
        $baris = collect($lap['sesi'])->firstWhere('id', $sesi);
        $this->assertSame(1, $baris['jemaat']);

        $this->getJson("/api/laporan/sesi/{$sesi}", $h)->assertOk()->assertJsonPath('jemaat.0.id', $m->id);
        $rows = collect($this->getJson('/api/laporan/jemaat?jenis='.$type->id.'&q='.urlencode($m->name), $h)->assertOk()->json('rows'));
        $this->assertGreaterThanOrEqual(1, $rows->firstWhere('id', $m->id)['hadir']);

        $detail = $this->getJson("/api/jemaat/{$m->id}", $h)->assertOk()->json();
        $this->assertSame(today()->toDateString(), $detail['riwayat'][0]['date']);
        $this->assertGreaterThanOrEqual(1, $detail['ringkas']['hadir']);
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
}
