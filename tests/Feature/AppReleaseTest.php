<?php

namespace Tests\Feature;

use App\Models\AppRelease;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppReleaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake(AppRelease::DISK);
    }

    private function release(int $code, bool $mandatory = false, bool $active = true): AppRelease
    {
        Storage::disk(AppRelease::DISK)->put("apk/v{$code}.apk", "apk-{$code}");
        $r = new AppRelease(['version_code' => $code, 'version_name' => "v{$code}", 'path' => "apk/v{$code}.apk", 'is_mandatory' => $mandatory, 'is_active' => $active]);
        $r->fillFileInfo();
        $r->save();

        return $r;
    }

    public function test_versi_terbaru_dan_wajib_update(): void
    {
        $this->getJson('/api/app/versi?current=1')->assertOk()->assertJson(['available' => false]);

        $this->release(2, mandatory: true);
        $r3 = $this->release(3);
        $this->release(4, active: false);

        $this->getJson('/api/app/versi?current=1')->assertOk()->assertJson([
            'available' => true, 'version_code' => 3, 'mandatory' => true,
            'size' => strlen('apk-3'), 'sha256' => hash('sha256', 'apk-3'),
        ]);
        // Sudah melewati versi wajib: update tidak wajib lagi.
        $this->getJson('/api/app/versi?current=2')->assertJson(['available' => true, 'mandatory' => false]);
        $this->getJson('/api/app/versi?current=3')->assertJson(['available' => false]);

        $this->get(route('app.download', $r3))->assertOk()->assertDownload('gktsinai-absensi-v3.apk');
        $this->get(route('app.download', AppRelease::where('version_code', 4)->first()))->assertNotFound();
    }

    public function test_tebak_versi_dari_nama_file(): void
    {
        $this->assertSame([57, '1.57'], AppRelease::guessFromFilename('gktsinai-absensi-v1.57-c57-release.apk'));
        $this->assertSame([60, '1.60'], AppRelease::guessFromFilename('gktsinai-absensi-v1.60-c60-release (1).apk'));
        $this->assertSame([null, null], AppRelease::guessFromFilename('app-release.apk'));
    }

    public function test_halaman_hanya_super_admin(): void
    {
        $this->actingAs(User::where('username', 'admin')->firstOrFail());
        $this->get('/admin/aplikasi-android')->assertOk();

        $this->flushSession();
        $sek = User::factory()->create(['is_active' => true]);
        $sek->assignRole('sekretariat');
        $this->actingAs($sek);
        $this->get('/admin/aplikasi-android')->assertForbidden();
    }
}
