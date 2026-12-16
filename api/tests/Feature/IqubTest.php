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

    private function shopAgent(): User
    {
        $agent = $this->agent('shopper');
        $agent->update(['agent_code' => 'AG1234', 'telebirr_phone' => '+251911000000', 'cbe_account' => '1000123456789']);

        return $agent;
    }

    public function test_customer_books_agent_accepts_and_tickets_turn_paid(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->shopAgent());
        $id = $this->lottery();
        $code = \App\Models\Lottery::find($id)->public_code;

        $res = $this->postJson("/api/public/shop/AG1234/lotteries/{$code}/book", ['name' => 'Abebe', 'phone' => '0911223344', 'tickets' => [2, 3]])
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('payment.telebirr', '+251911000000');
        $ref = $res->json('reference');

        $map = $this->getJson("/api/public/shop/AG1234/lotteries/{$code}")->json('map');
        $this->assertSame('ARRAAAAAAA', $map);
        // a second customer cannot take the same tickets
        $this->postJson("/api/public/shop/AG1234/lotteries/{$code}/book", ['name' => 'Kebede', 'phone' => '922334455', 'tickets' => [3, 4]])->assertStatus(409);
        $this->assertSame('ARRAAAAAAA', $this->getJson("/api/public/shop/AG1234/lotteries/{$code}")->json('map'));

        $bid = \App\Models\Booking::where('reference', $ref)->value('id');
        $this->getJson('/api/bookings/summary')->assertJsonPath('pending', 1);
        $this->postJson("/api/bookings/{$bid}/accept")->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame('APPAAAAAAA', $this->getJson("/api/public/shop/AG1234/lotteries/{$code}")->json('map'));
        $this->assertDatabaseHas('sms_messages', ['type' => 'paid', 'phone' => '+251911223344']);
    }

    public function test_reject_and_expiry_free_the_tickets_and_other_agents_cannot_touch_bookings(): void
    {
        Queue::fake();
        Sanctum::actingAs($this->shopAgent());
        $id = $this->lottery();
        $code = \App\Models\Lottery::find($id)->public_code;
        $ref = $this->postJson("/api/public/shop/AG1234/lotteries/{$code}/book", ['name' => 'Abebe', 'phone' => '911223344', 'tickets' => [1]])->json('reference');
        $bid = \App\Models\Booking::where('reference', $ref)->value('id');

        Sanctum::actingAs($this->agent('other'));
        $this->postJson("/api/bookings/{$bid}/accept")->assertNotFound();

        Sanctum::actingAs(User::where('username', 'shopper')->first());
        $this->postJson("/api/bookings/{$bid}/reject", ['note' => 'no money'])->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertSame('AAAAAAAAAA', $this->getJson("/api/public/shop/AG1234/lotteries/{$code}")->json('map'));

        $ref2 = $this->postJson("/api/public/shop/AG1234/lotteries/{$code}/book", ['name' => 'Abebe', 'phone' => '911223344', 'tickets' => [5]])->json('reference');
        \App\Models\Booking::where('reference', $ref2)->update(['expires_at' => now()->subMinute()]);
        $this->assertSame(1, app(\App\Services\BookingService::class)->expireDue());
        $this->assertSame('AAAAAAAAAA', $this->getJson("/api/public/shop/AG1234/lotteries/{$code}")->json('map'));
    }

    public function test_draw_is_blocked_while_a_booking_waits_and_closed_shop_is_hidden(): void
    {
        Queue::fake();
        $agent = $this->shopAgent();
        Sanctum::actingAs($agent);
        $id = $this->lottery();
        $code = \App\Models\Lottery::find($id)->public_code;
        $this->postJson("/api/public/shop/AG1234/lotteries/{$code}/book", ['name' => 'Abebe', 'phone' => '911223344', 'tickets' => [1]])->assertCreated();
        $this->putJson("/api/lotteries/{$id}/tickets/2", $this->sale())->assertOk();
        $this->postJson("/api/lotteries/{$id}/draw/preview", ['winners' => [2]])->assertOk()->assertJsonCount(1, 'errors');

        $agent->update(['shop_enabled' => false]);
        $this->getJson('/api/public/shop/AG1234')->assertNotFound();
        $this->getJson('/api/public/shop/NOPE99')->assertNotFound();
    }

    public function test_shop_front_page_shows_stats_logo_winners_and_rejects_bad_logos(): void
    {
        Queue::fake();
        $agent = $this->shopAgent();
        Sanctum::actingAs($agent);
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

        $this->putJson('/api/shop-settings', ['agent_code' => 'AG1234', 'telebirr_phone' => '911000000', 'booking_hold_minutes' => 30,
            'shop_enabled' => true, 'notify_sms' => false, 'shop_logo' => 'data:image/svg+xml;base64,PHN2Zy8+'])->assertStatus(422);
        $this->putJson('/api/shop-settings', ['agent_code' => 'AG1234', 'telebirr_phone' => '911000000', 'booking_hold_minutes' => 30,
            'shop_enabled' => true, 'notify_sms' => false, 'shop_logo' => $png])->assertOk()->assertJsonPath('has_logo', true);

        $id = $this->lottery();
        $this->putJson("/api/lotteries/{$id}", ['name' => 'Weekly', 'round_no' => 1, 'ticket_count' => 10, 'ticket_price' => 100, 'hold_hours' => 24,
            'prizes' => [['description' => '500 ETB', 'amount' => 500]], 'logo' => $png])->assertOk();
        $code = \App\Models\Lottery::find($id)->public_code;

        $home = $this->getJson('/api/public/shop/AG1234')->assertOk();
        $home->assertJsonPath('totals.active', 1)->assertJsonPath('active.0.available', 10);
        $this->assertStringContainsString('/api/public/logo/'.$code, $home->json('active.0.logo_url'));
        $this->assertStringContainsString('/logo', $home->json('agent.logo_url'));
        $this->get("/api/public/logo/{$code}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/api/public/shop/AG1234/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        // the logo itself never travels inside normal JSON lists
        $this->assertStringNotContainsString('base64', json_encode($this->getJson('/api/lotteries')->json()));
    }
}
