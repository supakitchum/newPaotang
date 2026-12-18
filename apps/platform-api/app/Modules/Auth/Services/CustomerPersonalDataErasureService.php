<?php

namespace App\Modules\Auth\Services;

use App\Models\Customer;
use App\Models\CustomerAccountDeletionRequest;
use App\Modules\PublicSite\Services\CreatorPostService;
use App\Shared\Auth\StoreReviewAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Removes operational personal data, never financial ledgers or settled orders. */
class CustomerPersonalDataErasureService
{
    public static function phoneDigest(string $tenantId, string $phone): string
    {
        $key = (string) config('app.key');
        if ($key === '') throw new RuntimeException('Privacy digest key is not configured.');
        return hash_hmac('sha256', 'customer-phone-reuse:'.$tenantId.':'.$phone, $key);
    }

    public function erase(Customer $customer, CustomerAccountDeletionRequest $request): void
    {
        if ((int) $request->erasure_policy_version !== 1 ||
            (string) $request->customer_id !== (string) $customer->id ||
            (string) $request->tenant_id !== (string) $customer->tenant_id ||
            app(StoreReviewAccount::class)->matches($customer)) {
            throw new RuntimeException('Customer erasure scope is invalid.');
        }
        $tenant = (string) $customer->tenant_id;
        $id = (string) $customer->id;
        $phone = trim((string) $customer->phone);
        $now = now();
        if (Schema::hasTable('creator_posts')) {
            app(CreatorPostService::class)->remove($tenant, $id);
        }
        foreach (['creator_reports' => 'author_id', 'creator_blocks' => 'blocked_id'] as $table => $other) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('tenant_id', $tenant)->where($other, $id)->delete();
            }
        }
        if (Schema::hasTable('customer_external_auth_states')) {
            DB::table('customer_external_auth_states')->where('tenant_id', $tenant)
                ->where('metadata_json->link_customer_id', $id)->delete();
        }
        if (Schema::hasTable('customer_line_link_tokens')) {
            $providerIds = DB::table('customer_social_identities')->where('tenant_id', $tenant)->where('customer_id', $id)
                ->get(['provider', 'provider_user_id'])->map(fn ($identity) => $identity->provider.':'.$identity->provider_user_id)->all();
            $lineIds = DB::table('customer_line_identities')->where('tenant_id', $tenant)->where('customer_id', $id)->pluck('line_user_id')->all();
            $linkIds = array_merge($providerIds, $lineIds);
            if ($linkIds !== []) DB::table('customer_line_link_tokens')->where('tenant_id', $tenant)->whereIn('line_user_id', $linkIds)->delete();
        }
        $notificationIds = Schema::hasTable('customer_notification_recipients')
            ? DB::table('customer_notification_recipients')->where('tenant_id', $tenant)->where('customer_id', $id)->pluck('notification_id')->all()
            : [];
        // Child delivery rows have explicit cascading foreign keys. Each
        // operation is bounded to the exact tenant and consenting customer.
        foreach (['creator_members', 'creator_reports', 'creator_blocks', 'creator_decisions', 'creator_follows', 'customer_push_devices', 'customer_biometric_devices',
            'customer_social_identities', 'customer_line_identities',
            'customer_notification_recipients', 'customer_password_reset_requests',
            'customer_biometric_challenges', 'customer_pin_assertions',
            'customer_passkey_challenges', 'line_notification_deliveries'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'customer_id')) {
                DB::table($table)->where('tenant_id', $tenant)->where('customer_id', $id)->delete();
            }
        }
        if (Schema::hasTable('customer_passkeys')) {
            DB::table('customer_passkeys')->where('tenant_id', $tenant)->where('user_id', $id)->delete();
        }
        if ($phone !== '') {
            if (Schema::hasTable('otp_verifications') && Schema::hasTable('sms_delivery_logs')) {
                $otpIds = DB::table('otp_verifications')->where('tenant_id', $tenant)->where('phone', $phone)->pluck('id');
                foreach ($otpIds as $otpId) {
                    DB::table('sms_delivery_logs')->where('tenant_id', $tenant)
                        ->where('request_json->otp_verification_id', $otpId)->delete();
                }
            }
            foreach (['otp_verifications', 'customer_password_reset_requests'] as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'phone')) {
                    DB::table($table)->where('tenant_id', $tenant)->where('phone', $phone)->delete();
                }
            }
            if (Schema::hasTable('idempotency_keys')) {
                DB::table('idempotency_keys')->where('tenant_id', $tenant)
                    ->whereIn('actor_id', [$id, $tenant.':'.$id, $tenant.':'.$phone])->delete();
            }
        }
        if ($notificationIds !== []) {
            DB::table('customer_notifications')->where('tenant_id', $tenant)->whereIn('id', $notificationIds)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('customer_notification_recipients')
                    ->whereColumn('customer_notification_recipients.notification_id', 'customer_notifications.id'))
                ->delete();
        }
        // Retain only an opaque closed-account record for financial referential
        // integrity and the existing 90-day anti-abuse rule; no plain phone.
        $customer->forceFill([
            'name' => 'Deleted account', 'first_name' => null, 'last_name' => null,
            'phone' => null, 'email' => null, 'avatar_url' => null,
            'customer_no' => 'deleted_'.substr(hash('sha256', $tenant.':'.$id), 0, 22),
            'password_hash' => null, 'pin_hash' => null,
            'pin_set_at' => null, 'pin_changed_at' => null, 'pin_last_verified_at' => null,
            'pin_failed_attempts' => 0, 'pin_locked_until' => null,
            'reward_payout_bank_account_json' => null, 'reward_payout_bank_account_encrypted' => null,
            'auto_reward_claim_enabled' => false, 'auto_reward_claim_payout_method' => null,
            'suspension_reason' => null, 'last_login_at' => null,
            'phone_reuse_digest' => $phone === '' ? null : self::phoneDigest($tenant, $phone),
            'personal_data_erased_at' => $now,
            'support_accessed_at' => null,
        ])->save();
        foreach (DB::table('customer_auth_sessions')->where('tenant_id', $tenant)->where('customer_id', $id)->pluck('id') as $sessionId) {
            DB::table('customer_auth_sessions')->where('tenant_id', $tenant)->where('customer_id', $id)->where('id', $sessionId)->update([
                'access_token_hash' => hash('sha256', random_bytes(32)),
                'refresh_token_hash' => null, 'refresh_expires_at' => null,
                'revoked_at' => $now, 'revoked_reason' => 'account_deleted', 'updated_at' => $now,
            ]);
        }
        CustomerAccountDeletionRequest::query()->where('tenant_id', $tenant)->where('customer_id', $id)
            ->update(['identity_snapshot_json' => null, 'reason_detail' => null]);
        $request->identity_snapshot_json = null;
        $request->reason_detail = null;
    }
}
