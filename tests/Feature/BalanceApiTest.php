<?php
// tests/Feature/BalanceApiTest.php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BalanceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        // Если в CI PostgreSQL недоступен, можно временно переключать на sqlite памятью.
        // config()->set('database.default','sqlite');
        // config()->set('database.connections.sqlite.database', ':memory:');
        $this->artisan('migrate');
    }

    public function test_deposit_creates_balance_and_increases_amount(): void
    {
        $user = User::factory()->create();

        $res = $this->postJson('/api/deposit', [
            'user_id' => $user->id,
            'amount'  => 500.00,
            'comment' => 'test',
        ])->assertOk()
            ->json();

        $this->assertEquals('500.00', $res['balance']);
    }

    public function test_withdraw_fails_when_insufficient(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/withdraw', [
            'user_id' => $user->id,
            'amount'  => 10.00,
        ])->assertStatus(409)
            ->assertJson(['message' => 'Insufficient funds']);
    }

    public function test_transfer_moves_money_between_users(): void
    {
        [$a, $b] = User::factory(2)->create();

        $this->postJson('/api/deposit', ['user_id' => $a->id, 'amount' => 200.00])->assertOk();

        $res = $this->postJson('/api/transfer', [
            'from_user_id' => $a->id,
            'to_user_id'   => $b->id,
            'amount'       => 150.00,
        ])->assertOk()->json();

        $this->assertEquals('50.00',  $res['from_balance']);
        $this->assertEquals('150.00', $res['to_balance']);

        $this->getJson("/api/balance/{$a->id}")->assertOk()->assertJson(['balance' => '50.00']);
        $this->getJson("/api/balance/{$b->id}")->assertOk()->assertJson(['balance' => '150.00']);
    }
}
