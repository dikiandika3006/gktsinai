<?php

namespace Tests\Feature;

use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Hapus jemaat & gabungkan data dobel. */
class HapusJemaatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@gktsinai.test')->firstOrFail());
    }

    public function test_gabungkan_data_dobel_memindah_riwayat(): void
    {
        $f = Family::create(['address' => 'Jl. Uji']);
        $benar = Member::create(['name' => 'Wilson Halmoan', 'family_id' => $f->id, 'membership_status' => 'simpatisan', 'activity_status' => 'aktif']);
        $dobel = Member::create(['name' => 'Wilson Ucok Manihuruk', 'alias' => 'Ucok', 'phone' => '081234567890', 'membership_status' => 'simpatisan', 'activity_status' => 'aktif']);
        DB::table('member_events')->insert(['member_id' => $dobel->id, 'type' => 'baptis', 'data_status' => 'lengkap', 'created_at' => now(), 'updated_at' => now()]);

        Livewire::test(ViewMember::class, ['record' => $dobel->id])
            ->callAction('gabungkan', ['simpan_id' => $benar->id])
            ->assertHasNoActionErrors();

        $this->assertNull(Member::find($dobel->id));
        $benar->refresh();
        $this->assertSame('Ucok', $benar->alias);
        $this->assertSame('+6281234567890', $benar->phone);
        $this->assertSame($f->id, $benar->family_id);
        $this->assertSame(1, DB::table('member_events')->where('member_id', $benar->id)->count());
    }

    public function test_hapus_jemaat_dari_halaman_ubah(): void
    {
        $m = Member::create(['name' => 'Salah Ketik', 'membership_status' => 'simpatisan', 'activity_status' => 'aktif']);

        Livewire::test(EditMember::class, ['record' => $m->id])->callAction(DeleteAction::class);

        $this->assertNull(Member::find($m->id));
    }

    public function test_peran_lain_tidak_bisa_hapus_atau_gabung(): void
    {
        $m = Member::create(['name' => 'Coba', 'membership_status' => 'simpatisan', 'activity_status' => 'aktif']);
        $u = User::factory()->create();
        $u->assignRole('pendeta');
        $this->actingAs($u);

        Livewire::test(ViewMember::class, ['record' => $m->id])
            ->assertActionHidden('gabungkan')
            ->assertActionHidden('delete');
        $this->assertFalse(auth()->user()->can('delete', $m));
    }
}
