<?php

namespace Tests\Feature;

use Filament\Actions\Testing\TestAction;
use App\Filament\Resources\Families\Pages\CreateFamily;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Filament\Resources\Guests\Pages\CreateGuest;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Filament\Resources\Visits\Pages\ListVisits;
use App\Models\Family;
use App\Models\Guest;
use App\Models\Member;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Input cepat: KK + anggota sekaligus, catat kunjungan langsung, tamu beruntun, ubah di tabel, dashboard. */
class InputCepatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    private function as(string $email): User
    {
        $u = User::where('email', $email)->firstOrFail();
        $this->actingAs($u);

        return $u;
    }

    public function test_kk_baru_dengan_anggota_sekaligus(): void
    {
        $this->as('sekretariat@gktsinai.test');

        Livewire::test(CreateFamily::class)
            ->fillForm([
                'address' => 'Jl. Uji No. 1',
                'anggota_baru' => [
                    ['name' => 'Bapak Uji', 'family_relation' => 'kepala', 'gender' => 'L', 'birth_date' => '1970-01-01', 'phone' => null, 'membership_status' => 'sidi'],
                    ['name' => 'Ibu Uji', 'family_relation' => 'istri', 'gender' => 'P', 'birth_date' => null, 'phone' => '0812 3333 4444', 'membership_status' => 'sidi'],
                    ['name' => 'Anak Uji', 'family_relation' => 'anak', 'gender' => null, 'birth_date' => null, 'phone' => null, 'membership_status' => 'simpatisan'],
                ],
            ])
            ->call('create')->assertHasNoFormErrors();

        $kk = Family::where('address', 'Jl. Uji No. 1')->firstOrFail();
        $this->assertSame(3, $kk->members()->count());
        $this->assertSame('Bapak Uji', $kk->head->name);
        $this->assertSame('+6281233334444', Member::where('name', 'Ibu Uji')->value('phone'));
    }

    public function test_catat_kunjungan_langsung_dengan_laporan(): void
    {
        $u = $this->as('pendeta@gktsinai.test');
        $kk = Family::has('members')->firstOrFail();
        $hadir = $kk->members()->pluck('id')->take(1)->all();

        Livewire::test(ListVisits::class)
            ->callAction('catat', [
                'family_id' => $kk->id, 'type' => 'rutin', 'realized_date' => today()->toDateString(), 'team' => [$u->id],
                'attendee_member_ids' => $hadir, 'conversation' => 'Ngobrol soal keluarga', 'prayer_points' => 'Kesehatan',
            ])
            ->assertHasNoActionErrors();

        $v = Visit::where('family_id', $kk->id)->latest('id')->firstOrFail();
        $this->assertSame('selesai', $v->status);
        $this->assertSame('Ngobrol soal keluarga', $v->report->conversation);
        $this->assertTrue($v->team()->whereKey($u->id)->exists());
    }

    public function test_tamu_beruntun_mempertahankan_tanggal(): void
    {
        $this->as('sekretariat@gktsinai.test');

        Livewire::test(CreateGuest::class)
            ->fillForm(['name' => 'Tamu Satu', 'first_visit_at' => '2026-12-06'])
            ->call('create', another: true)->assertHasNoFormErrors()
            ->assertSchemaStateSet(['name' => null, 'first_visit_at' => '2026-12-06']);

        $this->assertTrue(Guest::where('name', 'Tamu Satu')->exists());
    }

    public function test_ubah_hubungan_jadi_kepala_di_tabel(): void
    {
        $this->as('sekretariat@gktsinai.test');
        $kk = Family::whereNotNull('head_member_id')->whereHas('members', fn ($m) => $m->tercatat(), '>', 1)->firstOrFail();
        $lama = $kk->head_member_id;
        $baru = $kk->members()->tercatat()->whereKeyNot($lama)->firstOrFail();

        Livewire::test(ListMembers::class)
            ->callAction(TestAction::make('ubah_hubungan')->table($baru), ['family_relation' => 'kepala']);

        $this->assertSame($baru->id, $kk->fresh()->head_member_id);
        $this->assertSame('lainnya', Member::find($lama)->family_relation);

        Livewire::test(ListMembers::class)
            ->callAction(TestAction::make('ubah_keaktifan')->table($baru), ['activity_status' => 'pasif']);
        $this->assertSame('pasif', $baru->fresh()->activity_status);
    }

    public function test_halaman_tampil(): void
    {
        $this->as('sekretariat@gktsinai.test');
        $m = Member::whereNotNull('family_id')->firstOrFail();

        $this->get('/admin')->assertOk()->assertSee('KK baru + anggota')->assertSee('Perlu ditindaklanjuti');
        Livewire::test(ViewMember::class, ['record' => $m->id])->assertOk();
        Livewire::test(ViewFamily::class, ['record' => $m->family_id])->assertOk();
    }

    public function test_dashboard_pendeta_ada_catat_kunjungan(): void
    {
        $this->as('pendeta@gktsinai.test');
        $this->get('/admin')->assertOk()->assertSee('Catat kunjungan');
        $this->get('/admin/kunjungan?action=catat')->assertOk();
    }

    public function test_penyambut_tidak_bisa_ubah_di_tabel(): void
    {
        $this->as('penyambut@gktsinai.test');
        $m = Member::tercatat()->firstOrFail();
        $awal = $m->activity_status;
        try {
            Livewire::test(ListMembers::class)->callAction(TestAction::make('ubah_keaktifan')->table($m), ['activity_status' => $awal === 'aktif' ? 'pasif' : 'aktif']);
        } catch (\Throwable) {
        }
        $this->assertSame($awal, $m->fresh()->activity_status);
    }
}
