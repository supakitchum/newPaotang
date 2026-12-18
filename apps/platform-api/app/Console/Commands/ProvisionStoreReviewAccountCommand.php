<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\PartnerTenantDomain;
use App\Models\PartnerTenant;
use App\Modules\Auth\Services\CustomerAuthService;
use App\Support\CustomerNo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class ProvisionStoreReviewAccountCommand extends Command
{
    protected $signature = 'customer:provision-store-review {--host=} {--phone=} {--customer-id=} {--allow-production}';

    protected $description = 'Create one empty review account, without SMS or replacing any existing customer. Read its password from stdin.';

    public function handle(CustomerAuthService $auth): int
    {
        if (app()->environment('production') && ! $this->option('allow-production')) {
            $this->error('Production account creation requires --allow-production.');
            return self::FAILURE;
        }
        $host = trim((string) $this->option('host'));
        $phone = trim((string) $this->option('phone'));
        $id = trim((string) $this->option('customer-id'));
        $domain = PartnerTenantDomain::query()->where('host', $host)->where('status', 'active')->first();
        if ($domain === null || ! preg_match('/^0[0-9]{9}$/', $phone)
            || ! preg_match('/^cus_review_[A-Za-z0-9]{12,19}$/', $id)) {
            $this->error('An active exact domain, Thai phone and unique cus_review_ identifier are required.');
            return self::FAILURE;
        }
        // Never update or reset a customer that already owns this identifier.
        if (Customer::query()->where('tenant_id', $domain->tenant_id)->where('phone', $phone)->exists()
            || Customer::query()->whereKey($id)->exists()) {
            $this->error('Account already exists; no customer was changed.');
            return self::FAILURE;
        }
        $password = $this->readPassword();
        if (strlen($password) < 24 || strlen($password) > 128) {
            $this->error('Supply a random 24-128 character password on stdin.');
            return self::FAILURE;
        }
        $tenantId = (string) $domain->tenant_id;
        $tenant = PartnerTenant::query()->whereKey($tenantId)->where('status', 'active')->first();
        if ($tenant === null) {
            $this->error('The resolved tenant is not active.');
            return self::FAILURE;
        }
        try {
            DB::transaction(function () use ($tenantId, $tenant, $phone, $id, $password, $auth): void {
                if (Customer::query()->where('tenant_id', $tenantId)->where('phone', $phone)->exists()) {
                    throw new \RuntimeException('The phone was claimed concurrently; refusing to replace it.');
                }
                $now = now();
                Customer::query()->create([
                    'id' => $id, 'tenant_id' => $tenantId,
                    'customer_no' => CustomerNo::generate($tenant?->code, $tenantId),
                    'phone' => $phone, 'name' => 'Siamblend Play Review', 'email' => null,
                    'status' => 'active', 'preferred_locale' => 'th-TH',
                    'password_hash' => Hash::make($password),
                    // Never publish a universal PIN. Review sessions skip the gate
                    // only while exact ID + tenant + phone are explicitly enabled.
                    'pin_hash' => Hash::make((string) random_int(100000, 999999)),
                    'pin_set_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $auth->ensurePrimaryWallet($tenantId, $id);
            });
        } catch (\Throwable $error) {
            // Query exceptions may contain credential hashes; do not log or
            // rethrow their raw SQL/message through the production console.
            Log::warning('store_review_account_provision_failed', [
                'exception_type' => $error::class, 'tenant_id' => $tenantId, 'customer_id' => $id,
            ]);
            $this->error('Provisioning failed and the transaction was rolled back. No existing customer was changed.');
            return self::FAILURE;
        }
        Log::notice('store_review_account_provisioned', ['tenant_id' => $tenantId, 'customer_id' => $id]);
        $this->line(json_encode(['created' => true, 'customer_id' => $id,
            'tenant_id' => $tenantId, 'wallet_funded' => false, 'sms_sent' => false], JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }

    protected function readPassword(): string
    {
        return rtrim((string) stream_get_contents(STDIN), "\r\n");
    }
}
