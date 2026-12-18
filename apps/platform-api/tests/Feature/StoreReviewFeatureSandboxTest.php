<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class StoreReviewFeatureSandboxTest extends TestCase
{
    use PartnerStoreFixtures, RefreshDatabase;
    private const ID = 'cus_review_abcdefghijkl1234';
    private string $token;
    private array $original;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->insertActivePartnerTenantWithDomain('par_review', 'ten_review', 'review.test');
        $this->token = $this->issueCustomerToken('ten_review', self::ID);
        DB::table('customers')->where('id', self::ID)->update(['phone' => '0810000123']);
        $this->original = (array) DB::table('customers')->where('id', self::ID)->first();
        config(['platform.store_review' => ['enabled' => true, 'tenant_id' => 'ten_review', 'customer_id' => self::ID,
            'phone' => '0810000123', 'sandbox_enabled' => true, 'account_sandbox_enabled' => true, 'feature_sandbox_enabled' => true]]);
        Cache::store('array')->flush();
    }

    private function url(string $path): string { return 'http://review.test/api/v1/customer/'.$path; }
    private function headers(?string $key = null): array { return ['Authorization' => 'Bearer '.$this->token, 'Idempotency-Key' => $key ?? 'demo-feature-'.++$this->sequence]; }
    private function unchanged(): void
    {
        $this->assertSame($this->original, (array) DB::table('customers')->where('id', self::ID)->first());
        foreach (['customer_biometric_devices', 'customer_passkeys', 'customer_pin_assertions', 'customer_line_identities',
            'tenant_activity_entries', 'tenant_activity_awards', 'activity_claims', 'affiliate_accounts',
            'affiliate_links', 'affiliate_attributions', 'affiliate_payouts', 'affiliate_store_name_requests',
            'orders', 'wallet_ledger', 'otp_verifications', 'sms_delivery_logs'] as $table) $this->assertDatabaseCount($table, 0);
        Http::assertNothingSent();
    }

    public function test_biometric_and_passkey_are_sample_records_with_no_real_keys_or_credentials(): void
    {
        foreach (['biometric' => 'auth/biometric/devices', 'passkey' => 'auth/passkeys'] as $kind => $route) {
            $path = 'review-sandbox/security/'.$kind.'/register';
            $this->postJson($this->url($path), ['credential' => 'must-not-retain'], $this->headers())->assertUnprocessable();
            $row = $this->postJson($this->url($path), ['name' => 'Demo only'], $this->headers())->assertCreated()
                ->assertHeader('X-Siamblend-Review-Sandbox', '1')->assertJsonPath('data.status', 'active')->json('data');
            $this->getJson($this->url($route), $this->headers())->assertOk()->assertJsonPath('data.0.id', $row['id']);
            $this->deleteJson($this->url($route.'/'.$row['id']), [], $this->headers())->assertOk()->assertJsonPath('data.status', 'revoked');
            $this->deleteJson($this->url($route.'/real-id'), [], $this->headers())->assertForbidden();
        }
        $this->unchanged();
    }

    public function test_line_connect_toggle_disconnect_never_calls_line_or_creates_identity(): void
    {
        $this->postJson($this->url('review-sandbox/line/connect'), ['access_token' => 'must-not-retain'], $this->headers())->assertUnprocessable();
        $this->postJson($this->url('review-sandbox/line/connect'), [], $this->headers())->assertOk()
            ->assertJsonPath('identity.friend_flag', true)->assertJsonPath('add_friend_url', '');
        $this->patchJson($this->url('line-notifications'), ['notification_enabled' => false], $this->headers())
            ->assertOk()->assertJsonPath('identity.notification_enabled', false);
        $this->deleteJson($this->url('line-notifications'), [], $this->headers())->assertOk()->assertJsonPath('identity', null);
        $this->unchanged();
    }

    public function test_activity_entry_claim_and_demo_wallet_are_isolated_and_idempotent(): void
    {
        $this->getJson($this->url('activities/review-sandbox-activity'), $this->headers())->assertOk()->assertJsonPath('rights.remaining_count', 5);
        $payload = ['prediction_type' => 'last2', 'selected_number' => '42'];
        $entry = $this->postJson($this->url('activities/review_activity/entries'), $payload, $this->headers('entry'))
            ->assertCreated()->json();
        $this->postJson($this->url('activities/review_activity/entries'), $payload, $this->headers('entry'))->assertJsonPath('id', $entry['id']);
        $this->postJson($this->url('activities/review_activity/entries'), $payload, $this->headers())->assertConflict();
        $this->getJson($this->url('activities/review_activity/rights'), $this->headers())->assertJsonPath('remaining_count', 4);
        $payload = ['award_id' => 'review_activity_award', 'payout_method' => 'wallet_credit'];
        $this->postJson($this->url('activity-claims'), $payload, $this->headers('activity-claim'))->assertCreated()->assertJsonPath('status', 'paid');
        $this->postJson($this->url('activity-claims'), $payload, $this->headers('activity-claim'))->assertCreated();
        $this->postJson($this->url('activity-claims'), $payload, $this->headers())->assertConflict();
        $this->getJson($this->url('wallet'), $this->headers())->assertJsonPath('data.0.balance.amount', 110000);
        $this->getJson($this->url('activity-awards'), $this->headers())->assertJsonPath('data.0.status', 'paid');
        $this->unchanged();
    }

    public function test_affiliate_registration_name_referral_and_payout_are_only_demo_state(): void
    {
        $this->postJson($this->url('affiliate'), ['name' => 'Demo store'], $this->headers())->assertCreated()->assertJsonPath('is_affiliate', true);
        $this->postJson($this->url('affiliate/store-name-requests'), ['name' => 'Demo renamed'], $this->headers())
            ->assertCreated()->assertJsonPath('store_name.approved_name', 'Demo renamed');
        $this->postJson($this->url('affiliate/referrals/apply'), ['ref' => 'DEMOONLY'], $this->headers())->assertOk()->assertJsonPath('applied', true);
        $payload = ['amount' => ['amount' => 20000, 'currency' => 'THB'], 'payout_method' => 'wallet_credit'];
        $this->postJson($this->url('affiliate/payouts'), $payload, $this->headers('payout'))->assertCreated()->assertJsonPath('status', 'paid');
        $this->postJson($this->url('affiliate/payouts'), $payload, $this->headers('payout'))->assertCreated();
        $this->getJson($this->url('affiliate'), $this->headers())->assertJsonPath('stats.available_balance.amount', 30000)
            ->assertJsonPath('links.0.canonical_url', 'https://siamblend.com/#/privacy');
        $this->getJson($this->url('wallet'), $this->headers())->assertJsonPath('data.0.balance.amount', 120000);
        $this->postJson($this->url('affiliate/payouts'), ['amount' => ['amount' => -1], 'payout_method' => 'wallet_credit'], $this->headers())->assertUnprocessable();
        $this->unchanged();
    }

    public function test_feature_flag_off_and_regular_accounts_cannot_access_demo_registration(): void
    {
        config(['platform.store_review.feature_sandbox_enabled' => false]);
        $this->postJson($this->url('review-sandbox/security/passkey/register'), [], $this->headers())
            ->assertForbidden()->assertHeaderMissing('X-Siamblend-Review-Sandbox');
        config(['platform.store_review.feature_sandbox_enabled' => true]);
        $token = $this->issueCustomerToken('ten_review', 'cus_regular');
        $this->postJson($this->url('review-sandbox/security/passkey/register'), [], ['Authorization' => 'Bearer '.$token])
            ->assertForbidden()->assertHeaderMissing('X-Siamblend-Review-Sandbox');
        $this->unchanged();
    }

    public function test_demo_features_are_session_scoped_and_real_activity_ids_do_not_fall_through(): void
    {
        $this->postJson($this->url('review-sandbox/security/passkey/register'), [], $this->headers())->assertCreated();
        $session = (array) DB::table('customer_auth_sessions')->where('customer_id', self::ID)->first();
        DB::table('customer_auth_sessions')->insert(array_replace($session, ['id' => 'cas_feature_demo_two',
            'access_token_hash' => hash('sha256', 'second-demo-token'), 'refresh_token_hash' => hash('sha256', 'second-demo-refresh')]));
        $this->getJson($this->url('auth/passkeys'), ['Authorization' => 'Bearer second-demo-token'])->assertJsonCount(0, 'data');
        $this->postJson($this->url('activities/real_activity/entries'), ['prediction_type' => 'last2', 'selected_number' => '42'], $this->headers())->assertForbidden();
        $this->getJson($this->url('activities/real_activity'), $this->headers())->assertNotFound();
        $this->unchanged();
    }
}
