<?php

namespace App\Shared\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Simulation only. No commerce model writes, provider calls, uploaded file
 * storage, notifications or events. State belongs to one authenticated session,
 * expires after 24 hours and is never stored in the runtime transaction DB.
 */
class StoreReviewSandbox
{
    public function __construct(private readonly StoreReviewAccount $reviewAccount,
        private readonly StoreReviewAccountSandbox $accountSandbox,
        private readonly StoreReviewFeatureSandbox $featureSandbox) {}

    public function handle(Request $request, CustomerSessionContext $context): ?JsonResponse
    {
        if (! $this->reviewAccount->matchesContext($context)
            || ! config('platform.store_review.sandbox_enabled', false)
            || (! preg_match('~^api/v1/customer/(cart|reservations|checkout|wallet|orders|tickets|topups|reward-claims)(?:/.*)?$~D', $request->path())
                && ! $this->accountSandbox->captures($request->path())
                && ! $this->featureSandbox->captures($request->path()))) {
            return null;
        }

        $sessionId = (string) ($context->session['id'] ?? '');
        if ($sessionId === '') {
            return $this->error($request, 403, 'store_review_sandbox_unavailable');
        }
        // Never use the default (possibly database-backed) cache store.
        $key = 'store-review-sandbox:v1:'.hash('sha256', $context->tenantId().'|'.$context->customerId().'|'.$sessionId);

        try {
            $store = app()->environment('testing') ? Cache::store('array') : Cache::store('redis');
            return $store->lock($key.':lock', 10)->block(3, function () use ($store, $key, $request, $context) {
                $state = $store->get($key);
                if (! is_array($state) || ($state['expires_at'] ?? 0) <= now()->getTimestamp()) {
                    $state = $this->initialState();
                }
                $method = $request->method();
                $path = substr($request->path(), strlen('api/v1/customer/'));
                if ($method === 'HEAD') {
                    $method = 'GET';
                }
                $write = $method !== 'GET';
                $idem = (string) $request->header('Idempotency-Key', '');
                // Keyed digest protects low-entropy demo PIN/OTP values from
                // offline guessing if an idempotency cache entry is disclosed.
                $fingerprint = hash_hmac('sha256', json_encode([$method, $path, $request->except(['slip'])]), (string) config('app.key'));
                if ($write && ($idem === '' || strlen($idem) > 128 || count($state['requests']) >= 200)) {
                    return $this->error($request, 422, 'validation_failed');
                }
                $idemKey = hash('sha256', $idem);
                if ($write && isset($state['requests'][$idemKey])) {
                    $old = $state['requests'][$idemKey];
                    return $old['fingerprint'] === $fingerprint
                        ? $this->response($old['body'], $old['status'])
                        : $this->error($request, 409, 'idempotency_conflict');
                }

                if ($this->accountSandbox->captures($request->path())) {
                    $result = $this->accountSandbox->dispatch($request, $context, $method, $path, $state);
                } elseif ($this->featureSandbox->captures($request->path())) {
                    $result = $this->featureSandbox->dispatch($request, $context, $method, $path, $state,
                        function (int $amount, string $id, string $notice) use (&$state): void {
                            $this->ledger($state, $amount, $id, $notice);
                        });
                } else {
                    $result = $this->dispatch($request, $context, $method, $path, $state);
                }
                if ($result instanceof JsonResponse) {
                    // Persist demo attempt counters as well as successes.
                    $store->put($key, $state, max(1, $state['expires_at'] - now()->getTimestamp()));
                    return $result;
                }
                [$body, $status] = $result;
                if ($write) {
                    $state['requests'][$idemKey] = compact('fingerprint', 'body', 'status');
                }
                $store->put($key, $state, max(1, $state['expires_at'] - now()->getTimestamp()));
                return $this->response($body, $status);
            });
        } catch (Throwable) {
            // Fail closed: a Redis outage must not invoke live transaction code.
            return $this->error($request, 503, 'store_review_sandbox_unavailable');
        }
    }

