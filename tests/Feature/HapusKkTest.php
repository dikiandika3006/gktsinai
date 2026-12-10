<?php

namespace Tests\Feature;

use App\Filament\Resources\Families\Pages\EditFamily;
use App\Filament\Resources\Families\Pages\ListFamilies;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** KK hanya boleh dihapus bila kosong: tanpa anggota (status apa pun) dan tanpa riwayat visitasi. */
class HapusKkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@gktsinai.test')->firstOrFail());
    }

    private function kk(int $anggota = 0, string $status = 'sidi'): Family
    {
        $f = Family::create(['address' => 'Jl. Uji']);
        for ($i = 0; $i < $anggota; $i++) {
            Member::create(['name' => "Anggota {$i}", 'family_id' => $f->id, 'membership_status' => $status, 'activity_status' => 'aktif']);
        }

        return $f;
    }

    public function test_kk_kosong_bisa_dihapus(): void
    {
        $f = $this->kk();

        $this->assertNull($f->alasanTidakBisaDihapus());
        Livewire::test(EditFamily::class, ['record' => $f->getRouteKey()])->callAction('delete');
        $this->assertModelMissing($f);
    }

    public function test_kk_berisi_anggota_ditolak_di_semua_lapis(): void
    {
        // Anggota yang sudah meninggal pun tetap dihitung.
        $f = $this->kk(1, 'meninggal');

        $this->assertStringContainsString('1 anggota', $f->alasanTidakBisaDihapus());

        // Tombol di halaman: nonaktif.
        Livewire::test(EditFamily::class, ['record' => $f->getRouteKey()])->assertActionDisabled('delete');

        // Model menolak.
        try {
            $f->delete();
            $this->fail('KK berisi anggota seharusnya tidak bisa dihapus');
        } catch (\DomainException) {
        }

        // Database menolak (lewat query langsung, tanpa model).
        try {
            DB::table('families')->where('id', $f->id)->delete();
            $this->fail('Database seharusnya menolak');
        } catch (QueryException) {
        }

        $this->assertModelExists($f);
        $this->assertSame($f->id, Member::where('name', 'Anggota 0')->value('family_id'));
    }

    public function test_kk_kosong_dengan_riwayat_visitasi_ditolak(): void
    {
        $f = $this->kk();
        Visit::create(['family_id' => $f->id, 'type' => 'rutin', 'status' => 'rencana', 'planned_date' => now()->toDateString()]);

        $this->assertStringContainsString('riwayat visitasi', $f->alasanTidakBisaDihapus());
        $this->expectException(\DomainException::class);
        $f->delete();
    }

    public function test_hapus_massal_hanya_kk_kosong(): void
    {
        $kosong = $this->kk();
        $berisi = $this->kk(2);

        Livewire::test(ListFamilies::class)->callTableBulkAction('hapus_kk_kosong', [$kosong, $berisi]);

        $this->assertModelMissing($kosong);
        $this->assertModelExists($berisi);
        $this->assertSame(2, $berisi->members()->count());
    }

    public function test_hanya_super_admin_dan_sekretariat(): void
    {
        $f = $this->kk();
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('majelis');
        $this->assertFalse($u->can('delete', $f));
        $this->assertTrue(User::where('email', 'admin@gktsinai.test')->firstOrFail()->can('delete', $f));
    }
}
