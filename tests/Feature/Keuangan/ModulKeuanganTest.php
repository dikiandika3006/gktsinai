<?php

namespace Tests\Feature\Keuangan;

use App\Keuangan\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Modul Keuangan di gktsinai: satu login (/admin), halaman /keuangan, dan akses per peran jemaat. */
class ModulKeuanganTest extends TestCase
{
    use PenggunaKeuangan;
    use RefreshDatabase;

    private ?string $indexSementara = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Di CI SPA belum dibangun saat tes berjalan: buat index.html sementara.
        $index = public_path('keuangan-app/index.html');
        if (! is_file($index)) {
            File::ensureDirectoryExists(dirname($index));
            File::put($index, '<!doctype html><title>Keuangan</title>');
            $this->indexSementara = $index;
        }
    }

    protected function tearDown(): void
    {
        if ($this->indexSementara) {
            File::delete($this->indexSementara);
            @rmdir(dirname($this->indexSementara));
        }
        parent::tearDown();
    }

    private function jemaat(string $peran): User
    {
        Role::findOrCreate($peran, 'web');

        return tap(User::factory()->create(['is_active' => true]))->assignRole($peran);
    }

    public function test_tamu_diarahkan_ke_login_admin(): void
    {
        $this->get('/keuangan')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/keuangan/transactions')->assertRedirect(route('filament.admin.auth.login'));
        $this->getJson('/api/keuangan/me')->assertUnauthorized();
    }

    public function test_bendahara_membuka_spa_dan_mendapat_peran_keuangan(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Bendahara));

        $this->get('/keuangan/transactions')->assertOk();
        $this->getJson('/api/keuangan/me')->assertOk()
            ->assertJsonPath('data.role', 'bendahara')
            ->assertJsonPath('data.permissions.transactions', 'manage');
    }

    public function test_majelis_dan_pendeta_belum_boleh_akses_keuangan(): void
    {
        config(['keuangan.peran_viewer' => []]);

        foreach (['majelis', 'pendeta'] as $peran) {
            $this->actingAs($this->jemaat($peran));
            $this->get('/keuangan')->assertForbidden();
            $this->getJson('/api/keuangan/me')->assertForbidden();
            $this->getJson('/api/keuangan/categories')->assertForbidden();
        }
    }

    public function test_sekretariat_hanya_kas_sekretariat(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Sekretariat));

        $this->getJson('/api/keuangan/fund-requests')->assertOk();
        $this->getJson('/api/keuangan/transactions')->assertForbidden();
        $this->getJson('/api/keuangan/dashboard')->assertForbidden();
    }

    public function test_super_admin_adalah_admin_keuangan(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Admin));

        $this->getJson('/api/keuangan/me')->assertOk()->assertJsonPath('data.role', 'admin');
        $this->getJson('/api/keuangan/permissions')->assertOk();
    }
}