    private function dispatch(Request $request, CustomerSessionContext $context, string $method, string $path, array &$state): array|JsonResponse
    {
        $now = now()->toISOString();
        foreach ($state['reservations'] as $id => $row) {
            if ($row['status'] === 'active' && strtotime($row['expires_at']) <= now()->getTimestamp()) {
                $state['reservations'][$id]['status'] = 'expired';
            }
        }
        if ($method === 'GET') {
            if ($path === 'wallet') {
                return [['data' => [$this->wallet($state)]], 200];
            }
            if ($path === 'wallet/ledger') {
                $rows = array_values($state['ledger']);
                $direction = $request->query('direction');
                if (in_array($direction, ['credit', 'debit'], true)) {
                    $rows = array_values(array_filter($rows, fn ($row) => $row['entry_type'] === $direction));
                }
                return [$this->page($rows, $request), 200];
            }
            if ($path === 'cart') {
                $rows = array_values(array_filter($state['reservations'], fn ($row) => $row['status'] === 'active'));
                return [['reservations' => $rows, 'total' => $this->money(array_sum(array_column($rows, 'amount_minor'))),
                    'item_count' => array_sum(array_map(fn ($row) => count($row['items']), $rows)), 'server_time' => $now, 'warnings' => []], 200];
            }
            if ($path === 'topups') {
                return [$this->page(array_values($state['topups']), $request) + [
                    'histories' => array_values($state['topups']), 'wallet' => $this->wallet($state), 'waiting' => null,
                    'bank' => null, 'minimum_topup_amount' => $this->money(10000),
                    'payment_methods' => array_map(fn ($channel) => ['key' => $channel, 'enabled' => true,
                        'label' => 'Sandbox '.$channel, 'minimum_amount' => $this->money(10000),
                        'description' => 'Simulation only. No payment, QR code or bank transfer is required.'], ['qr', 'credit_card', 'bank_transfer']),
                    'enabled_payment_methods' => ['qr', 'credit_card', 'bank_transfer'],
                ], 200];
            }
            if (in_array($path, ['tickets', 'tickets/history', 'orders', 'reward-claims'], true)) {
                $bucket = match ($path) { 'tickets', 'tickets/history' => 'tickets', 'reward-claims' => 'claims', default => 'orders' };
                return [$this->page(array_values($state[$bucket]), $request), 200];
            }
            if (preg_match('~^tickets/([^/]+)/reward-status$~D', $path, $match)) {
                return isset($state['tickets'][$match[1]]) ? [ $state['tickets'][$match[1]]['reward_status'], 200]
                    : $this->error($request, 404, 'not_found');
            }
            if (preg_match('~^(orders|tickets|topups|reward-claims)/([^/]+)$~D', $path, $match)) {
                $bucket = $match[1] === 'reward-claims' ? 'claims' : $match[1];
                return isset($state[$bucket][$match[2]]) ? [$state[$bucket][$match[2]], 200]
                    : $this->error($request, 404, 'not_found');
            }
            return $this->error($request, 404, 'not_found');
        }
        if ($method === 'POST' && $path === 'reservations') {
            if (Validator::make($request->all(), ['game_id' => 'required|string|max:64',
                'local_stock_item_ids' => 'required|array|min:1|max:25', 'local_stock_item_ids.*' => 'required|string|max:200|distinct'])->fails()) {
                return $this->error($request, 422, 'validation_failed');
            }
            $items = [];
            foreach ($request->input('local_stock_item_ids') as $stockId) {
                $number = $this->stockNumber($stockId, $context->tenantId(), $request->string('game_id')->toString());
                if ($number === null) {
                    return $this->error($request, 404, 'not_found');
                }
                // Fixed demo price: no live sale-price/reservation service.
                $items[] = ['id' => $stockId, 'local_stock_item_id' => $stockId, 'full_number' => $number,
                    'game_id' => $request->input('game_id'), 'price' => $this->money(8000),
                    'status' => 'available', 'remaining_count' => 1, 'seller_name' => 'Siamblend Sandbox'];
            }
            $id = $this->id('reservation');
            $amount = count($items) * 8000;
            $row = ['id' => $id, 'game_id' => $request->input('game_id'), 'status' => 'active',
                'expires_at' => now()->addMinutes(15)->toISOString(), 'expires_in_seconds' => 900,
                'server_time' => $now, 'items' => $items, 'total' => $this->money($amount), 'amount_minor' => $amount];
            $state['reservations'][$id] = $row;
            return [$row, 201];
        }
        if ($method === 'POST' && preg_match('~^reservations/([^/]+)/release$~D', $path, $match)) {
            if (! isset($state['reservations'][$match[1]])) {
                return $this->error($request, 404, 'not_found');
            }
            if ($state['reservations'][$match[1]]['status'] === 'active') {
                $state['reservations'][$match[1]]['status'] = 'released';
            }
            return [$state['reservations'][$match[1]], 200];
        }
        if ($method === 'POST' && $path === 'checkout') {
            $ids = $request->input('reservation_ids', [$request->input('reservation_id')]);
            if (! is_array($ids) || count($ids) < 1 || count($ids) > 25 || count(array_unique($ids, SORT_REGULAR)) !== count($ids)) {
                return $this->error($request, 422, 'validation_failed');
            }
            $amount = 0;
            $items = [];
            foreach ($ids as $id) {
                if (! is_string($id) || ! isset($state['reservations'][$id]) || $state['reservations'][$id]['status'] !== 'active') {
                    return $this->error($request, 409, 'reservation_unavailable');
                }
                $row = $state['reservations'][$id];
                $amount += $row['amount_minor'];
                $items = [...$items, ...$row['items']];
            }
            $paymentMethod = (string) $request->input('payment_method', 'wallet');
            if (! in_array($paymentMethod, ['wallet', 'primary_wallet', 'affiliate_wallet', 'external_payment', 'qr', 'bank_transfer', 'credit_card'], true)) {
                return $this->error($request, 422, 'validation_failed');
            }
            if (in_array($paymentMethod, ['wallet', 'primary_wallet', 'affiliate_wallet'], true) && $state['balance'] < $amount) {
                return $this->error($request, 409, 'insufficient_balance');
            }
            $id = $this->id('order');
            $tickets = [];
            foreach ($items as $item) {
                $ticket = $this->ticket($this->id('ticket'), $item['full_number'], false, $item['game_id']);
                $ticket['order_id'] = $id;
                $state['tickets'][$ticket['id']] = $ticket;
                $tickets[] = $ticket;
            }
            foreach ($ids as $reservationId) {
                $state['reservations'][$reservationId]['status'] = 'consumed';
            }
            if (in_array($paymentMethod, ['wallet', 'primary_wallet', 'affiliate_wallet'], true)) {
                $this->ledger($state, -$amount, $id, 'Sandbox purchase — no real tickets were purchased.');
            }
            $row = ['id' => $id, 'reference' => strtoupper($id), 'status' => 'paid', 'payment_status' => 'paid',
                'payment_method' => $paymentMethod, 'total' => $this->money($amount), 'ticket_count' => count($tickets),
                'tickets' => $tickets, 'game' => $tickets[0]['game'], 'wallet' => $this->wallet($state),
                'redirect_url' => null, 'paid_at' => $now, 'created_at' => $now, 'updated_at' => $now];
            $state['orders'][$id] = $row;
            return [$row, 201];
        }
        if ($method === 'POST' && in_array($path, ['topups', 'topups/credit'], true)) {
            $channel = $path === 'topups/credit' ? 'credit_card' : $request->input('channel');
            if (Validator::make(['channel' => $channel, 'amount' => $request->input('amount')], [
                'channel' => 'required|in:qr,credit_card,bank_transfer', 'amount' => 'required|integer|min:10000|max:1000000'])->fails()) {
                return $this->error($request, 422, 'validation_failed');
            }
            $amount = (int) $request->input('amount');
            $id = $this->id('topup');
            $this->ledger($state, $amount, $id, 'Sandbox top-up — no payment was collected.');
            $row = ['id' => $id, 'reference' => strtoupper($id), 'amount' => $this->money($amount),
                'bonus_amount' => $this->money(0), 'channel' => $channel, 'provider' => 'store_review_sandbox',
                'status' => 'approved', 'created_at' => $now, 'server_time' => $now, 'slip' => null,
                'payment' => ['qr_code' => null, 'redirect_url' => null, 'message' => 'Sandbox: credited without collecting payment.']];
            $state['topups'][$id] = $row;
            return [$row, 201];
        }
        if (preg_match('~^topups/([^/]+)(/slip)?$~D', $path, $match)
            && ($method === 'DELETE' || ($method === 'POST' && ($match[2] ?? '') === '/slip'))) {
            if (! isset($state['topups'][$match[1]])) {
                return $this->error($request, 404, 'not_found');
            }
            // Already automatically approved. Never store or inspect a real slip.
            return $this->error($request, 409, 'resource_conflict');
        }
        if ($method === 'POST' && $path === 'reward-claims') {
            if (Validator::make($request->all(), ['ticket_id' => 'required|string|max:100',
                'payout_method' => 'required|in:wallet_credit,bank_transfer'])->fails()) {
                return $this->error($request, 422, 'validation_failed');
            }
            $ticketId = $request->input('ticket_id');
            if (! isset($state['tickets'][$ticketId])) {
                return $this->error($request, 404, 'not_found');
            }
            $ticket = $state['tickets'][$ticketId];
            if (! $ticket['reward_status']['claimable']) {
                return $this->error($request, 409, 'resource_conflict');
            }
            $id = $this->id('claim');
            $amount = $ticket['reward_status']['prize_amount']['amount'];
            $state['tickets'][$ticketId]['status'] = 'claim_paid';
            $state['tickets'][$ticketId]['claimable'] = false;
            $state['tickets'][$ticketId]['reward_status'] = array_replace($ticket['reward_status'], [
                'status' => 'claim_paid', 'claim_status' => 'paid', 'claimable' => false, 'reward_claim_id' => $id]);
            if ($request->input('payout_method') === 'wallet_credit') {
                $this->ledger($state, $amount, $id, 'Sandbox prize — not an actual lottery win or payout.');
            }
            $row = ['id' => $id, 'reference' => strtoupper($id), 'ticket' => $ticket,
                'prize_type' => 'last_two', 'prize_amount' => $this->money($amount),
                'prizes' => $ticket['reward_status']['prizes'], 'status' => 'paid',
                'payout_method' => $request->input('payout_method'), 'bank_account' => null,
                'payout_wallet' => $this->wallet($state), 'submitted_at' => $now, 'reviewed_at' => $now,
                'paid_at' => $now, 'created_at' => $now, 'admin_note' => 'Simulation only. No bank transfer or real prize payout.'];
            $state['claims'][$id] = $row;
            return [$row, 201];
        }
        return $this->error($request, 403, 'store_review_read_only');
    }

