<?php

namespace App\Shared\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Account-management simulation. Never invokes identity/SMS/deletion services. */
class StoreReviewAccountSandbox
{
    public function captures(string $path): bool
    {
        return (bool) config('platform.store_review.account_sandbox_enabled', false)
            && (bool) preg_match('~^api/v1/customer/(?:profile|auth/me|auth/pin(?:/.*)?|auth/social/accounts(?:/.*)?|account-deletion(?:/.*)?|review-sandbox/(?:social/[^/]+/link|account-deletion/complete))$~D', $path);
    }

    public function dispatch(Request $request, CustomerSessionContext $context, string $method, string $path, array &$state): array|JsonResponse
    {
        $state['account'] ??= [
            'profile' => ['id' => $context->customerId(), 'customer_no' => 'REVIEW-SANDBOX',
                'name' => 'Siamblend Review Sandbox', 'first_name' => 'Review', 'last_name' => 'Sandbox',
                'phone' => (string) config('platform.store_review.phone'), 'email' => 'reviewer@example.invalid', 'preferred_locale' => 'th-TH',
                'reward_payout_bank_account' => null, 'auto_reward_claim' => ['enabled' => false, 'payout_method' => 'wallet_credit']],
            'pin_hash' => Hash::make('123456'), 'pin_failures' => 0, 'pin_locked_until' => 0,
            'social' => [], 'deletion' => null, 'challenges' => [],
        ];
        $account = &$state['account'];
        $now = now()->toISOString();

        if ($method === 'GET') {
            return match ($path) {
                'profile', 'auth/me' => [$this->profile($account), 200],
                'auth/pin/status' => [$this->pinStatus(), 200],
                'auth/social/accounts' => [['accounts' => $this->socialAccounts($account)], 200],
                'account-deletion' => [['request' => $account['deletion'], 'eligibility' => ['eligible' => true, 'blockers' => []]], 200],
                'account-deletion/eligibility' => [['eligible' => true, 'blockers' => []], 200],
                default => $this->error($request, 404, 'not_found'),
            };
        }

        if ($method === 'PATCH' && $path === 'profile') {
            $payload = $request->only(['name', 'first_name', 'last_name', 'email', 'preferred_locale', 'reward_payout_bank_account', 'auto_reward_claim']);
            if ($request->has('phone') || Validator::make($payload, [
                'name' => 'sometimes|required|string|max:100', 'first_name' => 'sometimes|required|string|max:60',
                'last_name' => 'sometimes|required|string|max:60', 'email' => 'sometimes|nullable|email|max:150',
                'preferred_locale' => 'sometimes|in:th-TH,en-US,th,en', 'reward_payout_bank_account' => 'sometimes|array',
                'auto_reward_claim' => 'sometimes|array', 'auto_reward_claim.enabled' => 'sometimes|boolean',
                'auto_reward_claim.payout_method' => 'sometimes|in:wallet_credit,bank_transfer',
            ])->fails() || $payload === []) {
                return $this->error($request, 422, 'validation_failed');
            }
            if (isset($payload['reward_payout_bank_account'])) {
                // Never retain caller-provided real bank details, even in demo cache.
                $payload['reward_payout_bank_account'] = ['bank_name' => 'Sandbox bank',
                    'account_name' => 'Demo account only', 'account_number' => '0000000000'];
            }
            if (isset($payload['auto_reward_claim'])) {
                $payload['auto_reward_claim'] = ['enabled' => (bool) ($payload['auto_reward_claim']['enabled'] ?? false),
                    'payout_method' => $payload['auto_reward_claim']['payout_method'] ?? 'wallet_credit'];
            }
            $account['profile'] = array_replace($account['profile'], $payload);
            return [$this->profile($account), 200];
        }

        if ($method === 'POST' && preg_match('~^review-sandbox/social/(google|line|apple)/link$~D', $path, $match)) {
            // No SDK, OAuth token, provider account, redirect or real identity row.
            $account['social'][$match[1]] = $now;
            return [['accounts' => $this->socialAccounts($account)], 200];
        }
        if ($method === 'DELETE' && preg_match('~^auth/social/accounts/(google|line|apple)$~D', $path, $match)) {
            unset($account['social'][$match[1]]);
            return [['accounts' => $this->socialAccounts($account)], 200];
        }

        if ($method === 'POST' && $path === 'auth/pin/reset/request-otp') {
            $this->challenge($account, 'pin-reset');
            return [['phone_masked' => 'Sandbox only', 'resend_after_seconds' => 0,
                'expires_in_seconds' => 300, 'demo_otp' => '000000'], 202];
        }
        if ($method === 'POST' && $path === 'auth/pin/reset/verify-otp') {
            return $this->verifyOtp($request, $account, 'pin-reset');
        }
        if ($method === 'POST' && in_array($path, ['auth/pin/setup', 'auth/pin/change', 'auth/pin/reset/confirm-otp'], true)) {
            $pinField = $path === 'auth/pin/change' ? 'new_pin' : 'pin';
            if (!$this->validNewPin($request, $pinField)) {
                return $this->error($request, 422, 'validation_failed');
            }
            if ($path === 'auth/pin/change' && !$this->verifyPin($account, (string) $request->input('current_pin'))) {
                return $this->error($request, 422, 'pin_invalid');
            }
            if ($path === 'auth/pin/reset/confirm-otp') {
                $challenge = $account['challenges']['pin-reset'] ?? [];
                if (!$this->validChallengeToken($challenge, (string) $request->input('otp_verification_token'))) {
                    return $this->error($request, 403, 'otp_required');
                }
                unset($account['challenges']['pin-reset']);
            }
            $account['pin_hash'] = Hash::make((string) $request->input($pinField));
            $account['pin_failures'] = 0;
            $account['pin_locked_until'] = 0;
            return [$this->pinStatus(), 200];
        }
        if ($method === 'POST' && $path === 'auth/pin/verify') {
            return $this->verifyPin($account, (string) $request->input('pin'))
                ? [$this->pinStatus(), 200] : $this->error($request, 422, 'pin_invalid');
        }

        if ($method === 'POST' && $path === 'account-deletion/request-otp') {
            if (!$this->verifyPin($account, (string) $request->input('pin'))) {
                return $this->error($request, 422, 'pin_invalid');
            }
            $this->challenge($account, 'deletion');
            return [['pin_verification_token' => $account['challenges']['deletion']['pin_token'],
                'phone_masked' => 'Sandbox only', 'retry_after_seconds' => 0, 'demo_otp' => '000000'], 202];
        }
        if ($method === 'POST' && $path === 'account-deletion/verify-otp') {
            return $this->verifyOtp($request, $account, 'deletion');
        }
        if ($method === 'POST' && $path === 'account-deletion') {
            $challenge = $account['challenges']['deletion'] ?? [];
            if (!$this->validChallengeToken($challenge, (string) $request->input('otp_verification_token'))
                || !hash_equals($challenge['pin_token'] ?? '', (string) $request->input('pin_verification_token'))) {
                return $this->error($request, 403, 'pin_verification_invalid');
            }
            if (Validator::make($request->all(), ['reason_code' => 'required|string|max:60',
                'reason_detail' => 'sometimes|nullable|string|max:500'])->fails()) {
                return $this->error($request, 422, 'validation_failed');
            }
            if (($account['deletion']['status'] ?? '') === 'pending') {
                return $this->error($request, 409, 'deletion_request_exists');
            }
            $account['deletion'] = ['id' => 'review_deletion_'.Str::lower(Str::random(16)), 'status' => 'pending',
                'reason_code' => $request->input('reason_code'), 'scheduled_for' => now()->addDays(7)->toISOString(),
                'remaining_seconds' => 604800, 'blockers' => [], 'read_only' => true, 'created_at' => $now];
            unset($account['challenges']['deletion']);
            return [$account['deletion'], 201];
        }
        if ($method === 'POST' && in_array($path, ['account-deletion/cancel', 'review-sandbox/account-deletion/complete'], true)) {
            if (($account['deletion']['status'] ?? '') !== 'pending') {
                return $this->error($request, 404, 'deletion_request_not_found');
            }
            if ($path === 'account-deletion/cancel' && !$this->verifyPin($account, (string) $request->input('pin'))) {
                return $this->error($request, 422, 'pin_invalid');
            }
            $account['deletion']['status'] = $path === 'account-deletion/cancel' ? 'cancelled' : 'completed';
            $account['deletion']['read_only'] = false;
            $account['deletion']['remaining_seconds'] = 0;
            // Only the sample record is completed; real customer and credentials stay active.
            return [$account['deletion'], 200];
        }
        return $this->error($request, 403, 'store_review_read_only');
    }

