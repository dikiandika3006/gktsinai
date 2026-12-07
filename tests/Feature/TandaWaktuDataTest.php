<?php

namespace Tests\Feature;

use App\Filament\Resources\Families\Pages\ListFamilies;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Models\DataUpdate;
use App\Models\Family;
use App\Models\Member;
use App\Models\MemberEvent;
use App\Models\User;
use App\Services\PemutakhiranService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class TandaWaktuDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_diubah_dan_dimutakhirkan_tercatat(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin);

        Carbon::setTestNow('2026-01-05 10:00');
        $kk = Family::create(['address' => 'Jl. Uji 1']);
        $m = Member::create(['name' => 'UJI WAKTU', 'family_id' => $kk->id, 'family_relation' => 'kepala']);
        $kk->update(['head_member_id' => $m->id]);
        $this->assertSame('2026-01-05 10:00', $m->data_diubah_at->format('Y-m-d H:i'));
        $this->assertSame($admin->id, $m->data_diubah_oleh);

        // Kolom sistem (geocoding) tidak dihitung sebagai perubahan data.
        Carbon::setTestNow('2026-02-01 08:00');
        $kk->refresh()->forceFill(['geocode_status' => 'gagal', 'geocoded_at' => now()])->save();
        $this->assertSame('2026-01-05', $kk->refresh()->data_diubah_at->toDateString());

        // Edit data & riwayat sakramen menandai diubah.
        Carbon::setTestNow('2026-03-01 09:30');
        $kk->update(['address' => 'Jl. Uji 2']);
        $this->assertSame('2026-03-01', $kk->refresh()->data_diubah_at->toDateString());
        Carbon::setTestNow('2026-04-01 09:30');
        MemberEvent::create(['member_id' => $m->id, 'type' => 'baptis', 'date' => '2000-01-01', 'data_status' => 'lengkap']);
        $this->assertSame('2026-04-01', $m->refresh()->data_diubah_at->toDateString());

        // Pemutakhiran disetujui: KK tercatat dimutakhirkan.
        Carbon::setTestNow('2026-05-10 11:00');
        $u = DataUpdate::create(['family_id' => $kk->id]);
        $svc = app(PemutakhiranService::class);
        $svc->simpan($u, $svc->isianAwal($u), 'Uji');
        $svc->terapkan($u->refresh(), $admin);
        $kk->refresh();
        $this->assertSame('2026-05-10', $kk->dimutakhirkan_at->toDateString());
        $this->assertSame($admin->id, $kk->dimutakhirkan_oleh);

        Carbon::setTestNow();
        Livewire::test(ViewFamily::class, ['record' => $kk->id])->assertOk()->assertSee('Terakhir dimutakhirkan keluarga')->assertSee('10 Mei 2026');
        Livewire::test(ViewMember::class, ['record' => $m->id])->assertOk()->assertSee('Data terakhir diubah')->assertSee('10 Mei 2026');
        Livewire::test(ListFamilies::class)->filterTable('kemutakhiran', 'belum')->assertCanNotSeeTableRecords([$kk])
            ->filterTable('kemutakhiran', 'baru')->assertCanSeeTableRecords([$kk]);
    }
}
