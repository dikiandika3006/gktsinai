<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Penggabungan Keuangan, Tahap 1: peran bendahara, peran Keuangan turunan, pintasan, pencocokan user gkt. */
class KeuanganTahap1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function userBerperan(string $peran): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole($peran);

        return $u;
    }

    public function test_peran_keuangan_diturunkan_dari_peran_jemaat(): void
    {
        $this->assertSame('admin', User::where('username', 'admin')->first()->financeRole());
        $this->assertSame('bendahara', $this->userBerperan('bendahara')->financeRole());
        $this->assertSame('sekretariat', $this->userBerperan('sekretariat')->financeRole());
        $this->assertNull($this->userBerperan('majelis')->financeRole());
        $this->assertNull($this->userBerperan('pendeta')->financeRole());
    }

    public function test_bendahara_lihat_jemaat_dan_pintasan_keuangan(): void
    {
        $m = Member::create(['name' => 'Yohanes Uji', 'membership_status' => 'anggota', 'activity_status' => 'aktif']);
        $this->actingAs($this->userBerperan('bendahara'));

        $this->get('/admin')->assertOk()->assertSee('Keuangan')->assertSee(config('sij.keuangan_url'));
        $this->get('/admin/jemaat')->assertOk()->assertSee('Yohanes Uji');
        $this->get("/admin/jemaat/{$m->id}/edit")->assertForbidden();

        $this->flushSession();
        $this->actingAs($this->userBerperan('majelis'));
        $this->get('/admin')->assertOk()->assertDontSee(config('sij.keuangan_url'));
    }

    public function test_cocokkan_user_gkt(): void
    {
        config(['database.connections.gkt' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('gkt');
        Schema::connection('gkt')->create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('password');
            $t->string('role');
            $t->boolean('is_active')->default(true);
        });
        $hash = Hash::make('rahasia-bendahara');
        DB::connection('gkt')->table('users')->insert([
            ['username' => 'gktsinai', 'name' => 'Administrator', 'email' => 'admin@gkt.test', 'password' => $hash, 'role' => 'admin', 'is_active' => true],
            ['username' => 'bendahara', 'name' => 'Bendahara', 'email' => 'bendahara@gkt.test', 'password' => $hash, 'role' => 'bendahara', 'is_active' => true],
            ['username' => 'viewer', 'name' => 'Majelis (Viewer)', 'email' => null, 'password' => $hash, 'role' => 'viewer', 'is_active' => true],
        ]);

        // Tanpa --simpan: tidak ada yang berubah.
        $this->artisan('keuangan:cocokkan-user', ['--pasangan' => ['gktsinai:admin']])->assertSuccessful();
        $this->assertFalse(User::where('username', 'bendahara')->exists());

        $this->artisan('keuangan:cocokkan-user', ['--pasangan' => ['gktsinai:admin'], '--simpan' => true])->assertSuccessful();
        $b = User::where('username', 'bendahara')->firstOrFail();
        $this->assertTrue($b->peran('bendahara'));
        $this->assertTrue(Hash::check('rahasia-bendahara', $b->fresh()->password), 'password sama dengan di gkt');
        $this->assertFalse(User::where('username', 'viewer')->exists(), 'viewer tidak dipetakan');
    }
}
