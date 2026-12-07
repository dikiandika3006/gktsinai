<?php

namespace Tests\Feature\Keuangan;

use App\Keuangan\Enums\UserRole;
use App\Keuangan\Models\CashAccount;
use App\Keuangan\Models\Category;
use App\Keuangan\Models\RolePermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use PenggunaKeuangan;
    use RefreshDatabase;

    private function actingAsRole(UserRole $role): User
    {
        $user = $this->userKeuangan($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_secretariat_only_reaches_fund_requests_and_its_report(): void
    {
        $petty = CashAccount::factory()->create(['name' => 'Kas Sekretariat']);
        $this->actingAsRole(UserRole::Sekretariat);

        foreach (['/api/keuangan/dashboard', '/api/keuangan/insights', '/api/keuangan/transactions', '/api/keuangan/counterparties', '/api/keuangan/reports/monthly', '/api/keuangan/reports/summary', '/api/keuangan/recurring-expenses', '/api/keuangan/budgets', '/api/keuangan/transactions/export'] as $uri) {
            $this->getJson($uri)->assertForbidden();
        }
        $this->get('/api/keuangan/reports/monthly/export')->assertForbidden();

        $this->getJson('/api/keuangan/fund-requests')->assertOk();
        $this->getJson("/api/keuangan/fund-requests/summary?cash_account_id={$petty->id}")
            ->assertOk()
            ->assertJsonPath('data.0.id', $petty->id)
            ->assertJsonPath('data.0.active_requests', 0);
        $this->getJson("/api/keuangan/reports/secretariat?cash_account_id={$petty->id}")->assertOk();
        // Dropdown kategori & kas tetap tersedia untuk form pengajuan/LPJ.
        $this->getJson('/api/keuangan/categories')->assertOk();
        $this->getJson('/api/keuangan/cash-accounts')->assertOk();

        $this->postJson('/api/keuangan/fund-requests', [
            'cash_account_id' => $petty->id, 'period' => '2026-11', 'request_date' => '2026-11-01',
            'items' => [['description' => 'ATK', 'amount' => 100_000]],
        ])->assertCreated();
    }

    public function test_me_returns_permissions(): void
    {
        $this->actingAsRole(UserRole::Sekretariat);

        $this->getJson('/api/keuangan/me')
            ->assertOk()
            ->assertJsonPath('data.permissions.fund_requests', 'manage')
            ->assertJsonPath('data.permissions.report_secretariat', 'view')
            ->assertJsonPath('data.permissions.dashboard', 'none');
    }

    public function test_bendahara_and_viewer_keep_previous_access(): void
    {
        $this->actingAsRole(UserRole::Bendahara);
        $this->getJson('/api/keuangan/dashboard')->assertOk();
        $this->getJson('/api/keuangan/reports/monthly')->assertOk();
        $this->postJson('/api/keuangan/categories', [])->assertUnprocessable(); // lolos hak akses, gagal validasi

        $this->actingAsRole(UserRole::Viewer);
        $this->getJson('/api/keuangan/dashboard')->assertOk();
        $this->getJson('/api/keuangan/transactions')->assertOk();
        $this->postJson('/api/keuangan/categories', [])->assertForbidden();
    }

    public function test_admin_changes_matrix_and_it_applies_immediately(): void
    {
        $this->actingAsRole(UserRole::Admin);

        $matrix = $this->getJson('/api/keuangan/permissions')->assertOk()->json();
        $this->assertSame('none', $matrix['permissions']['sekretariat']['dashboard']);
        $this->assertSame(['none', 'view'], collect($matrix['modules'])->firstWhere('key', 'dashboard')['levels']);

        $this->putJson('/api/keuangan/permissions', ['permissions' => ['sekretariat' => ['dashboard' => 'view', 'categories' => 'manage']]])
            ->assertOk()
            ->assertJsonPath('permissions.sekretariat.dashboard', 'view');

        $this->actingAsRole(UserRole::Sekretariat);
        $this->getJson('/api/keuangan/dashboard')->assertOk();
        $category = Category::factory()->create();
        $this->getJson("/api/keuangan/categories/{$category->id}")->assertOk();
    }

    public function test_matrix_validation_and_admin_only(): void
    {
        $this->actingAsRole(UserRole::Admin);

        // Dashboard hanya bisa dilihat, tidak bisa dikelola.
        $this->putJson('/api/keuangan/permissions', ['permissions' => ['viewer' => ['dashboard' => 'manage']]])
            ->assertUnprocessable()->assertJsonValidationErrors('permissions.viewer.dashboard');
        // Admin selalu penuh, tidak bisa diatur.
        $this->putJson('/api/keuangan/permissions', ['permissions' => ['admin' => ['dashboard' => 'none']]])
            ->assertUnprocessable()->assertJsonValidationErrors('permissions.admin');
        $this->putJson('/api/keuangan/permissions', ['permissions' => ['viewer' => ['unknown' => 'view']]])
            ->assertUnprocessable();
        $this->getJson('/api/keuangan/dashboard')->assertOk();

        $this->actingAsRole(UserRole::Bendahara);
        $this->getJson('/api/keuangan/permissions')->assertForbidden();
        $this->putJson('/api/keuangan/permissions', ['permissions' => []])->assertForbidden();
    }

    public function test_permission_changes_are_logged(): void
    {
        $this->actingAsRole(UserRole::Admin);
        $this->putJson('/api/keuangan/permissions', ['permissions' => ['viewer' => ['budgets' => 'none']]])->assertOk();

        $this->assertDatabaseHas('activity_logs', ['subject_type' => RolePermission::class, 'action' => 'updated']);
    }
}
