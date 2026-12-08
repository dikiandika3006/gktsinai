<?php

namespace Tests\Feature;

use App\Filament\Resources\DataUpdates\Pages\ListDataUpdates;
use App\Filament\Widgets\BirthdayWidget;
use App\Models\DataUpdate;
use App\Models\Family;
use App\Models\Member;
use App\Models\User;
use App\Services\PemutakhiranService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class UcapanDanPengingatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Member $ayah;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['sij.geocode_on_save' => false]);
        $this->admin = User::where('username', 'admin')->first();

        $kk = Family::create(['address' => 'Jl. Uji']);
        $this->ayah = Member::create(['name' => 'BAPAK ULTAH', 'gender' => 'L', 'family_id' => $kk->id, 'family_relation' => 'kepala',
            'birth_date' => today()->subYears(50)->toDateString(), 'marriage_date' => today()->subYears(25)->toDateString(),
            'membership_status' => 'sidi', 'phone' => '081299998888']);
        $kk->update(['head_member_id' => $this->ayah->id]);
    }

    public function test_pengingat_link_yang_belum_diisi(): void
    {
        $this->actingAs($this->admin);
        $svc = app(PemutakhiranService::class);
        $u = $svc->linkUntuk($this->ayah->family);
        $this->assertStringNotContainsString('Mengingatkan', $svc->pesanWa($u));

        $u->update(['sent_at' => now()->subDays(8)]);
        $this->assertTrue($svc->perluDiingatkan($u));
        $this->assertStringContainsString('Mengingatkan kembali', $svc->pesanWa($u));

        Livewire::test(ListDataUpdates::class)
            ->set('tableFilters.ingatkan.isActive', true)->assertCanSeeTableRecords([$u])
            ->assertTableActionHasLabel('wa', 'Ingatkan WA', $u);

        // Kedaluwarsa: bisa diperpanjang.
        $u->update(['expires_at' => now()->subDay()]);
        Livewire::test(ListDataUpdates::class)->callTableAction('perpanjang', $u);
        $this->assertTrue($u->refresh()->bisaDiisi());

        // Dari HP: pesan kiriman ulang juga berbunyi "mengingatkan".
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/kk/{$this->ayah->family_id}/pemutakhiran")->assertOk()
            ->assertJsonPath('pesan', fn ($p) => str_contains($p, 'Mengingatkan kembali'));
    }

    public function test_ucapan_ulang_tahun_lewat_wa(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(BirthdayWidget::class)->assertSee('BAPAK ULTAH')
            ->assertSee('wa.me/6281299998888', false)
            ->assertSee(rawurlencode('Selamat ulang tahun yang ke-50'), false)
            ->assertSee(rawurlencode('Selamat ulang tahun pernikahan yang ke-25'), false);

        Sanctum::actingAs($this->admin);
        $r = collect($this->getJson('/api/ulang-tahun')->assertOk()->json())->firstWhere('id', $this->ayah->id);
        $this->assertSame('+6281299998888', $r['nomor']);
        $this->assertStringContainsString('Bapak%20BAPAK%20ULTAH', $r['wa_url']);
    }
}
