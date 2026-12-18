<?php

namespace App\Modules\Auth\Services;

use App\Models\CustomerSocialIdentity;
use App\Models\TenantSocialAuthProvider;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Private Apple user-token handling. Never returns tokens in customer resources. */
class AppleUserTokenService
{
    public function __construct(private readonly TenantSocialAuthService $providers) {}

    public function exchange(TenantSocialAuthProvider $provider, string $clientId, string $code, ?string $redirect = null): array
    {
        $payload = ['client_id' => $clientId, 'client_secret' => $this->clientSecret($provider, $clientId),
            'code' => $code, 'grant_type' => 'authorization_code'];
        if ($redirect !== null) $payload['redirect_uri'] = $redirect;
        try {
            $response = Http::asForm()->timeout(10)->post($this->endpoint('token_url', 'https://appleid.apple.com/auth/token'), $payload);
            if (! $response->successful()) throw new RuntimeException();
            $tokens = $response->json();
            if (! is_array($tokens) || ! is_string($tokens['id_token'] ?? null)) throw new RuntimeException();
            return $tokens;
        } catch (Throwable) {
            throw new RuntimeException('Apple credential exchange is unavailable.');
        }
    }

    public function encryptedTokens(array $tokens, string $clientId): ?string
    {
        $refresh = trim((string) ($tokens['refresh_token'] ?? ''));
        $access = trim((string) ($tokens['access_token'] ?? ''));
        $value = $refresh !== '' ? $refresh : $access;
        if ($value === '' || strlen($value) > 8192) return null;
        return Crypt::encryptString(json_encode([
            'token' => $value, 'token_type_hint' => $refresh !== '' ? 'refresh_token' : 'access_token',
            'client_id' => $clientId,
        ], JSON_THROW_ON_ERROR));
    }

    public function revokeCustomer(string $tenantId, string $customerId): array
    {
        $identities = CustomerSocialIdentity::query()->where('tenant_id', $tenantId)
            ->where('customer_id', $customerId)->where('provider', 'apple')->lockForUpdate()->get();
        $revoked = 0;
        $withoutToken = 0;
        foreach ($identities as $identity) {
            $metadata = is_array($identity->metadata_json) ? $identity->metadata_json : [];
            $ciphertext = $metadata['_apple_user_token_encrypted'] ?? null;
            if (! is_string($ciphertext) || $ciphertext === '') {
                // Older JWT-only sign-ins have no revocable token. Apple TN3194
                // says deletion must still complete; expose manual guidance.
                $withoutToken++;
                continue;
            }
            try {
                $credential = json_decode(Crypt::decryptString($ciphertext), true, flags: JSON_THROW_ON_ERROR);
                $provider = TenantSocialAuthProvider::query()->where('tenant_id', $tenantId)->where('provider', 'apple')->first();
                if (! $provider instanceof TenantSocialAuthProvider || ! is_array($credential) ||
                    ! is_string($credential['token'] ?? null) || $credential['token'] === '' ||
                    ! in_array($credential['token_type_hint'] ?? null, ['refresh_token', 'access_token'], true)) throw new RuntimeException();
                $clientId = (string) ($credential['client_id'] ?? '');
                $allowed = [trim((string) config('platform.social_auth.apple.native_client_id', 'com.siamblend')),
                    $this->providers->decrypted($provider, 'client_id_encrypted')];
                if ($clientId === '' || ! in_array($clientId, $allowed, true)) throw new RuntimeException();
                $response = Http::asForm()->timeout(10)->post($this->endpoint('revoke_url', 'https://appleid.apple.com/auth/revoke'), [
                    'client_id' => $clientId, 'client_secret' => $this->clientSecret($provider, $clientId),
                    'token' => $credential['token'], 'token_type_hint' => $credential['token_type_hint'],
                ]);
                if (! $response->successful()) throw new RuntimeException();
                // A successful revocation is repeatable if a later processor
                // fails. Keep the encrypted token until the erasure commits.
                $revoked++;
            } catch (Throwable) {
                throw new RuntimeException('Apple token revocation needs retry; account data has not been erased.');
            }
        }
        return ['revoked' => $revoked, 'legacy_without_token' => $withoutToken];
    }

    private function clientSecret(TenantSocialAuthProvider $provider, string $clientId): string
    {
        try {
            $team = $this->providers->decrypted($provider, 'team_id_encrypted');
            $keyId = $this->providers->decrypted($provider, 'key_id_encrypted');
            $key = $this->providers->decrypted($provider, 'private_key_encrypted');
            if ($team === '' || $keyId === '' || $key === '' || $clientId === '') throw new RuntimeException();
            return JWT::encode(['iss' => $team, 'iat' => time(), 'exp' => time() + 300,
                'aud' => 'https://appleid.apple.com', 'sub' => $clientId], $key, 'ES256', $keyId);
        } catch (Throwable) {
            throw new RuntimeException('Apple revocation signing is not configured.');
        }
    }

    private function endpoint(string $setting, string $fallback): string
    {
        $endpoint = trim((string) config('platform.social_auth.apple.'.$setting, $fallback));
        if (app()->environment('production') &&
            (parse_url($endpoint, PHP_URL_SCHEME) !== 'https' || parse_url($endpoint, PHP_URL_HOST) !== 'appleid.apple.com')) {
            throw new RuntimeException('Unexpected Apple endpoint.');
        }
        return $endpoint;
    }
}
