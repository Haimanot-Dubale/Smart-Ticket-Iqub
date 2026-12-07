<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Needs a PostgreSQL test database (see README). */
class IqubTest extends TestCase
{
    use RefreshDatabase;

    private function agent(string $username): User
    {
        return User::create([
            'name' => $username, 'username' => $username, 'password' => 'secret123',
            'role' => 'agent', 'must_change_password' => false,
        ]);
    }

    private function lottery(): int
    {
        return $this->postJson('/api/lotteries', [
            'name' => 'Weekly', 'round_no' => 1, 'ticket_count' => 10, 'ticket_price' => 100,
            'hold_hours' => 24, 'prizes' => [['description' => '500 ETB', 'amount' => 500]],
        ])->assertCreated()->json('id');
    }

    private function sale(array $extra = []): array
    {
        return $extra + ['status' => 'paid', 'buyer_name' => 'Abebe', 'buyer_phone' => '911223344', 'version' => 0];
    }

    public function test_agent_cannot_see_or_sell_another_agents_lottery(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->agent('first'));
        $id = $this->lottery();

        Sanctum::actingAs($this->agent('second'));
        $this->getJson("/api/lotteries/{$id}")->assertNotFound();
        $this->putJson("/api/lotteries/{$id}/tickets/1", $this->sale())->assertNotFound();
        $this->getJson('/api/lotteries')->assertExactJson([]);
    }

    public function test_sale_normalizes_phone_and_rejects_stale_or_bad_input(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->agent('first'));
        $id = $this->lottery();

        $this->putJson("/api/lotteries/{$id}/tickets/1", $this->sale(['buyer_phone' => '811223344']))->assertStatus(422);
        $this->putJson("/api/lotteries/{$id}/tickets/1", $this->sale())->assertOk()->assertJsonPath('buyer_phone', '+251911223344');
        $this->putJson("/api/lotteries/{$id}/tickets/1", $this->sale())->assertStatus(409);
        $this->assertDatabaseCount('sms_messages', 1);
    }

    public function test_completed_draw_locks_the_lottery(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->agent('first'));
        $id = $this->lottery();
        $this->putJson("/api/lotteries/{$id}/tickets/3", $this->sale())->assertOk();

        $this->postJson("/api/lotteries/{$id}/draw/complete", ['winners' => [4], 'confirm_round' => 1])->assertStatus(422);
        $this->postJson("/api/lotteries/{$id}/draw/complete", ['winners' => [3], 'confirm_round' => 1])->assertOk();
        $this->putJson("/api/lotteries/{$id}/tickets/5", $this->sale())->assertStatus(423);
        $this->getJson('/api/lotteries?status=drawn')->assertJsonPath('0.winners.0.ticket.number', 3);
    }

    public function test_sms_is_failed_not_sent_when_no_provider_is_enabled(): void
    {
        Sanctum::actingAs($this->agent('first'));
        $id = $this->lottery();
        $this->putJson("/api/lotteries/{$id}/tickets/1", $this->sale())->assertOk();

        $this->assertDatabaseHas('sms_messages', ['status' => 'failed']);
        $this->assertDatabaseMissing('sms_messages', ['status' => 'sent']);
    }
}