    private function initialState(): array
    {
        $ticket = $this->ticket('review_ticket_winner', '123456', true);
        return ['expires_at' => now()->getTimestamp() + 86400, 'balance' => 100000, 'reservations' => [], 'orders' => [],
            'tickets' => [$ticket['id'] => $ticket], 'claims' => [], 'topups' => [], 'ledger' => [], 'requests' => []];
    }

    private function ticket(string $id, string $number, bool $winner, string $gameId = 'review_game'): array
    {
        $reward = ['ticket_id' => $id, 'status' => $winner ? 'won' : 'pending', 'claimable' => $winner,
            'prize_type' => $winner ? 'last_two' : null, 'prize_number' => $winner ? substr($number, -2) : null,
            'prize_amount' => $this->money($winner ? 200000 : 0), 'prizes' => $winner ? [[
                'prize_type' => 'last_two', 'prize_number' => substr($number, -2), 'amount' => $this->money(200000)]] : []];
        return ['id' => $id, 'game_id' => $gameId, 'full_number' => $number, 'status' => $winner ? 'won' : 'active',
            'game' => ['id' => $gameId, 'name' => 'Sandbox — simulated lottery',
                'draw_at' => ($winner ? now()->subDays(2) : now()->addDays(7))->toISOString()],
            'reward_status' => $reward, 'claimable' => $winner, 'prize_amount' => $reward['prize_amount'],
            'image_url' => null, 'image_thumb_url' => null, 'image_status' => 'unavailable'];
    }

