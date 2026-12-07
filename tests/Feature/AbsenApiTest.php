<?php

namespace Tests\Feature;

use App\Models\ActivityType;
use App\Models\Guest;
use App\Models\Member;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsenApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    private function token(string $username = 'absensi'): string
    {
        return $this->postJson('/api/login', ['username' => $username, 'password' => 'password'])
            ->assertOk()->assertJsonStructure(['token', 'user', 'types', 'kebaktian'])->json('token');
    }

    public function test_login_gagal_dan_tanpa_akses(): void
    {
        $this->postJson('/api/login', ['username' => 'absensi', 'password' => 'salah'])->assertStatus(422);
        $this->postJson('/api/login', ['username' => 'visitasi', 'password' => 'password'])->assertStatus(422);
        $this->getJson('/api/me')->assertStatus(401);
    }

    public function test_ganti_password(): void
    {
        $lain = $this->token();
        $h = ['Authorization' => 'Bearer '.$this->token()];

        $this->postJson('/api/password', ['current_password' => 'salah', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'], $h)
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->postJson('/api/password', ['current_password' => 'password', 'password' => 'rahasia123', 'password_confirmation' => 'beda'], $h)
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/password', ['current_password' => 'password', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'], $h)
            ->assertOk();

        $this->postJson('/api/login', ['username' => 'absensi', 'password' => 'password'])->assertStatus(422);
        $this->postJson('/api/login', ['username' => 'absensi', 'password' => 'rahasia123'])->assertOk();
        // HP ini tetap masuk, token di HP lain dicabut.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', $h)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me', ['Authorization' => 'Bearer '.$lain])->assertStatus(401);
    }

    public function test_tamu_baru_dan_tamu_lama_lewat_api(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $type = ActivityType::where('is_general_worship', true)->where('is_active', true)->firstOrFail();
        $sesi = $this->postJson('/api/sesi', ['activity_type_id' => $type->id, 'date' => today()->toDateString(), 'kebaktian' => 'KU I'], $h)->json('id');

        $this->postJson("/api/sesi/{$sesi}/tamu", ['name' => 'Tamu Uji Api', 'phone' => '0812 9999 1234', 'source' => 'keluarga'], $h)
            ->assertOk()->assertJsonPath('baru', true);
        // Nomor HP sama: dihitung tamu lama, bukan data baru.
        $this->postJson("/api/sesi/{$sesi}/tamu", ['name' => 'Tamu Uji', 'phone' => '081299991234'], $h)
            ->assertOk()->assertJsonPath('baru', false);
        $this->assertSame(1, Guest::where('name', 'Tamu Uji Api')->count());

        $g = $this->getJson('/api/tamu?q=uji api', $h)->assertOk()->json('0');
        $this->assertSame('Tamu Uji Api', $g['name']);
        $this->getJson('/api/tamu?q=99991234', $h)->assertOk()->assertJsonCount(1);

        $sesi2 = $this->postJson('/api/sesi', ['activity_type_id' => $type->id, 'date' => today()->toDateString(), 'kebaktian' => 'KU II'], $h)->json('id');
        $this->postJson("/api/sesi/{$sesi2}/tamu", ['guest_id' => $g['id']], $h)->assertOk();
        $this->assertDatabaseHas('attendances', ['activity_session_id' => $sesi2, 'guest_id' => $g['id']]);
        $this->getJson("/api/sesi/{$sesi2}/hadir", $h)->assertJsonPath('guests.0.name', 'Tamu Uji Api');
    }

    public function test_alur_absen_lewat_api(): void
    {
        $h = ['Authorization' => 'Bearer '.$this->token()];
        $this->getJson('/api/me', $h)->assertOk()->assertJsonPath('user.name', 'Petugas Absensi 1');

        $type = ActivityType::where('is_general_worship', true)->where('is_active', true)->firstOrFail();
        $sesi = $this->postJson('/api/sesi', ['activity_type_id' => $type->id, 'date' => today()->toDateString(), 'kebaktian' => 'KU I'], $h)
            ->assertOk()->json('id');

        $data = $this->getJson("/api/sesi/{$sesi}/data", $h)->assertOk()->json();
        $this->assertNotEmpty($data['members']);
        $memberId = $data['members'][0]['id'];

        $this->postJson("/api/sesi/{$sesi}/sync", ['items' => [['member_id' => $memberId]]], $h)
            ->assertOk()->assertJsonPath('synced', 1);
        $this->getJson("/api/sesi/{$sesi}/hadir", $h)->assertOk()->assertJsonPath("present.{$memberId}", fn ($v) => $v !== null);
        $this->assertDatabaseHas('attendances', ['activity_session_id' => $sesi, 'member_id' => $memberId, 'method' => 'petugas']);

        $this->postJson("/api/sesi/{$sesi}/sync", ['items' => [['member_id' => $memberId, 'undo' => true]]], $h)->assertOk();
        $this->assertDatabaseMissing('attendances', ['activity_session_id' => $sesi, 'member_id' => $memberId]);

        $this->postJson('/api/logout', [], $h)->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertTrue(Member::count() > 0);
    }
}
