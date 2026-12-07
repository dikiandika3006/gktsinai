<?php

namespace Tests\Feature\Keuangan;

use App\Keuangan\Enums\UserRole;
use App\Keuangan\Models\OfferingReport;
use App\Keuangan\Models\TitheMember;
use App\Keuangan\Models\Transaction;
use App\Keuangan\Services\PenandaNamaService;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Penandaan nama pemberi/pihak ke jemaat: hanya kolom penanda yang berubah. */
class PenandaNamaTest extends TestCase
{
    use PenggunaKeuangan;
    use RefreshDatabase;

    private function jemaat(string $nama, ?string $code = null): Member
    {
        return Member::create(['name' => $nama, 'code' => $code ?? 'J'.random_int(10000, 99999), 'membership_status' => 'sidi', 'activity_status' => 'aktif']);
    }

    public function test_kemiripan_ejaan(): void
    {
        $k = fn (string $s) => PenandaNamaService::kata($s);

        $this->assertGreaterThanOrEqual(0.8, PenandaNamaService::skor($k('Lim Ik Mei'), $k('Lie Ik Mei')));
        $this->assertSame(1.0, PenandaNamaService::skor($k('Bpk. Dedy Desrany Reppy'), $k('Dedy Desrany Reppy')));
        $this->assertGreaterThanOrEqual(0.9, PenandaNamaService::skor($k('Johanes Tjahjadi'), $k('Yohanes Cahyadi')));
        $this->assertLessThan(PenandaNamaService::SARAN_MIN, PenandaNamaService::skor($k('Johan Yudo'), $k('Johan Christian Tanwijaya')));
        $this->assertSame(88, PenandaNamaService::kodePerpuluhan('088/OPAW'));
        $this->assertSame(5, PenandaNamaService::kodePerpuluhan('005 - Ida Ningsih'));
        $this->assertNull(PenandaNamaService::kodePerpuluhan('Ibadah 2'));
    }

    public function test_tandai_hanya_mengisi_penanda_tanpa_mengubah_mutasi(): void
    {
        $lie = $this->jemaat('Lie Ik Mei');
        $a = Transaction::factory()->create(['counterparty' => 'Lie Ik Mei']);
        $b = Transaction::factory()->create(['counterparty' => 'Lim Ik Mei']);
        $lain = Transaction::factory()->create(['counterparty' => 'QRIS']);
        $sebelum = DB::table('transactions')->orderBy('id')->get()->map(fn ($r) => collect((array) $r)->except('member_id')->all());
        $log = DB::table('activity_logs')->count();

        $this->actingAs($this->userKeuangan(UserRole::Bendahara));
        $daftar = $this->getJson('/api/keuangan/penanda-nama')->assertOk()->json('belum');
        $kelompok = collect($daftar)->first(fn ($g) => collect($g['items'])->pluck('kunci')->contains('n:lim ik mei'));
        $this->assertSame($lie->id, $kelompok['saran'][0]['id'], 'Lim Ik Mei disarankan ke Lie Ik Mei');

        $this->postJson('/api/keuangan/penanda-nama', ['kunci' => ['n:lie ik mei', 'n:lim ik mei'], 'member_id' => $lie->id])->assertOk();
        $this->postJson('/api/keuangan/penanda-nama', ['kunci' => ['n:qris'], 'abaikan' => true])->assertOk();

        $this->assertSame($lie->id, $a->fresh()->member_id);
        $this->assertSame($lie->id, $b->fresh()->member_id);
        $this->assertNull($lain->fresh()->member_id);
        // Semua kolom lain (nominal, tanggal, teks nama, updated_at) persis sama; tidak ada log aktivitas baru.
        $sesudah = DB::table('transactions')->orderBy('id')->get()->map(fn ($r) => collect((array) $r)->except('member_id')->all());
        $this->assertEquals($sebelum, $sesudah);
        $this->assertSame($log, DB::table('activity_logs')->count());

        // Mutasi baru dengan ejaan yang sudah dikenal langsung tertaut.
        $baru = Transaction::factory()->create(['counterparty' => 'LIM IK MEI.']);
        $this->assertSame($lie->id, $baru->member_id);

        // Lepas: penanda hilang lagi.
        $this->deleteJson('/api/keuangan/penanda-nama', ['kunci' => ['n:lim ik mei']])->assertOk();
        $this->assertNull($b->fresh()->member_id);
        $this->assertSame($lie->id, $a->fresh()->member_id);
    }

    public function test_nomor_perpuluhan_menautkan_semua_tulisan_bernomor(): void
    {
        $ida = $this->jemaat('Ida Ningsih');
        $t = TitheMember::create(['code' => 5, 'name' => 'Ida Ningsih', 'alias' => 'IDN', 'is_active' => true]);
        $x = Transaction::factory()->create(['counterparty' => '005/IDN']);
        $y = Transaction::factory()->create(['counterparty' => '005 - Ida Ningsih']);
        $report = OfferingReport::create(['service_date' => now()->toDateString(), 'period_start' => now()->toDateString(), 'period_end' => now()->toDateString(), 'created_by' => null]);
        $line = $report->lines()->create(['section' => 'perpuluhan', 'label' => 'Perpuluhan', 'name' => '5', 'amount' => 100000, 'sort_order' => 1]);

        $this->actingAs($this->userKeuangan(UserRole::Admin));
        $this->postJson('/api/keuangan/penanda-nama', ['kunci' => ['t:'.$t->id], 'member_id' => $ida->id])->assertOk();

        $this->assertSame($ida->id, $t->fresh()->member_id);
        $this->assertSame($ida->id, $x->fresh()->member_id);
        $this->assertSame($ida->id, $y->fresh()->member_id);
        $this->assertSame($ida->id, $line->fresh()->member_id);
        $this->assertSame('100000.00', $line->fresh()->amount);
    }

    public function test_hanya_admin_dan_bendahara(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Sekretariat));
        $this->getJson('/api/keuangan/penanda-nama')->assertForbidden();
        $this->postJson('/api/keuangan/penanda-nama', ['kunci' => ['n:x'], 'abaikan' => true])->assertForbidden();
        $this->getJson('/api/keuangan/penanda-nama/jemaat?q=ida')->assertForbidden();
    }
}