    private function stockNumber(string $stockId, string $tenantId, string $gameId): ?string
    {
        $parts = explode(':', $stockId);
        if (count($parts) === 5 && $parts[0] === 'vstock' && $parts[1] === $tenantId
            && $parts[2] === $gameId && preg_match('/^[0-9]{6}$/D', $parts[3]) && ctype_digit($parts[4])) {
            return $parts[3];
        }
        // Read only public stock identity. Never materialize or reserve stock.
        return DB::table('local_stock_items')->where('tenant_id', $tenantId)
            ->where('game_id', $gameId)->where('id', $stockId)->value('full_number');
    }

    private function wallet(array $state): array
    {
        return ['id' => 'review_wallet', 'name' => 'Sandbox — demo balance only', 'type' => 'primary', 'balance' => $this->money($state['balance'])];
    }

    private function ledger(array &$state, int $delta, string $reference, string $reason): void
    {
        $state['balance'] += $delta;
        array_unshift($state['ledger'], ['id' => $this->id('ledger'), 'wallet_id' => 'review_wallet',
            'entry_type' => $delta < 0 ? 'debit' : 'credit', 'status' => 'posted', 'amount' => $this->money(abs($delta)),
            'balance_after' => $this->money($state['balance']), 'reason' => $reason,
            'reference_id' => $reference, 'created_at' => now()->toISOString()]);
    }

