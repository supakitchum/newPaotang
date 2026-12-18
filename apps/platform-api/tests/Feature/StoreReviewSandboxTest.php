<?php

namespace Tests\Feature;

use App\Shared\Auth\CustomerSessionContext;
use App\Shared\Auth\StoreReviewSandbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class StoreReviewSandboxTest extends TestCase
{
    use PartnerStoreFixtures, RefreshDatabase;

    private const REVIEW_ID = 'cus_review_abcdefghijkl1234';
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->insertActivePartnerTenantWithDomain('par_review', 'ten_review', 'review.test');
        $this->token = $this->issueCustomerToken('ten_review', self::REVIEW_ID);
        DB::table('customers')->where('id', self::REVIEW_ID)->update(['phone' => '0810000123']);
        config(['platform.store_review' => ['enabled' => true, 'tenant_id' => 'ten_review',
            'customer_id' => self::REVIEW_ID, 'phone' => '0810000123', 'sandbox_enabled' => true]]);
        Cache::store('array')->flush();
    }

    private function headers(string $key = 'sandbox-test'): array
    {
        return ['Authorization' => 'Bearer '.$this->token, 'Idempotency-Key' => $key];
    }

    private function reserve(string $key = 'reserve-one'): array
    {
        return $this->postJson('http://review.test/api/v1/customer/reservations', [
            'game_id' => 'game_demo', 'local_stock_item_ids' => ['vstock:ten_review:game_demo:654321:0'],
        ], $this->headers($key))->assertCreated()->assertJsonPath('store_review_sandbox', true)->json();
    }

    private function assertNoLiveTransactions(): void
    {
        foreach (['orders', 'stock_reservations', 'topup_requests', 'reward_claims', 'tickets', 'wallet_ledger', 'payments', 'local_stock_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame(0, DB::table('wallets')->where('customer_id', self::REVIEW_ID)->count());
        Http::assertNothingSent();
    }

    public function test_reserve_checkout_ticket_and_wallet_are_simulated_without_live_writes(): void
    {
        $reservation = $this->reserve();
        $this->getJson('http://review.test/api/v1/customer/cart', $this->headers())->assertOk()->assertJsonPath('item_count', 1);
        $order = $this->postJson('http://review.test/api/v1/customer/checkout', [
            'reservation_ids' => [$reservation['id']], 'payment_method' => 'wallet',
        ], $this->headers('checkout-one'))->assertCreated()->assertJsonPath('payment_status', 'paid')->json();
        $this->getJson('http://review.test/api/v1/customer/orders/'.$order['id'], $this->headers())
            ->assertOk()->assertJsonPath('tickets.0.full_number', '654321');
        $this->getJson('http://review.test/api/v1/customer/wallet', $this->headers())
            ->assertOk()->assertHeader('X-Siamblend-Review-Sandbox', '1')->assertJsonPath('data.0.balance.amount', 92000);
        $this->getJson('http://review.test/api/v1/customer/cart', $this->headers())->assertJsonPath('item_count', 0);
        $this->assertNoLiveTransactions();
    }

    public function test_topup_credits_once_with_no_payment_provider_and_conflicting_replay_is_rejected(): void
    {
        $payload = ['channel' => 'qr', 'amount' => 30000];
        $first = $this->postJson('http://review.test/api/v1/customer/topups', $payload, $this->headers('topup-one'))
            ->assertCreated()->assertJsonPath('status', 'approved')->assertJsonPath('payment.qr_code', null)->json();
        $this->postJson('http://review.test/api/v1/customer/topups', $payload, $this->headers('topup-one'))
            ->assertCreated()->assertJsonPath('id', $first['id']);
        $this->postJson('http://review.test/api/v1/customer/topups', ['channel' => 'qr', 'amount' => 40000], $this->headers('topup-one'))
            ->assertStatus(409)->assertJsonPath('error.code', 'idempotency_conflict');
        $this->getJson('http://review.test/api/v1/customer/wallet', $this->headers())->assertJsonPath('data.0.balance.amount', 130000);
        $this->assertNoLiveTransactions();
    }

    public function test_seeded_winner_claim_is_paid_only_in_demo_wallet_and_cannot_be_claimed_twice(): void
    {
        $this->getJson('http://review.test/api/v1/customer/tickets/review_ticket_winner/reward-status', $this->headers())
            ->assertOk()->assertJsonPath('claimable', true);
        $claim = $this->postJson('http://review.test/api/v1/customer/reward-claims', [
            'ticket_id' => 'review_ticket_winner', 'payout_method' => 'wallet_credit',
        ], $this->headers('claim-one'))->assertCreated()->assertJsonPath('status', 'paid')->json();
        $this->getJson('http://review.test/api/v1/customer/reward-claims/'.$claim['id'], $this->headers())->assertOk();
        $this->postJson('http://review.test/api/v1/customer/reward-claims', [
            'ticket_id' => 'review_ticket_winner', 'payout_method' => 'wallet_credit',
        ], $this->headers('claim-two'))->assertStatus(409);
        $this->getJson('http://review.test/api/v1/customer/wallet', $this->headers())->assertJsonPath('data.0.balance.amount', 300000);
        $this->assertNoLiveTransactions();
    }

    public function test_cross_tenant_stock_and_real_transaction_ids_never_fall_through(): void
    {
        $this->postJson('http://review.test/api/v1/customer/reservations', [
            'game_id' => 'game_demo', 'local_stock_item_ids' => ['vstock:ten_other:game_demo:654321:0'],
        ], $this->headers())->assertNotFound();
        foreach (['orders', 'tickets', 'topups', 'reward-claims'] as $path) {
            $this->getJson('http://review.test/api/v1/customer/'.$path.'/real_customer_id', $this->headers())
                ->assertNotFound()->assertHeader('X-Siamblend-Review-Sandbox', '1');
        }
        $this->postJson('http://review.test/api/v1/customer/reward-claims', [
            'ticket_id' => 'real_ticket_id', 'payout_method' => 'bank_transfer',
        ], $this->headers('other-ticket'))->assertNotFound();
        $this->postJson('http://review.test/api/v1/customer/checkout', [
            'reservation_ids' => ['real_reservation'], 'payment_method' => 'wallet',
        ], $this->headers('other-reservation'))->assertStatus(409);
        $this->assertNoLiveTransactions();
    }

    public function test_missing_idempotency_negative_amounts_and_credentials_changes_are_rejected(): void
    {
        $this->postJson('http://review.test/api/v1/customer/topups', ['channel' => 'qr', 'amount' => 10000],
            ['Authorization' => 'Bearer '.$this->token])->assertUnprocessable();
        foreach ([-1, 0, 9999, 1000001, 'not-an-amount'] as $amount) {
            $this->postJson('http://review.test/api/v1/customer/topups', ['channel' => 'qr', 'amount' => $amount],
                $this->headers('bad-'.(string) $amount))->assertUnprocessable();
        }
        $this->postJson('http://review.test/api/v1/customer/auth/pin/change', [], $this->headers())
            ->assertForbidden()->assertJsonPath('error.code', 'store_review_read_only');
        $this->postJson('http://review.test/api/v1/customer/account-deletion', [], $this->headers())->assertForbidden();
        $this->assertNoLiveTransactions();
    }

    public function test_session_isolation_and_missing_session_id_fail_closed(): void
    {
        $customer = DB::table('customers')->where('id', self::REVIEW_ID)->first();
        $context = fn ($id) => new CustomerSessionContext(['id' => $id, 'tenant_id' => 'ten_review', 'customer_id' => self::REVIEW_ID], (array) $customer);
        $sandbox = app(StoreReviewSandbox::class);
        $request = Request::create('/api/v1/customer/topups', 'POST', ['channel' => 'qr', 'amount' => 10000]);
        $request->headers->set('Idempotency-Key', 'session-topup');
        $this->assertSame(201, $sandbox->handle($request, $context('session-one'))->getStatusCode());
        $balanceRequest = Request::create('/api/v1/customer/wallet');
        $this->assertSame(110000, $sandbox->handle($balanceRequest, $context('session-one'))->getData(true)['data'][0]['balance']['amount']);
        $this->assertSame(100000, $sandbox->handle($balanceRequest, $context('session-two'))->getData(true)['data'][0]['balance']['amount']);
        $this->assertSame(403, $sandbox->handle($balanceRequest, $context(''))->getStatusCode());
        $this->assertNoLiveTransactions();
    }

    public function test_disabling_sandbox_keeps_old_read_only_gate_and_regular_accounts_are_not_simulated(): void
    {
        config(['platform.store_review.sandbox_enabled' => false]);
        $this->postJson('http://review.test/api/v1/customer/topups', [], $this->headers())
            ->assertForbidden()->assertHeaderMissing('X-Siamblend-Review-Sandbox');
        config(['platform.store_review.sandbox_enabled' => true]);
        $token = $this->issueCustomerToken('ten_review', 'cus_regular');
        $this->getJson('http://review.test/api/v1/customer/wallet', ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertHeaderMissing('X-Siamblend-Review-Sandbox')->assertJsonMissingPath('store_review_sandbox');
        $this->assertNoLiveTransactions();
    }

    public function test_cache_failure_returns_503_without_using_live_services(): void
    {
        $customer = DB::table('customers')->where('id', self::REVIEW_ID)->first();
        $context = new CustomerSessionContext(['id' => 'session-failure', 'tenant_id' => 'ten_review',
            'customer_id' => self::REVIEW_ID], (array) $customer);
        Cache::shouldReceive('store')->with('array')->andThrow(new \RuntimeException('cache down'));
        // Cache acquisition is intentionally also protected by the fail-closed boundary.
        $response = app(StoreReviewSandbox::class)->handle(Request::create('/api/v1/customer/wallet'), $context);
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('store_review_sandbox_unavailable', $response->getData(true)['error']['code']);
        $this->assertNoLiveTransactions();
    }
}
