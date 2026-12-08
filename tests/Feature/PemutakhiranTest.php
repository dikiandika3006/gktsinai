<?php

namespace Tests\Feature;

use App\Filament\Resources\DataUpdates\Pages\ListDataUpdates;
use App\Filament\Resources\DataUpdates\Pages\ViewDataUpdate;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Models\DataUpdate;
use App\Models\Family;
use App\Models\Member;
use App\Models\MemberEvent;
use App\Models\User;
use App\Notifications\DataUpdateMasukNotification;
use App\Services\PemutakhiranService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PemutakhiranTest extends TestCase
{
    use RefreshDatabase;

    private Family $kk;

    private Member $ayah;

    private Member $anak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['sij.geocode_on_save' => false]);

        $this->kk = Family::create(['address' => 'Jl. Lama 1']);
        $this->ayah = Member::create(['name' => 'AYAH PMT', 'gender' => 'L', 'family_id' => $this->kk->id, 'family_relation' => 'kepala',
            'birth_date' => '1970-01-01', 'membership_status' => 'anggota', 'phone' => '081234567890']);
        $this->anak = Member::create(['name' => 'ANAK PMT', 'gender' => 'P', 'family_id' => $this->kk->id, 'family_relation' => 'anak', 'membership_status' => 'anggota']);
        $this->kk->update(['head_member_id' => $this->ayah->id]);
        MemberEvent::create(['member_id' => $this->ayah->id, 'type' => 'baptis', 'data_status' => 'belum_diketahui']);
    }

    private function isian(array $ubah = []): array
    {
        return array_replace_recursive([
            'pengisi' => 'Ibu PMT',
            'setuju' => '1',
            'kk' => ['address' => 'Jl. Baru 2', 'phone' => ''],
            'members' => [
                $this->ayah->id => [
                    'name' => 'AYAH PMT', 'gender' => 'L', 'birth_place' => 'Malang', 'birth_date' => '1970-01-01',
                    'phone' => '0812-3456-7890', 'marriage_date' => '1995-06-01', 'keadaan' => 'ada',
                    'baptis' => ['status' => 'sudah', 'date' => '1980-04-06', 'church' => 'GKT Sinai'],
                    'sidi' => ['status' => 'sudah', 'date' => '', 'church' => ''],
                ],
                $this->anak->id => [
                    'name' => 'ANAK PMT', 'gender' => 'P', 'family_relation' => 'anak', 'birth_date' => '2001-02-03',
                    'keadaan' => 'pindah', 'catatan' => 'Menikah, tinggal di Surabaya',
                ],
            ],
            'baru' => [5 => ['name' => 'CUCU PMT', 'gender' => 'L', 'family_relation' => 'lainnya', 'birth_date' => '2024-01-01',
                'baptis' => ['status' => 'sudah', 'date' => '2024-05-05']]],
        ], $ubah);
    }

    public function test_alur_lengkap_link_isi_periksa_setujui(): void
    {
        Notification::fake();
        $admin = User::where('username', 'admin')->first();
        $this->actingAs($admin);
        $u = app(PemutakhiranService::class)->linkUntuk($this->kk);
        $this->assertSame($u->id, app(PemutakhiranService::class)->linkUntuk($this->kk)->id, 'Link aktif dipakai ulang');
        $this->assertStringContainsString('wa.me/6281234567890', app(PemutakhiranService::class)->waUrl($u));
        auth()->logout();

        // Keluarga membuka link (tanpa login) dan mengirim isian.
        $this->get("/perbarui/{$u->token}")->assertOk()->assertSee('AYAH PMT')->assertSee('ANAK PMT')->assertHeader('X-Robots-Tag');
        $this->post("/perbarui/{$u->token}", $this->isian())->assertRedirect("/perbarui/{$u->token}");
        $this->followingRedirects()->get("/perbarui/{$u->token}")->assertOk();

        $u->refresh();
        $this->assertSame('masuk', $u->status);
        $this->assertSame('Ibu PMT', $u->filled_by);
        Notification::assertSentTo($admin, DataUpdateMasukNotification::class);

        // Pemeriksaan: daftar perubahan & perhatian.
        $p = app(PemutakhiranService::class)->perubahan($u);
        $kolom = collect($p['baris'])->map(fn ($b) => $b['siapa'].':'.$b['kolom'])->all();
        $this->assertContains('AYAH PMT:Tempat lahir', $kolom);
        $this->assertContains('AYAH PMT:Baptis', $kolom);
        $this->assertNotContains('AYAH PMT:No. HP', $kolom, 'Nomor sama walau beda format');
        $this->assertStringContainsString('Surabaya', implode(' ', $p['perhatian']));

        $this->actingAs($admin);
        Livewire::test(ListDataUpdates::class)->assertOk()->assertSee($this->kk->code);
        Livewire::test(ViewDataUpdate::class, ['record' => $u->id])
            ->assertOk()->assertSee('Malang')->assertSee('CUCU PMT')
            ->callAction('setujui', ['catatan' => 'OK'])
            ->assertHasNoActionErrors();

        $this->assertSame('disetujui', $u->refresh()->status);
        Livewire::test(ListDataUpdates::class)->assertCanNotSeeTableRecords([$u])
            ->set('tableFilters.semua.isActive', true)->assertCanSeeTableRecords([$u]);
        // Riwayat tetap terlihat setelah disetujui (data lama tersimpan).
        $this->assertContains('AYAH PMT:Tempat lahir', collect($u->perubahan['baris'])->map(fn ($b) => $b['siapa'].':'.$b['kolom'])->all());
        Livewire::test(ViewDataUpdate::class, ['record' => $u->id])->assertOk()->assertSee('Malang')->assertSee('Tempat lahir');
        $ayah = $this->ayah->refresh();
        $this->assertSame('Malang', $ayah->birth_place);
        $this->assertSame('1995-06-01', $ayah->marriage_date->toDateString());
        $this->assertSame('sidi', $ayah->membership_status, 'Baptis & sidi "sudah" melengkapi status keanggotaan');
        $baptis = $ayah->events()->where('type', 'baptis')->sole();
        $this->assertSame(['1980-04-06', 'GKT Sinai', 'lengkap'], [$baptis->date->toDateString(), $baptis->church, $baptis->data_status]);
        $this->assertSame('belum_diketahui', $ayah->events()->where('type', 'sidi')->sole()->data_status);
        $this->assertSame('Jl. Baru 2', $this->kk->refresh()->address);

        $anak = $this->anak->refresh();
        $this->assertSame('2001-02-03', $anak->birth_date->toDateString());
        $this->assertSame($this->kk->id, $anak->family_id, 'Laporan pindah tidak memindah otomatis');
        $this->assertStringContainsString('Surabaya', $anak->notes);

        $cucu = Member::where('name', 'CUCU PMT')->sole();
        $this->assertSame([$this->kk->id, 'lainnya', 'baptis'], [$cucu->family_id, $cucu->family_relation, $cucu->membership_status]);

        // Setelah diperiksa, link tertutup.
        $this->post("/perbarui/{$u->token}", $this->isian())->assertStatus(410);
        $this->get("/perbarui/{$u->token}")->assertOk()->assertSee('sudah tidak berlaku');
    }

    public function test_link_kedaluwarsa_dan_anggota_kk_lain_diabaikan(): void
    {
        $lain = Member::create(['name' => 'ORANG LAIN', 'membership_status' => 'anggota']);
        $u = DataUpdate::create(['family_id' => $this->kk->id]);

        $this->post("/perbarui/{$u->token}", $this->isian(['members' => [$lain->id => ['name' => 'DIUBAH']]]))->assertRedirect();
        $this->assertArrayNotHasKey($lain->id, $u->refresh()->payload['members']);

        $this->post("/perbarui/{$u->token}", ['pengisi' => 'X'])->assertSessionHasErrors('setuju');

        $u->update(['expires_at' => now()->subDay()]);
        $this->get("/perbarui/{$u->token}")->assertSee('Masa berlaku link sudah habis');
        $this->get('/perbarui/tokentidakada')->assertNotFound();
    }

    public function test_tombol_di_halaman_kk_dan_hak_akses(): void
    {
        $this->actingAs(User::where('username', 'admin')->first());
        Livewire::test(ViewFamily::class, ['record' => $this->kk->id])->callAction('pemutakhiran')->assertRedirect();
        $this->assertSame(1, DataUpdate::where('family_id', $this->kk->id)->count());

        Livewire::test(ListDataUpdates::class)->callAction('buat_massal', [])->assertHasNoActionErrors();
        $this->assertSame(1, DataUpdate::where('family_id', $this->kk->id)->count(), 'Tidak dobel');

        // Jemaat baru: nama mirip terdeteksi; bila memilih KK lama, tidak membuat KK baru.
        $this->assertContains($this->ayah->id, ListDataUpdates::mirip('Ayah P.M.T')->pluck('id')->all());
        $this->assertEmpty(ListDataUpdates::mirip('Yohanes Pendatang'));
        Livewire::test(ListDataUpdates::class)->callAction('jemaat_baru', ['name' => 'Ayah PMT', 'family_id' => $this->kk->id])->assertHasNoActionErrors();
        $this->assertSame(1, DataUpdate::where('family_id', $this->kk->id)->count());

        $jmlKk = Family::count();
        Livewire::test(ListDataUpdates::class)
            ->callAction('jemaat_baru', ['name' => 'Yohanes Pendatang', 'gender' => 'L', 'phone' => '0812 1111 2222'])
            ->assertHasNoActionErrors()->assertRedirect();
        $baru = Member::where('name', 'Yohanes Pendatang')->sole();
        $this->assertSame(['kepala', 'simpatisan', '+6281211112222'], [$baru->family_relation, $baru->membership_status, $baru->phone]);
        $this->assertSame($jmlKk + 1, Family::count());
        $u = DataUpdate::where('family_id', $baru->family_id)->sole();
        $this->assertStringContainsString('wa.me/6281211112222', app(PemutakhiranService::class)->waUrl($u));
        $this->get("/perbarui/{$u->token}")->assertOk()->assertSee('Yohanes Pendatang');

        // Cari dulu: KK ditemukan lewat nama kepala, nama anggota, atau ID KK.
        $this->assertArrayHasKey($this->kk->id, ListDataUpdates::cariKk('ayah pmt'));
        $this->assertStringContainsString('anggota: ANAK PMT', ListDataUpdates::cariKk('anak pmt')[$this->kk->id]);
        $this->assertArrayHasKey($this->kk->id, ListDataUpdates::cariKk($this->kk->code));

        // Salah ketik: hapus link sekaligus KK & jemaat baru tsb; KK lama hanya linknya yang terhapus.
        Livewire::test(ViewDataUpdate::class, ['record' => $u->id])
            ->callAction('delete', ['hapus_kk' => true])->assertHasNoActionErrors();
        $this->assertNull(Member::where('name', 'Yohanes Pendatang')->first());
        $this->assertSame($jmlKk, Family::count());
        $lama = DataUpdate::where('family_id', $this->kk->id)->sole();
        Livewire::test(ListDataUpdates::class)->callTableAction('delete', $lama)->assertHasNoTableActionErrors();
        $this->assertSame(0, DataUpdate::where('family_id', $this->kk->id)->count());
        $this->assertNotNull($this->kk->fresh(), 'KK lama tidak ikut terhapus');

        // Buat link untuk KK yang dipilih saja.
        $lain = Family::has('members')->whereKeyNot($this->kk->id)->doesntHave('dataUpdates')->first();
        $jmlLink = DataUpdate::count();
        Livewire::test(ListDataUpdates::class)->callAction('buat_massal', ['family_ids' => [$this->kk->id]])->assertHasNoActionErrors();
        $this->assertSame($jmlLink + 1, DataUpdate::count());
        $this->assertSame(1, DataUpdate::where('family_id', $this->kk->id)->count());
        if ($lain) {
            $this->assertSame(0, DataUpdate::where('family_id', $lain->id)->count(), 'KK yang tidak dipilih tidak dibuatkan link');
        }

        $penyambut = User::create(['name' => 'Penyambut', 'username' => 'penyambut-uji', 'email' => 'p@uji.test', 'password' => 'rahasia123', 'is_active' => true]);
        $penyambut->assignRole('penyambut');
        $this->actingAs($penyambut);
        $this->get('/admin/pemutakhiran-data')->assertForbidden();
    }
}