    private function profile(array $account): array
    {
        return $account['profile'] + $this->pinStatus() + ['status' => 'active', 'store_review_account' => true];
    }

    private function pinStatus(): array
    {
        // Demo PIN never changes the real authentication/session policy.
        return ['has_pin' => true, 'pin_verified' => true, 'pin_required' => false, 'pin_setup_required' => false];
    }

    private function socialAccounts(array $account): array
    {
        return array_map(fn ($provider) => ['provider' => $provider, 'linked' => isset($account['social'][$provider]),
            'display_name' => isset($account['social'][$provider]) ? 'Sandbox '.$provider.' — not a real account' : '',
            'email' => '', 'picture_url' => '', 'linked_at' => $account['social'][$provider] ?? null, 'last_login_at' => null],
            ['google', 'line', 'apple']);
    }

    private function validNewPin(Request $request, string $field): bool
    {
        $pin = $request->input($field);
        return is_string($pin) && (bool) preg_match('/^[0-9]{6}$/D', $pin)
            && $pin === $request->input($field.'_confirmation');
    }

    private function verifyPin(array &$account, string $pin): bool
    {
        if ($account['pin_locked_until'] > now()->getTimestamp() || !preg_match('/^[0-9]{6}$/D', $pin)) {
            return false;
        }
        if (!Hash::check($pin, $account['pin_hash'])) {
            if (++$account['pin_failures'] >= 5) {
                $account['pin_locked_until'] = now()->getTimestamp() + 30;
                $account['pin_failures'] = 0;
            }
            return false;
        }
        $account['pin_failures'] = 0;
        return true;
    }

