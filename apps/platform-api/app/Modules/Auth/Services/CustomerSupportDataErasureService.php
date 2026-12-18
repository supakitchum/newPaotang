<?php

namespace App\Modules\Auth\Services;

use App\Models\CustomerAccountDeletionRequest;
use App\Modules\CustomerSupport\Services\SupportSessionTokenService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class CustomerSupportDataErasureService
{
    public function __construct(private readonly SupportSessionTokenService $tokens) {}

    public function erase(CustomerAccountDeletionRequest $request): void
    {
        $attested = config('support.account_erasure_no_support_tenants', []);
        if (is_array($attested) && in_array((string) $request->tenant_id, $attested, true)) {
            $feature = \Illuminate\Support\Facades\DB::table('partner_tenant_feature_flags')
                ->where('tenant_id', $request->tenant_id)->where('feature_key', 'customer_support')->first();
            $customer = \App\Models\Customer::query()->where('tenant_id', $request->tenant_id)->whereKey($request->customer_id)->firstOrFail();
            if ($feature !== null && ! (bool) $feature->enabled && $customer->support_accessed_at === null) return;
        }
        $url = trim((string) config('support.account_erasure_url'));
        if ($url === '' || (app()->environment('production') && parse_url($url, PHP_URL_SCHEME) !== 'https')) {
            throw new RuntimeException('The private Support erasure endpoint is not configured.');
        }
        try {
            $issued = $this->tokens->issue([
                'sub' => (string) $request->customer_id, 'tenant_id' => (string) $request->tenant_id,
                'actor_type' => 'customer', 'purpose' => 'account_data_erasure',
                'deletion_request_id' => (string) $request->id,
                'exp' => now()->getTimestamp() + 120,
            ]);
            $response = Http::withToken($issued['token'])->acceptJson()->timeout(10)->delete($url);
            if (! $response->successful() || $response->json('erased') !== true) throw new RuntimeException();
        } catch (Throwable) {
            // No token, user identity or provider body in errors/logs.
            throw new RuntimeException('Support account data erasure needs retry.');
        }
    }
}
