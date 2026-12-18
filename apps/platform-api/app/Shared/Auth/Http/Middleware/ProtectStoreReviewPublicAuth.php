<?php

namespace App\Shared\Auth\Http\Middleware;

use App\Models\CustomerAuthSession;
use App\Models\CustomerExternalAuthState;
use App\Shared\Auth\ApiErrorResponse;
use App\Shared\Auth\StoreReviewAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Public OAuth/native endpoints must not change the shared review identity. */
class ProtectStoreReviewPublicAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $review = app(StoreReviewAccount::class);
        $token = $request->bearerToken();
        if (is_string($token) && $token !== '') {
            // Read only; do not change normal customer sessions or PIN state.
            $session = CustomerAuthSession::query()->where('access_token_hash', hash('sha256', $token))
                ->first(['customer_id']);
            if ($session && $review->isDedicated((object) ['id' => $session->customer_id])) {
                return $this->blocked($request);
            }
        }
        // Browser callbacks can lack a bearer token. Check the server-owned
        // OAuth state before any provider exchange or identity persistence.
        $state = $request->input('state');
        if (is_string($state) && $state !== '' && strlen($state) <= 512) {
            $external = CustomerExternalAuthState::query()->where('state_hash', hash('sha256', $state))
                ->first(['metadata_json']);
            $metadata = $external?->metadata_json ?? [];
            if (is_string($metadata)) $metadata = json_decode($metadata, true) ?? [];
            if (is_array($metadata) && ($metadata['purpose'] ?? '') === 'link'
                && $review->isDedicated((object) ['id' => $metadata['link_customer_id'] ?? ''])) {
                return $this->blocked($request);
            }
        }
        // Missing/invalid normal credentials retain their original validation.
        // DB failures throw before next(): never fail open to a real mutation.
        return $next($request);
    }

    private function blocked(Request $request): Response
    {
        return ApiErrorResponse::make($request, 403, 'store_review_read_only',
            'Use the clearly labelled reviewer demo. Real external identities and credentials cannot be changed for this shared account.');
    }
}