    private function challenge(array &$account, string $purpose): void
    {
        $account['challenges'][$purpose] = ['expires_at' => now()->getTimestamp() + 300,
            'pin_token' => 'review_pin_'.Str::random(32), 'otp_token' => '', 'attempts' => 0];
    }

    private function verifyOtp(Request $request, array &$account, string $purpose): array|JsonResponse
    {
        $challenge = &$account['challenges'][$purpose];
        if (!is_array($challenge) || ($challenge['expires_at'] ?? 0) <= now()->getTimestamp()
            || ($challenge['attempts'] ?? 0) >= 5 || $request->input('otp') !== '000000') {
            if (is_array($challenge)) ++$challenge['attempts'];
            return $this->error($request, 422, 'otp_invalid');
        }
        $challenge['otp_token'] = 'review_otp_'.Str::random(32);
        return [['otp_verification_token' => $challenge['otp_token'], 'verified' => true], 200];
    }

    private function validChallengeToken(array $challenge, string $token): bool
    {
        return ($challenge['expires_at'] ?? 0) > now()->getTimestamp()
            && $token !== '' && hash_equals($challenge['otp_token'] ?? '', $token);
    }

    private function error(Request $request, int $status, string $code): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code,
            'message' => 'Sandbox request rejected. No real account data or credentials were changed.',
            'details' => [], 'request_id' => $request->header('X-Request-Id')]], $status,
            ['Cache-Control' => 'no-store, private', 'X-Siamblend-Review-Sandbox' => '1']);
    }
}
