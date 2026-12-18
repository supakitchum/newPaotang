<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerAccountDeletionRequest;
use App\Models\CustomerSocialIdentity;
use App\Modules\Auth\Services\AppleUserTokenService;
use App\Modules\Auth\Services\CustomerAccountDeletionService;
use App\Modules\Auth\Services\CustomerPersonalDataErasureService;
use App\Modules\CustomerSupport\Services\SupportSessionTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class CustomerPersonalDataErasureTest extends TestCase
{
    use PartnerStoreFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Http::preventStrayRequests();
    }

    private function fixture(int $version = 1): array
    {
        $this->insertActivePartnerTenantWithDomain('par_erase', 'ten_erase', 'erase.test');
        $this->issueCustomerToken('ten_erase', 'cus_erase');
        $this->issueCustomerToken('ten_erase', 'cus_other');
        DB::table('wallets')->insert([
            'id' => 'wal_erase', 'tenant_id' => 'ten_erase', 'customer_id' => 'cus_erase',
            'type' => 'primary', 'name' => 'Primary wallet', 'status' => 'active',
            'balance_amount' => 0, 'currency' => 'THB', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customers')->where('id', 'cus_erase')->update([
            'name' => 'Privacy Test', 'first_name' => 'Privacy', 'last_name' => 'Test',
            'email' => 'erasure@example.test', 'avatar_url' => 'https://images.example.test/fake-avatar',
            'reward_payout_bank_account_json' => json_encode(['bank' => 'unit-test-only']),
        ]);
        $customer = Customer::query()->findOrFail('cus_erase');
        $request = CustomerAccountDeletionRequest::query()->create([
            'id' => 'cad_erase123456789012', 'tenant_id' => 'ten_erase', 'customer_id' => 'cus_erase',
            'status' => 'pending', 'reason_code' => 'no_longer_use', 'reason_detail' => 'Private test reason',
            'idempotency_key' => 'erase-unit-test', 'payload_hash' => hash('sha256', 'test'),
            'pin_verified_at' => now()->subDays(8), 'otp_verified_at' => now()->subDays(8),
            'requested_at' => now()->subDays(8), 'scheduled_for' => now()->subMinute(),
            'identity_snapshot_json' => ['phone' => $customer->phone, 'name' => $customer->name],
            'erasure_policy_version' => $version,
        ]);
        return [$customer, $request];
    }

    private function fakeSupport(bool $success = true): void
    {
        config(['support.account_erasure_url' => 'https://support.example.test/api/v1/internal/account-data']);
        $issuer = Mockery::mock(SupportSessionTokenService::class);
        $issuer->shouldReceive('issue')->once()->with(Mockery::on(fn ($claims) =>
            $claims['sub'] === 'cus_erase' && $claims['tenant_id'] === 'ten_erase' &&
            $claims['purpose'] === 'account_data_erasure' && $claims['exp'] <= time() + 120))
            ->andReturn(['token' => 'unit-test-erasure-token', 'expires_at' => now()->addMinutes(2)->toISOString()]);
        $this->app->instance(SupportSessionTokenService::class, $issuer);
        Http::fake(['https://support.example.test/*' => Http::response(['erased' => $success], $success ? 200 : 503)]);
    }

    public function test_future_consent_erases_operational_identity_preserves_financial_integrity_and_other_customers(): void
    {
        [$customer, $request] = $this->fixture();
        $phone = $customer->phone;
        $other = DB::table('customers')->where('id', 'cus_other')->first();
        foreach (['cus_erase', 'cus_other'] as $author) {
            $owner = ['tenant_id' => 'ten_erase', 'customer_id' => $author];
            DB::table('creator_posts')->insert($owner + [
                'id' => 'post_'.$author, 'body' => 'A post', 'images' => '[]', 'created_at' => now(),
            ]);
            $otherId = $author === 'cus_erase' ? 'cus_other' : 'cus_erase';
            DB::table('creator_members')->insert($owner + ['rules_version' => 'v1', 'accepted_at' => now()]);
            DB::table('creator_blocks')->insert($owner + ['blocked_id' => $otherId]);
            DB::table('creator_reports')->insert($owner + [
                'author_id' => $otherId, 'post_id' => 'post_'.$otherId, 'target' => 'post', 'reason' => 'Report',
            ]);
            DB::table('creator_decisions')->insert($owner + [
                'post_id' => 'post_'.$author, 'admin_id' => 'admin', 'action' => 'hide', 'reason' => 'Reason',
            ]);
            DB::table('creator_follows')->insert($owner + ['source_name' => 'Example']);
        }
        CustomerSocialIdentity::query()->create([
            'id' => 'csi_erase_fake', 'tenant_id' => 'ten_erase', 'customer_id' => 'cus_erase',
            'provider' => 'google', 'provider_user_id' => 'fake-provider-id', 'email' => 'erasure@example.test',
        ]);
        $this->fakeSupport();
        $result = app(CustomerAccountDeletionService::class)->processDue();
        $this->assertSame(1, $result['completed']);
        $fresh = $customer->fresh();
        $this->assertSame('deleted', $fresh->status);
        $this->assertSame('Deleted account', $fresh->name);
        foreach (['phone', 'email', 'first_name', 'last_name', 'avatar_url', 'password_hash',
            'pin_hash', 'reward_payout_bank_account_json', 'reward_payout_bank_account_encrypted'] as $field) {
            $this->assertNull($fresh->{$field}, $field);
        }
        $this->assertNotNull($fresh->personal_data_erased_at);
        $this->assertSame(CustomerPersonalDataErasureService::phoneDigest('ten_erase', $phone), $fresh->phone_reuse_digest);
        $this->assertArrayNotHasKey('phone_reuse_digest', $fresh->toArray());
        $this->assertNull($request->fresh()->identity_snapshot_json);
        $this->assertNull($request->fresh()->reason_detail);
        $this->assertDatabaseCount('creator_reports', 0);
        $this->assertDatabaseCount('creator_blocks', 0);
        foreach (['creator_posts', 'creator_follows', 'creator_members', 'creator_decisions'] as $table) {
            $this->assertDatabaseMissing($table, ['customer_id' => 'cus_erase']);
            $this->assertDatabaseHas($table, ['customer_id' => 'cus_other']);
        }
        $this->assertDatabaseMissing('customer_social_identities', ['id' => 'csi_erase_fake']);
        $this->assertDatabaseHas('wallets', ['customer_id' => 'cus_erase', 'balance_amount' => 0]);
        $this->assertEquals($other, DB::table('customers')->where('id', 'cus_other')->first());
        Http::assertSentCount(1);

        $payload = ['name' => 'New customer', 'phone' => $phone,
            'password' => 'unit-test-password', 'password_confirmation' => 'unit-test-password'];
        $this->postJson('http://erase.test/api/v1/customer/auth/register', $payload, ['Idempotency-Key' => 'erased-phone-cooldown'])
            ->assertConflict()->assertJsonPath('error.code', 'account_reuse_cooldown');
        DB::table('customers')->where('id', 'cus_erase')->update(['phone_reuse_after' => now()->subSecond()]);
        $this->postJson('http://erase.test/api/v1/customer/auth/register', $payload, ['Idempotency-Key' => 'erased-phone-reuse'])
            ->assertCreated();
    }

    public function test_external_processor_failure_does_not_mark_account_erased_or_completed(): void
    {
        [$customer, $request] = $this->fixture();
        $before = $customer->getAttributes();
        $this->fakeSupport(false);
        $result = app(CustomerAccountDeletionService::class)->processDue();
        $this->assertSame(0, $result['completed']);
        $this->assertSame(1, $result['retrying']);
        $this->assertSame($before, $customer->fresh()->getAttributes());
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_owner_attested_unused_support_is_skipped_only_until_customer_has_used_it(): void
    {
        [$customer, $request] = $this->fixture();
        config(['support.account_erasure_no_support_tenants' => ['ten_erase']]);
        DB::table('partner_tenant_feature_flags')->insert([
            'id' => 'ptff_unused_support', 'tenant_id' => 'ten_erase', 'feature_key' => 'customer_support',
            'enabled' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(\App\Modules\Auth\Services\CustomerSupportDataErasureService::class)->erase($request);
        Http::assertNothingSent();
        $customer->forceFill(['support_accessed_at' => now()])->save();
        $this->expectException(\RuntimeException::class);
        app(\App\Modules\Auth\Services\CustomerSupportDataErasureService::class)->erase($request);
    }

    public function test_legacy_requests_do_not_trigger_new_irreversible_erasure(): void
    {
        [$customer] = $this->fixture(0);
        app(CustomerAccountDeletionService::class)->processDue();
        $this->assertSame('Privacy Test', $customer->fresh()->name);
        $this->assertSame('erasure@example.test', $customer->fresh()->email);
        $this->assertNull($customer->fresh()->personal_data_erased_at);
        Http::assertNothingSent();
    }

    public function test_completion_receipt_is_private_tenant_bound_and_survives_session_revocation(): void
    {
        [$customer, $request] = $this->fixture();
        $proof = hash_hmac('sha256', 'account-deletion-receipt:ten_erase:'.$request->id, (string) config('app.key'));
        $this->postJson('http://erase.test/api/v1/customer/account-deletion/receipt', ['request_id' => $request->id])
            ->assertNotFound();
        $this->postJson('http://erase.test/api/v1/customer/account-deletion/receipt', ['request_id' => $request->id], ['X-Deletion-Receipt' => str_repeat('0', 64)])
            ->assertNotFound();
        $this->fakeSupport();
        app(CustomerAccountDeletionService::class)->processDue();
        $response = $this->postJson('http://erase.test/api/v1/customer/account-deletion/receipt', ['request_id' => $request->id], ['X-Deletion-Receipt' => $proof])
            ->assertOk()->assertJsonPath('status', 'completed');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(['status', 'scheduled_for', 'completed_at'], array_keys($response->json()));
        $this->insertActivePartnerTenantWithDomain('par_other_erase', 'ten_other_erase', 'other-erase.test');
        $this->postJson('http://other-erase.test/api/v1/customer/account-deletion/receipt', ['request_id' => $request->id], ['X-Deletion-Receipt' => $proof])
            ->assertNotFound();
        DB::table('customers')->where('id', $customer->id)->update(['phone_reuse_after' => now()->subSecond()]);
        app(CustomerAccountDeletionService::class)->processDue();
        $this->assertNull($customer->fresh()->phone_reuse_digest);
    }

    public function test_erasure_rejects_cross_customer_scope_without_changes(): void
    {
        [$customer, $request] = $this->fixture();
        $request->customer_id = 'cus_other';
        $this->expectException(\RuntimeException::class);
        app(CustomerPersonalDataErasureService::class)->erase($customer, $request);
    }

    public function test_apple_token_ciphertext_is_private_and_revocation_is_bounded_to_customer(): void
    {
        [$customer] = $this->fixture();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);
        DB::table('tenant_social_auth_providers')->insert([
            'id' => 'tap_erase_apple', 'tenant_id' => 'ten_erase', 'provider' => 'apple', 'status' => 'active',
            'client_id_encrypted' => Crypt::encryptString('com.siamblend'),
            'team_id_encrypted' => Crypt::encryptString('UNITTESTTEAM'),
            'key_id_encrypted' => Crypt::encryptString('UNITTESTKEY'),
            'private_key_encrypted' => Crypt::encryptString($pem),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $service = app(AppleUserTokenService::class);
        $ciphertext = $service->encryptedTokens(['refresh_token' => 'unit-test-only-refresh-token'], 'com.siamblend');
        $identity = CustomerSocialIdentity::query()->create([
            'id' => 'csi_apple_erase', 'tenant_id' => 'ten_erase', 'customer_id' => $customer->id,
            'provider' => 'apple', 'provider_user_id' => 'unit-test-apple-user',
            'metadata_json' => ['_apple_user_token_encrypted' => $ciphertext],
        ]);
        $this->assertStringNotContainsString('unit-test-only-refresh-token', json_encode($identity->getAttributes()));
        $this->assertArrayNotHasKey('metadata_json', $identity->toArray());
        Http::fake(['https://appleid.apple.com/auth/revoke' => Http::response('', 200)]);
        $result = $service->revokeCustomer('ten_erase', 'cus_erase');
        $this->assertSame(['revoked' => 1, 'legacy_without_token' => 0], $result);
        Http::assertSent(fn ($request) => $request['client_id'] === 'com.siamblend' &&
            $request['token'] === 'unit-test-only-refresh-token' && $request['token_type_hint'] === 'refresh_token');
        $this->assertSame(['revoked' => 0, 'legacy_without_token' => 0], $service->revokeCustomer('ten_erase', 'cus_other'));
        Http::assertSentCount(1);
    }
}
