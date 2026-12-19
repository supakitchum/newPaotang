<?php

namespace Tests\Feature;

use App\Console\Commands\ProvisionStoreReviewAccountCommand;
use App\Models\Customer;
use App\Modules\SmsOtp\Services\SmsOtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class StoreReviewAccountTest extends TestCase
{
    use PartnerStoreFixtures;
    use RefreshDatabase;

    private const REVIEW_ID = 'cus_review_abcdefghijkl1234';
    private const PASSWORD = 'test-review-secret-long-enough';

    private function prepareReview(): string
    {
        Http::preventStrayRequests();
        $this->insertActivePartnerTenantWithDomain('par_review', 'ten_review', 'review.test');
        $token = $this->issueCustomerToken('ten_review', self::REVIEW_ID);
        DB::table('customers')->where('id', self::REVIEW_ID)->update([
            'phone' => '0810000123', 'password_hash' => Hash::make(self::PASSWORD),
        ]);
        config(['platform.store_review' => ['enabled' => true, 'tenant_id' => 'ten_review',
            'customer_id' => self::REVIEW_ID, 'phone' => '0810000123']]);
        return $token;
    }

    private function login(): array
    {
        return $this->postJson('http://review.test/api/v1/customer/auth/login', [
            'username' => '0810000123', 'password' => self::PASSWORD, 'login_method' => 'password',
        ])->assertOk()->assertJsonPath('pin_required', false)
            ->assertJsonPath('pin_verified', true)->assertJsonPath('pin_setup_required', false)
            ->assertJsonPath('session_activation_required', false)
            ->assertJsonPath('store_review_account', true)->json();
    }

    public function test_phone_only_never_authenticates_or_sends_sms_and_password_is_still_required(): void
    {
        $this->prepareReview();
        $this->postJson('http://review.test/api/v1/customer/auth/login', [
            'phone' => '0810000123', 'login_method' => 'otp',
        ])->assertStatus(409)->assertJsonPath('error.code', 'login_password_required')
            ->assertJsonMissingPath('token');
        $this->postJson('http://review.test/api/v1/customer/auth/login', [
            'username' => '0810000123', 'password' => 'wrong', 'login_method' => 'password',
        ])->assertUnauthorized();
        $result = app(SmsOtpService::class)->requestOtp('ten_review', [
            'phone' => '0810000123', 'purpose' => 'register',
        ], Request::create('/'));
        $this->assertSame('provider_not_configured', $result['error']);
        $this->assertDatabaseCount('otp_verifications', 0);
        $this->assertDatabaseCount('sms_delivery_logs', 0);
        Http::assertNothingSent();
        $this->login();
    }

    public function test_review_profile_and_refresh_keep_verified_pin_without_access_to_other_customers(): void
    {
        $this->prepareReview();
        $login = $this->login();
        $this->getJson('http://review.test/api/v1/customer/profile', [
            'Authorization' => 'Bearer '.$login['token'],
        ])->assertOk()->assertJsonPath('id', self::REVIEW_ID)
            ->assertJsonPath('store_review_account', true)->assertJsonPath('pin_required', false);
        $this->postJson('http://review.test/api/v1/customer/auth/refresh', [
            'refresh_token' => $login['refresh_token'],
        ])->assertOk()->assertJsonPath('store_review_account', true)->assertJsonPath('pin_required', false);
    }

    public function test_reviewer_community_posts_always_need_rules_and_approval_even_without_a_channel(): void
    {
        $this->prepareReview();
        config(['platform.store_review.sandbox_enabled' => true,
            'platform.store_review.account_sandbox_enabled' => true,
            'platform.store_review.feature_sandbox_enabled' => true]);
        $this->withToken($this->login()['token']);
        Storage::fake(config('lottery_images.disk', 'lottery_images'));
        $base = 'http://review.test/api/v1';
        $posts = $base.'/customer/creator-posts';
        $rules = $base.'/customer/creator-rules';
        $android = ['X-Siamblend-Channel' => 'android-play-v1'];
        $ios = ['X-Siamblend-Channel' => 'ios-store-v1'];

        $this->postJson($posts, ['body' => 'Hello'], $android)
            ->assertForbidden()->assertJsonPath('error.code', 'rules_required');
        $version = $this->getJson($rules, $ios)->assertOk()->json('version');
        $this->postJson($rules, ['version' => $version, 'accepted' => true], $ios)->assertOk();
        foreach ([$android, $ios, []] as $headers) {
            $id = $this->post($posts, ['body' => 'Review', 'images' => [UploadedFile::fake()->image('review.png')]],
                $headers + ['Accept' => 'application/json'])->assertCreated()
                ->assertJsonPath('pending', true)->assertJsonPath('mine', true)->json('id');
            $this->assertDatabaseHas('creator_posts', [
                'id' => $id, 'customer_id' => self::REVIEW_ID, 'tenant_id' => 'ten_review',
                'requires_review' => true, 'play_approved_at' => null,
            ]);
            $this->getJson($base.'/public/creator-posts')->assertOk()->assertJsonCount(0, 'data');
            $this->get($base.'/public/creator-posts/'.$id.'/images/0')->assertNotFound();
            $this->deleteJson($posts.'/'.$id, [], $headers)->assertNoContent();
        }
        DB::table('creator_members')->where('customer_id', self::REVIEW_ID)->update(['suspended_at' => now()]);
        $this->postJson($posts, ['body' => 'Hello'], $ios)
            ->assertForbidden()->assertJsonPath('error.code', 'community_suspended');
        $this->assertDatabaseCount('creator_posts', 0);
    }

    public function test_reviewer_can_report_block_and_follow_but_cannot_delete_another_members_post(): void
    {
        $this->prepareReview();
        $other = $this->issueCustomerToken('ten_review', 'cus_other_author');
        $base = 'http://review.test/api/v1/customer';
        $posts = $base.'/creator-posts';
        $version = $this->withToken($other)->getJson($base.'/creator-rules')->assertOk()->json('version');
        $this->postJson($base.'/creator-rules', ['version' => $version, 'accepted' => true])->assertOk();
        $id = $this->postJson($posts, ['body' => 'Example'])->assertCreated()->json('id');
        DB::table('creator_posts')->where('id', $id)->update(['play_approved_at' => now()]);
        $this->withToken($this->login()['token']);
        $ios = ['X-Siamblend-Channel' => 'ios-store-v1'];
        $this->deleteJson($posts.'/'.$id, [], $ios)->assertNotFound();
        $this->postJson($posts.'/'.$id.'/reports', ['target' => 'post', 'reason' => 'Test'], $ios)->assertOk();
        $this->postJson($posts.'/'.$id.'/block', [], $ios)->assertOk();
        $this->assertDatabaseHas('creator_reports', ['customer_id' => self::REVIEW_ID, 'post_id' => $id]);
        $this->assertDatabaseHas('creator_blocks', ['customer_id' => self::REVIEW_ID, 'blocked_id' => 'cus_other_author']);
        $this->getJson($posts, $ios)->assertJsonCount(0, 'data');
        DB::table('tenant_announcements')->insert([
            'id' => 'source', 'title' => 'Source', 'slug' => 'source', 'tenant_id' => 'ten_review',
            'play_source' => 'Source',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            'metadata_json' => json_encode(['number_mentions' => ['source' => 'creator', 'source_name' => 'Source']]),
        ]);
        foreach ([true, false] as $following) {
            $this->postJson($posts.'/source/follow', ['following' => $following], $ios)
                ->assertOk()->assertJsonPath('following', $following);
        }
    }

    public function test_shared_review_credentials_cannot_move_money_reserve_stock_or_change_credentials(): void
    {
        $this->prepareReview();
        $login = $this->login();
        foreach (['reservations', 'checkout', 'topups', 'reward-claims', 'account-deletion', 'auth/pin/change'] as $path) {
            $this->postJson('http://review.test/api/v1/customer/'.$path, [], [
                'Authorization' => 'Bearer '.$login['token'], 'Idempotency-Key' => 'review-no-transaction',
            ])->assertForbidden()->assertJsonPath('error.code', 'store_review_read_only');
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('topup_requests', 0);
        $this->getJson('http://review.test/api/v1/customer/wallet', [
            'Authorization' => 'Bearer '.$login['token'],
        ])->assertOk();
    }

    public function test_disabling_or_misconfiguring_review_access_rejects_existing_sessions(): void
    {
        $this->prepareReview();
        $login = $this->login();
        config(['platform.store_review.enabled' => false]);
        $this->getJson('http://review.test/api/v1/customer/profile', [
            'Authorization' => 'Bearer '.$login['token'],
        ])->assertUnauthorized();
        $this->postJson('http://review.test/api/v1/customer/auth/login', [
            'username' => '0810000123', 'password' => self::PASSWORD, 'login_method' => 'password',
        ])->assertForbidden()->assertJsonPath('error.code', 'customer_account_inactive');
        config(['platform.store_review.enabled' => true, 'platform.store_review.customer_id' => 'cus_review_othercustomer']);
        $this->getJson('http://review.test/api/v1/customer/profile', [
            'Authorization' => 'Bearer '.$login['token'],
        ])->assertUnauthorized();
    }

    public function test_same_phone_in_other_tenant_and_regular_customer_ids_never_skip_pin(): void
    {
        $this->prepareReview();
        $this->insertActivePartnerTenantWithDomain('par_other', 'ten_other', 'other-review.test');
        $this->issueCustomerToken('ten_other', 'cus_regular_other');
        DB::table('customers')->where('id', 'cus_regular_other')->update([
            'phone' => '0810000123', 'password_hash' => Hash::make(self::PASSWORD),
        ]);
        $this->postJson('http://other-review.test/api/v1/customer/auth/login', [
            'username' => '0810000123', 'password' => self::PASSWORD, 'login_method' => 'password',
        ])->assertOk()->assertJsonPath('pin_required', true)->assertJsonPath('store_review_account', false);
        config(['platform.store_review.tenant_id' => 'ten_other', 'platform.store_review.customer_id' => 'cus_regular_other']);
        $this->postJson('http://other-review.test/api/v1/customer/auth/login', [
            'username' => '0810000123', 'password' => self::PASSWORD, 'login_method' => 'password',
        ])->assertOk()->assertJsonPath('pin_required', true)->assertJsonPath('store_review_account', false);
    }

    public function test_provisioning_refuses_to_overwrite_an_existing_phone(): void
    {
        $this->prepareReview();
        $this->artisan('customer:provision-store-review', ['--host' => 'review.test', '--phone' => '0810000123',
            '--customer-id' => 'cus_review_another123456789'])
            ->expectsOutput('Account already exists; no customer was changed.')->assertExitCode(1);
        $this->assertDatabaseCount('customers', 1);
        $this->assertTrue(Hash::check(self::PASSWORD, Customer::query()->whereKey(self::REVIEW_ID)->value('password_hash')));
    }

    public function test_provisioning_creates_one_empty_account_without_sending_sms(): void
    {
        $this->insertActivePartnerTenantWithDomain('par_review', 'ten_review', 'review.test');
        $this->app->bind(ProvisionStoreReviewAccountCommand::class, fn () => new class extends ProvisionStoreReviewAccountCommand {
            protected function readPassword(): string { return 'test-review-secret-long-enough'; }
        });
        $this->artisan('customer:provision-store-review', ['--host' => 'review.test', '--phone' => '0810000123',
            '--customer-id' => self::REVIEW_ID])->assertExitCode(0);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseHas('wallets', ['customer_id' => self::REVIEW_ID, 'balance_amount' => 0]);
        $this->assertDatabaseCount('otp_verifications', 0);
        $this->assertTrue(Hash::check(self::PASSWORD, Customer::query()->whereKey(self::REVIEW_ID)->value('password_hash')));
    }

    public function test_provisioning_rejects_ids_exceeding_the_production_column_limit_before_reading_a_password(): void
    {
        $this->insertActivePartnerTenantWithDomain('par_review', 'ten_review', 'review.test');
        $this->artisan('customer:provision-store-review', ['--host' => 'review.test', '--phone' => '0810000123',
            '--customer-id' => 'cus_review_'.str_repeat('a', 20)])->assertExitCode(1);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('wallets', 0);
    }
}
