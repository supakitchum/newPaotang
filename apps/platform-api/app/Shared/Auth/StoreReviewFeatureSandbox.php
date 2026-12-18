<?php

namespace App\Shared\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Remaining reviewer demonstrations. No real credential/provider/model writes. */
class StoreReviewFeatureSandbox
{
    public function captures(string $path): bool
    {
        return (bool) config('platform.store_review.feature_sandbox_enabled', false)
            && (bool) preg_match('~^api/v1/customer/(?:auth/(?:biometric/devices|passkeys)(?:/[^/]+)?|line-notifications|activities(?:/[^/]+(?:/(?:rights|entries))?)?|activity-awards|activity-claims(?:/[^/]+)?|affiliate(?:/.*)?|review-sandbox/(?:security/(?:biometric|passkey)/register|line/connect))$~D', $path);
    }

    public function dispatch(Request $request, CustomerSessionContext $context, string $method, string $path, array &$state, callable $credit): array
    {
        $state['features'] ??= ['biometric' => [], 'passkey' => [], 'line' => null,
            'entries' => [], 'activity_claims' => [], 'activity_claimed' => false,
            'affiliate' => false, 'affiliate_name' => 'Demo store', 'affiliate_balance' => 50000,
            'affiliate_payouts' => [], 'referral_applied' => false];
        $demo = &$state['features'];
        $now = now()->toISOString();
        if ($method === 'GET') {
            if ($path === 'auth/biometric/devices') return [['data' => array_values($demo['biometric'])], 200];
            if ($path === 'auth/passkeys') return [$this->passkeys($demo), 200];
            if ($path === 'line-notifications') return [$this->line($demo), 200];
            if ($path === 'activities') return [$this->page([$this->activity($demo), $this->activity($demo, true)]), 200];
            if (in_array($path, ['activities/review_activity', 'activities/review-sandbox-activity'], true)) return [$this->activity($demo), 200];
            if (in_array($path, ['activities/review_cashback', 'activities/review-sandbox-cashback'], true)) return [$this->activity($demo, true), 200];
            if ($path === 'activities/review_activity/rights') return [$this->activity($demo)['rights'], 200];
            if ($path === 'activity-awards') return [$this->page([$this->award($demo)]), 200];
            if ($path === 'activity-claims') return [$this->page(array_values($demo['activity_claims'])), 200];
            if (preg_match('~^activity-claims/(review_activity_claim_[a-z0-9]+)$~D', $path, $match)) {
                return isset($demo['activity_claims'][$match[1]]) ? [$demo['activity_claims'][$match[1]], 200] : $this->error(404, 'not_found');
            }
            if ($path === 'affiliate') return [$this->affiliate($demo), 200];
            if ($path === 'affiliate/commissions') return [$this->page($this->commissions()), 200];
            if ($path === 'affiliate/payouts') return [$this->page(array_values($demo['affiliate_payouts'])), 200];
            if ($path === 'affiliate/tier-campaigns') return [$this->page([$this->campaign()]), 200];
            if ($path === 'affiliate/tier-campaigns/review_campaign') return [$this->campaign(), 200];
            return $this->error(404, 'not_found');
        }
        if ($method === 'POST' && preg_match('~^review-sandbox/security/(biometric|passkey)/register$~D', $path, $match)) {
            // Never receive a real key/credential/token, even into Redis.
            if (array_diff(array_keys($request->all()), ['name']) !== []
                || Validator::make($request->all(), ['name' => 'sometimes|required|string|max:120'])->fails()) return $this->error(422, 'validation_failed');
            $kind = $match[1];
            if (count(array_filter($demo[$kind], fn ($row) => $row['status'] === 'active')) >= 5) return $this->error(409, 'demo_limit');
            $id = 'review_'.$kind.'_'.Str::lower(Str::random(12));
            $row = ['id' => $id, 'status' => 'active', 'registered_at' => $now,
                'last_used_at' => null, 'revoked_at' => null];
            $row += $kind === 'passkey'
                ? ['name' => (string) $request->input('name', 'Demo passkey'), 'authenticator' => 'Sandbox — no real credential']
                : ['device_id' => 'review-device', 'platform' => 'android', 'device_name' => 'Sandbox — no real biometric binding', 'created_at' => $now];
            $demo[$kind][$id] = $row;
            return [['data' => $row], 201];
        }
        if ($method === 'DELETE' && preg_match('~^auth/(biometric/devices|passkeys)/(review_(biometric|passkey)_[a-z0-9]+)$~D', $path, $match)) {
            $kind = $match[1] === 'passkeys' ? 'passkey' : 'biometric';
            if (!isset($demo[$kind][$match[2]])) return $this->error(404, 'not_found');
            $demo[$kind][$match[2]]['status'] = 'revoked';
            $demo[$kind][$match[2]]['revoked_at'] = $now;
            return [['data' => $demo[$kind][$match[2]]], 200];
        }
        if ($method === 'POST' && $path === 'review-sandbox/line/connect') {
            if ($request->all() !== []) return $this->error(422, 'validation_failed');
            $demo['line'] = ['id' => 'review_line', 'display_name' => 'Demo LINE — not a real account',
                'picture_url' => '', 'friend_flag' => true, 'notification_enabled' => true];
            return [$this->line($demo), 200];
        }
        if ($path === 'line-notifications' && $method === 'PATCH') {
            if ($demo['line'] === null || Validator::make($request->all(), ['notification_enabled' => 'required|boolean'])->fails()) return $this->error(422, 'validation_failed');
            $demo['line']['notification_enabled'] = (bool) $request->input('notification_enabled');
            return [$this->line($demo), 200];
        }
        if ($path === 'line-notifications' && $method === 'DELETE') {
            $demo['line'] = null;
            return [$this->line($demo), 200];
        }
        if ($method === 'POST' && $path === 'activities/review_activity/entries') {
            if (Validator::make($request->all(), ['prediction_type' => 'required|in:last2', 'selected_number' => 'required|regex:/^[0-9]{2}$/'])->fails()) return $this->error(422, 'validation_failed');
            if (count($demo['entries']) >= 5) return $this->error(409, 'activity_no_rights');
            if (in_array($request->input('selected_number'), array_column($demo['entries'], 'selected_number'), true)) return $this->error(409, 'activity_number_reserved');
            $row = ['id' => 'review_entry_'.Str::lower(Str::random(12)), 'prediction_type' => 'last2',
                'selected_number' => $request->input('selected_number'), 'status' => 'pending', 'created_at' => $now];
            $demo['entries'][] = $row;
            return [$row, 201];
        }
        if ($method === 'POST' && $path === 'activity-claims') {
            if ($request->input('award_id') !== 'review_activity_award'
                || !in_array($request->input('payout_method'), ['wallet_credit', 'bank_transfer'], true)) return $this->error(422, 'validation_failed');
            if ($demo['activity_claimed']) return $this->error(409, 'award_already_claimed');
            $id = 'review_activity_claim_'.Str::lower(Str::random(12));
            $wallet = $request->input('payout_method') === 'wallet_credit';
            $row = ['id' => $id, 'status' => 'paid', 'reference' => strtoupper($id), 'amount' => $this->money(10000),
                'payout_method' => $request->input('payout_method'), 'award' => $this->award($demo),
                'created_at' => $now, 'paid_at' => $now, 'bank_account' => $wallet ? null : $this->fakeBank()];
            $demo['activity_claims'][$id] = $row;
            $demo['activity_claimed'] = true;
            if ($wallet) $credit(10000, $id, 'Sandbox activity prize — no real payout');
            return [$row, 201];
        }
        if ($method === 'POST' && $path === 'affiliate') {
            if (Validator::make($request->all(), ['name' => 'required|string|max:100'])->fails()) return $this->error(422, 'validation_failed');
            if ($demo['affiliate']) return $this->error(409, 'affiliate_already_registered');
            $demo['affiliate'] = true;
            $demo['affiliate_name'] = $request->input('name');
            return [$this->affiliate($demo), 201];
        }
        if ($method === 'POST' && $path === 'affiliate/store-name-requests') {
            if (!$demo['affiliate'] || Validator::make($request->all(), ['name' => 'required|string|max:100'])->fails()) return $this->error(422, 'validation_failed');
            $demo['affiliate_name'] = $request->input('name');
            return [$this->affiliate($demo), 201];
        }
        if ($method === 'POST' && $path === 'affiliate/referrals/apply') {
            if (!$request->filled('ref') || $demo['referral_applied']) return $this->error(422, 'validation_failed');
            $demo['referral_applied'] = true;
            return [['applied' => true, 'attribution' => 'Sample only — no real referral relationship'], 200];
        }
        if ($method === 'POST' && $path === 'affiliate/payouts') {
            $amount = $request->input('amount.amount');
            $method = $request->input('payout_method');
            if (!$demo['affiliate'] || !is_int($amount) || $amount < 10000 || $amount > $demo['affiliate_balance']
                || !in_array($method, ['wallet_credit', 'bank_transfer'], true)) return $this->error(422, 'validation_failed');
            $id = 'review_affiliate_payout_'.Str::lower(Str::random(12));
            $row = ['id' => $id, 'status' => 'paid', 'payout_method' => $method, 'amount' => $this->money($amount),
                'reference' => strtoupper($id), 'created_at' => $now, 'paid_at' => $now,
                'bank_account' => $method === 'bank_transfer' ? $this->fakeBank() : null];
            $demo['affiliate_payouts'][$id] = $row;
            $demo['affiliate_balance'] -= $amount;
            if ($method === 'wallet_credit') $credit($amount, $id, 'Sandbox affiliate payout — no real payout');
            return [$row, 201];
        }
        return $this->error(403, 'store_review_read_only');
    }

