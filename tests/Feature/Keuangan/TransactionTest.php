<?php

namespace Tests\Feature\Keuangan;

use App\Keuangan\Enums\UserRole;
use App\Keuangan\Models\CashAccount;
use App\Keuangan\Models\Category;
use App\Keuangan\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use PenggunaKeuangan;
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return [
            'date' => '2026-10-05',
            'type' => 'income',
            'category_id' => Category::factory()->create()->id,
            'cash_account_id' => CashAccount::factory()->create()->id,
            'amount' => 150000,
            'description' => 'Persembahan Minggu I',
            ...$overrides,
        ];
    }

    public function test_bendahara_can_create_transaction_with_generated_number(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Bendahara));

        $this->postJson('/api/keuangan/transactions', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.number', 'KM-202610-0001')
            ->assertJsonPath('data.amount', 150000);

        $this->postJson('/api/keuangan/transactions', $this->payload())
            ->assertJsonPath('data.number', 'KM-202610-0002');
    }

    public function test_viewer_cannot_write_but_can_read(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Viewer));

        $this->postJson('/api/keuangan/transactions', $this->payload())->assertForbidden();
        $this->getJson('/api/keuangan/transactions')->assertOk();
    }

    public function test_category_type_must_match_transaction_type(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Admin));

        $expenseCategory = Category::factory()->expense()->create();

        $this->postJson('/api/keuangan/transactions', $this->payload(['category_id' => $expenseCategory->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
    }

    public function test_amount_must_be_positive(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Admin));

        $this->postJson('/api/keuangan/transactions', $this->payload(['amount' => 0]))
            ->assertJsonValidationErrors('amount');
    }

    public function test_update_and_soft_delete(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Admin));
        $transaction = Transaction::factory()->create();

        $this->putJson("/api/keuangan/transactions/{$transaction->id}", [
            'date' => $transaction->date->toDateString(),
            'type' => 'income',
            'category_id' => $transaction->category_id,
            'cash_account_id' => $transaction->cash_account_id,
            'amount' => 99000,
            'description' => 'Diubah',
        ])->assertOk()->assertJsonPath('data.amount', 99000);

        $this->deleteJson("/api/keuangan/transactions/{$transaction->id}")->assertOk();
        $this->assertSoftDeleted($transaction);
    }

    public function test_category_in_use_cannot_be_deleted(): void
    {
        $this->actingAs($this->userKeuangan(UserRole::Admin));
        $transaction = Transaction::factory()->create();

        $this->deleteJson("/api/keuangan/categories/{$transaction->category_id}")->assertUnprocessable();
    }
}