    private function page(array $rows, Request $request): array
    {
        $limit = max(1, min(100, (int) $request->query('per_page', $request->query('limit', 20))));
        $page = max(1, (int) $request->query('page', 1));
        return ['data' => array_slice(array_reverse($rows), ($page - 1) * $limit, $limit), 'meta' => [
            'next_cursor' => null, 'has_more' => false, 'current_page' => $page, 'last_page' => max(1, (int) ceil(count($rows) / $limit)),
            'per_page' => $limit, 'total' => count($rows)]];
    }

    private function money(int $amount): array { return ['amount' => $amount, 'currency' => 'THB']; }
    private function id(string $kind): string { return 'review_'.$kind.'_'.Str::lower(Str::random(16)); }

    private function response(array $body, int $status): JsonResponse
    {
        return response()->json($body + ['store_review_sandbox' => true,
            'sandbox_notice' => 'Simulation only. No real stock, payment, prize payout, customer data or account credentials are modified.'], $status,
            ['Cache-Control' => 'no-store, private', 'X-Siamblend-Review-Sandbox' => '1']);
    }

    private function error(Request $request, int $status, string $code): JsonResponse
    {
        // No translation/session/cache dependency: this also works during an
        // outage of the very Redis store that triggered this fail-closed reply.
        return new JsonResponse(['error' => ['code' => $code,
            'message' => 'Sandbox request rejected; no live transaction was performed.',
            'details' => [], 'request_id' => $request->header('X-Request-Id')]], $status,
            ['Cache-Control' => 'no-store, private', 'X-Siamblend-Review-Sandbox' => '1']);
    }
}