    private function passkeys(array $demo): array
    {
        return ['data' => array_values($demo['passkey']), 'enabled' => true, 'rp_id' => 'siamblend.com',
            'max_passkeys' => 5, 'can_register' => count(array_filter($demo['passkey'], fn ($r) => $r['status'] === 'active')) < 5];
    }

    private function line(array $demo): array
    {
        return ['line_available' => true, 'bot_basic_id' => '', 'bot_display_name' => 'Sandbox — no real LINE messages',
            'add_friend_url' => '', 'liff_id' => '', 'identity' => $demo['line']];
    }

    private function activity(array $demo, bool $cashback = false): array
    {
        return ['id' => $cashback ? 'review_cashback' : 'review_activity',
            'slug' => $cashback ? 'review-sandbox-cashback' : 'review-sandbox-activity',
            'name' => $cashback ? 'Demo cashback — no real payout' : 'Demo activity — no real prize',
            'type' => $cashback ? 'cashback' : 'lucky_board', 'condition_text' => 'Simulation only. Five sample rights. No real prize or activity entry.',
            'config' => ['prediction_type' => 'last2', 'prediction_types' => ['last2'], 'threshold_tickets' => 1],
            'rights' => ['earned_count' => 5, 'used_count' => count($demo['entries']), 'remaining_count' => 5 - count($demo['entries'])],
            'number_board' => ['prediction_type' => 'last2', 'digits' => 2, 'total_count' => 100,
                'remaining_count' => 100 - count($demo['entries']), 'reserved_numbers' => array_column($demo['entries'], 'selected_number')],
            'entries' => $demo['entries'], 'game' => ['id' => 'review_game', 'name' => 'Sandbox draw'],
            'cashback_progress' => ['is_eligible' => true, 'estimated_amount' => $this->money(10000)]];
    }

