<?php

namespace Tests\Feature;

use App\Filament\Pages\Pertumbuhan;
use App\Models\Family;
use App\Models\Member;
use App\Models\MemberEvent;
use App\Models\Region;
use App\Models\User;
use App\Services\StatistikTahunanService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StatistikTahunanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['sij.geocode_on_save' => false]);
        $this->actingAs(User::where('username', 'admin')->first());
    }

    public function test_hitung_ringkasan_umur_wilayah_dan_mutasi(): void
    {
        $tahun = now()->year;
        $r = Region::create(['name' => 'Wilayah Uji']);
        $kk = Family::create(['region_id' => $r->id]);
        $ayah = Member::create(['name' => 'AYAH ST', 'gender' => 'L', 'birth_date' => now()->subYears(45), 'family_id' => $kk->id, 'membership_status' => 'sidi']);
        $anak = Member::create(['name' => 'ANAK ST', 'gender' => 'P', 'birth_date' => now()->subYears(3), 'family_id' => $kk->id, 'membership_status' => 'simpatisan']);
        Member::create(['name' => 'ALM ST', 'gender' => 'L', 'family_id' => $kk->id, 'membership_status' => 'meninggal']);
        $kk->update(['head_member_id' => $ayah->id]);
        MemberEvent::create(['member_id' => $anak->id, 'type' => 'baptis', 'date' => now()->startOfYear()->addDays(10), 'data_status' => 'lengkap']);
        MemberEvent::create(['member_id' => $ayah->id, 'type' => 'baptis', 'date' => now()->startOfYear()->addDays(5), 'data_status' => 'lengkap']);
        MemberEvent::create(['member_id' => $ayah->id, 'type' => 'nikah', 'date' => now()->subYears(1)->startOfYear(), 'data_status' => 'lengkap']);

        $s = app(StatistikTahunanService::class)->hitung($tahun);

        $w = collect($s['wilayah'])->firstWhere('wilayah', 'Wilayah Uji');
        $this->assertSame([1, 2, 1, 1, 1], [$w['kk'], $w['jiwa'], $w['L'], $w['P'], $w['sidi']], 'Yang meninggal tidak dihitung');
        $this->assertSame(['ANAK ST'], array_column($s['mutasi']['daftar']['baptis_anak'], 'nama'));
        $this->assertSame(['AYAH ST'], array_column($s['mutasi']['daftar']['baptis_dewasa'], 'nama'));
        $this->assertSame([], $s['mutasi']['daftar']['nikah'], 'Nikah tahun lalu tidak masuk');
        $anakUmur = collect($s['umur'])->firstWhere('label', 'Anak (0-12)');
        $this->assertGreaterThanOrEqual(1, $anakUmur['P']);
    }

    public function test_halaman_dan_pdf(): void
    {
        Livewire::test(Pertumbuhan::class)->assertOk()
            ->set('tab', 'tahunan')->assertSee('Komposisi umur')->assertSee('Per wilayah')
            ->set('tahun', now()->year - 1)->assertSee('Mutasi '.(now()->year - 1))
            ->set('tahun', 1900)->assertSet('tahun', 2000);

        $this->get('/pdf/tahunan?tahun='.now()->year)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/pdf/tahunan?tahun='.(now()->year + 1))->assertNotFound();
        $this->get('/admin/target-pertumbuhan')->assertOk();
    }
}
