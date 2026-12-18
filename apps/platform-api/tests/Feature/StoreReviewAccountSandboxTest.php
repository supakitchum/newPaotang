<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class StoreReviewAccountSandboxTest extends TestCase
{
    use PartnerStoreFixtures, RefreshDatabase;

    private const REVIEW_ID = 'cus_review_abcdefghijkl1234';
    private string $token;
    private array $original;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->insertActivePartnerTenantWithDomain('par_review', 'ten_review', 'review.test');
        $this->token = $this->issueCustomerToken('ten_review', self::REVIEW_ID);
        DB::table('customers')->where('id', self::REVIEW_ID)->update(['phone' => '0810000123']);
        $this->original = (array) DB::table('customers')->where('id', self::REVIEW_ID)->first();
        config(['platform.store_review' => ['enabled' => true, 'tenant_id' => 'ten_review',
            'customer_id' => self::REVIEW_ID, 'phone' => '0810000123', 'sandbox_enabled' => true, 'account_sandbox_enabled' => true]]);
        Cache::store('array')->flush();
    }

    private function headers(?string $key = null): array
    {
        return ['Authorization' => 'Bearer '.$this->token, 'Idempotency-Key' => $key ?? 'account-demo-'.++$this->sequence];
    }

    private function url(string $path): string { return 'http://review.test/api/v1/customer/'.$path; }

    private function unchanged(): void
    {
        $this->assertSame($this->original, (array) DB::table('customers')->where('id', self::REVIEW_ID)->first());
        foreach (['customer_social_identities', 'customer_account_deletion_requests', 'customer_pin_assertions',
            'customer_biometric_devices', 'customer_passkeys', 'otp_verifications', 'sms_delivery_logs', 'orders', 'wallet_ledger'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Http::assertNothingSent();
    }

    public function test_profile_and_bank_updates_only_change_demo_cache_with_fixed_fake_bank_details(): void
    {
        $this->patchJson($this->url('profile'), ['name' => 'Demo renamed', 'preferred_locale' => 'en-US',
            'reward_payout_bank_account' => ['account_number' => 'do-not-store-this', 'account_name' => 'Never persist'],
            'auto_reward_claim' => ['enabled' => true, 'payout_method' => 'bank_transfer']], $this->headers())
            ->assertOk()->assertJsonPath('store_review_sandbox', true)->assertJsonPath('store_review_account', true)
            ->assertJsonPath('reward_payout_bank_account.account_number', '0000000000');
        $this->getJson($this->url('auth/me'), $this->headers())->assertJsonPath('name', 'Demo renamed');
        $this->patchJson($this->url('profile'), ['phone' => '0000000000'], $this->headers())->assertUnprocessable();
        $this->unchanged();
    }

    public function test_social_link_unlink_uses_no_real_provider_and_unsupported_provider_is_rejected(): void
    {
        $this->postJson($this->url('review-sandbox/social/google/link'), [], $this->headers())
            ->assertOk()->assertJsonPath('accounts.0.linked', true)->assertJsonPath('accounts.0.email', '');
        $this->getJson($this->url('auth/social/accounts'), $this->headers())->assertJsonPath('accounts.0.linked', true);
        $this->deleteJson($this->url('auth/social/accounts/google'), [], $this->headers())->assertJsonPath('accounts.0.linked', false);
        $this->postJson($this->url('review-sandbox/social/unknown/link'), [], $this->headers())->assertForbidden();
        $this->unchanged();
    }

    public function test_demo_pin_change_and_reset_do_not_change_real_pin_or_session(): void
    {
        $this->postJson($this->url('auth/pin/change'), ['current_pin' => '999999', 'new_pin' => '654321',
            'new_pin_confirmation' => '654321'], $this->headers())->assertUnprocessable();
        $this->postJson($this->url('auth/pin/change'), ['current_pin' => '123456', 'new_pin' => '654321',
            'new_pin_confirmation' => '654321'], $this->headers())->assertOk()->assertJsonPath('pin_required', false);
        $this->postJson($this->url('auth/pin/verify'), ['pin' => '123456'], $this->headers())->assertUnprocessable();
        $this->postJson($this->url('auth/pin/verify'), ['pin' => '654321'], $this->headers())->assertOk();
        $this->postJson($this->url('auth/pin/reset/verify-otp'), ['otp' => '000000'], $this->headers())->assertUnprocessable();
        $this->postJson($this->url('auth/pin/reset/request-otp'), [], $this->headers())->assertStatus(202);
        $otp = $this->postJson($this->url('auth/pin/reset/verify-otp'), ['otp' => '000000'], $this->headers())->assertOk()->json();
        $this->postJson($this->url('auth/pin/reset/confirm-otp'), ['otp_verification_token' => $otp['otp_verification_token'],
            'pin' => '111111', 'pin_confirmation' => '111111'], $this->headers())->assertOk();
        $this->postJson($this->url('auth/pin/verify'), ['pin' => '111111'], $this->headers())->assertOk();
        $this->assertSame(1, DB::table('customer_auth_sessions')->whereNull('revoked_at')->count());
        $this->unchanged();
    }

    private function requestDeletion(): array
    {
        $pin = $this->postJson($this->url('account-deletion/request-otp'), ['pin' => '123456'], $this->headers())
            ->assertStatus(202)->assertJsonPath('demo_otp', '000000')->json();
        $otp = $this->postJson($this->url('account-deletion/verify-otp'), ['otp' => '000000'], $this->headers())->assertOk()->json();
        return $this->postJson($this->url('account-deletion'), ['reason_code' => 'other', 'reason_detail' => 'Demo only',
            'pin_verification_token' => $pin['pin_verification_token'], 'otp_verification_token' => $otp['otp_verification_token']],
            $this->headers())->assertCreated()->assertJsonPath('status', 'pending')->json();
    }

    public function test_deletion_request_cancel_and_completion_never_delete_or_revoke_real_account(): void
    {
        $this->getJson($this->url('account-deletion'), $this->headers())->assertJsonPath('eligibility.eligible', true);
        $this->postJson($this->url('account-deletion'), ['reason_code' => 'other'], $this->headers())->assertForbidden();
        $this->requestDeletion();
        $this->postJson($this->url('account-deletion/cancel'), ['pin' => '123456'], $this->headers())
            ->assertOk()->assertJsonPath('status', 'cancelled');
        $this->requestDeletion();
        $this->postJson($this->url('review-sandbox/account-deletion/complete'), [], $this->headers())
            ->assertOk()->assertJsonPath('status', 'completed');
        $this->getJson($this->url('profile'), $this->headers())->assertOk()->assertJsonPath('status', 'active');
        $this->assertSame(1, DB::table('customer_auth_sessions')->whereNull('revoked_at')->count());
        $this->unchanged();
    }

    public function test_idempotency_and_session_isolation_cover_demo_credentials_and_profile(): void
    {
        $key = 'same-pin-write';
        $payload = ['pin' => '222222', 'pin_confirmation' => '222222'];
        $this->postJson($this->url('auth/pin/setup'), $payload, $this->headers($key))->assertOk();
        $this->postJson($this->url('auth/pin/setup'), $payload, $this->headers($key))->assertOk();
        $this->postJson($this->url('auth/pin/setup'), ['pin' => '333333', 'pin_confirmation' => '333333'], $this->headers($key))
            ->assertConflict()->assertJsonPath('error.code', 'idempotency_conflict');
        $this->postJson($this->url('review-sandbox/social/google/link'), [], $this->headers())->assertOk();
        $otherToken = 'second-isolated-review-session';
        $session = (array) DB::table('customer_auth_sessions')->where('customer_id', self::REVIEW_ID)->first();
        DB::table('customer_auth_sessions')->insert(array_replace($session, ['id' => 'cas_demo_session_two',
            'access_token_hash' => hash('sha256', $otherToken), 'refresh_token_hash' => hash('sha256', 'second-demo-refresh')]));
        $this->getJson($this->url('auth/social/accounts'), ['Authorization' => 'Bearer '.$otherToken])
            ->assertOk()->assertJsonPath('accounts.0.linked', false);
        $this->unchanged();
    }

    public function test_disabled_account_flag_and_regular_accounts_cannot_use_demo_mutation_routes(): void
    {
        config(['platform.store_review.account_sandbox_enabled' => false]);
        $this->patchJson($this->url('profile'), ['name' => 'Blocked'], $this->headers())
            ->assertForbidden()->assertHeaderMissing('X-Siamblend-Review-Sandbox');
        config(['platform.store_review.account_sandbox_enabled' => true]);
        $otherToken = $this->issueCustomerToken('ten_review', 'cus_regular');
        $this->postJson($this->url('review-sandbox/social/google/link'), [], ['Authorization' => 'Bearer '.$otherToken])
            ->assertForbidden()->assertHeaderMissing('X-Siamblend-Review-Sandbox');
        $this->postJson($this->url('auth/biometric/devices'), [], $this->headers())->assertForbidden();
        $this->unchanged();
    }
}