    private function award(array $demo): array
    {
        return ['id' => 'review_activity_award', 'activity_id' => 'review_cashback', 'activity_name' => 'Demo cashback — no real payout',
            'type' => 'cashback', 'amount' => $this->money(10000), 'status' => $demo['activity_claimed'] ? 'paid' : 'claimable',
            'calculated_at' => now()->toISOString()];
    }

    private function affiliate(array $demo): array
    {
        $url = 'https://siamblend.com/#/privacy'; // Not a live referral attribution link.
        return ['is_affiliate' => $demo['affiliate'],
            'affiliate' => $demo['affiliate'] ? ['id' => 'review_affiliate', 'code' => 'DEMOONLY', 'status' => 'active',
                'display_name' => $demo['affiliate_name'], 'canonical_url' => $url, 'referral_url' => $url,
                'bank_account' => $this->fakeBank()] : null,
            'profile' => ['name' => 'Demo reviewer', 'bank_account' => $this->fakeBank()],
            'links' => $demo['affiliate'] ? [['code' => 'DEMOONLY', 'canonical_url' => $url, 'status' => 'active']] : [],
            'stats' => ['available_balance' => $this->money($demo['affiliate_balance']), 'earned_total' => $this->money(50000),
                'pending_balance' => $this->money(0), 'withdrawn_total' => $this->money(50000 - $demo['affiliate_balance'])],
            'tier' => ['name' => 'Sandbox tier', 'code' => 'bronze', 'rank' => 1, 'minimum_payout' => $this->money(10000)],
            'store_name' => ['approved_name' => $demo['affiliate_name'], 'pending_name' => '', 'status' => 'approved'],
            'payout_policy' => ['enabled' => true, 'minimum_payout_amount' => $this->money(10000), 'program_name' => 'Sandbox — no real payouts', 'payout_methods' => ['wallet_credit', 'bank_transfer']],
            'referrals' => [], 'campaigns' => [$this->campaign()], 'commissions' => $this->commissions(), 'payouts' => array_values($demo['affiliate_payouts'])];
    }

    private function campaign(): array
    {
        return ['id' => 'review_campaign', 'name' => 'Demo tier campaign — no real commission',
            'campaign_type' => 'fixed_threshold', 'status' => 'active', 'starts_at' => now()->subDay()->toISOString(),
            'ends_at' => now()->addDays(30)->toISOString(), 'can_reduce_tier' => false,
            'rules' => [['minimum_ticket_count' => 10, 'target_tier' => ['code' => 'silver', 'name' => 'Demo Silver', 'rank' => 2]]],
            'my_progress' => ['ticket_count' => 5, 'rank' => 1, 'result_status' => 'pending'], 'leaderboard' => []];
    }

    private function commissions(): array
    {
        return [['id' => 'review_commission', 'amount' => $this->money(50000), 'status' => 'available',
            'reference' => 'DEMO ONLY — no real sale', 'created_at' => now()->toISOString()]];
    }

    private function fakeBank(): array
    {
        return ['bank_name' => 'Sandbox bank', 'account_name' => 'Demo only', 'account_number' => '0000000000'];
    }

    private function money(int $minor): array { return ['amount' => $minor, 'currency' => 'THB']; }
    private function page(array $rows): array { return ['data' => $rows, 'meta' => ['has_more' => false, 'next_cursor' => null, 'total' => count($rows)]]; }
    private function error(int $status, string $code): array { return [['error' => ['code' => $code, 'message' => 'Sandbox request rejected; no real changes.']], $status]; }
}
