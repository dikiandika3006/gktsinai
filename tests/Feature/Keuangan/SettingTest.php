<?php

namespace Tests\Feature\Keuangan;

use App\Keuangan\Enums\UserRole;
use App\Keuangan\Models\ActivityLog;
use App\Keuangan\Models\AppSetting;
use App\Keuangan\Models\CashAccount;
use App\Keuangan\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingTest extends TestCase
{
    use PenggunaKeuangan;
    use RefreshDatabase;

    private function actingAsRole(UserRole $role): User
    {
        $user = $this->userKeuangan($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_only_admin_can_manage_settings(): void
    {
        $this->actingAsRole(UserRole::Bendahara);

        $this->getJson('/api/keuangan/settings')->assertForbidden();
        $this->putJson('/api/keuangan/settings', ['dashboard_cash_account_id' => null])->assertForbidden();
    }

    public function test_default_shows_all_accounts(): void
    {
        $this->actingAsRole(UserRole::Admin);

        $this->getJson('/api/keuangan/settings')->assertOk()->assertJsonPath('dashboard_cash_account_id', null);
    }

    public function test_dashboard_balance_cards_follow_selected_account(): void
    {
        $bank = CashAccount::factory()->create(['name' => 'Rekening Gereja', 'opening_balance' => 1_000_000]);
        $petty = CashAccount::factory()->create(['opening_balance' => 200_000]);
        Transaction::factory()->create(['cash_account_id' => $bank->id, 'amount' => 500_000, 'date' => now()->startOfMonth()->subDays(3)->toDateString()]);
        Transaction::factory()->create(['cash_account_id' => $bank->id, 'amount' => 300_000, 'date' => now()->toDateString()]);
        Transaction::factory()->create(['cash_account_id' => $petty->id, 'amount' => 100_000, 'date' => now()->toDateString()]);

        $this->actingAsRole(UserRole::Admin);

        $this->getJson('/api/keuangan/dashboard')
            ->assertOk()
            ->assertJsonPath('total_balance', 2_100_000)
            ->assertJsonPath('balance_scope.cash_account_id', null)
            ->assertJsonCount(2, 'balances');

        $this->putJson('/api/keuangan/settings', ['dashboard_cash_account_id' => $bank->id])
            ->assertOk()
            ->assertJsonPath('dashboard_cash_account_id', $bank->id);

        $data = $this->getJson('/api/keuangan/dashboard')->assertOk()->json();
        $this->assertEquals(1_800_000, $data['total_balance']);
        $this->assertEquals(1_500_000, $data['balance_opening']);
        $this->assertSame(['cash_account_id' => $bank->id, 'name' => 'Rekening Gereja'], $data['balance_scope']);
        $this->assertCount(1, $data['balances']);
        $this->assertSame($bank->id, $data['balances'][0]['id']);
        // Angka di luar kartu saldo tetap gabungan semua kas.
        $this->assertEquals(2_100_000, $data['resilience']['balance']);

        $this->putJson('/api/keuangan/settings', ['dashboard_cash_account_id' => null])->assertOk();
        $this->getJson('/api/keuangan/dashboard')->assertJsonPath('total_balance', 2_100_000)->assertJsonCount(2, 'balances');
    }

    public function test_rejects_unknown_account_and_falls_back_when_deleted(): void
    {
        $this->actingAsRole(UserRole::Admin);

        $this->putJson('/api/keuangan/settings', ['dashboard_cash_account_id' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('dashboard_cash_account_id');

        $account = CashAccount::factory()->create();
        $this->putJson('/api/keuangan/settings', ['dashboard_cash_account_id' => $account->id])->assertOk();
        $account->delete();

        $this->getJson('/api/keuangan/settings')->assertJsonPath('dashboard_cash_account_id', null);
        $this->getJson('/api/keuangan/dashboard')->assertOk()->assertJsonPath('balance_scope.cash_account_id', null);
    }

    public function test_setting_changes_are_logged(): void
    {
        $account = CashAccount::factory()->create();
        $this->actingAsRole(UserRole::Admin);

        $this->putJson('/api/keuangan/settings', ['dashboard_cash_account_id' => $account->id])->assertOk();
        $this->putJson('/api/keuangan/settings', ['dashboard_cash_account_id' => null])->assertOk();

        $logs = ActivityLog::where('subject_type', (new AppSetting)->getMorphClass())->orderBy('id')->get();
        $this->assertSame(['created', 'updated'], $logs->pluck('action')->all());
    }

    public function test_report_header_text_settings_are_saved_and_used(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Admin));

        $this->putJson('/api/keuangan/settings', ['report_signer_left_name' => '  Ibu Sari  ', 'report_church_name' => 'GKT Jemaat Sinai Batu'])
            ->assertOk()
            ->assertJsonPath('report_signer_left_name', 'Ibu Sari')
            ->assertJsonPath('report_signer_right_name', null);

        $this->getJson('/api/keuangan/reports/monthly-statement')
            ->assertOk()
            ->assertJsonPath('header.church_name', 'GKT Jemaat Sinai Batu')
            ->assertJsonPath('header.signers.0.name', 'Ibu Sari')
            ->assertJsonPath('header.signers.1.title', 'Ketua Majelis');
    }
}
