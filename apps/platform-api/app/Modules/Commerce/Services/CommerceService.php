<?php

namespace App\Modules\Commerce\Services;

use App\Modules\Tenancy\Services\CustomerCommerceAvailability;
use App\Jobs\GenerateSoldTicketImageJob;
use App\Models\AffiliateAccount;
use App\Models\AffiliatePayout;
use App\Models\CommissionTransaction;
use App\Models\Customer;
use App\Models\LocalStockItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PartnerTenant;
use App\Models\Payment;
use App\Models\PaymentProviderAttempt;
use App\Models\StockItem;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use App\Models\SyncInbox;
use App\Models\SyncOutbox;
use App\Models\TenantPaymentSetting;
use App\Models\TenantPaymentProviderConnection;
use App\Models\Ticket;
use App\Models\TopupRequest;
use App\Models\Wallet;
use App\Models\WalletLedger;
use App\Models\WebhookCallback;
use App\Modules\Commerce\Events\CustomerOrderUpdated;
use App\Modules\Commerce\Events\CustomerTicketsUpdated;
use App\Modules\Commerce\Events\CustomerTopupUpdated;
use App\Modules\Commerce\Events\TopupUpdated;
use App\Modules\Commerce\Services\PaymentProviders\DeepayKbankPaymentProvider;
use App\Modules\Rbac\Events\AdminMenuBadgesUpdated;
use App\Shared\Audit\AuditLogger;
use App\Shared\Auth\AdminSessionContext;
use App\Modules\Auth\Services\CustomerAuthService;
use App\Modules\Growth\Services\GrowthService;
use App\Modules\LineNotifications\Services\TenantLineNotificationService;
use App\Modules\StorageConnections\Services\RuntimeStorageService;
use App\Modules\TelegramNotifications\Services\CentralTelegramNotificationService;
use App\Modules\PartnerStore\Services\VirtualLotteryImageService;
use App\Modules\PartnerStore\Services\VirtualStockService;
use App\Modules\Pricing\Services\LotterySalePriceService;
use App\Shared\Auth\CustomerSessionContext;
use App\Shared\Idempotency\IdempotencyService;
use App\Support\CustomerNo;
use App\Support\ExternalCheckoutPayment;
use App\Support\PublicUrl;
use App\Support\ThaiBankCatalog;
use App\Support\TenantPaymentMethods;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CommerceService
{
    private const ACTIVE_ALLOCATION_PAIR_STATUSES = ['pending', 'processing', 'allocated', 'partially_allocated'];

    private const CURRENT_TICKET_HIDDEN_STATUSES = ['cancelled', 'voided'];

    private const HISTORY_TICKET_STATUSES = ['cancelled', 'non_winning', 'paid_out', 'voided'];

    private const PROVIDER_TOPUP_CHANNELS = ['qr', 'credit_card'];

    private const REWARD_PRIZE_TYPE_SORT_ORDER = [
        'first_prize' => 10,
        'near_first_prize' => 20,
        'second_prize' => 30,
        'third_prize' => 40,
        'fourth_prize' => 50,
        'fifth_prize' => 60,
        'front3' => 70,
        'back3' => 80,
        'back2' => 90,
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CustomerAuthService $customerAuth,
        private readonly IdempotencyService $idempotency,
        private readonly VirtualStockService $virtualStock,
        private readonly VirtualLotteryImageService $virtualImages,
        private readonly LotterySalePriceService $salePrices,
        private readonly GrowthService $growth,
        private readonly TenantLineNotificationService $lineNotifications,
        private readonly RuntimeStorageService $storage,
        private readonly CentralTelegramNotificationService $telegramNotifications,
        private readonly DeepayKbankPaymentProvider $deepayKbankProvider,
        private readonly WalletPostingService $walletPosting,
        private readonly PaymentWebhookAuthenticator $webhookAuthenticator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function cartForCustomer(string $tenantId, CustomerSessionContext $customer): array
    {
        $reservations = StockReservation::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->orderBy('created_at')
            ->get()
            ->all();

        $reservationIds = array_map(fn (object $reservation): string => (string) $reservation->id, $reservations);
        $cartRows = $this->reservationStockRowsForPricing($reservationIds, $tenantId);
        $cartPricing = $this->salePrices->pricesForReservationStockRows($tenantId, $cartRows);
        $resources = array_map(fn (object $reservation): array => $this->reservationResource($reservation, $cartPricing), $reservations);
        $itemCount = count($cartRows);
        $total = (int) $cartPricing['total_amount'];

        return [
            'server_time' => now()->toISOString(),
            'reservations' => $resources,
            'total' => $this->money($total),
            'subtotal' => $this->money($total),
            'discount_total' => $this->money(0),
            'fee_total' => $this->money(0),
            'item_count' => $itemCount,
            'warnings' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function walletsForCustomer(string $tenantId, CustomerSessionContext $customer): array
    {
        $this->customerAuth->ensurePrimaryWallet($tenantId, $customer->customerId());

        $wallets = Wallet::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->orderBy('type')
            ->get()
            ->all();

        $resources = array_map(fn (object $wallet): array => $this->walletResource($wallet), $wallets);
        $affiliateWallet = $this->affiliateWalletForCustomer($tenantId, $customer->customerId());

        if ($affiliateWallet !== null) {
            $resources[] = $affiliateWallet;
        }

        return [
            'data' => $resources,
            'affiliate_wallet' => $affiliateWallet,
        ];
    }

    /**
     * @param array<string, mixed> $queryParams
     * @return array<string, mixed>
     */
    public function walletLedgerForCustomer(string $tenantId, CustomerSessionContext $customer, array $queryParams): array
    {
        $walletId = $this->customerAuth->ensurePrimaryWallet($tenantId, $customer->customerId());
        $limit = $this->limit($queryParams['limit'] ?? null);
        $query = WalletLedger::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId());

        if (($queryParams['wallet_id'] ?? null) !== null && trim((string) $queryParams['wallet_id']) !== '') {
            $query->where('wallet_id', trim((string) $queryParams['wallet_id']));
        } else {
            $query->where('wallet_id', $walletId);
        }

        if (($queryParams['entry_type'] ?? null) !== null && trim((string) $queryParams['entry_type']) !== '') {
            $query->where('entry_type', trim((string) $queryParams['entry_type']));
        }

        $flowDirection = strtolower(trim((string) ($queryParams['direction'] ?? '')));
        if ($flowDirection === 'incoming') {
            $query->where('amount', '>', 0);
        } elseif ($flowDirection === 'outgoing') {
            $query->where('amount', '<', 0);
        }

        $sort = $this->applyWalletLedgerSort($query, $queryParams);
        $this->applyWalletLedgerCursor($query, $queryParams['cursor'] ?? null, $sort);
        $query->limit($limit + 1);

        $rows = $query->get()->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'data' => array_map(fn (object $ledger): array => $this->ledgerResource($ledger), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? $this->encodeWalletLedgerCursor(end($rows), $sort) : null,
                'has_more' => $hasMore,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, array<int, string>>
     */
    public function validateCheckoutPayload(array $payload): array
    {
        $errors = [];

        $reservationIds = $payload['reservation_ids'] ?? null;
        $hasReservationIds = is_array($reservationIds) && array_values(array_filter($reservationIds, fn (mixed $id): bool => trim((string) $id) !== '')) !== [];

        if (trim((string) ($payload['reservation_id'] ?? '')) === '' && ! $hasReservationIds) {
            $errors['reservation_id'][] = 'The reservation_id field is required.';
        }

        if ($reservationIds !== null && ! is_array($reservationIds)) {
            $errors['reservation_ids'][] = 'The reservation_ids field must be an array.';
        }

        if (! in_array((string) ($payload['payment_method'] ?? ''), ['wallet', 'affiliate_wallet', 'external_payment'], true)) {
            $errors['payment_method'][] = 'The payment_method field is invalid.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $tenant
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function checkout(array $tenant, CustomerSessionContext $customer, array $payload, Request $request): array
    {
        $reservationIds = $this->checkoutReservationIds($payload);
        $normalized = [
            'reservation_id' => $reservationIds[0] ?? '',
            'reservation_ids' => $reservationIds,
            'payment_method' => (string) $payload['payment_method'],
        ];
        $idempotencyKey = (string) $request->header('Idempotency-Key');

        return DB::transaction(function () use ($tenant, $customer, $normalized, $request, $idempotencyKey): array {
            $replay = $this->idempotency->replayOrConflict($tenant['tenant_id'], 'customer', $customer->customerId(), 'customer.checkout', $idempotencyKey, $normalized, lock: true);

            if (is_array($replay)) {
                return ['resource' => $replay['body'] ?? [], 'status' => $replay['status']];
            }

            if ($replay !== null) {
                return ['error' => $replay];
            }

            if (! CustomerCommerceAvailability::enabled($tenant['tenant_id'], CustomerCommerceAvailability::LOTTERY_SALES)) {
                return ['error' => 'lottery_sales_disabled'];
            }

            $method = $normalized['payment_method'];
            if (in_array($method, ['wallet', 'affiliate_wallet'], true)
                && ! CustomerCommerceAvailability::enabled($tenant['tenant_id'], CustomerCommerceAvailability::WALLET)) {
                return ['error' => 'customer_wallet_disabled'];
            }

            $externalPayment = $method === 'external_payment'
                ? $this->externalCheckoutPaymentConfiguration($tenant['tenant_id'])
                : null;
            if ($method === 'external_payment' && $externalPayment === null) {
                return ['error' => 'payment_provider_not_configured', 'field' => 'payment_method'];
            }

            $reservationsById = StockReservation::query()
                ->where('tenant_id', $tenant['tenant_id'])
                ->where('customer_id', $customer->customerId())
                ->whereIn('id', $normalized['reservation_ids'])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($reservationsById->count() !== count($normalized['reservation_ids'])) {
                return ['error' => 'not_found'];
            }

            $reservations = array_map(fn (string $reservationId): object => $reservationsById->get($reservationId), $normalized['reservation_ids']);
            $reservation = $reservations[0];

            foreach ($reservations as $cartReservation) {
                if ($cartReservation->status !== 'active' || (string) $cartReservation->game_id !== (string) $reservation->game_id) {
                    return ['error' => 'resource_conflict'];
                }

                if (Carbon::parse((string) $cartReservation->expires_at)->isPast()) {
                    return ['error' => 'reservation_expired'];
                }
            }

            $stockRows = $this->lockedReservationStockRows($normalized['reservation_ids'], (string) $tenant['tenant_id']);

            if ($stockRows === []) {
                return ['error' => 'resource_conflict'];
            }

            $stockReservationIds = array_values(array_unique(array_map(
                fn (object $stock): string => (string) ($stock->reservation_item_reservation_id ?? ''),
                $stockRows,
            )));

            if (array_values(array_diff($normalized['reservation_ids'], $stockReservationIds)) !== []) {
                return ['error' => 'resource_conflict'];
            }

            foreach ($stockRows as $stock) {
                if ($stock->status !== 'reserved') {
                    return ['error' => 'reservation_unavailable'];
                }
            }

            $pricing = $this->salePrices->pricesForReservationStockRows((string) $tenant['tenant_id'], $stockRows);
            $totalAmount = (int) $pricing['total_amount'];

            if ($normalized['payment_method'] === 'wallet') {
                $order = $this->createPaidWalletOrder($tenant, $customer, $reservation, $stockRows, $pricing, $totalAmount, $idempotencyKey, $request, $normalized['reservation_ids']);
            } elseif ($normalized['payment_method'] === 'affiliate_wallet') {
                $order = $this->createPaidAffiliateWalletOrder($tenant, $customer, $reservation, $stockRows, $pricing, $totalAmount, $idempotencyKey, $request, $normalized['reservation_ids']);
            } else {
                $order = $this->createPendingExternalOrder($tenant, $customer, $reservation, $stockRows, $pricing, $totalAmount, $idempotencyKey, $request, $normalized['reservation_ids'], $externalPayment ?? []);
            }

            if (isset($order['error'])) {
                return ['error' => $order['error']];
            }

            $status = 201;
            $this->idempotency->storeResponse($tenant['tenant_id'], 'customer', $customer->customerId(), 'customer.checkout', $idempotencyKey, $normalized, $status, $order);

            return ['resource' => $order, 'status' => $status];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function customerOrders(string $tenantId, CustomerSessionContext $customer, array $queryParams): array
    {
        $perPage = max(1, min(100, (int) ($queryParams['per_page'] ?? $queryParams['limit'] ?? 20)));
        $page = max(1, (int) ($queryParams['page'] ?? 1));
        $query = Order::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->whereIn('payment_status', ['paid', 'refunded'])
            ->orderByRaw('COALESCE(paid_at, created_at) DESC')
            ->orderByDesc('id');
        $total = (clone $query)->count();
        $rows = $query->offset(($page - 1) * $perPage)->limit($perPage)->get()->all();

        return [
            'data' => array_map(fn (object $order): array => $this->orderResource($order), $rows),
            'meta' => [
                'current_page' => $page,
                'last_page' => (int) ceil($total / $perPage),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customerOrder(string $tenantId, CustomerSessionContext $customer, string $orderId): ?array
    {
        $order = Order::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->where('id', $orderId)
            ->first();

        return $order === null ? null : $this->orderResource($order);
    }

    /**
     * @return array<string, mixed>
     */
    public function customerTickets(string $tenantId, CustomerSessionContext $customer, array $queryParams, bool $history = false): array
    {
        $limit = $this->limit($queryParams['limit'] ?? null);
        $page = max(1, (int) ($queryParams['page'] ?? 1));
        $historyGameIds = $history ? $this->customerTicketHistoryGameIds($tenantId, $customer->customerId(), $queryParams) : [];
        $currentGameId = $history ? null : $this->customerCurrentTicketGameId($tenantId, $customer->customerId());

        if (($history && $historyGameIds === []) || (! $history && $currentGameId === null)) {
            return [
                'data' => [],
                'meta' => [
                    'next_cursor' => null,
                    'has_more' => false,
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $limit,
                    'total' => 0,
                ],
            ];
        }

        $query = Ticket::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->with(['localStockItem', 'game']);

        if ($history) {
            $query->whereIn('game_id', $historyGameIds);
            $this->applyCustomerTicketHistoryScope($query);
        } else {
            $query->where('game_id', $currentGameId)
                ->whereNotIn('status', self::CURRENT_TICKET_HIDDEN_STATUSES);
        }

        if (($queryParams['status'] ?? null) !== null && trim((string) $queryParams['status']) !== '') {
            $query->where('status', trim((string) $queryParams['status']));
        }

        $total = (clone $query)->count();

        if (($queryParams['cursor'] ?? null) !== null && trim((string) $queryParams['cursor']) !== '') {
            $query->where('id', '<', trim((string) $queryParams['cursor']));
        }

        $rows = $query
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get()
            ->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'data' => array_map(fn (object $ticket): array => $this->ticketResource($ticket), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? (string) end($rows)->id : null,
                'has_more' => $hasMore,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $limit)),
                'per_page' => $limit,
                'total' => $total,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $queryParams
     * @return array<int, string>
     */
    private function customerTicketHistoryGameIds(string $tenantId, string $customerId, array $queryParams): array
    {
        $query = Ticket::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customerId)
            ->join('games', 'games.id', '=', 'tickets.game_id')
            ->whereExists(function ($newerGame) use ($tenantId, $customerId): void {
                $newerGame->selectRaw('1')
                    ->from('games as newer_games')
                    ->whereColumn('newer_games.draw_at', '>', 'games.draw_at')
                    ->where(function ($tenantScope) use ($tenantId, $customerId): void {
                        $tenantScope
                            ->whereExists(function ($newerTicket) use ($tenantId, $customerId): void {
                                $newerTicket->selectRaw('1')
                                    ->from('tickets as newer_tickets')
                                    ->whereColumn('newer_tickets.game_id', 'newer_games.id')
                                    ->where('newer_tickets.tenant_id', $tenantId)
                                    ->where('newer_tickets.customer_id', $customerId);
                            })
                            ->orWhereExists(function ($newerAllocation) use ($tenantId): void {
                                $newerAllocation->selectRaw('1')
                                    ->from('partner_stock_allocations as newer_allocations')
                                    ->whereColumn('newer_allocations.game_id', 'newer_games.id')
                                    ->where('newer_allocations.tenant_id', $tenantId);
                            });
                    });
            });

        $this->applyCustomerTicketHistoryGameCandidateScope($query);

        $requestedGameId = trim((string) ($queryParams['game_id'] ?? ''));

        if ($requestedGameId !== '') {
            return (clone $query)->where('tickets.game_id', $requestedGameId)->exists() ? [$requestedGameId] : [];
        }

        return $query
            ->select('tickets.game_id')
            ->groupBy('tickets.game_id', 'games.draw_at', 'games.sale_start_at', 'games.created_at', 'games.id')
            ->orderByDesc('games.draw_at')
            ->orderByDesc('games.sale_start_at')
            ->orderByDesc('games.created_at')
            ->orderByDesc('games.id')
            ->pluck('tickets.game_id')
            ->map(fn (mixed $gameId): string => (string) $gameId)
            ->all();
    }

    private function applyCustomerTicketHistoryScope(Builder $query): void
    {
        $query->where(function ($scope): void {
            $scope->whereIn('status', self::HISTORY_TICKET_STATUSES)
                ->orWhereExists(function ($published): void {
                    $published->selectRaw('1')
                        ->from('reward_results')
                        ->whereColumn('reward_results.game_id', 'tickets.game_id')
                        ->where('reward_results.status', 'published');
                });
        });
    }

    private function applyCustomerTicketHistoryGameCandidateScope(Builder $query): void
    {
        $query->whereExists(function ($published): void {
            $published->selectRaw('1')
                ->from('reward_results')
                ->whereColumn('reward_results.game_id', 'tickets.game_id')
                ->where('reward_results.status', 'published');
        });
    }

    private function customerCurrentTicketGameId(string $tenantId, string $customerId): ?string
    {
        $openGame = $this->customerOpenGameForTenant($tenantId);

        if ($openGame !== null) {
            return (string) $openGame->id;
        }

        $tenantGameId = $this->customerLatestGameIdForTenant($tenantId);

        if ($tenantGameId !== null) {
            return $tenantGameId;
        }

        $gameId = Ticket::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customerId)
            ->join('games', 'games.id', '=', 'tickets.game_id')
            ->orderByDesc('games.draw_at')
            ->orderByDesc('games.sale_start_at')
            ->orderByDesc('games.created_at')
            ->orderByDesc('games.id')
            ->value('tickets.game_id');

        return $gameId === null ? null : (string) $gameId;
    }

    private function customerLatestGameIdForTenant(string $tenantId): ?string
    {
        $partnerId = PartnerTenant::whereKey($tenantId)->value('partner_id');

        if ($partnerId !== null && $partnerId !== '') {
            $gameId = DB::table('games')
                ->whereIn('games.id', $this->tenantAllocatedGameIdsQuery((string) $partnerId, $tenantId))
                ->orderByDesc('games.draw_at')
                ->orderByDesc('games.sale_start_at')
                ->orderByDesc('games.created_at')
                ->value('games.id');

            if ($gameId !== null) {
                return (string) $gameId;
            }
        }

        $gameId = DB::table('games')
            ->orderByDesc('games.draw_at')
            ->orderByDesc('games.sale_start_at')
            ->orderByDesc('games.created_at')
            ->value('games.id');

        return $gameId === null ? null : (string) $gameId;
    }

    private function customerOpenGameForTenant(string $tenantId): ?object
    {
        $partnerId = PartnerTenant::whereKey($tenantId)->value('partner_id');

        if ($partnerId !== null && $partnerId !== '') {
            $game = DB::table('games')
                ->where('games.status', 'open')
                ->whereIn('games.id', $this->tenantAllocatedGameIdsQuery((string) $partnerId, $tenantId))
                ->orderByDesc('games.draw_at')
                ->orderByDesc('games.sale_start_at')
                ->orderByDesc('games.created_at')
                ->first(['games.id', 'games.draw_at']);

            if ($game !== null) {
                return $game;
            }
        }

        return DB::table('games')
            ->where('games.status', 'open')
            ->orderByDesc('games.draw_at')
            ->orderByDesc('games.sale_start_at')
            ->orderByDesc('games.created_at')
            ->first(['games.id', 'games.draw_at']);
    }

    private function tenantAllocatedGameIdsQuery(string $partnerId, string $tenantId): \Illuminate\Database\Query\Builder
    {
        return DB::table('partner_stock_allocations')
            ->join('stock_supply_profiles', 'stock_supply_profiles.game_id', '=', 'partner_stock_allocations.game_id')
            ->where('partner_stock_allocations.partner_id', $partnerId)
            ->where('partner_stock_allocations.tenant_id', $tenantId)
            ->whereIn('partner_stock_allocations.status', self::ACTIVE_ALLOCATION_PAIR_STATUSES)
            ->where('partner_stock_allocations.allocated_count', '>', 0)
            ->where('stock_supply_profiles.status', 'active')
            ->select('partner_stock_allocations.game_id');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customerTicket(string $tenantId, CustomerSessionContext $customer, string $ticketId): ?array
    {
        $ticket = Ticket::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->where('id', $ticketId)
            ->with(['localStockItem', 'game'])
            ->first();

        return $ticket === null ? null : $this->ticketDetailResource($ticket);
    }

    /**
     * @return array<string, mixed>
     */
    public function customerTopups(string $tenantId, CustomerSessionContext $customer, array $queryParams): array
    {
        $perPage = max(1, min(100, (int) ($queryParams['per_page'] ?? 20)));
        $page = max(1, (int) ($queryParams['page'] ?? 1));
        $query = TopupRequest::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->orderByDesc('created_at');
        $total = (clone $query)->count();
        $rows = $query->offset(($page - 1) * $perPage)->limit($perPage)->get()->all();
        $waiting = TopupRequest::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->whereIn('status', ['pending', 'processing'])
            ->where(function ($query): void {
                $query->whereNull('payment_expires_at')
                    ->orWhere('payment_expires_at', '>', now())
                    ->orWhereNotNull('slip_storage_path')
                    ->orWhereNotNull('slip_url')
                    ->orWhereNotNull('slip_thumb_url');
            })
            ->orderByDesc('created_at')
            ->first();
        $wallet = Wallet::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->orderByRaw("CASE WHEN type = 'primary' THEN 0 ELSE 1 END")
            ->orderBy('created_at')
            ->first();

        $paymentMethods = $this->tenantTopupPaymentMethods($tenantId);

        return [
            'wallet' => $this->walletResource($wallet),
            'bank' => $this->tenantTopupBank($tenantId),
            'payment_methods' => $paymentMethods['methods'],
            'enabled_payment_methods' => $paymentMethods['enabled_methods'],
            'waiting' => $waiting === null ? null : $this->topupResource($waiting),
            'histories' => array_map(fn (object $topup): array => $this->topupResource($topup), $rows),
            'meta' => [
                'current_page' => $page,
                'last_page' => (int) ceil($total / $perPage),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function createCustomerTopup(string $tenantId, CustomerSessionContext $customer, array $payload, Request $request, bool $credit = false): array
    {
        $slipFile = $request->file('slip');
        $slip = $this->topupSlipUpload($slipFile instanceof UploadedFile ? $slipFile : null);

        if (($slip['error'] ?? null) === 'validation_failed') {
            return ['error' => 'validation_failed'];
        }

        $normalized = [
            'channel' => $credit ? 'credit_card' : (string) ($payload['channel'] ?? ''),
            'amount' => (int) ($payload['amount'] ?? 0),
            'transfer_at' => (string) ($payload['transfer_at'] ?? ''),
        ];
        if ($slip !== null) {
            $normalized['slip_sha256'] = $slip['checksum'];
        }
        $idempotencyKey = (string) $request->header('Idempotency-Key');

        if ($normalized['amount'] < ($credit ? TenantPaymentMethods::CREDIT_CARD_MINIMUM_AMOUNT : 1)) {
            return ['error' => 'validation_failed'];
        }

        if (! in_array($normalized['channel'], ['qr', 'bank_transfer', 'credit_card'], true)) {
            return ['error' => 'validation_failed'];
        }

        if (! $this->tenantTopupPaymentMethodEnabled($tenantId, $normalized['channel'])) {
            return ['error' => 'payment_method_disabled'];
        }

        $paymentProvider = $this->topupProviderForChannel($tenantId, $normalized['channel']);
        if ($this->topupChannelUsesProvider($normalized['channel']) && $paymentProvider === null) {
            return ['error' => 'payment_provider_not_configured'];
        }

        $routeKey = $credit ? 'customer.topups.credit' : 'customer.topups.create';

        if ($paymentProvider === null) {
            return DB::transaction(function () use ($tenantId, $customer, $normalized, $idempotencyKey, $routeKey, $slip): array {
                $replay = $this->idempotency->replayOrConflict($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, lock: true);

                if (is_array($replay)) {
                    return $this->topupIdempotencyReplayResult($replay, $tenantId, $customer->customerId());
                }

                if ($replay !== null) {
                    return ['error' => $replay];
                }

                $walletId = $this->customerAuth->ensurePrimaryWallet($tenantId, $customer->customerId());
                $now = now();
                $topupId = 'top_'.Str::ulid()->toBase32();
                $reference = 'TOP-'.Str::upper(Str::random(10));
                $slipAsset = $slip === null ? null : $this->storeTopupSlipAsset($tenantId, $topupId, $slip);

                TopupRequest::query()->insert([
                    'id' => $topupId,
                    'tenant_id' => $tenantId,
                    'customer_id' => $customer->customerId(),
                    'wallet_id' => $walletId,
                    'payment_id' => null,
                    'provider' => 'manual',
                    'channel' => $normalized['channel'],
                    'status' => 'pending',
                    'amount' => $normalized['amount'],
                    'bonus_amount' => 0,
                    'currency' => 'THB',
                    'reference' => $reference,
                    'transfer_at' => $normalized['transfer_at'] === '' ? null : Carbon::parse($normalized['transfer_at']),
                    'payment_expires_at' => null,
                    'slip_url' => $slipAsset['url'] ?? null,
                    'slip_thumb_url' => $slipAsset['thumb_url'] ?? null,
                    'slip_storage_path' => $slipAsset['storage_path'] ?? null,
                    'slip_thumb_storage_path' => $slipAsset['thumb_storage_path'] ?? null,
                    'slip_expires_at' => $slipAsset['expires_at'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'payload_hash' => $this->idempotency->payloadHash($normalized),
                    'reviewed_by_admin_id' => null,
                    'reviewed_at' => null,
                    'admin_note' => null,
                    'provider_payload_json' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $resource = $this->topupResource(TopupRequest::where('id', $topupId)->first());
                $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, 201, $resource);
                $this->queueTopupUpdatedBroadcast($tenantId, $topupId);
                $this->lineNotifications->enqueue($tenantId, $customer->customerId(), 'topup.created', 'topup_request', $topupId, $this->lineTopupVariables($tenantId, $resource));
                $this->telegramNotifications->enqueue($tenantId, 'topup.submitted', 'topup_request', $topupId, $this->telegramTopupVariables($tenantId, $resource));

                return ['resource' => $resource, 'status' => 201];
            });
        }

        $initiation = DB::transaction(function () use ($tenantId, $customer, $normalized, $idempotencyKey, $routeKey, $slip, $paymentProvider, $request): array {
            $replay = $this->idempotency->replayOrConflict($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, lock: true);

            if (is_array($replay)) {
                return ['completed' => $this->topupIdempotencyReplayResult($replay, $tenantId, $customer->customerId())];
            }

            if ($replay !== null) {
                return ['completed' => ['error' => $replay]];
            }

            if (! $this->idempotency->reserve($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized)) {
                $concurrent = $this->idempotency->replayOrConflict($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, lock: true);

                return ['completed' => is_array($concurrent)
                    ? $this->topupIdempotencyReplayResult($concurrent, $tenantId, $customer->customerId())
                    : ['error' => $concurrent ?? 'resource_conflict']];
            }

            $walletId = $this->customerAuth->ensurePrimaryWallet($tenantId, $customer->customerId());
            $now = now();
            $topupId = 'top_'.Str::ulid()->toBase32();
            $paymentId = 'pay_'.Str::ulid()->toBase32();
            $attemptId = 'pat_'.Str::ulid()->toBase32();
            $reference = 'TOP-'.Str::upper(Str::random(10));
            $slipAsset = $slip === null ? null : $this->storeTopupSlipAsset($tenantId, $topupId, $slip);
            $providerReferences = $this->deepayTopupReferences($tenantId, $topupId, $normalized['channel']);
            $providerRequestContext = ['provider' => $paymentProvider, 'request' => $providerReferences];

            TopupRequest::query()->insert([
                'id' => $topupId,
                'tenant_id' => $tenantId,
                'customer_id' => $customer->customerId(),
                'wallet_id' => $walletId,
                'payment_id' => null,
                'provider' => $paymentProvider,
                'channel' => $normalized['channel'],
                'status' => 'processing',
                'amount' => $normalized['amount'],
                'bonus_amount' => 0,
                'currency' => 'THB',
                'reference' => $reference,
                'transfer_at' => $normalized['transfer_at'] === '' ? null : Carbon::parse($normalized['transfer_at']),
                'payment_expires_at' => null,
                'slip_url' => $slipAsset['url'] ?? null,
                'slip_thumb_url' => $slipAsset['thumb_url'] ?? null,
                'slip_storage_path' => $slipAsset['storage_path'] ?? null,
                'slip_thumb_storage_path' => $slipAsset['thumb_storage_path'] ?? null,
                'slip_expires_at' => $slipAsset['expires_at'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $this->idempotency->payloadHash($normalized),
                'reviewed_by_admin_id' => null,
                'reviewed_at' => null,
                'admin_note' => null,
                'provider_payload_json' => json_encode($providerRequestContext, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            Payment::query()->insert([
                'id' => $paymentId,
                'tenant_id' => $tenantId,
                'customer_id' => $customer->customerId(),
                'order_id' => null,
                'topup_request_id' => $topupId,
                'provider' => $paymentProvider,
                'status' => 'processing',
                'amount' => $normalized['amount'],
                'currency' => 'THB',
                'reference' => $reference,
                'redirect_url' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $this->idempotency->payloadHash($normalized),
                'provider_event_id' => null,
                'provider_reference' => null,
                'provider_payload_json' => json_encode($providerRequestContext, JSON_THROW_ON_ERROR),
                'paid_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            TopupRequest::query()->where('id', $topupId)->update(['payment_id' => $paymentId]);

            PaymentProviderAttempt::query()->insert([
                'id' => $attemptId,
                'tenant_id' => $tenantId,
                'customer_id' => $customer->customerId(),
                'payment_id' => $paymentId,
                'topup_request_id' => $topupId,
                'provider' => $paymentProvider,
                'operation' => $normalized['channel'] === 'credit_card' ? 'billCredit' : 'bill',
                'channel' => $normalized['channel'],
                'status' => 'initiated',
                'request_id' => $request->header('X-Request-Id'),
                'idempotency_key_hash' => hash('sha256', $idempotencyKey),
                'provider_reference1' => $providerReferences['reference1'],
                'provider_reference2' => $providerReferences['reference2'],
                'provider_reference3' => $providerReferences['reference3'],
                'provider_reference4' => $providerReferences['reference4'],
                'provider_transaction_reference' => null,
                'application_error_code' => null,
                'provider_http_status' => null,
                'provider_code' => null,
                'provider_message' => null,
                'response_classification' => null,
                'latency_ms' => null,
                'attempted_at' => $now,
                'completed_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'attempt_id' => $attemptId,
                'topup_id' => $topupId,
                'payment_id' => $paymentId,
                'references' => $providerReferences,
            ];
        });

        if (isset($initiation['completed']) && is_array($initiation['completed'])) {
            return $initiation['completed'];
        }

        $providerBill = $this->createTopupProviderBill(
            $tenantId,
            $paymentProvider,
            $normalized['channel'],
            $initiation['references'],
            $normalized['amount'],
        );

        return DB::transaction(function () use ($tenantId, $customer, $normalized, $idempotencyKey, $routeKey, $paymentProvider, $providerBill, $initiation): array {
            $attempt = PaymentProviderAttempt::query()->where('id', $initiation['attempt_id'])->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->where('id', $initiation['payment_id'])->lockForUpdate()->firstOrFail();
            $topup = TopupRequest::query()->where('id', $initiation['topup_id'])->lockForUpdate()->firstOrFail();
            $classification = (string) ($providerBill['classification'] ?? (($providerBill['ok'] ?? false) ? 'succeeded' : 'provider_rejected'));
            $errorCode = ($providerBill['ok'] ?? false) ? null : (string) ($providerBill['error_code'] ?? 'payment_provider_failed');
            $safeMessage = $this->safeProviderMessage($providerBill['message'] ?? null);
            $attemptStatus = $this->providerAttemptStatus($classification);
            $now = now();

            PaymentProviderAttempt::query()->where('id', $attempt->id)->update([
                'status' => $attemptStatus,
                'provider_transaction_reference' => $providerBill['provider_reference'] ?? null,
                'application_error_code' => $errorCode,
                'provider_http_status' => $providerBill['http_status'] ?? null,
                'provider_code' => $this->safeProviderCode($providerBill['provider_code'] ?? null),
                'provider_message' => $safeMessage,
                'response_classification' => $classification,
                'latency_ms' => max(0, (int) ($providerBill['latency_ms'] ?? 0)),
                'completed_at' => $now,
                'updated_at' => $now,
            ]);

            $logContext = [
                'request_id' => $attempt->request_id,
                'provider_attempt_id' => (string) $attempt->id,
                'tenant_id' => $tenantId,
                'provider' => $paymentProvider,
                'operation' => (string) $attempt->operation,
                'channel' => (string) $attempt->channel,
                'topup_id' => (string) $topup->id,
                'reference1' => (string) $attempt->provider_reference1,
                'application_error_code' => $errorCode,
                'provider_http_status' => $providerBill['http_status'] ?? null,
                'provider_code' => $this->safeProviderCode($providerBill['provider_code'] ?? null),
                'provider_message' => $safeMessage,
                'response_classification' => $classification,
                'latency_ms' => max(0, (int) ($providerBill['latency_ms'] ?? 0)),
            ];

            if (($providerBill['ok'] ?? false) !== true) {
                Log::warning('payment_provider_attempt_completed', $logContext);

                $definiteFailure = $attemptStatus === 'provider_rejected';
                if ($definiteFailure) {
                    Payment::query()->where('id', $payment->id)->update(['status' => 'failed', 'updated_at' => $now]);
                    TopupRequest::query()->where('id', $topup->id)->update(['status' => 'failed', 'updated_at' => $now]);
                }

                $customerError = [
                    'error' => $errorCode ?? 'payment_provider_failed',
                    'message' => $this->customerProviderErrorMessage($errorCode),
                ];
                $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, 502, $customerError);
                $this->queueTopupUpdatedBroadcast($tenantId, (string) $topup->id);

                return $customerError;
            }

            $providerPayload = is_array($providerBill['payload'] ?? null) ? $providerBill['payload'] : [];
            Payment::query()->where('id', $payment->id)->update([
                'status' => 'pending',
                'redirect_url' => $providerBill['redirect_url'] ?? null,
                'provider_reference' => $providerBill['provider_reference'],
                'provider_payload_json' => json_encode($providerPayload, JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
            TopupRequest::query()->where('id', $topup->id)->update([
                'status' => 'processing',
                'payment_expires_at' => $now->copy()->addSeconds($this->topupQrTtlSeconds()),
                'provider_payload_json' => json_encode($providerPayload, JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);

            Log::info('payment_provider_attempt_completed', $logContext);

            $resource = $this->topupResource(TopupRequest::where('id', $topup->id)->first());
            $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, 201, $resource);
            $this->queueTopupUpdatedBroadcast($tenantId, (string) $topup->id);
            $this->lineNotifications->enqueue($tenantId, $customer->customerId(), 'topup.created', 'topup_request', (string) $topup->id, $this->lineTopupVariables($tenantId, $resource));
            $this->telegramNotifications->enqueue($tenantId, 'topup.submitted', 'topup_request', (string) $topup->id, $this->telegramTopupVariables($tenantId, $resource));

            return ['resource' => $resource, 'status' => 201];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customerTopup(string $tenantId, CustomerSessionContext $customer, string $topupId): ?array
    {
        $topup = TopupRequest::query()
            ->forTenant($tenantId)
            ->where('customer_id', $customer->customerId())
            ->where('id', $topupId)
            ->first();

        return $topup === null ? null : $this->topupResource($topup);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function uploadCustomerTopupSlip(string $tenantId, CustomerSessionContext $customer, string $topupId, array $payload, Request $request): array
    {
        $slipFile = $request->file('slip');
        $slip = $this->topupSlipUpload($slipFile instanceof UploadedFile ? $slipFile : null);

        if (! is_array($slip) || ($slip['error'] ?? null) === 'validation_failed') {
            return ['error' => 'validation_failed'];
        }

        $normalized = [
            'topup_id' => $topupId,
            'slip_sha256' => $slip['checksum'],
            'transfer_at' => (string) ($payload['transfer_at'] ?? ''),
        ];
        $idempotencyKey = (string) $request->header('Idempotency-Key');

        return DB::transaction(function () use ($tenantId, $customer, $topupId, $normalized, $idempotencyKey, $slip): array {
            $replay = $this->idempotency->replayOrConflict($tenantId, 'customer', $customer->customerId(), 'customer.topups.slip:'.$topupId, $idempotencyKey, $normalized, lock: true);

            if (is_array($replay)) {
                return ['resource' => $replay['body'] ?? [], 'status' => $replay['status']];
            }

            if ($replay !== null) {
                return ['error' => $replay];
            }

            $topup = TopupRequest::query()
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $customer->customerId())
                ->where('id', $topupId)
                ->lockForUpdate()
                ->first();

            if ($topup === null) {
                return ['error' => 'not_found'];
            }

            if (! in_array((string) $topup->status, ['pending', 'processing'], true)) {
                return ['error' => 'resource_conflict'];
            }

            if ((string) $topup->provider !== 'manual' && ! in_array((string) $topup->channel, ['qr', 'credit_card'], true)) {
                return ['error' => 'payment_provider_managed'];
            }

            $oldPaths = [
                trim((string) ($topup->slip_storage_path ?? '')),
                trim((string) ($topup->slip_thumb_storage_path ?? '')),
            ];
            $slipAsset = $this->storeTopupSlipAsset($tenantId, $topupId, $slip);
            $updates = [
                'status' => 'pending',
                'slip_url' => $slipAsset['url'],
                'slip_thumb_url' => $slipAsset['thumb_url'],
                'slip_storage_path' => $slipAsset['storage_path'],
                'slip_thumb_storage_path' => $slipAsset['thumb_storage_path'],
                'slip_expires_at' => $slipAsset['expires_at'],
                'updated_at' => now(),
            ];

            if ($normalized['transfer_at'] !== '') {
                $updates['transfer_at'] = Carbon::parse($normalized['transfer_at']);
            }

            TopupRequest::query()->where('id', $topupId)->update($updates);

            $this->storage->delete(RuntimeStorageService::ROUTE_PAYMENT_SLIPS, $oldPaths);

            $resource = $this->topupResource(TopupRequest::where('id', $topupId)->first());
            $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), 'customer.topups.slip:'.$topupId, $idempotencyKey, $normalized, 200, $resource);
            $this->queueTopupUpdatedBroadcast($tenantId, $topupId);

            return ['resource' => $resource, 'status' => 200];
        });
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function cancelCustomerTopup(string $tenantId, CustomerSessionContext $customer, string $topupId, array $payload, Request $request): array
    {
        $normalized = [
            'topup_id' => $topupId,
            'reason' => trim((string) ($payload['reason'] ?? '')),
        ];
        $idempotencyKey = (string) $request->header('Idempotency-Key');
        $routeKey = 'customer.topups.cancel:'.$topupId;

        $initiation = DB::transaction(function () use ($tenantId, $customer, $topupId, $normalized, $idempotencyKey, $routeKey, $request): array {
            $replay = $this->idempotency->replayOrConflict($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, lock: true);

            if (is_array($replay)) {
                return ['completed' => $this->topupIdempotencyReplayResult($replay, $tenantId, $customer->customerId())];
            }

            if ($replay !== null) {
                return ['completed' => ['error' => $replay]];
            }

            $topup = TopupRequest::query()
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $customer->customerId())
                ->where('id', $topupId)
                ->lockForUpdate()
                ->first();

            if ($topup === null) {
                return ['completed' => ['error' => 'not_found']];
            }

            if (! in_array((string) $topup->status, ['pending', 'processing'], true)) {
                return ['completed' => ['error' => 'resource_conflict']];
            }

            $payment = $topup->payment_id === null ? null : Payment::query()->where('id', $topup->payment_id)->lockForUpdate()->first();

            if ($payment !== null && ! in_array((string) $payment->status, ['pending', 'processing'], true)) {
                return ['completed' => ['error' => 'resource_conflict']];
            }

            if (
                $payment !== null
                && (string) $payment->provider === DeepayKbankPaymentProvider::PROVIDER
                && trim((string) $payment->provider_reference) === ''
            ) {
                $attemptStatus = (string) (PaymentProviderAttempt::query()
                    ->where('payment_id', $payment->id)
                    ->whereIn('operation', ['bill', 'billCredit'])
                    ->latest('attempted_at')
                    ->value('status') ?? '');

                if (in_array($attemptStatus, ['initiated', 'invalid_response', 'transport_failed', 'outcome_unknown'], true)) {
                    return ['completed' => [
                        'error' => 'payment_provider_outcome_unknown',
                        'message' => $this->customerProviderErrorMessage('payment_provider_outcome_unknown'),
                    ]];
                }
            }

            $requiresProviderCancellation = $payment !== null
                && (string) $payment->provider === DeepayKbankPaymentProvider::PROVIDER
                && trim((string) $payment->provider_reference) !== '';

            if (! $requiresProviderCancellation) {
                TopupRequest::query()->where('id', $topupId)->update([
                    'status' => 'cancelled',
                    'admin_note' => $normalized['reason'] === '' ? null : $normalized['reason'],
                    'updated_at' => now(),
                ]);

                if ($payment !== null) {
                    Payment::query()->where('id', $payment->id)->update([
                        'status' => 'cancelled',
                        'updated_at' => now(),
                    ]);
                }

                $resource = $this->topupResource(TopupRequest::where('id', $topupId)->first());
                $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, 200, $resource);
                $this->queueTopupUpdatedBroadcast($tenantId, $topupId);

                return ['completed' => ['resource' => $resource, 'status' => 200]];
            }

            $existingCancellation = PaymentProviderAttempt::query()
                ->where('payment_id', $payment->id)
                ->where('operation', 'cancel')
                ->whereIn('status', ['initiated', 'outcome_unknown'])
                ->exists();
            if ($existingCancellation) {
                return ['completed' => ['error' => 'resource_conflict']];
            }

            if (! $this->idempotency->reserve($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized)) {
                $concurrent = $this->idempotency->replayOrConflict($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, lock: true);

                return ['completed' => is_array($concurrent)
                    ? $this->topupIdempotencyReplayResult($concurrent, $tenantId, $customer->customerId())
                    : ['error' => $concurrent ?? 'resource_conflict']];
            }

            $attemptId = 'pat_'.Str::ulid()->toBase32();
            $now = now();
            PaymentProviderAttempt::query()->insert([
                'id' => $attemptId,
                'tenant_id' => $tenantId,
                'customer_id' => $customer->customerId(),
                'payment_id' => $payment->id,
                'topup_request_id' => $topup->id,
                'provider' => (string) $payment->provider,
                'operation' => 'cancel',
                'channel' => (string) $topup->channel,
                'status' => 'initiated',
                'request_id' => $request->header('X-Request-Id'),
                'idempotency_key_hash' => hash('sha256', $idempotencyKey),
                'provider_reference1' => null,
                'provider_reference2' => null,
                'provider_reference3' => null,
                'provider_reference4' => null,
                'provider_transaction_reference' => (string) $payment->provider_reference,
                'application_error_code' => null,
                'provider_http_status' => null,
                'provider_code' => null,
                'provider_message' => null,
                'response_classification' => null,
                'latency_ms' => null,
                'attempted_at' => $now,
                'completed_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'attempt_id' => $attemptId,
                'payment_id' => (string) $payment->id,
                'topup_id' => (string) $topup->id,
            ];
        });

        if (isset($initiation['completed']) && is_array($initiation['completed'])) {
            return $initiation['completed'];
        }

        $payment = Payment::query()->where('id', $initiation['payment_id'])->firstOrFail();
        $cancelResult = $this->cancelTopupProviderPayment($tenantId, $payment);

        return DB::transaction(function () use ($tenantId, $customer, $normalized, $idempotencyKey, $routeKey, $cancelResult, $initiation): array {
            $attempt = PaymentProviderAttempt::query()->where('id', $initiation['attempt_id'])->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->where('id', $initiation['payment_id'])->lockForUpdate()->firstOrFail();
            $topup = TopupRequest::query()->where('id', $initiation['topup_id'])->lockForUpdate()->firstOrFail();
            $classification = (string) ($cancelResult['classification'] ?? (($cancelResult['ok'] ?? false) ? 'succeeded' : 'provider_rejected'));
            $errorCode = ($cancelResult['ok'] ?? false) ? null : (string) ($cancelResult['error_code'] ?? 'payment_provider_cancel_failed');
            $safeMessage = $this->safeProviderMessage($cancelResult['message'] ?? null);
            $attemptStatus = $this->providerAttemptStatus($classification);
            $now = now();

            PaymentProviderAttempt::query()->where('id', $attempt->id)->update([
                'status' => $attemptStatus,
                'application_error_code' => $errorCode,
                'provider_http_status' => $cancelResult['http_status'] ?? null,
                'provider_code' => $this->safeProviderCode($cancelResult['provider_code'] ?? null),
                'provider_message' => $safeMessage,
                'response_classification' => $classification,
                'latency_ms' => max(0, (int) ($cancelResult['latency_ms'] ?? 0)),
                'completed_at' => $now,
                'updated_at' => $now,
            ]);

            $logContext = [
                'request_id' => $attempt->request_id,
                'provider_attempt_id' => (string) $attempt->id,
                'tenant_id' => $tenantId,
                'provider' => (string) $attempt->provider,
                'operation' => 'cancel',
                'channel' => (string) $attempt->channel,
                'topup_id' => (string) $topup->id,
                'application_error_code' => $errorCode,
                'provider_http_status' => $cancelResult['http_status'] ?? null,
                'provider_code' => $this->safeProviderCode($cancelResult['provider_code'] ?? null),
                'provider_message' => $safeMessage,
                'response_classification' => $classification,
                'latency_ms' => max(0, (int) ($cancelResult['latency_ms'] ?? 0)),
            ];

            if ((string) $topup->status === 'succeeded' || (string) $payment->status === 'succeeded') {
                PaymentProviderAttempt::query()->where('id', $attempt->id)->update([
                    'status' => 'superseded',
                    'application_error_code' => 'payment_already_succeeded',
                    'response_classification' => 'superseded_by_payment_success',
                    'updated_at' => $now,
                ]);
                Log::warning('payment_provider_cancel_superseded', $logContext + [
                    'response_classification' => 'superseded_by_payment_success',
                ]);
                $conflict = ['error' => 'resource_conflict'];
                $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, 409, $conflict);

                return $conflict;
            }

            if (($cancelResult['ok'] ?? false) !== true) {
                Log::warning('payment_provider_attempt_completed', $logContext);
                $customerError = [
                    'error' => $errorCode ?? 'payment_provider_cancel_failed',
                    'message' => $this->customerProviderErrorMessage($errorCode),
                ];
                $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, 502, $customerError);

                return $customerError;
            }

            TopupRequest::query()->where('id', $topup->id)->update([
                'status' => 'cancelled',
                'admin_note' => $normalized['reason'] === '' ? null : $normalized['reason'],
                'updated_at' => $now,
            ]);
            Payment::query()->where('id', $payment->id)->update([
                'status' => 'cancelled',
                'updated_at' => $now,
            ]);

            Log::info('payment_provider_attempt_completed', $logContext);
            $resource = $this->topupResource(TopupRequest::where('id', $topup->id)->first());
            $this->idempotency->storeResponse($tenantId, 'customer', $customer->customerId(), $routeKey, $idempotencyKey, $normalized, 200, $resource);
            $this->queueTopupUpdatedBroadcast($tenantId, (string) $topup->id);

            return ['resource' => $resource, 'status' => 200];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function adminOrders(string $tenantId, array $queryParams): array
    {
        $limit = $this->limit($queryParams['limit'] ?? null);
        $query = Order::query()
            ->select('orders.*')
            ->leftJoin('customers', function ($join) use ($tenantId): void {
                $join->on('customers.id', '=', 'orders.customer_id')
                    ->where('customers.tenant_id', '=', $tenantId);
            })
            ->forTenant($tenantId);

        foreach (['status', 'payment_status', 'game_id', 'customer_id'] as $field) {
            if (($queryParams[$field] ?? null) !== null && trim((string) $queryParams[$field]) !== '') {
                $query->where('orders.'.$field, trim((string) $queryParams[$field]));
            }
        }

        $customerNo = trim((string) ($queryParams['customer_no'] ?? $queryParams['member_no'] ?? ''));
        if ($customerNo !== '') {
            $query->where('customers.customer_no', 'like', '%'.strtoupper($customerNo).'%');
        }

        if (($queryParams['cursor'] ?? null) !== null && trim((string) $queryParams['cursor']) !== '') {
            $query->where('orders.id', '>', trim((string) $queryParams['cursor']));
        }

        $this->applyAdminOrderSort($query, $queryParams);
        $query->limit($limit + 1);

        $rows = $query->get()->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'data' => array_map(fn (object $order): array => $this->adminOrderSummaryResource($order), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? (string) end($rows)->id : null,
                'has_more' => $hasMore,
            ],
        ];
    }

    public function adminOrder(string $tenantId, string $orderId): ?array
    {
        $order = Order::query()->forTenant($tenantId)->where('id', $orderId)->first();

        return $order === null ? null : $this->adminOrderDetailResource($order);
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    private function applyAdminOrderSort(mixed $query, array $queryParams): void
    {
        $sortBy = (string) ($queryParams['sort_by'] ?? 'id');
        $direction = strtolower((string) ($queryParams['sort_dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $columns = [
            'id' => 'orders.id',
            'order_id' => 'orders.id',
            'customer_no' => 'customers.customer_no',
            'member_no' => 'customers.customer_no',
            'customer_name' => 'customers.name',
            'total' => 'orders.total_amount',
            'total.amount' => 'orders.total_amount',
            'status' => 'orders.status',
            'created_at' => 'orders.created_at',
        ];
        $column = $columns[$sortBy] ?? 'orders.id';

        $query->reorder($column, $direction);

        if ($column !== 'orders.id') {
            $query->orderBy('orders.id');
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function updateAdminOrder(string $tenantId, AdminSessionContext $actor, string $orderId, array $payload, Request $request): array
    {
        if (array_key_exists('status', $payload) || array_key_exists('payment_status', $payload)) {
            return ['error' => 'validation_failed'];
        }

        $normalized = array_filter([
            'admin_note' => $payload['admin_note'] ?? null,
            'reason' => $payload['reason'] ?? null,
        ], fn (mixed $value, string $key): bool => $value !== null || $key === 'admin_note', ARRAY_FILTER_USE_BOTH);

        return $this->adminOrderWrite($tenantId, $actor, $orderId, $normalized, $request, 'admin.tenant.orders.patch', 'order.update', function (object $order) use ($normalized): ?string {
            Order::query()->where('id', $order->id)->update([
                'admin_note' => $normalized['admin_note'],
                'updated_at' => now(),
            ]);

            return null;
        }, 'order.updated');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function cancelAdminOrder(string $tenantId, AdminSessionContext $actor, string $orderId, array $payload, Request $request): array
    {
        return $this->adminOrderWrite($tenantId, $actor, $orderId, $payload, $request, 'admin.tenant.orders.cancel', 'order.cancel', function (object $order): ?string {
            if (
                in_array((string) $order->status, ['paid', 'refunded'], true)
                || in_array((string) $order->payment_status, ['paid', 'refunded'], true)
            ) {
                return 'resource_conflict';
            }

            if ((string) $order->status === 'cancelled') {
                return null;
            }

            Order::query()->where('id', $order->id)->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'updated_at' => now(),
            ]);

            return null;
        }, 'order.cancelled');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function refundAdminOrder(string $tenantId, AdminSessionContext $actor, string $orderId, array $payload, Request $request): array
    {
        return $this->adminOrderWrite($tenantId, $actor, $orderId, $payload, $request, 'admin.tenant.orders.refund', 'order.refund', function (object $order) use ($payload, $request, $actor): ?string {
            if ((string) $order->payment_status === 'refunded') {
                return null;
            }
            if ((string) $order->payment_status !== 'paid') {
                return 'resource_conflict';
            }

            $amount = $this->moneyAmount($payload['amount'] ?? null, (int) $order->total_amount);
            $currency = is_array($payload['amount'] ?? null)
                ? strtoupper(trim((string) ($payload['amount']['currency'] ?? '')))
                : '';
            if ($amount !== (int) $order->total_amount || $currency !== strtoupper((string) $order->currency)) {
                return 'validation_failed';
            }

            if (! Schema::hasTable('order_refunds')) {
                return 'resource_conflict';
            }

            $method = trim((string) ($payload['method'] ?? 'wallet_refund'));
            $externalReference = trim((string) ($payload['refund_reference'] ?? ''));
            $isWalletOrder = (string) $order->payment_method === 'wallet';
            $isAffiliateWalletOrder = (string) $order->payment_method === 'affiliate_wallet';
            $payment = null;
            $affiliateDebit = null;
            if ($isWalletOrder || $isAffiliateWalletOrder) {
                if ($method !== 'wallet_refund' || ($isWalletOrder && $order->wallet_id === null)) {
                    return 'validation_failed';
                }
                if ($isAffiliateWalletOrder) {
                    $affiliateDebit = AffiliatePayout::query()
                        ->where('tenant_id', $order->tenant_id)
                        ->where('payout_method', 'order_payment')
                        ->where('payment_reference', $order->id)
                        ->where('status', 'paid')
                        ->lockForUpdate()
                        ->first();
                    if ($affiliateDebit === null) {
                        return 'resource_conflict';
                    }
                }
            } else {
                if (
                    ! in_array($method, ['manual_refund', 'original_payment'], true)
                    || $externalReference === ''
                ) {
                    return 'validation_failed';
                }

                $payment = Payment::query()
                    ->where('tenant_id', $order->tenant_id)
                    ->where('order_id', $order->id)
                    ->lockForUpdate()
                    ->first();
                if (
                    $payment === null
                    || (string) $payment->status !== 'succeeded'
                    || (int) $payment->amount !== $amount
                    || strtoupper((string) $payment->currency) !== $currency
                ) {
                    return 'resource_conflict';
                }
            }

            $refundId = 'orf_'.Str::ulid()->toBase32();
            $inserted = DB::table('order_refunds')->insertOrIgnore([
                'id' => $refundId,
                'tenant_id' => $order->tenant_id,
                'order_id' => $order->id,
                'payment_id' => $payment?->id,
                'method' => $method,
                'amount' => $amount,
                'currency' => $currency,
                'external_reference' => $externalReference === '' ? null : $externalReference,
                'wallet_ledger_id' => null,
                'reason' => trim((string) $payload['reason']),
                'processed_by_admin_id' => $actor->adminUser['id'],
                'idempotency_key' => (string) $request->header('Idempotency-Key'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if (! $inserted) {
                return 'resource_conflict';
            }

            if ($isWalletOrder) {
                $ledger = $this->postLedger(
                    (string) $order->tenant_id,
                    (string) $order->wallet_id,
                    (string) $order->customer_id,
                    'reversal',
                    $amount,
                    'order_refund',
                    (string) $order->id,
                    (string) $request->header('Idempotency-Key'),
                    $actor->adminUser['id'],
                    ['order_refund_id' => $refundId, 'refund_method' => $method],
                );
                DB::table('order_refunds')->where('id', $refundId)->update([
                    'wallet_ledger_id' => $ledger['id'],
                    'updated_at' => now(),
                ]);
            } elseif ($isAffiliateWalletOrder) {
                AffiliatePayout::query()->where('id', $affiliateDebit->id)->update([
                    'status' => 'cancelled',
                    'admin_note' => trim((string) $payload['reason']),
                    'updated_at' => now(),
                ]);
            } else {
                $providerPayload = $this->decodeJsonObject($payment->provider_payload_json);
                $providerPayload['refund'] = [
                    'method' => $method,
                    'reference' => $externalReference,
                    'recorded_at' => now()->toIso8601String(),
                    'recorded_by_admin_id' => $actor->adminUser['id'],
                ];
                Payment::query()->where('id', $payment->id)->update([
                    'status' => 'refunded',
                    'provider_payload_json' => json_encode($providerPayload, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
            }

            Order::query()->where('id', $order->id)->update([
                'status' => 'refunded',
                'payment_status' => 'refunded',
                'refunded_at' => now(),
                'updated_at' => now(),
            ]);

            $this->growth->reverseCommissionsForOrder((string) $order->id);

            return null;
        }, 'order.refunded');
    }

    /**
     * @param callable(object): ?string $mutator
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    private function adminOrderWrite(string $tenantId, AdminSessionContext $actor, string $orderId, array $payload, Request $request, string $routeKey, string $permissionCode, callable $mutator, string $auditAction): array
    {
        $idempotencyKey = (string) $request->header('Idempotency-Key');

        return DB::transaction(function () use ($tenantId, $actor, $orderId, $payload, $request, $routeKey, $permissionCode, $mutator, $auditAction, $idempotencyKey): array {
            $replay = $this->idempotency->replayOrConflict($tenantId, 'tenant_admin', $actor->adminUser['id'], $routeKey.':'.$orderId, $idempotencyKey, $payload, $permissionCode, true);

            if (is_array($replay)) {
                return ['resource' => $replay['body'] ?? [], 'status' => $replay['status']];
            }

            if ($replay !== null) {
                return ['error' => $replay];
            }

            $order = Order::query()->where('tenant_id', $tenantId)->where('id', $orderId)->lockForUpdate()->first();

            if ($order === null) {
                return ['error' => 'not_found'];
            }

            $mutationError = $mutator($order);
            if ($mutationError !== null) {
                return ['error' => $mutationError];
            }
            $resource = $this->adminOrderDetailResource(Order::where('id', $orderId)->first());
            $this->idempotency->storeResponse($tenantId, 'tenant_admin', $actor->adminUser['id'], $routeKey.':'.$orderId, $idempotencyKey, $payload, 200, $resource, $permissionCode);
            $this->auditAdmin($actor, $request, $auditAction, 'order', $orderId, $payload, $tenantId);
            $this->queueCustomerOrderUpdatedBroadcast([
                'event_type' => 'order.updated',
                'tenant_id' => $tenantId,
                'customer_id' => (string) ($resource['customer']['id'] ?? $order->customer_id),
                'order_id' => $orderId,
                'game_id' => (string) ($resource['game_id'] ?? $order->game_id),
                'status' => (string) ($resource['status'] ?? $order->status),
                'payment_status' => (string) ($resource['payment_status'] ?? $order->payment_status),
                'ticket_ids' => array_values(array_filter(array_map(
                    static fn (mixed $ticket): string => is_array($ticket) ? trim((string) ($ticket['id'] ?? '')) : '',
                    is_array($resource['tickets'] ?? null) ? $resource['tickets'] : [],
                ))),
                'updated_at' => now()->toISOString(),
            ]);

            return ['resource' => $resource, 'status' => 200];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function adminTickets(string $tenantId, array $queryParams): array
    {
        if (($queryParams['view'] ?? null) === 'tickets') {
            return $this->adminCustomerTicketRows($tenantId, $queryParams);
        }

        return $this->adminTicketCustomerSummaries($tenantId, $queryParams);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminTicketCustomerSummaries(string $tenantId, array $queryParams): array
    {
        $limit = $this->limit($queryParams['limit'] ?? null);
        $gameOptions = $this->adminTicketGameOptions($tenantId);
        $gameId = $this->resolveAdminTicketGameId($queryParams, $gameOptions);
        $query = DB::table('tickets')
            ->leftJoin('customers', function ($join) use ($tenantId): void {
                $join->on('customers.id', '=', 'tickets.customer_id')
                    ->where('customers.tenant_id', '=', $tenantId);
            })
            ->where('tickets.tenant_id', $tenantId)
            ->when($gameId !== '', fn ($builder) => $builder->where('tickets.game_id', $gameId));

        if (($queryParams['status'] ?? null) !== null && trim((string) $queryParams['status']) !== '') {
            $query->where('tickets.status', trim((string) $queryParams['status']));
        }

        if (($queryParams['cursor'] ?? null) !== null && trim((string) $queryParams['cursor']) !== '') {
            $query->where('tickets.customer_id', '>', trim((string) $queryParams['cursor']));
        }

        $search = trim((string) ($queryParams['q'] ?? $queryParams['search'] ?? ''));
        if ($search !== '') {
            $needle = '%'.strtolower($search).'%';
            $query->where(function ($builder) use ($needle): void {
                $builder
                    ->whereRaw('lower(tickets.customer_id) like ?', [$needle])
                    ->orWhereRaw('lower(tickets.full_number) like ?', [$needle])
                    ->orWhereRaw('lower(coalesce(customers.customer_no, \'\')) like ?', [$needle])
                    ->orWhereRaw('lower(coalesce(customers.name, \'\')) like ?', [$needle])
                    ->orWhereRaw('lower(coalesce(customers.phone, \'\')) like ?', [$needle])
                    ->orWhereRaw('lower(coalesce(customers.email, \'\')) like ?', [$needle]);
            });
        }

        $query
            ->select([
                'tickets.customer_id',
                'customers.customer_no',
                'customers.name',
                'customers.phone',
                'customers.email',
                'customers.status as customer_status',
                DB::raw('count(*) as ticket_count'),
                DB::raw('count(distinct tickets.order_id) as order_count'),
                DB::raw('min(tickets.created_at) as first_ticket_at'),
                DB::raw('max(tickets.created_at) as last_ticket_at'),
                DB::raw("sum(case when tickets.status = 'active' then 1 else 0 end) as active_ticket_count"),
                DB::raw("sum(case when tickets.status in ('paid_out', 'claimed') then 1 else 0 end) as paid_out_ticket_count"),
                DB::raw("sum(case when tickets.status in ('cancelled', 'voided') then 1 else 0 end) as cancelled_ticket_count"),
            ])
            ->groupBy([
                'tickets.customer_id',
                'customers.customer_no',
                'customers.name',
                'customers.phone',
                'customers.email',
                'customers.status',
            ])
            ->orderBy('tickets.customer_id')
            ->limit($limit + 1);

        $rows = $query->get()->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'data' => array_map(fn (object $row): array => $this->adminTicketCustomerSummaryResource($tenantId, $gameId, $row), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? (string) end($rows)->customer_id : null,
                'has_more' => $hasMore,
                'selected_game_id' => $gameId === '' ? null : $gameId,
                'default_game_id' => $gameOptions[0]['id'] ?? null,
                'games' => $gameOptions,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function adminCustomerTicketRows(string $tenantId, array $queryParams): array
    {
        $customerId = trim((string) ($queryParams['customer_id'] ?? ''));
        if ($customerId === '') {
            return [
                'data' => [],
                'meta' => [
                    'next_cursor' => null,
                    'has_more' => false,
                    'error' => 'customer_id_required',
                ],
            ];
        }

        $limit = $this->limit($queryParams['limit'] ?? null);
        $gameOptions = $this->adminTicketGameOptions($tenantId);
        $gameId = $this->resolveAdminTicketGameId($queryParams, $gameOptions);
        $query = Ticket::query()
            ->with(['game', 'customer', 'localStockItem'])
            ->forTenant($tenantId)
            ->where('customer_id', $customerId)
            ->when($gameId !== '', fn (Builder $builder) => $builder->where('game_id', $gameId));

        if (($queryParams['status'] ?? null) !== null && trim((string) $queryParams['status']) !== '') {
            $query->where('status', trim((string) $queryParams['status']));
        }

        if (($queryParams['cursor'] ?? null) !== null && trim((string) $queryParams['cursor']) !== '') {
            $query->where('id', '>', trim((string) $queryParams['cursor']));
        }

        $query->orderBy('id')->limit($limit + 1);

        $rows = $query->get()->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $customer = Customer::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $customerId)
            ->first();

        return [
            'data' => array_map(fn (object $ticket): array => $this->ticketDetailResource($ticket), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? (string) end($rows)->id : null,
                'has_more' => $hasMore,
                'selected_game_id' => $gameId === '' ? null : $gameId,
                'default_game_id' => $gameOptions[0]['id'] ?? null,
                'games' => $gameOptions,
                'customer' => $customer === null ? null : $this->customerProfile($customer),
            ],
        ];
    }

    public function adminTicket(string $tenantId, string $ticketId): ?array
    {
        $ticket = Ticket::query()
            ->with(['game', 'customer', 'localStockItem'])
            ->forTenant($tenantId)
            ->where('id', $ticketId)
            ->first();

        return $ticket === null ? null : $this->ticketDetailResource($ticket);
    }

    /**
     * @param array<int, array<string, mixed>> $gameOptions
     */
    private function resolveAdminTicketGameId(array $queryParams, array $gameOptions): string
    {
        $requested = trim((string) ($queryParams['game_id'] ?? ''));

        if ($requested !== '') {
            return $requested;
        }

        return (string) ($gameOptions[0]['id'] ?? '');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function adminTicketGameOptions(string $tenantId): array
    {
        return DB::table('games')
            ->leftJoin('tickets', function ($join) use ($tenantId): void {
                $join->on('tickets.game_id', '=', 'games.id')
                    ->where('tickets.tenant_id', '=', $tenantId);
            })
            ->select([
                'games.id',
                'games.code',
                'games.name',
                'games.status',
                'games.sale_start_at',
                'games.draw_at',
                'games.close_at',
                DB::raw('count(tickets.id) as ticket_count'),
            ])
            ->groupBy([
                'games.id',
                'games.code',
                'games.name',
                'games.status',
                'games.sale_start_at',
                'games.draw_at',
                'games.close_at',
                'games.created_at',
            ])
            ->orderByDesc('games.draw_at')
            ->orderByDesc('games.sale_start_at')
            ->orderByDesc('games.created_at')
            ->limit(100)
            ->get()
            ->map(fn (object $game): array => [
                'id' => (string) $game->id,
                'value' => (string) $game->id,
                'label' => trim((string) $game->name) !== '' ? (string) $game->name : (string) $game->code,
                'code' => (string) $game->code,
                'name' => (string) $game->name,
                'status' => (string) $game->status,
                'sale_start_at' => $game->sale_start_at,
                'draw_at' => $game->draw_at,
                'close_at' => $game->close_at,
                'ticket_count' => (int) $game->ticket_count,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function adminTicketCustomerSummaryResource(string $tenantId, string $gameId, object $row): array
    {
        $customerNo = CustomerNo::display($row->customer_no ?? null, (string) $row->customer_id);
        $name = trim((string) ($row->name ?? ''));

        return [
            'id' => (string) $row->customer_id,
            '__id' => (string) $row->customer_id,
            'tenant_id' => $tenantId,
            'game_id' => $gameId === '' ? null : $gameId,
            'customer_id' => (string) $row->customer_id,
            'customer_no' => $customerNo,
            'member_no' => $customerNo,
            'customer_name' => $name !== '' ? $name : '-',
            'phone' => $row->phone,
            'email' => $row->email,
            'customer_status' => $row->customer_status,
            'ticket_count' => (int) $row->ticket_count,
            'order_count' => (int) $row->order_count,
            'active_ticket_count' => (int) $row->active_ticket_count,
            'paid_out_ticket_count' => (int) $row->paid_out_ticket_count,
            'cancelled_ticket_count' => (int) $row->cancelled_ticket_count,
            'first_ticket_at' => $row->first_ticket_at,
            'last_ticket_at' => $row->last_ticket_at,
            'customer' => [
                'id' => (string) $row->customer_id,
                'tenant_id' => $tenantId,
                'customer_no' => $customerNo,
                'member_no' => $customerNo,
                'name' => $name !== '' ? $name : null,
                'phone' => $row->phone,
                'email' => $row->email,
                'status' => $row->customer_status,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adminWallets(string $tenantId, array $queryParams): array
    {
        $limit = $this->limit($queryParams['limit'] ?? null);
        $query = Wallet::query()
            ->select('wallets.*')
            ->leftJoin('customers', function ($join) use ($tenantId): void {
                $join->on('customers.id', '=', 'wallets.customer_id')
                    ->where('customers.tenant_id', '=', $tenantId);
            })
            ->with('customer')
            ->forTenant($tenantId);

        if (($queryParams['customer_id'] ?? null) !== null && trim((string) $queryParams['customer_id']) !== '') {
            $query->where('wallets.customer_id', trim((string) $queryParams['customer_id']));
        }

        if (($queryParams['customer_no'] ?? $queryParams['member_no'] ?? null) !== null && trim((string) ($queryParams['customer_no'] ?? $queryParams['member_no'])) !== '') {
            $customerNo = strtoupper(trim((string) ($queryParams['customer_no'] ?? $queryParams['member_no'])));
            $query->where('customers.customer_no', 'like', '%'.$customerNo.'%');
        }

        if (($queryParams['cursor'] ?? null) !== null && trim((string) $queryParams['cursor']) !== '') {
            $query->where('wallets.id', '>', trim((string) $queryParams['cursor']));
        }

        $this->applyWalletSort($query, $queryParams);
        $query->limit($limit + 1);

        $rows = $query->get()->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'data' => array_map(fn (object $wallet): array => $this->adminWalletResource($wallet), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? (string) end($rows)->id : null,
                'has_more' => $hasMore,
            ],
        ];
    }

    public function adminWallet(string $tenantId, string $walletId): ?array
    {
        $wallet = Wallet::query()->with('customer')->forTenant($tenantId)->where('id', $walletId)->first();

        return $wallet === null ? null : $this->adminWalletResource($wallet);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function adminWalletLedger(string $tenantId, string $walletId, array $queryParams): ?array
    {
        if (! Wallet::query()->forTenant($tenantId)->where('id', $walletId)->exists()) {
            return null;
        }

        $limit = $this->limit($queryParams['limit'] ?? null);
        $query = WalletLedger::query()
            ->forTenant($tenantId)
            ->where('wallet_id', $walletId);

        if (($queryParams['entry_type'] ?? null) !== null && trim((string) $queryParams['entry_type']) !== '') {
            $query->where('entry_type', trim((string) $queryParams['entry_type']));
        }

        if (($queryParams['created_from'] ?? null) !== null && trim((string) $queryParams['created_from']) !== '') {
            $query->where('created_at', '>=', Carbon::parse((string) $queryParams['created_from']));
        }

        if (($queryParams['created_to'] ?? null) !== null && trim((string) $queryParams['created_to']) !== '') {
            $query->where('created_at', '<=', Carbon::parse((string) $queryParams['created_to']));
        }

        $sort = $this->applyWalletLedgerSort($query, $queryParams);
        $this->applyWalletLedgerCursor($query, $queryParams['cursor'] ?? null, $sort);
        $query->limit($limit + 1);

        $rows = $query->get()->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'data' => array_map(fn (object $ledger): array => $this->ledgerResource($ledger), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? $this->encodeWalletLedgerCursor(end($rows), $sort) : null,
                'has_more' => $hasMore,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function adjustAdminWallet(string $tenantId, AdminSessionContext $actor, string $walletId, array $payload, Request $request): array
    {
        $amount = $this->moneyAmount($payload['amount'] ?? null, 0);
        $transactionType = (string) ($payload['transaction_type'] ?? '');

        if ($transactionType === 'withdraw') {
            $amount = -abs($amount);
        } elseif ($transactionType === 'deposit') {
            $amount = abs($amount);
        }

        $normalized = [
            'amount' => $amount,
            'transaction_type' => $transactionType,
            'reason' => (string) ($payload['reason'] ?? ''),
            'note' => (string) ($payload['note'] ?? ''),
        ];
        $idempotencyKey = (string) $request->header('Idempotency-Key');

        return DB::transaction(function () use ($tenantId, $actor, $walletId, $payload, $request, $amount, $normalized, $idempotencyKey): array {
            $replay = $this->idempotency->replayOrConflict($tenantId, 'tenant_admin', $actor->adminUser['id'], 'admin.tenant.wallets.adjust:'.$walletId, $idempotencyKey, $normalized, 'wallet.adjust', true);

            if (is_array($replay)) {
                return ['resource' => $replay['body'] ?? [], 'status' => $replay['status']];
            }

            if ($replay !== null) {
                return ['error' => $replay];
            }

            $wallet = Wallet::query()->where('tenant_id', $tenantId)->where('id', $walletId)->lockForUpdate()->first();

            if ($wallet === null) {
                return ['error' => 'not_found'];
            }

            $this->postLedger($tenantId, $walletId, (string) $wallet->customer_id, 'adjustment', $amount, 'admin_wallet_adjust', $walletId, $idempotencyKey, $actor->adminUser['id'], $payload);
            $resource = $this->adminWalletResource(Wallet::where('id', $walletId)->first());
            $this->idempotency->storeResponse($tenantId, 'tenant_admin', $actor->adminUser['id'], 'admin.tenant.wallets.adjust:'.$walletId, $idempotencyKey, $normalized, 200, $resource, 'wallet.adjust');
            $this->auditAdmin($actor, $request, 'wallet.adjusted', 'wallet', $walletId, $payload, $tenantId);

            return ['resource' => $resource, 'status' => 200];
        });
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    private function applyWalletSort(mixed $query, array $queryParams): void
    {
        $sortBy = (string) ($queryParams['sort_by'] ?? 'customer_no');
        $direction = strtolower((string) ($queryParams['sort_dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $columns = [
            'id' => 'wallets.id',
            'customer_no' => 'customers.customer_no',
            'member_no' => 'customers.customer_no',
            'customer_name' => 'customers.name',
            'balance' => 'wallets.balance_amount',
            'balance.amount' => 'wallets.balance_amount',
            'status' => 'wallets.status',
            'created_at' => 'wallets.created_at',
            'updated_at' => 'wallets.updated_at',
        ];
        $column = $columns[$sortBy] ?? 'customers.customer_no';

        $query->reorder($column, $direction);

        if ($column !== 'wallets.id') {
            $query->orderBy('wallets.id');
        }
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    private function applyWalletLedgerSort(mixed $query, array $queryParams): array
    {
        $sortBy = (string) ($queryParams['sort_by'] ?? 'created_at');
        $defaultDirection = $sortBy === 'created_at' ? 'desc' : 'asc';
        $direction = strtolower((string) ($queryParams['sort_dir'] ?? $defaultDirection)) === 'desc' ? 'desc' : 'asc';
        $columns = [
            'id' => 'id',
            'entry_type' => 'entry_type',
            'status' => 'status',
            'amount' => 'amount',
            'amount.amount' => 'amount',
            'balance_after' => 'balance_after',
            'balance_after.amount' => 'balance_after',
            'reference_type' => 'reference_type',
            'created_at' => 'created_at',
        ];
        $column = $columns[$sortBy] ?? 'created_at';

        $query->reorder($column, $direction);

        if ($column !== 'id') {
            $query->orderBy('id', $direction);
        }

        return [
            'sort_by' => array_key_exists($sortBy, $columns) ? $sortBy : 'created_at',
            'column' => $column,
            'direction' => $direction,
        ];
    }

    /**
     * @param array{sort_by: string, column: string, direction: string} $sort
     */
    private function applyWalletLedgerCursor(mixed $query, mixed $value, array $sort): void
    {
        $rawCursor = trim((string) $value);
        if ($rawCursor === '') {
            return;
        }

        $comparison = $sort['direction'] === 'desc' ? '<' : '>';
        if (! str_starts_with($rawCursor, 'v1.')) {
            // Preserve the legacy raw ULID cursor contract while correcting
            // its direction for descending history requests.
            $query->where('id', $comparison, $rawCursor);

            return;
        }

        $cursor = $this->decodeWalletLedgerCursor($rawCursor);
        if ($cursor === null
            || $cursor['sort_by'] !== $sort['sort_by']
            || $cursor['direction'] !== $sort['direction']) {
            return;
        }

        $cursorValue = $cursor['value'];
        if ($sort['column'] === 'created_at') {
            $cursorValue = trim((string) $cursorValue);
            if ($cursorValue === '') {
                return;
            }
        } elseif (in_array($sort['column'], ['amount', 'balance_after'], true)) {
            $cursorValue = (int) $cursorValue;
        }

        if ($sort['column'] === 'id') {
            $query->where('id', $comparison, $cursor['id']);

            return;
        }

        $query->where(function ($builder) use ($sort, $comparison, $cursorValue, $cursor): void {
            $builder
                ->where($sort['column'], $comparison, $cursorValue)
                ->orWhere(function ($builder) use ($sort, $comparison, $cursorValue, $cursor): void {
                    $builder
                        ->where($sort['column'], $cursorValue)
                        ->where('id', $comparison, $cursor['id']);
                });
        });
    }

    /**
     * @param array{sort_by: string, column: string, direction: string} $sort
     */
    private function encodeWalletLedgerCursor(object $row, array $sort): string
    {
        $value = $row->{$sort['column']} ?? null;
        if ($sort['column'] === 'created_at' && $value !== null) {
            $rawValue = method_exists($row, 'getRawOriginal')
                ? $row->getRawOriginal('created_at')
                : null;
            $value = $rawValue === null ? (string) $value : (string) $rawValue;
        }

        $payload = json_encode([
            'sort_by' => $sort['sort_by'],
            'direction' => $sort['direction'],
            'value' => $value,
            'id' => (string) $row->id,
        ], JSON_THROW_ON_ERROR);

        return 'v1.'.rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    /**
     * @return array{sort_by: string, direction: string, value: mixed, id: string}|null
     */
    private function decodeWalletLedgerCursor(string $cursor): ?array
    {
        $encoded = substr($cursor, 3);
        $padded = $encoded.str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);
        if ($decoded === false) {
            return null;
        }

        try {
            $payload = json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($payload)
            || trim((string) ($payload['sort_by'] ?? '')) === ''
            || ! in_array((string) ($payload['direction'] ?? ''), ['asc', 'desc'], true)
            || ! array_key_exists('value', $payload)
            || trim((string) ($payload['id'] ?? '')) === '') {
            return null;
        }

        return [
            'sort_by' => trim((string) $payload['sort_by']),
            'direction' => (string) $payload['direction'],
            'value' => $payload['value'],
            'id' => trim((string) $payload['id']),
        ];
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    private function applyTopupSort(mixed $query, array $queryParams): string
    {
        $sortBy = (string) ($queryParams['sort_by'] ?? 'created_at');
        $defaultDirection = in_array($sortBy, ['id', 'created_at', 'updated_at'], true) ? 'desc' : 'asc';
        $direction = strtolower((string) ($queryParams['sort_dir'] ?? $defaultDirection)) === 'desc' ? 'desc' : 'asc';
        $columns = [
            'id' => 'topup_requests.id',
            'customer_no' => 'customers.customer_no',
            'customer.customer_no' => 'customers.customer_no',
            'member_no' => 'customers.customer_no',
            'customer_name' => 'customers.name',
            'customer.name' => 'customers.name',
            'amount' => 'topup_requests.amount',
            'amount.amount' => 'topup_requests.amount',
            'status' => 'topup_requests.status',
            'channel' => 'topup_requests.channel',
            'created_at' => 'topup_requests.created_at',
            'updated_at' => 'topup_requests.updated_at',
        ];
        $column = $columns[$sortBy] ?? 'topup_requests.created_at';

        $query->reorder($column, $direction);

        if ($column !== 'topup_requests.id') {
            $query->orderBy('topup_requests.id', $direction);
        }

        return $direction;
    }

    /**
     * @return array<string, mixed>
     */
    public function adminTopups(string $tenantId, array $queryParams): array
    {
        $limit = $this->limit($queryParams['limit'] ?? null);
        $query = TopupRequest::query()
            ->select('topup_requests.*')
            ->leftJoin('customers', function ($join) use ($tenantId): void {
                $join->on('customers.id', '=', 'topup_requests.customer_id')
                    ->where('customers.tenant_id', '=', $tenantId);
            })
            ->forTenant($tenantId);

        $requestId = trim((string) ($queryParams['request_id'] ?? ''));
        if ($requestId !== '') {
            $query->whereExists(function ($attempts) use ($tenantId, $requestId): void {
                $attempts->selectRaw('1')
                    ->from('payment_provider_attempts')
                    ->whereColumn('payment_provider_attempts.topup_request_id', 'topup_requests.id')
                    ->where('payment_provider_attempts.tenant_id', $tenantId)
                    ->where('payment_provider_attempts.request_id', $requestId);
            });
        }

        foreach (['customer_id', 'channel'] as $field) {
            if (($queryParams[$field] ?? null) !== null && trim((string) $queryParams[$field]) !== '') {
                $query->where('topup_requests.'.$field, trim((string) $queryParams[$field]));
            }
        }

        $customerNo = trim((string) ($queryParams['customer_no'] ?? $queryParams['member_no'] ?? ''));
        if ($customerNo !== '') {
            $query->where('customers.customer_no', 'like', '%'.strtoupper($customerNo).'%');
        }

        if (($queryParams['status'] ?? null) !== null && trim((string) $queryParams['status']) !== '') {
            $query->whereIn('topup_requests.status', $this->storedTopupStatusesForPresentation(trim((string) $queryParams['status'])));
        }

        $section = trim((string) ($queryParams['section'] ?? ''));
        if ($section === 'pending') {
            $query->whereIn('topup_requests.status', ['pending', 'processing']);
        } elseif ($section === 'history') {
            $query->whereNotIn('topup_requests.status', ['pending', 'processing']);
        }

        $sortDirection = $this->applyTopupSort($query, $queryParams);

        if (($queryParams['cursor'] ?? null) !== null && trim((string) $queryParams['cursor']) !== '') {
            $operator = $sortDirection === 'desc' ? '<' : '>';
            $query->where('topup_requests.id', $operator, trim((string) $queryParams['cursor']));
        }

        $query->limit($limit + 1);

        $rows = $query->get()->all();
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);

        return [
            'data' => array_map(fn (object $topup): array => $this->adminTopupSummaryResource($topup), $rows),
            'meta' => [
                'next_cursor' => $hasMore && $rows !== [] ? (string) end($rows)->id : null,
                'has_more' => $hasMore,
                'pending_count' => $this->pendingTopupCount($tenantId),
            ],
        ];
    }

    private function pendingTopupCount(string $tenantId): int
    {
        return TopupRequest::query()
            ->forTenant($tenantId)
            ->whereIn('status', ['pending', 'processing'])
            ->where(function ($query): void {
                $query->whereNull('payment_expires_at')
                    ->orWhere('payment_expires_at', '>', now())
                    ->orWhereNotNull('slip_storage_path')
                    ->orWhereNotNull('slip_url')
                    ->orWhereNotNull('slip_thumb_url');
            })
            ->count();
    }

    public function adminTopup(string $tenantId, string $topupId): ?array
    {
        $topup = TopupRequest::query()->forTenant($tenantId)->where('id', $topupId)->first();

        return $topup === null ? null : $this->adminTopupDetailResource($topup);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function approveAdminTopup(string $tenantId, AdminSessionContext $actor, string $topupId, array $payload, Request $request): array
    {
        return $this->adminTopupWrite($tenantId, $actor, $topupId, $payload, $request, 'admin.tenant.topups.approve', 'topup.approve', function (object $topup) use ($payload, $request, $actor): void {
            $amount = (int) $topup->amount;
            $bonus = $this->moneyAmount($payload['bonus_amount'] ?? null, (int) $topup->bonus_amount);
            $adminNote = $this->optionalAdminNote($payload);

            $ledger = $this->postLedger((string) $topup->tenant_id, (string) $topup->wallet_id, (string) $topup->customer_id, 'credit', $amount + $bonus, 'topup', (string) $topup->id, (string) $request->header('Idempotency-Key'), $actor->adminUser['id'], $payload);

            TopupRequest::query()->where('id', $topup->id)->update([
                'status' => 'succeeded',
                'bonus_amount' => $bonus,
                'reviewed_by_admin_id' => $actor->adminUser['id'],
                'reviewed_at' => now(),
                'admin_note' => $adminNote,
                'updated_at' => now(),
            ]);
            $this->markTopupPaymentReviewed($topup, 'succeeded');

            $this->insertOutboxEvent('wallet.updated.v1', (string) $topup->tenant_id, null, null, 'wallet', (string) $topup->wallet_id, (string) $request->header('Idempotency-Key'), $request->header('X-Request-Id'), [
                'tenant_id' => (string) $topup->tenant_id,
                'customer_id' => (string) $topup->customer_id,
                'wallet_id' => (string) $topup->wallet_id,
                'ledger_id' => $ledger['id'],
                'entry_type' => 'credit',
                'amount' => $amount + $bonus,
                'currency' => 'THB',
                'posted_balance' => $ledger['balance_after'],
            ]);
        }, 'topup.approved', 'approved');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function rejectAdminTopup(string $tenantId, AdminSessionContext $actor, string $topupId, array $payload, Request $request): array
    {
        return $this->adminTopupWrite($tenantId, $actor, $topupId, $payload, $request, 'admin.tenant.topups.reject', 'topup.reject', function (object $topup) use ($payload, $actor): void {
            TopupRequest::query()->where('id', $topup->id)->update([
                'status' => 'failed',
                'reviewed_by_admin_id' => $actor->adminUser['id'],
                'reviewed_at' => now(),
                'admin_note' => $this->optionalAdminNote($payload),
                'updated_at' => now(),
            ]);
            $this->markTopupPaymentReviewed($topup, 'failed');
        }, 'topup.rejected', 'rejected');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function cancelAdminTopup(string $tenantId, AdminSessionContext $actor, string $topupId, array $payload, Request $request): array
    {
        return $this->adminTopupWrite($tenantId, $actor, $topupId, $payload, $request, 'admin.tenant.topups.cancel', 'topup.cancel', function (object $topup) use ($payload, $actor): void {
            TopupRequest::query()->where('id', $topup->id)->update([
                'status' => 'cancelled',
                'reviewed_by_admin_id' => $actor->adminUser['id'],
                'reviewed_at' => now(),
                'admin_note' => $this->optionalAdminNote($payload),
                'updated_at' => now(),
            ]);
            $this->markTopupPaymentReviewed($topup, 'cancelled');
        }, 'topup.cancelled', 'cancelled');
    }

    /**
     * @param callable(object): void $mutator
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    private function adminTopupWrite(
        string $tenantId,
        AdminSessionContext $actor,
        string $topupId,
        array $payload,
        Request $request,
        string $routeKey,
        string $permissionCode,
        callable $mutator,
        string $auditAction,
        string $notificationStatus,
    ): array
    {
        $idempotencyKey = (string) $request->header('Idempotency-Key');

        return DB::transaction(function () use ($tenantId, $actor, $topupId, $payload, $request, $routeKey, $permissionCode, $mutator, $auditAction, $notificationStatus, $idempotencyKey): array {
            $replay = $this->idempotency->replayOrConflict($tenantId, 'tenant_admin', $actor->adminUser['id'], $routeKey.':'.$topupId, $idempotencyKey, $payload, $permissionCode, true);

            if (is_array($replay)) {
                return ['resource' => $replay['body'] ?? [], 'status' => $replay['status']];
            }

            if ($replay !== null) {
                return ['error' => $replay];
            }

            $topup = TopupRequest::query()->where('tenant_id', $tenantId)->where('id', $topupId)->lockForUpdate()->first();

            if ($topup === null) {
                return ['error' => 'not_found'];
            }

            if (in_array((string) $topup->status, ['succeeded', 'failed', 'cancelled', 'expired', 'reversed'], true)) {
                return ['error' => 'resource_conflict'];
            }

            $mutator($topup);
            $resource = $this->adminTopupDetailResource(TopupRequest::where('id', $topupId)->first());
            $this->idempotency->storeResponse($tenantId, 'tenant_admin', $actor->adminUser['id'], $routeKey.':'.$topupId, $idempotencyKey, $payload, 200, $resource, $permissionCode);
            $this->auditAdmin($actor, $request, $auditAction, 'topup_request', $topupId, $payload, $tenantId);
            $this->queueTopupUpdatedBroadcast($tenantId, $topupId, $notificationStatus);
            $this->lineNotifications->enqueue($tenantId, (string) ($resource['customer']['id'] ?? $resource['customer_id'] ?? $topup->customer_id), 'topup.status_updated', 'topup_request', $topupId, $this->lineTopupVariables($tenantId, $resource));
            $this->telegramNotifications->enqueue($tenantId, 'topup.status_updated', 'topup_request', $topupId, $this->telegramTopupVariables($tenantId, $resource, $actor->adminUser));

            return ['resource' => $resource, 'status' => 200];
        });
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{resource?: array<string, mixed>, status?: int, error?: string}
     */
    public function acceptWebhook(string $domain, string $provider, array $payload, Request $request): array
    {
        $callbackKey = $this->webhookCallbackKey($payload);
        $payloadHash = $this->idempotency->payloadHash($payload);

        return DB::transaction(function () use ($domain, $provider, $payload, $request, $callbackKey, $payloadHash): array {
            $payment = $this->paymentForWebhook($domain, $provider, $payload);
            $topup = $this->topupForWebhook($domain, $payment);
            if (
                $domain === 'topups'
                && $provider === DeepayKbankPaymentProvider::PROVIDER
                && $payment !== null
                && $topup !== null
            ) {
                // Match customer cancellation lock order so one terminal state wins cleanly.
                $topup = TopupRequest::query()->where('id', $topup->id)->lockForUpdate()->first();
                $payment = $topup === null
                    ? null
                    : Payment::query()->where('id', $payment->id)->lockForUpdate()->first();
            }
            if (! $this->webhookAuthenticator->verify($provider, $payment, $topup, $request)) {
                return ['error' => 'webhook_authentication_failed'];
            }
            $this->bindProviderReferenceFromAuthenticatedCallback($provider, $payment, $payload);

            $existing = WebhookCallback::query()
                ->where('domain', $domain)
                ->where('provider', $provider)
                ->where('callback_key', $callbackKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->payload_hash !== $payloadHash) {
                    return ['error' => 'resource_conflict'];
                }

                return ['resource' => [
                    'accepted' => true,
                    'duplicate' => true,
                    'correlation_id' => $request->header('X-Request-Id'),
                    'message' => 'Duplicate callback ignored.',
                ], 'status' => 202];
            }

            $callbackId = 'whc_'.Str::ulid()->toBase32();
            $response = [
                'accepted' => true,
                'duplicate' => false,
                'correlation_id' => $request->header('X-Request-Id'),
                'message' => 'Callback accepted.',
            ];

            WebhookCallback::query()->insert([
                'id' => $callbackId,
                'domain' => $domain,
                'provider' => $provider,
                'callback_key' => $callbackKey,
                'payload_hash' => $payloadHash,
                'status' => 'accepted',
                'payment_id' => $payment?->id,
                'topup_request_id' => $topup?->id,
                'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
                'response_json' => json_encode($response, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($this->webhookIsSuccessful($provider, $payload)) {
                if ($domain === 'payments' && $payment !== null && $payment->order_id !== null) {
                    $this->finalizeExternalPayment($payment, $request);
                }

                if ($domain === 'topups' && $topup !== null) {
                    $this->finalizeCreditTopup($topup, $request);
                }
            }

            return ['resource' => $response, 'status' => 202];
        });
    }

    public function processSoldSync(int $limit = 100): int
    {
        $events = SyncOutbox::query()
            ->where('event_type', 'stock.sold.v1')
            ->where('status', 'pending')
            ->where('available_at', '<=', now())
            ->orderBy('id')
            ->limit(max(1, min(500, $limit)))
            ->get()
            ->all();
        $processed = 0;

        foreach ($events as $event) {
            if ($this->processSoldEvent($event)) {
                $processed++;
            }
        }

        return $processed;
    }

    public function pruneExpiredTopupSlips(int $limit = 100): int
    {
        $rows = TopupRequest::query()
            ->whereNotNull('slip_expires_at')
            ->where('slip_expires_at', '<=', now())
            ->orderBy('slip_expires_at')
            ->limit(max(1, min(500, $limit)))
            ->get()
            ->all();
        $pruned = 0;

        foreach ($rows as $row) {
            $this->storage->delete(RuntimeStorageService::ROUTE_PAYMENT_SLIPS, [
                (string) $row->slip_storage_path,
                (string) $row->slip_thumb_storage_path,
            ]);

            TopupRequest::query()
                ->where('id', $row->id)
                ->update([
                    'slip_url' => null,
                    'slip_thumb_url' => null,
                    'slip_storage_path' => null,
                    'slip_thumb_storage_path' => null,
                    'slip_expires_at' => null,
                    'updated_at' => now(),
                ]);

            $pruned++;
        }

        return $pruned;
    }

    public function expireTopupPayments(int $limit = 100): int
    {
        $ids = TopupRequest::query()
            ->whereIn('channel', self::PROVIDER_TOPUP_CHANNELS)
            ->whereIn('status', ['pending', 'processing', 'expired'])
            ->where(function ($query): void {
                $query->whereNull('slip_storage_path')->orWhere('slip_storage_path', '');
            })
            ->where(function ($query): void {
                $query->whereNull('slip_url')->orWhere('slip_url', '');
            })
            ->where(function ($query): void {
                $query->whereNull('slip_thumb_url')->orWhere('slip_thumb_url', '');
            })
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', now())
            ->orderBy('payment_expires_at')
            ->limit(max(1, min(500, $limit)))
            ->pluck('id')
            ->all();
        $expired = 0;

        foreach ($ids as $id) {
            if ($this->expireTopupPayment((string) $id)) {
                $expired++;
            }
        }

        return $expired;
    }

    private function expireTopupPayment(string $topupId): bool
    {
        $initiation = DB::transaction(function () use ($topupId): array {
            $topup = TopupRequest::query()->where('id', $topupId)->lockForUpdate()->first();
            if ($topup === null
                || ! in_array((string) $topup->status, ['pending', 'processing', 'expired'], true)
                || $this->topupHasSlip($topup)
                || ! $this->topupPaymentExpired($topup)) {
                return ['skip' => true];
            }

            $payment = $topup->payment_id === null
                ? null
                : Payment::query()->where('id', $topup->payment_id)->lockForUpdate()->first();
            if ($payment === null || ! in_array((string) $payment->status, ['pending', 'processing'], true)) {
                return ['skip' => true];
            }

            $providerReference = trim((string) $payment->provider_reference);
            if ($providerReference === '') {
                TopupRequest::query()->where('id', $topup->id)->update([
                    'status' => 'expired',
                    'updated_at' => now(),
                ]);
                Payment::query()->where('id', $payment->id)->update([
                    'status' => 'cancelled',
                    'updated_at' => now(),
                ]);

                return ['expired' => true, 'tenant_id' => (string) $topup->tenant_id];
            }

            $activeCancel = PaymentProviderAttempt::query()
                ->where('payment_id', $payment->id)
                ->where('operation', 'cancel')
                ->where('status', 'initiated')
                ->exists();
            if ($activeCancel) {
                return ['skip' => true];
            }

            $attemptId = 'pat_'.Str::ulid()->toBase32();
            $now = now();
            PaymentProviderAttempt::query()->insert([
                'id' => $attemptId,
                'tenant_id' => $topup->tenant_id,
                'customer_id' => $topup->customer_id,
                'payment_id' => $payment->id,
                'topup_request_id' => $topup->id,
                'provider' => $payment->provider,
                'operation' => 'cancel',
                'channel' => $topup->channel,
                'status' => 'initiated',
                'request_id' => 'scheduler:topup-payment-expiry',
                'idempotency_key_hash' => hash('sha256', 'topup-expiry:'.$topup->id),
                'provider_reference1' => null,
                'provider_reference2' => null,
                'provider_reference3' => null,
                'provider_reference4' => null,
                'provider_transaction_reference' => $providerReference,
                'application_error_code' => null,
                'provider_http_status' => null,
                'provider_code' => null,
                'provider_message' => null,
                'response_classification' => null,
                'latency_ms' => null,
                'attempted_at' => $now,
                'completed_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'attempt_id' => $attemptId,
                'payment_id' => (string) $payment->id,
                'tenant_id' => (string) $topup->tenant_id,
            ];
        });

        if (($initiation['skip'] ?? false) === true) {
            return false;
        }
        if (($initiation['expired'] ?? false) === true) {
            $this->queueTopupUpdatedBroadcast((string) $initiation['tenant_id'], $topupId);

            return true;
        }

        $payment = Payment::query()->where('id', $initiation['payment_id'])->firstOrFail();
        $cancelResult = $this->cancelTopupProviderPayment((string) $initiation['tenant_id'], $payment);

        $didExpire = DB::transaction(function () use ($topupId, $cancelResult, $initiation): bool {
            $attempt = PaymentProviderAttempt::query()->where('id', $initiation['attempt_id'])->lockForUpdate()->firstOrFail();
            $topup = TopupRequest::query()->where('id', $topupId)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->where('id', $initiation['payment_id'])->lockForUpdate()->firstOrFail();
            $now = now();

            if ((string) $topup->status === 'succeeded' || (string) $payment->status === 'succeeded') {
                PaymentProviderAttempt::query()->where('id', $attempt->id)->update([
                    'status' => 'superseded',
                    'application_error_code' => 'payment_already_succeeded',
                    'response_classification' => 'superseded_by_payment_success',
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);

                return false;
            }

            if ($this->topupHasSlip($topup)) {
                PaymentProviderAttempt::query()->where('id', $attempt->id)->update([
                    'status' => 'superseded',
                    'application_error_code' => 'topup_slip_submitted',
                    'response_classification' => 'superseded_by_slip_review',
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);

                return false;
            }

            $classification = (string) ($cancelResult['classification'] ?? (($cancelResult['ok'] ?? false) ? 'succeeded' : 'provider_rejected'));
            $errorCode = ($cancelResult['ok'] ?? false) ? null : (string) ($cancelResult['error_code'] ?? 'payment_provider_cancel_failed');
            PaymentProviderAttempt::query()->where('id', $attempt->id)->update([
                'status' => $this->providerAttemptStatus($classification),
                'application_error_code' => $errorCode,
                'provider_http_status' => $cancelResult['http_status'] ?? null,
                'provider_code' => $this->safeProviderCode($cancelResult['provider_code'] ?? null),
                'provider_message' => $this->safeProviderMessage($cancelResult['message'] ?? null),
                'response_classification' => $classification,
                'latency_ms' => max(0, (int) ($cancelResult['latency_ms'] ?? 0)),
                'completed_at' => $now,
                'updated_at' => $now,
            ]);
            TopupRequest::query()->where('id', $topup->id)->update([
                'status' => 'expired',
                'updated_at' => $now,
            ]);
            if (($cancelResult['ok'] ?? false) === true) {
                Payment::query()->where('id', $payment->id)->update([
                    'status' => 'cancelled',
                    'updated_at' => $now,
                ]);
            }

            Log::log(($cancelResult['ok'] ?? false) ? 'info' : 'warning', 'topup_payment_expired', [
                'tenant_id' => (string) $topup->tenant_id,
                'topup_id' => (string) $topup->id,
                'payment_id' => (string) $payment->id,
                'provider_attempt_id' => (string) $attempt->id,
                'provider_cancelled' => ($cancelResult['ok'] ?? false) === true,
                'response_classification' => $classification,
                'application_error_code' => $errorCode,
            ]);

            return true;
        });

        if ($didExpire) {
            $this->queueTopupUpdatedBroadcast((string) $initiation['tenant_id'], $topupId);
        }

        return $didExpire;
    }

    private function processSoldEvent(object $event): bool
    {
        return DB::transaction(function () use ($event): bool {
            $payloadHash = $this->hashJsonValue($event->payload_json);
            $existingInbox = SyncInbox::query()->where('event_id', $event->event_id)->lockForUpdate()->first();
            $now = now();

            if ($existingInbox !== null && $existingInbox->status === 'processed') {
                SyncOutbox::query()->where('id', $event->id)->update([
                    'status' => 'processed',
                    'processed_at' => $now,
                    'updated_at' => $now,
                ]);

                return false;
            }

            if ($existingInbox === null) {
                SyncInbox::query()->insert([
                    'id' => 'inb_'.Str::ulid()->toBase32(),
                    'event_id' => (string) $event->event_id,
                    'event_type' => (string) $event->event_type,
                    'event_version' => (int) $event->event_version,
                    'consumer' => 'central_stock',
                    'tenant_id' => $event->tenant_id,
                    'partner_id' => $event->partner_id,
                    'game_id' => $event->game_id,
                    'idempotency_key' => $event->idempotency_key,
                    'payload_hash' => $payloadHash,
                    'status' => 'processing',
                    'processed_at' => null,
                    'last_error' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $payload = $this->decodeJsonObject($event->payload_json);
            $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];

            foreach ($items as $item) {
                if (! is_array($item) || ($item['stock_item_id'] ?? null) === null) {
                    continue;
                }

                StockItem::query()
                    ->where('id', (string) $item['stock_item_id'])
                    ->where('tenant_id', $event->tenant_id)
                    ->where('game_id', $event->game_id)
                    ->where('status', '!=', 'sold')
                    ->update([
                        'status' => 'sold',
                        'updated_at' => $now,
                    ]);
            }

            SyncInbox::query()->where('event_id', $event->event_id)->update([
                'status' => 'processed',
                'processed_at' => $now,
                'updated_at' => $now,
            ]);

            SyncOutbox::query()->where('id', $event->id)->update([
                'status' => 'processed',
                'processed_at' => $now,
                'updated_at' => $now,
            ]);

            return true;
        });
    }

    /**
     * @param array<int, object> $stockRows
     * @return array<string, mixed>
     */
    private function createPaidWalletOrder(array $tenant, CustomerSessionContext $customer, object $reservation, array $stockRows, array $pricing, int $totalAmount, string $idempotencyKey, Request $request, array $reservationIds): array
    {
        $walletId = $this->customerAuth->ensurePrimaryWallet((string) $tenant['tenant_id'], $customer->customerId());
        $wallet = Wallet::query()
            ->where('tenant_id', $tenant['tenant_id'])
            ->where('id', $walletId)
            ->lockForUpdate()
            ->first();

        if ($wallet === null || $wallet->status !== 'active') {
            return ['error' => 'resource_conflict'];
        }

        if ((int) $wallet->balance_amount < $totalAmount) {
            return ['error' => 'wallet_insufficient_balance'];
        }

        $now = now();
        $orderId = 'ord_'.Str::ulid()->toBase32();
        $order = $this->insertOrder($orderId, $tenant, $customer, $reservation, 'wallet', 'paid', 'paid', $totalAmount, $walletId, $idempotencyKey, $now);
        $tickets = $this->createSoldOrderItemsAndTickets((string) $tenant['tenant_id'], $customer, $orderId, $stockRows, $pricing, $now);
        $ledger = $this->postLedger((string) $tenant['tenant_id'], $walletId, $customer->customerId(), 'debit', $totalAmount, 'order', $orderId, $idempotencyKey);

        StockReservation::query()->whereIn('id', $reservationIds)->update([
            'status' => 'converted',
            'converted_at' => $now,
            'updated_at' => $now,
        ]);
        StockReservationItem::query()->whereIn('reservation_id', $reservationIds)->update([
            'status' => 'converted',
            'updated_at' => $now,
        ]);
        LocalStockItem::query()
            ->where('tenant_id', $tenant['tenant_id'])
            ->whereIn('id', array_map(fn (object $stock): string => (string) $stock->id, $stockRows))
            ->update([
                'status' => 'sold',
                'sold_at' => $now,
                'updated_at' => $now,
            ]);
        $this->virtualStock->convertReservedRowsToSold(
            stockRows: $stockRows,
            tenantId: (string) $tenant['tenant_id'],
            partnerId: (string) $tenant['partner_id'],
            gameId: (string) $reservation->game_id,
            customerId: $customer->customerId(),
        );

        $this->insertPaidOrderEvents($tenant, $customer, $orderId, (string) $reservation->game_id, $stockRows, $tickets, $totalAmount, $ledger, $idempotencyKey, $request);
        $this->calculateAffiliateCommissionForOrder($orderId, (string) $tenant['tenant_id']);

        return $this->orderResource(Order::where('id', $order->id)->first());
    }

    /**
     * @param array<int, object> $stockRows
     * @param array<int, string> $reservationIds
     * @return array<string, mixed>
     */
    private function createPaidAffiliateWalletOrder(array $tenant, CustomerSessionContext $customer, object $reservation, array $stockRows, array $pricing, int $totalAmount, string $idempotencyKey, Request $request, array $reservationIds): array
    {
        $tenantId = (string) $tenant['tenant_id'];
        $affiliate = AffiliateAccount::query()
            ->where('tenant_id', $tenantId)
            ->where('customer_id', $customer->customerId())
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();

        if ($affiliate === null || strtoupper((string) $affiliate->currency) !== 'THB') {
            return ['error' => 'affiliate_wallet_unavailable'];
        }

        if ($this->affiliateAvailableBalance($tenantId, (string) $affiliate->id) < $totalAmount) {
            return ['error' => 'affiliate_wallet_insufficient_balance'];
        }

        $now = now();
        $orderId = 'ord_'.Str::ulid()->toBase32();
        $order = $this->insertOrder($orderId, $tenant, $customer, $reservation, 'affiliate_wallet', 'paid', 'paid', $totalAmount, null, $idempotencyKey, $now);
        $payoutId = 'pyo_'.Str::ulid()->toBase32();
        AffiliatePayout::query()->insert([
            'id' => $payoutId,
            'tenant_id' => $tenantId,
            'affiliate_account_id' => $affiliate->id,
            'status' => 'paid',
            'payout_method' => 'order_payment',
            'amount' => $totalAmount,
            'currency' => 'THB',
            'bank_account_json' => null,
            'bank_account_encrypted' => null,
            'wallet_id' => null,
            'payout_ledger_id' => null,
            'payment_reference' => $orderId,
            'admin_note' => null,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $this->idempotency->payloadHash([
                'order_id' => $orderId,
                'affiliate_account_id' => (string) $affiliate->id,
                'amount' => $totalAmount,
            ]),
            'requested_by_admin_id' => null,
            'approved_by_admin_id' => null,
            'approved_at' => $now,
            'paid_by_admin_id' => null,
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $tickets = $this->createSoldOrderItemsAndTickets($tenantId, $customer, $orderId, $stockRows, $pricing, $now);

        StockReservation::query()->whereIn('id', $reservationIds)->update([
            'status' => 'converted',
            'converted_at' => $now,
            'updated_at' => $now,
        ]);
        StockReservationItem::query()->whereIn('reservation_id', $reservationIds)->update([
            'status' => 'converted',
            'updated_at' => $now,
        ]);
        LocalStockItem::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', array_map(fn (object $stock): string => (string) $stock->id, $stockRows))
            ->update([
                'status' => 'sold',
                'sold_at' => $now,
                'updated_at' => $now,
            ]);
        $this->virtualStock->convertReservedRowsToSold(
            stockRows: $stockRows,
            tenantId: $tenantId,
            partnerId: (string) $tenant['partner_id'],
            gameId: (string) $reservation->game_id,
            customerId: $customer->customerId(),
        );

        $this->insertPaidOrderEvents($tenant, $customer, $orderId, (string) $reservation->game_id, $stockRows, $tickets, $totalAmount, null, $idempotencyKey, $request);
        $this->calculateAffiliateCommissionForOrder($orderId, $tenantId);

        return $this->orderResource(Order::where('id', $order->id)->first()) + [
            'affiliate_wallet' => [
                'id' => (string) $affiliate->id,
                'debit_reference' => $payoutId,
                'balance' => $this->money(
                    $this->affiliateAvailableBalance($tenantId, (string) $affiliate->id),
                    'THB',
                ),
            ],
        ];
    }

    /**
     * @param array<int, object> $stockRows
     * @return array<string, mixed>
     */
    private function createPendingExternalOrder(array $tenant, CustomerSessionContext $customer, object $reservation, array $stockRows, array $pricing, int $totalAmount, string $idempotencyKey, Request $request, array $reservationIds, array $externalPayment): array
    {
        $now = now();
        $orderId = 'ord_'.Str::ulid()->toBase32();
        $reference = 'PAY-'.Str::upper(Str::random(10));
        $provider = trim((string) ($externalPayment['provider'] ?? ''));
        $callbackUrl = rtrim((string) config('app.url'), '/').'/api/v1/webhooks/payments/'.rawurlencode($provider);
        $redirectUrl = ExternalCheckoutPayment::redirectUrl($externalPayment, [
            'order_id' => $orderId,
            'reference' => $reference,
            'amount' => number_format($totalAmount / 100, 2, '.', ''),
            'amount_minor' => $totalAmount,
            'currency' => 'THB',
            'tenant_id' => (string) $tenant['tenant_id'],
            'customer_id' => $customer->customerId(),
            'callback_url' => $callbackUrl,
        ]);
        if ($provider === '' || $redirectUrl === '') {
            return ['error' => 'payment_provider_not_configured'];
        }

        $order = $this->insertOrder($orderId, $tenant, $customer, $reservation, 'external_payment', 'pending_payment', 'pending', $totalAmount, null, $idempotencyKey, $now);
        $this->createPendingOrderItems((string) $tenant['tenant_id'], $orderId, $stockRows, $pricing, $now);
        $paymentId = 'pay_'.Str::ulid()->toBase32();

        Payment::query()->insert([
            'id' => $paymentId,
            'tenant_id' => $tenant['tenant_id'],
            'customer_id' => $customer->customerId(),
            'order_id' => $orderId,
            'topup_request_id' => null,
            'provider' => $provider,
            'status' => 'pending',
            'amount' => $totalAmount,
            'currency' => 'THB',
            'reference' => $reference,
            'redirect_url' => $redirectUrl,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $this->idempotency->payloadHash(['order_id' => $orderId, 'reservation_ids' => $reservationIds]),
            'provider_event_id' => null,
            'provider_reference' => $reference,
            'provider_payload_json' => null,
            'paid_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Order::query()->where('id', $orderId)->update([
            'reference' => $reference,
            'updated_at' => $now,
        ]);

        $resource = $this->orderResource(Order::where('id', $order->id)->first());
        $resource['redirect_url'] = $redirectUrl;
        $this->queueCustomerOrderUpdatedBroadcast([
            'event_type' => 'order.updated',
            'tenant_id' => (string) $tenant['tenant_id'],
            'customer_id' => $customer->customerId(),
            'order_id' => $orderId,
            'game_id' => (string) $reservation->game_id,
            'status' => 'pending_payment',
            'payment_status' => 'pending',
            'ticket_ids' => [],
            'updated_at' => $now->toISOString(),
        ]);

        return $resource;
    }

    /**
     * @return array{provider: string, redirect_url_template: string, label: string}|null
     */
    private function externalCheckoutPaymentConfiguration(string $tenantId): ?array
    {
        $settings = TenantPaymentSetting::query()
            ->forTenant($tenantId)
            ->where('status', 'active')
            ->first();

        $configuration = ExternalCheckoutPayment::resolve(
            (bool) ($settings?->allow_external_payment ?? false),
            is_array($settings?->config_json) ? $settings->config_json : null,
        );
        if (
            $configuration === null
            || $this->tenantPaymentProviderConnection(
                $tenantId,
                (string) ($configuration['provider'] ?? ''),
            ) === null
        ) {
            return null;
        }

        return $configuration;
    }

    /**
     * @param array<string, mixed> $tenant
     */
    private function insertOrder(string $orderId, array $tenant, CustomerSessionContext $customer, object $reservation, string $paymentMethod, string $status, string $paymentStatus, int $totalAmount, ?string $walletId, string $idempotencyKey, Carbon $now): object
    {
        Order::query()->insert([
            'id' => $orderId,
            'tenant_id' => $tenant['tenant_id'],
            'customer_id' => $customer->customerId(),
            'reservation_id' => $reservation->id,
            'game_id' => $reservation->game_id,
            'wallet_id' => $walletId,
            'payment_method' => $paymentMethod,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'total_amount' => $totalAmount,
            'currency' => 'THB',
            'reference' => 'ORD-'.Str::upper(Str::random(10)),
            'admin_note' => null,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $this->idempotency->payloadHash(['reservation_id' => $reservation->id, 'payment_method' => $paymentMethod]),
            'paid_at' => $status === 'paid' ? $now : null,
            'cancelled_at' => null,
            'refunded_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return Order::where('id', $orderId)->first();
    }

    /**
     * @param array<int, object> $stockRows
     */
    private function createPendingOrderItems(string $tenantId, string $orderId, array $stockRows, array $pricing, Carbon $now): void
    {
        foreach ($stockRows as $stock) {
            $price = $pricing['items'][(string) $stock->id] ?? null;

            OrderItem::query()->insert([
                'id' => 'oit_'.Str::ulid()->toBase32(),
                'tenant_id' => $tenantId,
                'order_id' => $orderId,
                'local_stock_item_id' => $stock->id,
                'ticket_id' => null,
                'status' => 'reserved',
                'price_amount' => (int) ($price['amount'] ?? 0),
                'currency' => (string) ($price['currency'] ?? 'THB'),
                'sale_price_rule_snapshot_json' => json_encode($price['snapshot'] ?? [], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param array<int, object> $stockRows
     * @return array<int, array<string, mixed>>
     */
    private function createSoldOrderItemsAndTickets(string $tenantId, CustomerSessionContext $customer, string $orderId, array $stockRows, array $pricing, Carbon $now): array
    {
        $tickets = [];

        foreach ($stockRows as $stock) {
            $ticketId = 'tic_'.Str::ulid()->toBase32();
            $orderItemId = 'oit_'.Str::ulid()->toBase32();
            $image = $this->queuedSoldTicketImage($ticketId, $stock, $now);

            Ticket::query()->insert([
                'id' => $ticketId,
                'tenant_id' => $tenantId,
                'customer_id' => $customer->customerId(),
                'order_id' => $orderId,
                'local_stock_item_id' => $stock->id,
                'game_id' => $stock->game_id,
                'full_number' => $stock->full_number,
                'status' => 'active',
                'image_url' => $image['image_url'],
                'image_thumb_url' => $image['image_thumb_url'],
                'image_render_snapshot_json' => $image['snapshot'] === [] ? null : json_encode($image['snapshot'], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->dispatchSoldTicketImageGeneration($ticketId, $stock);

            $existingOrderItem = OrderItem::query()
                ->where('tenant_id', $tenantId)
                ->where('order_id', $orderId)
                ->where('local_stock_item_id', $stock->id)
                ->first();

            if ($existingOrderItem === null) {
                OrderItem::query()->insert([
                    'id' => $orderItemId,
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'local_stock_item_id' => $stock->id,
                    'ticket_id' => $ticketId,
                    'status' => 'sold',
                    'price_amount' => (int) ($pricing['items'][(string) $stock->id]['amount'] ?? 0),
                    'currency' => (string) ($pricing['items'][(string) $stock->id]['currency'] ?? 'THB'),
                    'sale_price_rule_snapshot_json' => json_encode($pricing['items'][(string) $stock->id]['snapshot'] ?? [], JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                OrderItem::query()->where('id', $existingOrderItem->id)->update([
                    'ticket_id' => $ticketId,
                    'status' => 'sold',
                    'updated_at' => $now,
                ]);
            }

            $tickets[] = ['id' => $ticketId, 'stock' => $stock];
        }

        return $tickets;
    }

    /**
     * @return array{image_url: ?string, image_thumb_url: ?string, snapshot: array<string, mixed>}
     */
    private function queuedSoldTicketImage(string $ticketId, object $stock, Carbon $now): array
    {
        $isVirtual = ($stock->virtual_stock_ref ?? null) !== null;

        return [
            'image_url' => PublicUrl::normalizeAssetUrl($stock->image_url ?? null),
            'image_thumb_url' => PublicUrl::normalizeAssetUrl($stock->image_thumb_url ?? null),
            'snapshot' => $isVirtual
                ? [
                    'ticket_id' => $ticketId,
                    'virtual_stock_ref' => (string) ($stock->virtual_stock_ref ?? ''),
                    'render_status' => 'queued',
                    'queued_at' => $now->toISOString(),
                ]
                : [],
        ];
    }

    private function dispatchSoldTicketImageGeneration(string $ticketId, object $stock): void
    {
        if (($stock->virtual_stock_ref ?? null) === null) {
            return;
        }

        DB::afterCommit(static function () use ($ticketId): void {
            GenerateSoldTicketImageJob::dispatch($ticketId);
        });
    }

    /**
     * @param array<string, mixed> $tenant
     * @param array<int, object> $stockRows
     * @param array<int, array<string, mixed>> $tickets
     * @param array<string, mixed> $ledger
     */
    private function insertPaidOrderEvents(array $tenant, CustomerSessionContext $customer, string $orderId, string $gameId, array $stockRows, array $tickets, int $totalAmount, ?array $ledger, string $idempotencyKey, Request $request): void
    {
        $ticketIds = array_map(fn (array $ticket): string => $ticket['id'], $tickets);
        $soldAt = now()->toISOString();

        $this->insertOutboxEvent('order.paid.v1', (string) $tenant['tenant_id'], (string) $tenant['partner_id'], $gameId, 'order', $orderId, $idempotencyKey, $request->header('X-Request-Id'), [
            'order_id' => $orderId,
            'tenant_id' => $tenant['tenant_id'],
            'customer_id' => $customer->customerId(),
            'game_id' => $gameId,
            'amount' => $totalAmount,
            'currency' => 'THB',
            'ticket_ids' => $ticketIds,
        ]);
        $this->lineNotifications->enqueue((string) $tenant['tenant_id'], $customer->customerId(), 'order.paid', 'order', $orderId, $this->lineOrderVariables((string) $tenant['tenant_id'], $orderId, count($ticketIds), $totalAmount));
        $this->telegramNotifications->enqueue((string) $tenant['tenant_id'], 'order.paid', 'order', $orderId, $this->telegramOrderVariables((string) $tenant['tenant_id'], $orderId, count($ticketIds), $totalAmount));

        $this->insertOutboxEvent('stock.sold.v1', (string) $tenant['tenant_id'], (string) $tenant['partner_id'], $gameId, 'order', $orderId, $idempotencyKey, $request->header('X-Request-Id'), [
            'order_id' => $orderId,
            'tenant_id' => $tenant['tenant_id'],
            'partner_id' => $tenant['partner_id'],
            'game_id' => $gameId,
            'items' => array_map(function (object $stock, int $index) use ($tickets, $soldAt): array {
                return [
                    'stock_item_id' => (string) $stock->stock_item_id,
                    'local_stock_item_id' => (string) $stock->id,
                    'ticket_id' => $tickets[$index]['id'],
                    'sold_at' => $soldAt,
                ];
            }, $stockRows, array_keys($stockRows)),
        ]);

        $this->insertOutboxEvent('stock.unavailable.v1', (string) $tenant['tenant_id'], (string) $tenant['partner_id'], $gameId, 'order', $orderId, $idempotencyKey, $request->header('X-Request-Id'), [
            'tenant_id' => $tenant['tenant_id'],
            'game_id' => $gameId,
            'local_stock_item_ids' => array_map(fn (object $stock): string => (string) $stock->id, $stockRows),
            'reason' => 'reserved_or_sold',
        ]);

        if ($ledger !== null) {
            $this->insertOutboxEvent('wallet.updated.v1', (string) $tenant['tenant_id'], (string) $tenant['partner_id'], null, 'wallet', $ledger['wallet_id'], $idempotencyKey, $request->header('X-Request-Id'), [
                'tenant_id' => $tenant['tenant_id'],
                'customer_id' => $customer->customerId(),
                'wallet_id' => $ledger['wallet_id'],
                'ledger_id' => $ledger['id'],
                'entry_type' => 'debit',
                'amount' => $totalAmount,
                'currency' => 'THB',
                'posted_balance' => $ledger['balance_after'],
            ]);
        }

        $this->queueCustomerOrderUpdatedBroadcast([
            'event_type' => 'order.updated',
            'tenant_id' => (string) $tenant['tenant_id'],
            'customer_id' => $customer->customerId(),
            'order_id' => $orderId,
            'game_id' => $gameId,
            'status' => 'paid',
            'payment_status' => 'paid',
            'ticket_ids' => $ticketIds,
            'updated_at' => $soldAt,
        ]);
        $this->queueCustomerTicketsUpdatedBroadcast([
            'event_type' => 'tickets.updated',
            'tenant_id' => (string) $tenant['tenant_id'],
            'customer_id' => $customer->customerId(),
            'order_id' => $orderId,
            'game_id' => $gameId,
            'ticket_ids' => $ticketIds,
            'updated_at' => $soldAt,
        ]);
    }

    /**
     * @return array<int, object>
     */
    private function checkoutReservationIds(array $payload): array
    {
        $ids = is_array($payload['reservation_ids'] ?? null) ? $payload['reservation_ids'] : [];

        if (array_values(array_filter($ids, fn (mixed $id): bool => trim((string) $id) !== '')) === []) {
            $ids = [$payload['reservation_id'] ?? null];
        }

        return array_values(array_unique(array_values(array_filter(
            array_map(fn (mixed $id): string => trim((string) $id), $ids),
            fn (string $id): bool => $id !== '',
        ))));
    }

    /**
     * @param string|array<int, string> $reservationIds
     * @return array<int, object>
     */
    private function lockedReservationStockRows(string|array $reservationIds, string $tenantId): array
    {
        $ids = is_array($reservationIds) ? array_values($reservationIds) : [$reservationIds];

        return StockReservationItem::query()
            ->join('local_stock_items', 'local_stock_items.id', '=', 'stock_reservation_items.local_stock_item_id')
            ->where('stock_reservation_items.tenant_id', $tenantId)
            ->whereIn('stock_reservation_items.reservation_id', $ids)
            ->where('stock_reservation_items.status', 'active')
            ->whereNotNull('local_stock_items.virtual_stock_ref')
            ->orderBy('stock_reservation_items.reservation_id')
            ->orderBy('local_stock_items.id')
            ->select(
                'local_stock_items.*',
                'stock_reservation_items.reservation_id as reservation_item_reservation_id',
                'stock_reservation_items.price_amount as reservation_price_amount',
                'stock_reservation_items.currency as reservation_currency',
                'stock_reservation_items.sale_price_rule_snapshot_json as reservation_sale_price_rule_snapshot_json',
            )
            ->lockForUpdate()
            ->get()
            ->all();
    }

    /**
     * @param array<int, string> $reservationIds
     * @return array<int, object>
     */
    private function reservationStockRowsForPricing(array $reservationIds, string $tenantId): array
    {
        $ids = array_values(array_filter($reservationIds, fn (string $id): bool => $id !== ''));

        if ($ids === []) {
            return [];
        }

        return StockReservationItem::query()
            ->join('local_stock_items', 'local_stock_items.id', '=', 'stock_reservation_items.local_stock_item_id')
            ->where('stock_reservation_items.tenant_id', $tenantId)
            ->whereIn('stock_reservation_items.reservation_id', $ids)
            ->where('stock_reservation_items.status', 'active')
            ->whereNotNull('local_stock_items.virtual_stock_ref')
            ->orderBy('stock_reservation_items.reservation_id')
            ->orderBy('local_stock_items.id')
            ->select(
                'local_stock_items.*',
                'stock_reservation_items.reservation_id as reservation_item_reservation_id',
                'stock_reservation_items.price_amount as reservation_price_amount',
                'stock_reservation_items.currency as reservation_currency',
                'stock_reservation_items.sale_price_rule_snapshot_json as reservation_sale_price_rule_snapshot_json',
            )
            ->get()
            ->all();
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array{id: string, wallet_id: string, balance_after: int}
     */
    public function postLedger(string $tenantId, string $walletId, string $customerId, string $entryType, int $amount, string $referenceType, string $referenceId, string $idempotencyKey, ?string $adminId = null, array $metadata = []): array
    {
        return $this->walletPosting->post(
            $tenantId,
            $walletId,
            $customerId,
            $entryType,
            $amount,
            $referenceType,
            $referenceId,
            $idempotencyKey,
            $adminId,
            $metadata,
        );
    }

    private function finalizeExternalPayment(object $payment, Request $request): void
    {
        $payment = Payment::query()->where('id', $payment->id)->lockForUpdate()->first();

        if ($payment === null || $payment->status === 'succeeded' || $payment->order_id === null) {
            return;
        }

        $order = Order::query()->where('id', $payment->order_id)->lockForUpdate()->first();

        if ($order === null || $order->status === 'paid') {
            return;
        }

        $tenant = PartnerTenant::where('id', $order->tenant_id)->first();
        $reservation = StockReservation::query()->where('id', $order->reservation_id)->lockForUpdate()->first();
        $stockRows = $this->lockedReservationStockRows((string) $order->reservation_id, (string) $order->tenant_id);
        $customer = new CustomerSessionContext(
            session: ['tenant_id' => (string) $order->tenant_id, 'customer_id' => (string) $order->customer_id],
            customer: ['id' => (string) $order->customer_id, 'tenant_id' => (string) $order->tenant_id],
        );

        $pricing = $this->salePrices->allocatePricesForStockRows((string) $order->tenant_id, $stockRows);
        $tickets = $this->createSoldOrderItemsAndTickets((string) $order->tenant_id, $customer, (string) $order->id, $stockRows, $pricing, now());
        Order::query()->where('id', $order->id)->update([
            'status' => 'paid',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'updated_at' => now(),
        ]);
        Payment::query()->where('id', $payment->id)->update([
            'status' => 'succeeded',
            'paid_at' => now(),
            'updated_at' => now(),
        ]);
        StockReservation::query()->where('id', $reservation->id)->update([
            'status' => 'converted',
            'converted_at' => now(),
            'updated_at' => now(),
        ]);
        StockReservationItem::query()->where('reservation_id', $reservation->id)->update(['status' => 'converted', 'updated_at' => now()]);
        LocalStockItem::query()->whereIn('id', array_map(fn (object $stock): string => (string) $stock->id, $stockRows))->update(['status' => 'sold', 'sold_at' => now(), 'updated_at' => now()]);
        $this->virtualStock->convertReservedRowsToSold(
            stockRows: $stockRows,
            tenantId: (string) $order->tenant_id,
            partnerId: (string) $tenant->partner_id,
            gameId: (string) $order->game_id,
            customerId: (string) $order->customer_id,
        );

        $this->insertPaidOrderEvents(
            ['tenant_id' => (string) $order->tenant_id, 'partner_id' => (string) $tenant->partner_id],
            $customer,
            (string) $order->id,
            (string) $order->game_id,
            $stockRows,
            $tickets,
            (int) $order->total_amount,
            null,
            (string) $payment->reference,
            $request,
        );
        $this->calculateAffiliateCommissionForOrder((string) $order->id, (string) $order->tenant_id);
    }

    private function calculateAffiliateCommissionForOrder(string $orderId, string $tenantId): void
    {
        try {
            $this->growth->bindAffiliateAttributionToPaidOrder($orderId, $tenantId);
            $this->growth->calculateCommissions($orderId, $tenantId, 1);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function finalizeCreditTopup(object $topup, Request $request): void
    {
        $topup = TopupRequest::query()->where('id', $topup->id)->lockForUpdate()->first();

        if ($topup === null || ! in_array((string) $topup->status, ['pending', 'processing', 'expired'], true)) {
            return;
        }

        $payment = $topup->payment_id === null
            ? null
            : Payment::query()->where('id', $topup->payment_id)->lockForUpdate()->first();

        if ($payment !== null && ! in_array((string) $payment->status, ['pending', 'processing'], true)) {
            return;
        }

        $ledger = $this->postLedger((string) $topup->tenant_id, (string) $topup->wallet_id, (string) $topup->customer_id, 'credit', (int) $topup->amount, 'topup_webhook', (string) $topup->id, 'webhook-'.$topup->id);
        TopupRequest::query()->where('id', $topup->id)->update(['status' => 'succeeded', 'reviewed_at' => now(), 'updated_at' => now()]);
        if ($payment !== null) {
            Payment::query()->where('id', $payment->id)->update(['status' => 'succeeded', 'paid_at' => now(), 'updated_at' => now()]);
        }
        $this->syncTopupIdempotencyAfterWebhook((string) $topup->id);
        $this->insertOutboxEvent('wallet.updated.v1', (string) $topup->tenant_id, null, null, 'wallet', (string) $topup->wallet_id, 'webhook-'.$topup->id, $request->header('X-Request-Id'), [
            'tenant_id' => (string) $topup->tenant_id,
            'customer_id' => (string) $topup->customer_id,
            'wallet_id' => (string) $topup->wallet_id,
            'ledger_id' => $ledger['id'],
            'entry_type' => 'credit',
            'amount' => (int) $topup->amount,
            'currency' => 'THB',
            'posted_balance' => $ledger['balance_after'],
        ]);
        $this->queueTopupUpdatedBroadcast((string) $topup->tenant_id, (string) $topup->id);
    }

    private function syncTopupIdempotencyAfterWebhook(string $topupId): void
    {
        $topup = TopupRequest::query()->where('id', $topupId)->first();
        if ($topup === null || trim((string) $topup->idempotency_key) === '') {
            return;
        }

        $routeKey = (string) $topup->channel === 'credit_card'
            ? 'customer.topups.credit'
            : 'customer.topups.create';
        $resource = $this->topupResource($topup);

        DB::table('idempotency_keys')
            ->where('tenant_id', $topup->tenant_id)
            ->where('actor_type', 'customer')
            ->where('actor_id', $topup->customer_id)
            ->where('route_key', $routeKey)
            ->where('idempotency_key', $topup->idempotency_key)
            ->update([
                'response_status' => 201,
                'response_body_json' => json_encode($resource, JSON_THROW_ON_ERROR),
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function paymentForWebhook(string $domain, string $provider, array $payload): ?object
    {
        if (! in_array($domain, ['payments', 'topups'], true)) {
            return null;
        }

        $providerReference = trim((string) ($payload['partnerTxnUid'] ?? data_get($payload, 'payload.partnerTxnUid', '')));
        if ($providerReference !== '') {
            $payment = Payment::where('provider', $provider)
                ->where('provider_reference', $providerReference)
                ->first();

            if ($payment !== null) {
                return $payment;
            }
        }

        $reference = trim((string) ($payload['reference'] ?? $payload['reference1'] ?? data_get($payload, 'payload.reference', '')));

        if ($reference === '') {
            return null;
        }

        $attempt = PaymentProviderAttempt::query()
            ->where('provider', $provider)
            ->where('provider_reference1', $reference)
            ->whereIn('operation', ['bill', 'billCredit'])
            ->first();

        if ($attempt !== null && $attempt->payment_id !== null) {
            $payment = Payment::query()->where('id', $attempt->payment_id)->first();

            if ($payment !== null) {
                return $payment;
            }
        }

        // Keep callbacks for bills created before short DeePay references were introduced working.
        return Payment::where('provider', $provider)->where('reference', $reference)->first();
    }

    private function bindProviderReferenceFromAuthenticatedCallback(string $provider, ?object $payment, array $payload): void
    {
        if (
            $provider !== DeepayKbankPaymentProvider::PROVIDER
            || $payment === null
            || trim((string) $payment->provider_reference) !== ''
        ) {
            return;
        }

        $providerReference = trim((string) ($payload['partnerTxnUid'] ?? data_get($payload, 'payload.partnerTxnUid', '')));
        if ($providerReference === '') {
            return;
        }

        $now = now();
        Payment::query()
            ->where('id', $payment->id)
            ->whereNull('provider_reference')
            ->update([
                'provider_reference' => $providerReference,
                'updated_at' => $now,
            ]);
        $attempt = PaymentProviderAttempt::query()
            ->where('payment_id', $payment->id)
            ->where('provider', DeepayKbankPaymentProvider::PROVIDER)
            ->whereIn('operation', ['bill', 'billCredit'])
            ->where('provider_reference1', trim((string) ($payload['reference1'] ?? data_get($payload, 'payload.reference1', ''))))
            ->whereIn('status', ['initiated', 'invalid_response', 'transport_failed', 'outcome_unknown'])
            ->latest('attempted_at')
            ->lockForUpdate()
            ->first();
        if ($attempt === null) {
            return;
        }

        PaymentProviderAttempt::query()
            ->where('id', $attempt->id)
            ->update([
                'status' => 'succeeded',
                'provider_transaction_reference' => $providerReference,
                'application_error_code' => null,
                'response_classification' => 'succeeded_authenticated_callback',
                'completed_at' => $now,
                'updated_at' => $now,
            ]);
    }

    private function topupForWebhook(string $domain, ?object $payment): ?object
    {
        if ($domain !== 'topups' || $payment === null || $payment->topup_request_id === null) {
            return null;
        }

        return TopupRequest::query()
            ->where('tenant_id', $payment->tenant_id)
            ->where('id', $payment->topup_request_id)
            ->first();
    }

    private function webhookCallbackKey(array $payload): string
    {
        foreach (['partnerTxnUid', 'id', 'reference', 'reference1', 'event'] as $field) {
            if (($payload[$field] ?? null) !== null && trim((string) $payload[$field]) !== '') {
                return trim((string) $payload[$field]);
            }
        }

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function webhookIsSuccessful(string $provider, array $payload): bool
    {
        $status = strtolower(trim((string) (
            $payload['status']
            ?? $payload['event']
            ?? $payload['txnStatus']
            ?? data_get($payload, 'payload.status')
            ?? data_get($payload, 'payload.txnStatus')
            ?? ''
        )));
        if ($provider === DeepayKbankPaymentProvider::PROVIDER) {
            $statusCode = strtoupper(trim((string) (
                $payload['statusCode']
                ?? data_get($payload, 'payload.statusCode')
                ?? ''
            )));

            if (
                $status === ''
                && $statusCode === ''
                && trim((string) ($payload['partnerTxnUid'] ?? data_get($payload, 'payload.partnerTxnUid', ''))) !== ''
                && strtolower(trim((string) ($payload['reference2'] ?? data_get($payload, 'payload.reference2', '')))) === 'wallet'
            ) {
                return true;
            }

            return in_array($status, ['success', 'succeeded', 'paid', 'payment.succeeded', 'topup.succeeded'], true)
                || $statusCode === '00';
        }

        return in_array($status, ['success', 'succeeded', 'paid', 'payment.succeeded', 'topup.succeeded'], true);
    }

    private function insertOutboxEvent(string $eventType, string $tenantId, ?string $partnerId, ?string $gameId, string $aggregateType, string $aggregateId, ?string $idempotencyKey, ?string $correlationId, array $payload): void
    {
        $eventId = 'evt_'.Str::ulid()->toBase32();
        $now = now();

        SyncOutbox::query()->insert([
            'id' => $eventId,
            'event_id' => $eventId,
            'event_type' => $eventType,
            'event_version' => 1,
            'producer' => 'partner_store',
            'tenant_id' => $tenantId,
            'partner_id' => $partnerId,
            'game_id' => $gameId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'idempotency_key' => $idempotencyKey,
            'correlation_id' => $correlationId,
            'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => 'pending',
            'attempt_count' => 0,
            'available_at' => $now,
            'processed_at' => null,
            'last_error' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function reservationResource(object $reservation, ?array $cartPricing = null): array
    {
        $items = StockReservationItem::query()
            ->join('local_stock_items', 'local_stock_items.id', '=', 'stock_reservation_items.local_stock_item_id')
            ->where('stock_reservation_items.reservation_id', $reservation->id)
            ->whereNotNull('local_stock_items.virtual_stock_ref')
            ->orderBy('local_stock_items.id')
            ->select(
                'local_stock_items.*',
                'stock_reservation_items.price_amount as reservation_price_amount',
                'stock_reservation_items.currency as reservation_currency',
                'stock_reservation_items.sale_price_rule_snapshot_json as reservation_sale_price_rule_snapshot_json',
            )
            ->get()
            ->all();

        $pricing = $cartPricing ?? $this->salePrices->pricesForReservationStockRows((string) $reservation->tenant_id, $items);
        $reservationTotal = array_sum(array_map(
            fn (object $stock): int => (int) ($pricing['items'][(string) $stock->id]['amount'] ?? 0),
            $items,
        ));

        return [
            'id' => (string) $reservation->id,
            'game_id' => (string) $reservation->game_id,
            'status' => (string) $reservation->status,
            'expires_at' => $this->dateTimeIso($reservation->expires_at),
            'expires_in_seconds' => $this->remainingSeconds($reservation->expires_at),
            'server_time' => now()->toISOString(),
            'items' => array_map(fn (object $stock): array => $this->localStockResource($stock, $pricing['items'][(string) $stock->id] ?? null), $items),
            'total' => $this->money((int) $reservationTotal, (string) $pricing['currency']),
        ];
    }

    private function dateTimeIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse((string) $value)->toISOString();
    }

    private function remainingSeconds(mixed $expiresAt): int
    {
        if ($expiresAt === null || $expiresAt === '') {
            return 0;
        }

        return max(0, Carbon::parse((string) $expiresAt)->getTimestamp() - now()->getTimestamp());
    }

    private function orderResource(object $order): array
    {
        $tickets = Ticket::query()->where('order_id', $order->id)->with('game')->orderBy('id')->get()->all();
        $wallet = $order->wallet_id === null ? null : Wallet::where('id', $order->wallet_id)->first();
        $payment = Payment::where('order_id', $order->id)->first();

        return [
            'id' => (string) $order->id,
            'status' => (string) $order->status,
            'payment_status' => (string) $order->payment_status,
            'payment_method' => (string) $order->payment_method,
            'total' => $this->money((int) $order->total_amount, (string) $order->currency),
            'redirect_url' => $payment?->redirect_url,
            'ticket_count' => count($tickets),
            'tickets' => array_map(fn (object $ticket): array => $this->ticketResource($ticket), $tickets),
            'game' => $this->orderGameResource($order),
            'paid_at' => $order->paid_at,
            'reference' => $order->reference,
            'wallet' => $wallet === null ? null : $this->walletResource($wallet),
            'payment' => $payment === null ? null : [
                'id' => (string) $payment->id,
                'provider' => (string) $payment->provider,
                'status' => (string) $payment->status,
                'reference' => $payment->reference,
                'provider_reference' => $payment->provider_reference,
                'paid_at' => $payment->paid_at,
            ],
            'store' => null,
            'created_at' => $order->created_at,
            'updated_at' => $order->updated_at,
        ];
    }

    private function orderGameResource(object $order): ?array
    {
        $game = DB::table('games')->where('id', $order->game_id)->first([
            'id',
            'code',
            'name',
            'sale_start_at',
            'draw_at',
            'close_at',
            'status',
        ]);

        if ($game === null) {
            return null;
        }

        return [
            'id' => (string) $game->id,
            'code' => (string) $game->code,
            'name' => (string) $game->name,
            'sale_start_at' => $game->sale_start_at,
            'draw_at' => $game->draw_at,
            'close_at' => $game->close_at,
            'status' => (string) $game->status,
        ];
    }

    private function adminOrderSummaryResource(object $order): array
    {
        $customer = Customer::where('id', $order->customer_id)->first();

        return [
            'id' => (string) $order->id,
            'tenant_id' => (string) $order->tenant_id,
            'reference' => $order->reference,
            'status' => (string) $order->status,
            'payment_status' => (string) $order->payment_status,
            'total' => $this->money((int) $order->total_amount, (string) $order->currency),
            'ticket_count' => Ticket::where('order_id', $order->id)->count(),
            'customer' => $customer === null ? null : $this->customerProfile($customer),
            'store' => null,
            'game_id' => $order->game_id,
            'created_at' => $order->created_at,
            'paid_at' => $order->paid_at,
        ];
    }

    private function adminOrderDetailResource(object $order): array
    {
        $refund = Schema::hasTable('order_refunds')
            ? DB::table('order_refunds')->where('tenant_id', $order->tenant_id)->where('order_id', $order->id)->first()
            : null;

        return $this->adminOrderSummaryResource($order) + [
            'tickets' => array_map(fn (object $ticket): array => $this->ticketResource($ticket), Ticket::query()->where('order_id', $order->id)->orderBy('id')->get()->all()),
            'wallet' => $order->wallet_id === null ? null : $this->walletResource(Wallet::where('id', $order->wallet_id)->first()),
            'payment' => (array) (Payment::where('order_id', $order->id)->first() ?? []),
            'refund' => $refund === null ? null : [
                'id' => (string) $refund->id,
                'method' => (string) $refund->method,
                'amount' => $this->money((int) $refund->amount, (string) $refund->currency),
                'external_reference' => $refund->external_reference,
                'wallet_ledger_id' => $refund->wallet_ledger_id,
                'reason' => (string) $refund->reason,
                'processed_by_admin_id' => $refund->processed_by_admin_id,
                'created_at' => $refund->created_at,
            ],
            'admin_note' => $order->admin_note,
            'audit' => [],
        ];
    }

    private function topupResource(object $topup): array
    {
        $payment = $topup->payment_id === null ? null : Payment::where('id', $topup->payment_id)->first();
        $paymentActive = ! $this->topupPaymentExpired($topup)
            && in_array((string) $topup->status, ['pending', 'processing'], true)
            && $payment !== null
            && in_array((string) $payment->status, ['pending', 'processing'], true);
        $qrCode = $payment === null
            ? null
            : ($paymentActive ? $this->topupPaymentQrCode($payment) : null);

        return [
            'id' => (string) $topup->id,
            'reference' => (string) $topup->reference,
            'amount' => $this->money((int) $topup->amount, (string) $topup->currency),
            'bonus_amount' => $this->money((int) $topup->bonus_amount, (string) $topup->currency),
            'status' => $this->topupPresentationStatus($topup),
            'provider' => (string) $topup->provider,
            'channel' => (string) $topup->channel,
            'transfer_at' => $topup->transfer_at,
            'payment_expires_at' => $this->dateTimeIso($topup->payment_expires_at ?? null),
            'payment_expires_in_seconds' => $paymentActive
                ? $this->remainingSeconds($topup->payment_expires_at ?? null)
                : 0,
            'server_time' => now()->toISOString(),
            'created_at' => $topup->created_at,
            'slip' => $this->topupSlipResource($topup),
            'slip_url' => PublicUrl::normalizeAssetUrl($topup->slip_url ?? null),
            'slip_thumb_url' => PublicUrl::normalizeAssetUrl($topup->slip_thumb_url ?? null),
            'payment' => [
                'qr_code' => in_array((string) $topup->channel, ['qr', 'credit_card'], true) ? $qrCode : null,
                'redirect_url' => $paymentActive ? $payment?->redirect_url : null,
                'message' => null,
            ],
        ];
    }

    private function adminTopupSummaryResource(object $topup): array
    {
        $customer = Customer::where('id', $topup->customer_id)->first();

        return $this->topupResource($topup) + [
            'tenant_id' => (string) $topup->tenant_id,
            'reference' => $topup->reference,
            'channel' => (string) $topup->channel,
            'customer' => $customer === null ? null : $this->customerProfile($customer),
            'reviewed_at' => $topup->reviewed_at,
            'reviewed_by_admin_id' => $topup->reviewed_by_admin_id,
        ];
    }

    private function adminTopupDetailResource(object $topup): array
    {
        $attempt = PaymentProviderAttempt::query()
            ->where('tenant_id', $topup->tenant_id)
            ->where('topup_request_id', $topup->id)
            ->latest('attempted_at')
            ->first();

        return $this->adminTopupSummaryResource($topup) + [
            'wallet' => $this->walletResource(Wallet::where('id', $topup->wallet_id)->first()),
            'slip_url' => PublicUrl::normalizeAssetUrl($topup->slip_url ?? null),
            'slip_thumb_url' => PublicUrl::normalizeAssetUrl($topup->slip_thumb_url ?? null),
            'slip_expires_at' => $topup->slip_expires_at,
            'provider_payload' => $this->safeTopupProviderPayload($topup->provider_payload_json),
            'provider_attempt' => $this->providerAttemptResource($attempt),
            'admin_note' => $topup->admin_note,
            'audit' => [],
        ];
    }

    private function safeTopupProviderPayload(mixed $payload): ?array
    {
        $payload = $this->decodeJsonObject($payload);
        if ($payload === null) {
            return null;
        }

        return array_filter([
            'provider' => isset($payload['provider']) ? (string) $payload['provider'] : null,
            'request' => is_array($payload['request'] ?? null) ? [
                'reference1' => $payload['request']['reference1'] ?? null,
                'reference2' => $payload['request']['reference2'] ?? null,
                'reference3' => $payload['request']['reference3'] ?? null,
                'reference4' => $payload['request']['reference4'] ?? null,
            ] : null,
            'provider_reference' => isset($payload['provider_reference']) ? (string) $payload['provider_reference'] : null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    private function providerAttemptResource(?object $attempt): ?array
    {
        if ($attempt === null) {
            return null;
        }

        return [
            'id' => (string) $attempt->id,
            'request_id' => $attempt->request_id,
            'provider' => (string) $attempt->provider,
            'operation' => (string) $attempt->operation,
            'channel' => $attempt->channel,
            'status' => (string) $attempt->status,
            'application_error_code' => $attempt->application_error_code,
            'provider_http_status' => $attempt->provider_http_status,
            'provider_code' => $attempt->provider_code,
            'provider_message' => $attempt->provider_message,
            'response_classification' => $attempt->response_classification,
            'latency_ms' => $attempt->latency_ms,
            'attempted_at' => $attempt->attempted_at,
            'completed_at' => $attempt->completed_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tenantTopupBank(string $tenantId): array
    {
        $settings = TenantPaymentSetting::query()->forTenant($tenantId)->first();
        $config = is_array($settings?->config_json) ? $settings->config_json : [];
        $bankConfig = is_array($config['bank_transfer'] ?? null) ? $config['bank_transfer'] : $config;
        $bankCode = trim((string) ($bankConfig['bank_code'] ?? ''));
        $bankName = trim((string) ($bankConfig['bank_name'] ?? ''));
        $catalogBank = ThaiBankCatalog::findByCodeOrName($bankCode !== '' ? $bankCode : $bankName);
        $name = $catalogBank['name'] ?? ($bankName !== '' ? $bankName : 'ธนาคารกสิกรไทย');
        $code = $catalogBank['code'] ?? ($bankCode !== '' ? $bankCode : 'kbank');
        $icon = (string) ($bankConfig['bank_icon'] ?? ($catalogBank['icon'] ?? 'bi-bank'));
        $accountName = (string) ($bankConfig['account_name'] ?? 'Tenant Wallet');
        $accountNumber = (string) ($bankConfig['account_number'] ?? '000-000-0000');

        return [
            'bank_code' => $code,
            'bank_name' => $name,
            'bank_icon' => $icon,
            'account_name' => $accountName,
            'account_number' => $accountNumber,
            'bank_deposit_name' => $accountName,
            'bank_deposit_number' => $accountNumber,
            'bank' => [
                'code' => $code,
                'name' => $name,
                'icon' => $icon,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function topupSlipResource(object $topup): ?array
    {
        $url = PublicUrl::normalizeAssetUrl($topup->slip_url ?? null);

        if ($url === null) {
            return null;
        }

        return [
            'url' => $url,
            'full_url' => $url,
            'thumb_url' => PublicUrl::normalizeAssetUrl($topup->slip_thumb_url ?? null) ?? $url,
            'expires_at' => $topup->slip_expires_at,
        ];
    }

    /**
     * @return array{bytes: string, thumb_bytes: string, checksum: string, source_name: string, source_type: string}|array{error: string}|null
     */
    private function topupSlipUpload(?UploadedFile $file): ?array
    {
        if (! $file instanceof UploadedFile) {
            return null;
        }

        if (! $file->isValid()) {
            return ['error' => 'validation_failed'];
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        if (! in_array($mime, ['image/webp', 'image/png', 'image/jpeg'], true)) {
            return ['error' => 'validation_failed'];
        }

        if ((int) $file->getSize() > 5 * 1024 * 1024) {
            return ['error' => 'validation_failed'];
        }

        $sourceBytes = file_get_contents($file->getRealPath()) ?: '';
        $fullBytes = $this->topupSlipWebpBytes($sourceBytes, null, 82)
            ?? ($mime === 'image/webp' ? $sourceBytes : null);
        $thumbBytes = $this->topupSlipWebpBytes($sourceBytes, 360, 72)
            ?? $fullBytes;

        if ($fullBytes === null || $fullBytes === '') {
            return ['error' => 'validation_failed'];
        }

        return [
            'bytes' => $fullBytes,
            'thumb_bytes' => $thumbBytes,
            'checksum' => hash('sha256', $sourceBytes),
            'source_name' => (string) $file->getClientOriginalName(),
            'source_type' => $mime,
        ];
    }

    /**
     * @param array{bytes: string, thumb_bytes: string, checksum: string, source_name: string, source_type: string} $slip
     * @return array{url: string, thumb_url: string, storage_path: string, thumb_storage_path: string, expires_at: Carbon}
     */
    private function storeTopupSlipAsset(string $tenantId, string $topupId, array $slip): array
    {
        $token = Str::lower(Str::ulid()->toBase32());
        $basePath = 'tenants/'.$tenantId.'/topup-slips';
        $storagePath = $basePath.'/'.$topupId.'-'.$token.'.webp';
        $thumbStoragePath = $basePath.'/'.$topupId.'-'.$token.'-thumb.webp';

        $storagePath = $this->storage->put(
            RuntimeStorageService::ROUTE_PAYMENT_SLIPS,
            $storagePath,
            $slip['bytes'],
            ['ContentType' => 'image/webp'],
        );
        $thumbStoragePath = $this->storage->put(
            RuntimeStorageService::ROUTE_PAYMENT_SLIPS,
            $thumbStoragePath,
            $slip['thumb_bytes'],
            ['ContentType' => 'image/webp'],
        );

        return [
            'url' => $this->storage->publicUrl(RuntimeStorageService::ROUTE_PAYMENT_SLIPS, $storagePath),
            'thumb_url' => $this->storage->publicUrl(RuntimeStorageService::ROUTE_PAYMENT_SLIPS, $thumbStoragePath),
            'storage_path' => $storagePath,
            'thumb_storage_path' => $thumbStoragePath,
            'expires_at' => now()->addDays(30),
        ];
    }

    private function topupSlipWebpBytes(string $sourceBytes, ?int $maxWidth, int $quality): ?string
    {
        if (! extension_loaded('gd') || ! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return null;
        }

        $source = @imagecreatefromstring($sourceBytes);

        if ($source === false) {
            return null;
        }

        $target = $source;

        try {
            imagepalettetotruecolor($source);
            imagealphablending($source, true);
            imagesavealpha($source, true);

            $width = imagesx($source);
            $height = imagesy($source);

            if ($maxWidth !== null && $width > $maxWidth) {
                $targetHeight = max(1, (int) round($height * ($maxWidth / $width)));
                $target = imagecreatetruecolor($maxWidth, $targetHeight);
                imagealphablending($target, true);
                imagesavealpha($target, true);
                imagecopyresampled($target, $source, 0, 0, 0, 0, $maxWidth, $targetHeight, $width, $height);
            }

            ob_start();
            $ok = imagewebp($target, null, $quality);
            $bytes = ob_get_clean();

            return $ok && is_string($bytes) && $bytes !== '' ? $bytes : null;
        } finally {
            if ($target !== $source) {
                imagedestroy($target);
            }

            imagedestroy($source);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function affiliateWalletForCustomer(string $tenantId, string $customerId): ?array
    {
        $affiliate = AffiliateAccount::query()
            ->where('tenant_id', $tenantId)
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->first();

        if ($affiliate === null) {
            return null;
        }

        return [
            'id' => (string) $affiliate->id,
            'affiliate_account_id' => (string) $affiliate->id,
            'name' => 'กระเป๋าเงินตัวแทนจำหน่าย',
            'type' => 'affiliate',
            'status' => 'active',
            'is_primary' => false,
            'balance' => $this->money(
                $this->affiliateAvailableBalance($tenantId, (string) $affiliate->id),
                (string) $affiliate->currency,
            ),
        ];
    }

    private function affiliateAvailableBalance(string $tenantId, string $affiliateId): int
    {
        $approvedCommission = (int) CommissionTransaction::query()
            ->where('tenant_id', $tenantId)
            ->where('affiliate_account_id', $affiliateId)
            ->where(function ($query): void {
                $query->where('status', 'approved')->orWhere('transaction_type', 'reversal');
            })
            ->sum('amount');
        $reservedOrPaid = (int) AffiliatePayout::query()
            ->where('tenant_id', $tenantId)
            ->where('affiliate_account_id', $affiliateId)
            ->whereIn('status', ['pending', 'approved', 'paid'])
            ->sum('amount');

        return max(0, $approvedCommission - $reservedOrPaid);
    }

    private function walletResource(?object $wallet): ?array
    {
        if ($wallet === null) {
            return null;
        }

        return [
            'id' => (string) $wallet->id,
            'name' => (string) $wallet->name,
            'type' => (string) $wallet->type,
            'balance' => $this->money((int) $wallet->balance_amount, (string) $wallet->currency),
        ];
    }

    private function adminWalletResource(object $wallet): array
    {
        $customer = $wallet->relationLoaded('customer')
            ? $wallet->customer
            : Customer::query()->forTenant((string) $wallet->tenant_id)->where('id', $wallet->customer_id)->first();

        return $this->walletResource($wallet) + [
            'tenant_id' => (string) $wallet->tenant_id,
            'customer_id' => (string) $wallet->customer_id,
            'customer_no' => $customer === null
                ? CustomerNo::legacyMemberNo((string) $wallet->customer_id)
                : CustomerNo::display($customer->customer_no ?? null, (string) $customer->id),
            'member_no' => $customer === null
                ? CustomerNo::legacyMemberNo((string) $wallet->customer_id)
                : CustomerNo::display($customer->customer_no ?? null, (string) $customer->id),
            'customer_name' => (string) ($customer->name ?? ''),
            'customer' => $customer === null ? null : [
                'id' => (string) $customer->id,
                'customer_no' => CustomerNo::display($customer->customer_no ?? null, (string) $customer->id),
                'member_no' => CustomerNo::display($customer->customer_no ?? null, (string) $customer->id),
                'name' => (string) $customer->name,
                'phone' => (string) $customer->phone,
                'email' => $customer->email,
                'status' => (string) $customer->status,
            ],
            'status' => (string) $wallet->status,
            'created_at' => $wallet->created_at,
            'updated_at' => $wallet->updated_at,
        ];
    }

    private function ledgerResource(object $ledger): array
    {
        $metadata = is_array($ledger->metadata_json)
            ? $ledger->metadata_json
            : (is_string($ledger->metadata_json) && $ledger->metadata_json !== '' ? json_decode($ledger->metadata_json, true) : []);
        $metadata = is_array($metadata) ? $metadata : [];
        $reason = (string) ($metadata['reason'] ?? $metadata['note'] ?? '');

        return [
            'id' => (string) $ledger->id,
            'tenant_id' => (string) $ledger->tenant_id,
            'wallet_id' => (string) $ledger->wallet_id,
            'customer_id' => (string) $ledger->customer_id,
            'entry_type' => (string) $ledger->entry_type,
            'status' => (string) $ledger->status,
            'amount' => $this->money((int) $ledger->amount, (string) $ledger->currency),
            'balance_after' => $this->money((int) $ledger->balance_after, (string) $ledger->currency),
            'reason' => $reason,
            'reference_type' => $ledger->reference_type,
            'reference_id' => $ledger->reference_id,
            'created_at' => $ledger->created_at,
        ];
    }

    private function ticketResource(object $ticket): array
    {
        $image = $this->ticketImageResource($ticket);
        $rewardStatus = $this->ticketRewardStatusResource($ticket);

        return [
            'id' => (string) $ticket->id,
            'game_id' => (string) $ticket->game_id,
            'game' => $this->ticketGameResource($ticket),
            'full_number' => (string) $ticket->full_number,
            'status' => $this->customerVisibleTicketStatus((string) $ticket->status, $rewardStatus),
            'reward_status' => $rewardStatus,
            'prize_type' => $rewardStatus['prize_type'] ?? null,
            'prize_number' => $rewardStatus['prize_number'] ?? null,
            'prize_amount' => $rewardStatus['prize_amount'] ?? null,
            'claimable' => $rewardStatus['claimable'] ?? false,
            'image_thumb_url' => $image['image_thumb_url'],
            'image_url' => $image['image_url'],
            'preview_image_url' => $image['preview_image_url'],
            'image_status' => $image['image_status'],
            'image_error' => $image['image_error'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function ticketGameResource(object $ticket): ?array
    {
        $game = null;

        if (method_exists($ticket, 'relationLoaded') && $ticket->relationLoaded('game')) {
            $game = $ticket->getRelation('game');
        }

        if ($game === null) {
            return null;
        }

        return [
            'id' => (string) $game->id,
            'code' => (string) $game->code,
            'name' => (string) $game->name,
            'draw_at' => $game->draw_at,
            'status' => (string) $game->status,
        ];
    }

    /**
     * @return array{methods: array<int, array<string, mixed>>, enabled_methods: array<int, string>}
     */
    private function tenantTopupPaymentMethods(string $tenantId): array
    {
        $settings = TenantPaymentSetting::query()->forTenant($tenantId)->first();

        if ($settings !== null && (string) $settings->status !== 'active') {
            $methods = TenantPaymentMethods::normalize(is_array($settings->config_json) ? $settings->config_json : []);
            foreach ($methods as $key => $method) {
                $methods[$key]['enabled'] = false;
            }

            return [
                'methods' => array_values($methods),
                'enabled_methods' => [],
            ];
        }

        $payload = TenantPaymentMethods::customerPayload(is_array($settings?->config_json) ? $settings->config_json : null);
        $enabledMethods = [];

        foreach ($payload['methods'] as $index => $method) {
            $key = TenantPaymentMethods::normalizeTopupChannel((string) ($method['key'] ?? ''));

            if ($this->topupChannelUsesProvider($key) && $this->topupProviderForChannel($tenantId, $key) === null) {
                $payload['methods'][$index]['enabled'] = false;
            }

            if (($payload['methods'][$index]['enabled'] ?? false) === true) {
                $enabledMethods[] = $key;
            }
        }

        $payload['enabled_methods'] = array_values(array_unique($enabledMethods));

        return $payload;
    }

    private function tenantTopupPaymentMethodEnabled(string $tenantId, string $channel): bool
    {
        $settings = TenantPaymentSetting::query()->forTenant($tenantId)->first();

        if ($settings !== null && (string) $settings->status !== 'active') {
            return false;
        }

        return in_array(
            TenantPaymentMethods::normalizeTopupChannel($channel),
            TenantPaymentMethods::enabledKeys(is_array($settings?->config_json) ? $settings->config_json : null),
            true,
        );
    }

    private function topupChannelUsesProvider(string $channel): bool
    {
        return in_array(TenantPaymentMethods::normalizeTopupChannel($channel), self::PROVIDER_TOPUP_CHANNELS, true);
    }

    private function topupQrTtlSeconds(): int
    {
        return max(60, (int) config('services.topup.qr_ttl_seconds', 900));
    }

    private function topupPaymentExpired(object $topup): bool
    {
        $expiresAt = $topup->payment_expires_at ?? null;

        return $expiresAt !== null
            && $expiresAt !== ''
            && Carbon::parse((string) $expiresAt)->lessThanOrEqualTo(now());
    }

    private function topupProviderForChannel(string $tenantId, string $channel): ?string
    {
        $key = TenantPaymentMethods::normalizeTopupChannel($channel);
        $settings = TenantPaymentSetting::query()->forTenant($tenantId)->first();
        $methods = TenantPaymentMethods::normalize(is_array($settings?->config_json) ? $settings->config_json : null);
        $provider = trim((string) ($methods[$key]['provider'] ?? ''));

        if ($provider === '' || ! $this->topupChannelUsesProvider($key)) {
            return null;
        }

        return $this->tenantPaymentProviderConnection($tenantId, $provider) === null ? null : $provider;
    }

    private function tenantPaymentProviderConnection(string $tenantId, string $provider): ?TenantPaymentProviderConnection
    {
        $query = TenantPaymentProviderConnection::query()
            ->forTenant($tenantId)
            ->where('provider', $provider)
            ->where('status', 'active')
            ->whereNotNull('api_key_encrypted');

        if ($provider !== DeepayKbankPaymentProvider::PROVIDER) {
            $query->whereNotNull('webhook_secret_encrypted');
        }

        return $query->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function createTopupProviderBill(string $tenantId, string $provider, string $channel, array $references, int $amount): array
    {
        $connection = $this->tenantPaymentProviderConnection($tenantId, $provider);

        if ($connection === null) {
            return [
                'ok' => false,
                'error_code' => 'payment_provider_not_configured',
                'message' => 'Payment provider is not configured.',
            ];
        }

        return match ($provider) {
            DeepayKbankPaymentProvider::PROVIDER => $this->deepayKbankProvider->createTopupBill($connection, $channel, $references, $amount),
            default => [
                'ok' => false,
                'error_code' => 'payment_provider_not_supported',
                'message' => 'Payment provider is not supported.',
            ],
        };
    }

    /**
     * @return array{reference1: string, reference2: string, reference3: string, reference4: string}
     */
    private function deepayTopupReferences(string $tenantId, string $topupId, string $channel): array
    {
        return [
            'reference1' => 'T'.strtoupper(substr(hash('sha256', $topupId), 0, 19)),
            'reference2' => 'wallet',
            'reference3' => 'N'.strtoupper(substr(hash('sha256', $tenantId), 0, 19)),
            'reference4' => substr($channel, 0, 20),
        ];
    }

    /**
     * @param array{status: int, body: array<string, mixed>|null} $replay
     * @return array<string, mixed>
     */
    private function topupIdempotencyReplayResult(array $replay, string $tenantId, string $customerId): array
    {
        $body = is_array($replay['body'] ?? null) ? $replay['body'] : [];

        if (isset($body['error'])) {
            return [
                'error' => (string) $body['error'],
                'message' => isset($body['message']) ? (string) $body['message'] : null,
            ];
        }

        $topupId = trim((string) ($body['id'] ?? ''));
        if ($topupId !== '') {
            $topup = TopupRequest::query()
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $customerId)
                ->where('id', $topupId)
                ->first();

            if ($topup !== null) {
                $body = $this->topupResource($topup);
            }
        }

        return ['resource' => $body, 'status' => (int) $replay['status']];
    }

    private function providerAttemptStatus(string $classification): string
    {
        return match ($classification) {
            'succeeded' => 'succeeded',
            'invalid_response' => 'invalid_response',
            'transport_failed' => 'transport_failed',
            'outcome_unknown' => 'outcome_unknown',
            default => 'provider_rejected',
        };
    }

    private function safeProviderCode(mixed $value): ?string
    {
        $value = preg_replace('/[^A-Za-z0-9_.:-]/', '', trim((string) $value)) ?? '';

        return $value === '' ? null : substr($value, 0, 64);
    }

    private function safeProviderMessage(mixed $value): ?string
    {
        $value = strip_tags((string) $value);
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return $value === '' ? null : mb_substr($value, 0, 500);
    }

    private function customerProviderErrorMessage(?string $errorCode): string
    {
        return match ($errorCode) {
            'payment_provider_outcome_unknown' => 'The payment provider did not confirm the request. Please check this top-up before trying again.',
            'payment_provider_invalid_response' => 'The payment provider returned an invalid response. Please try again later.',
            default => 'The payment provider could not create this top-up. Please try again later.',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function cancelTopupProviderPayment(string $tenantId, object $payment): array
    {
        $provider = (string) $payment->provider;
        $connection = $this->tenantPaymentProviderConnection($tenantId, $provider);

        if ($connection === null) {
            return [
                'ok' => false,
                'error_code' => 'payment_provider_not_configured',
                'message' => 'Payment provider is not configured.',
            ];
        }

        return match ($provider) {
            DeepayKbankPaymentProvider::PROVIDER => $this->deepayKbankProvider->cancel($connection, (string) $payment->provider_reference),
            default => [
                'ok' => false,
                'error_code' => 'payment_provider_not_supported',
                'message' => 'Payment provider is not supported.',
            ],
        };
    }

    private function topupPaymentQrCode(object $payment): ?string
    {
        $payload = $this->decodeJsonObject($payment->provider_payload_json);
        $qrCode = data_get($payload, 'qr_code')
            ?? data_get($payload, 'response.result.qr')
            ?? data_get($payload, 'response.qr');

        $qrCode = trim((string) $qrCode);
        if ($qrCode === '') {
            return null;
        }

        if (str_starts_with($qrCode, 'data:image/')) {
            return $qrCode;
        }

        return 'data:image/jpeg;base64,'.$qrCode;
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketRewardStatusResource(object $ticket): array
    {
        $winnings = $this->ticketWinningRows((string) $ticket->tenant_id, (string) $ticket->id);
        $visibleWinnings = array_values(array_filter(
            $winnings,
            fn (object $winning): bool => in_array((string) $winning->reward_result_status, ['verified', 'published'], true),
        ));
        $winning = $visibleWinnings[0] ?? null;
        $claim = DB::table('reward_claims')
            ->where('tenant_id', (string) $ticket->tenant_id)
            ->where('ticket_id', (string) $ticket->id)
            ->orderByRaw("CASE WHEN status IN ('rejected', 'cancelled') THEN 1 ELSE 0 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($claim !== null) {
            $customerStatus = $this->claimStatusForTicket($claim);
            $claimableAfterRejected = in_array((string) $claim->status, ['rejected', 'cancelled'], true)
                && $this->claimableWinningRows($visibleWinnings) !== [];

            return [
                'ticket_id' => (string) $ticket->id,
                'status' => $customerStatus,
                'claim_status' => (string) $claim->status,
                'claimable' => $claimableAfterRejected,
                'prize_type' => $winning?->prize_type,
                'prize_number' => $winning?->prize_number,
                'prize_amount' => $this->money((int) $claim->prize_amount, (string) $claim->currency),
                'prizes' => $this->winningPrizeRowsResource($visibleWinnings),
                'prize_count' => count($visibleWinnings),
                'reward_result_id' => $winning?->reward_result_id,
                'reward_claim_id' => (string) $claim->id,
                'payout_method' => (string) $claim->payout_method,
                'paid_at' => $claim->paid_at,
                'reviewed_at' => $claim->reviewed_at,
                'admin_note' => $claim->admin_note,
            ];
        }

        if ($winning !== null) {
            $claimableWinnings = $this->claimableWinningRows($visibleWinnings);

            return [
                'ticket_id' => (string) $ticket->id,
                'status' => 'winning',
                'claimable' => $claimableWinnings !== [],
                'prize_type' => (string) $winning->prize_type,
                'prize_number' => (string) $winning->prize_number,
                'prize_amount' => $this->money($this->sumWinningAmount($visibleWinnings), (string) $winning->currency),
                'prizes' => $this->winningPrizeRowsResource($visibleWinnings),
                'prize_count' => count($visibleWinnings),
                'reward_result_id' => (string) $winning->reward_result_id,
                'reward_claim_id' => null,
            ];
        }

        $published = DB::table('reward_results')
            ->where('game_id', (string) $ticket->game_id)
            ->where('status', 'published')
            ->exists();

        return [
            'ticket_id' => (string) $ticket->id,
            'status' => $published ? 'non_winning' : 'pending_result',
            'claimable' => false,
            'prize_type' => null,
            'prize_number' => null,
            'prize_amount' => null,
            'prizes' => [],
            'prize_count' => 0,
            'reward_result_id' => null,
            'reward_claim_id' => null,
        ];
    }

    /**
     * @return array<int, object>
     */
    private function ticketWinningRows(string $tenantId, string $ticketId): array
    {
        $rows = DB::table('winning_tickets')
            ->join('reward_results', 'reward_results.id', '=', 'winning_tickets.reward_result_id')
            ->where('winning_tickets.tenant_id', $tenantId)
            ->where('winning_tickets.ticket_id', $ticketId)
            ->select([
                'winning_tickets.id',
                'winning_tickets.reward_result_id',
                'winning_tickets.reward_prize_id',
                'winning_tickets.prize_type',
                'winning_tickets.prize_number',
                'winning_tickets.amount',
                'winning_tickets.base_amount',
                'winning_tickets.adjustment_amount',
                'winning_tickets.currency',
                'winning_tickets.status',
                'reward_results.status as reward_result_status',
            ])
            ->get()
            ->all();

        usort($rows, function (object $left, object $right): int {
            $leftOrder = self::REWARD_PRIZE_TYPE_SORT_ORDER[(string) $left->prize_type] ?? 999;
            $rightOrder = self::REWARD_PRIZE_TYPE_SORT_ORDER[(string) $right->prize_type] ?? 999;

            return ($leftOrder <=> $rightOrder)
                ?: ((int) $right->amount <=> (int) $left->amount)
                ?: strcmp((string) $left->id, (string) $right->id);
        });

        return $rows;
    }

    /**
     * @param array<int, object> $rows
     */
    private function sumWinningAmount(array $rows): int
    {
        return array_reduce($rows, fn (int $total, object $row): int => $total + (int) $row->amount, 0);
    }

    /**
     * @param array<int, object> $rows
     * @return array<int, array<string, mixed>>
     */
    private function winningPrizeRowsResource(array $rows): array
    {
        return array_map(fn (object $winning): array => [
            'winning_ticket_id' => (string) $winning->id,
            'reward_result_id' => (string) $winning->reward_result_id,
            'reward_prize_id' => (string) $winning->reward_prize_id,
            'prize_type' => (string) $winning->prize_type,
            'prize_number' => (string) $winning->prize_number,
            'amount' => $this->money((int) $winning->amount, (string) $winning->currency),
            'base_amount' => $this->money((int) ($winning->base_amount ?? $winning->amount), (string) $winning->currency),
            'adjustment_amount' => $this->money((int) ($winning->adjustment_amount ?? 0), (string) $winning->currency),
            'currency' => (string) $winning->currency,
            'status' => (string) $winning->status,
        ], $rows);
    }

    /**
     * @param array<string, mixed> $rewardStatus
     */
    private function customerVisibleTicketStatus(string $ticketStatus, array $rewardStatus): string
    {
        $status = strtolower(trim($ticketStatus));
        $rewardStatusValue = strtolower(trim((string) ($rewardStatus['status'] ?? '')));

        if (in_array($rewardStatusValue, ['winning', 'claim_submitted', 'approved', 'claim_approved', 'paid', 'paid_out', 'rejected', 'cancelled'], true)) {
            return in_array($rewardStatusValue, ['paid', 'paid_out'], true) ? 'paid_out' : 'winning';
        }

        if ($rewardStatusValue === 'non_winning') {
            return 'non_winning';
        }

        if (in_array($status, ['winning', 'non_winning', 'paid_out'], true)) {
            return 'reward_pending';
        }

        return $ticketStatus;
    }

    private function claimStatusForTicket(object $claim): string
    {
        $claimStatus = strtolower((string) $claim->status);

        if ($claimStatus === 'approved' && ($claim->paid_at !== null || $claim->payout_ledger_id !== null || (string) $claim->payout_method === 'bank_transfer')) {
            return 'paid_out';
        }

        return match ($claimStatus) {
            'submitted', 'under_review' => 'claim_submitted',
            'approved' => 'approved',
            'paid', 'paid_out' => 'paid_out',
            'rejected' => 'rejected',
            'cancelled' => 'cancelled',
            default => 'pending_result',
        };
    }

    /**
     * @param array<int, object> $rows
     * @return array<int, object>
     */
    private function claimableWinningRows(array $rows): array
    {
        return array_values(array_filter(
            $rows,
            fn (object $row): bool => (string) $row->reward_result_status === 'published' && in_array((string) $row->status, ['pending', 'verified'], true),
        ));
    }

    /**
     * @return array{image_url: ?string, image_thumb_url: ?string, preview_image_url: ?string, image_status: string, image_error: ?string}
     */
    private function ticketImageResource(object $ticket): array
    {
        $imageUrl = PublicUrl::normalizeAssetUrl($ticket->image_url ?? null);
        $thumbUrl = PublicUrl::normalizeAssetUrl($ticket->image_thumb_url ?? null);
        $previewUrl = $thumbUrl;
        $status = ($imageUrl || $thumbUrl) ? 'ready' : 'missing';
        $error = null;

        if (! $thumbUrl && ! $imageUrl) {
            $stock = method_exists($ticket, 'relationLoaded') && $ticket->relationLoaded('localStockItem')
                ? $ticket->localStockItem
                : LocalStockItem::query()->whereKey((string) ($ticket->local_stock_item_id ?? ''))->first();

            if ($stock !== null && ($stock->virtual_stock_ref ?? null) !== null) {
                $thumbPreview = $this->virtualImages->previewDescriptor(
                    (string) $stock->tenant_id,
                    (string) $stock->partner_id,
                    (string) $stock->game_id,
                    (string) $stock->full_number,
                    (int) ($stock->virtual_copy_index ?? 0),
                    'thumb',
                );
                $fullPreview = $this->virtualImages->previewDescriptor(
                    (string) $stock->tenant_id,
                    (string) $stock->partner_id,
                    (string) $stock->game_id,
                    (string) $stock->full_number,
                    (int) ($stock->virtual_copy_index ?? 0),
                    'full',
                );
                $imageUrl = $fullPreview['url'];
                $thumbUrl = $thumbPreview['url'];
                $previewUrl = $thumbPreview['url'];
                $status = $imageUrl || $thumbUrl ? 'ready' : (string) ($fullPreview['status'] ?? $thumbPreview['status']);
                $error = $fullPreview['error'] ?: $thumbPreview['error'];
            }
        }

        if (! $thumbUrl && ! $imageUrl) {
            $snapshot = is_array($ticket->image_render_snapshot_json ?? null)
                ? $ticket->image_render_snapshot_json
                : [];
            $renderStatus = (string) ($snapshot['render_status'] ?? '');

            if ($renderStatus !== '') {
                $status = $renderStatus;
            }

            $error = $error ?: (($snapshot['render_error'] ?? null) === null ? null : (string) $snapshot['render_error']);
        }

        return [
            'image_url' => $imageUrl,
            'image_thumb_url' => $thumbUrl,
            'preview_image_url' => $previewUrl,
            'image_status' => $status,
            'image_error' => $error,
        ];
    }

    private function ticketDetailResource(object $ticket): array
    {
        $customer = method_exists($ticket, 'relationLoaded') && $ticket->relationLoaded('customer')
            ? $ticket->customer
            : Customer::where('id', $ticket->customer_id)->first();
        $orderItem = OrderItem::query()->where('ticket_id', $ticket->id)->first();
        $localStock = method_exists($ticket, 'relationLoaded') && $ticket->relationLoaded('localStockItem')
            ? $ticket->localStockItem
            : LocalStockItem::query()->whereKey((string) ($ticket->local_stock_item_id ?? ''))->first();

        return $this->ticketResource($ticket) + [
            'tenant_id' => (string) $ticket->tenant_id,
            'customer_id' => (string) $ticket->customer_id,
            'customer' => $customer === null ? null : $this->customerProfile($customer),
            'order_id' => (string) $ticket->order_id,
            'order' => $this->orderResource(Order::where('id', $ticket->order_id)->first()),
            'local_stock_item_id' => $ticket->local_stock_item_id,
            'stock' => $localStock === null ? null : $this->localStockResource($localStock),
            'price' => $orderItem === null ? null : $this->money((int) $orderItem->price_amount, (string) $orderItem->currency),
            'sale_price_rule_snapshot' => $orderItem?->sale_price_rule_snapshot_json,
            'history' => [],
            'created_at' => $ticket->created_at,
            'updated_at' => $ticket->updated_at,
        ];
    }

    private function localStockResource(object $stock, ?array $pricing = null): array
    {
        if ($pricing === null) {
            $price = $this->salePrices->effectivePrice((string) $stock->tenant_id, (string) $stock->game_id, 1);
            $pricing = [
                'amount' => (int) $price['amount'],
                'currency' => (string) $price['currency'],
                'summary' => $this->salePrices->summary($price),
            ];
        }

        return [
            'id' => (string) $stock->id,
            'game_id' => (string) $stock->game_id,
            'full_number' => (string) $stock->full_number,
            'front3' => $stock->front3,
            'back3' => $stock->back3,
            'back2' => $stock->back2,
            'status' => (string) $stock->status,
            'stock_ref' => $stock->virtual_stock_ref ?? null,
            'virtual_copy_index' => $stock->virtual_copy_index ?? null,
            'price' => $this->money((int) $pricing['amount'], (string) $pricing['currency']),
            'price_rule_summary' => $pricing['summary'] ?? null,
            'image_thumb_url' => PublicUrl::normalizeAssetUrl($stock->image_thumb_url ?? null),
            'image_url' => PublicUrl::normalizeAssetUrl($stock->image_url ?? null),
        ];
    }

    private function customerProfile(object $customer): array
    {
        return [
            'id' => (string) $customer->id,
            'tenant_id' => (string) $customer->tenant_id,
            'customer_no' => CustomerNo::display($customer->customer_no ?? null, (string) $customer->id),
            'member_no' => CustomerNo::display($customer->customer_no ?? null, (string) $customer->id),
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email ?? null,
            'status' => $customer->status ?? null,
            'avatar_url' => $customer->avatar_url ?? null,
        ];
    }

    private function money(int $amount, string $currency = 'THB'): array
    {
        return ['amount' => $amount, 'currency' => $currency];
    }

    private function moneyAmount(mixed $value, int $default): int
    {
        if (is_array($value) && isset($value['amount'])) {
            return (int) $value['amount'];
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function optionalAdminNote(array $payload): ?string
    {
        $reason = $payload['reason'] ?? null;

        if (! is_string($reason)) {
            return null;
        }

        $reason = trim($reason);

        return $reason === '' ? null : $reason;
    }

    private function queueTopupUpdatedBroadcast(
        string $tenantId,
        string $topupId,
        ?string $notificationStatus = null,
    ): void
    {
        DB::afterCommit(function () use ($tenantId, $topupId, $notificationStatus): void {
            $topup = TopupRequest::query()
                ->forTenant($tenantId)
                ->where('id', $topupId)
                ->first();

            if ($topup === null) {
                return;
            }

            $payload = [
                'event_type' => 'topup.updated',
                'tenant_id' => $tenantId,
                'customer_id' => (string) $topup->customer_id,
                'topup_id' => $topupId,
                'notification_status' => $notificationStatus,
                'source_status' => (string) $topup->status,
                'status' => $this->topupPresentationStatus($topup),
                'channel' => (string) $topup->channel,
                'payment_expires_at' => $this->dateTimeIso($topup->payment_expires_at ?? null),
                'updated_at' => now()->toISOString(),
            ];

            try {
                TopupUpdated::dispatch($payload + [
                    'pending_count' => $this->pendingTopupCount($tenantId),
                ]);
                AdminMenuBadgesUpdated::dispatch('tenant', $tenantId, 'topups');
            } catch (\Throwable $exception) {
                Log::warning('Admin topup realtime broadcast failed.', [
                    'tenant_id' => $tenantId,
                    'topup_id' => $topupId,
                    'exception' => $exception::class,
                    'message' => $this->safeProviderMessage($exception->getMessage()),
                ]);
            }

            try {
                CustomerTopupUpdated::dispatch($payload);
            } catch (\Throwable $exception) {
                Log::warning('Customer topup realtime broadcast failed.', [
                    'tenant_id' => $tenantId,
                    'customer_id' => (string) $topup->customer_id,
                    'topup_id' => $topupId,
                    'exception' => $exception::class,
                    'message' => $this->safeProviderMessage($exception->getMessage()),
                ]);
            }
        });
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function queueCustomerOrderUpdatedBroadcast(array $payload): void
    {
        DB::afterCommit(static fn () => CustomerOrderUpdated::dispatch($payload));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function queueCustomerTicketsUpdatedBroadcast(array $payload): void
    {
        DB::afterCommit(static fn () => CustomerTicketsUpdated::dispatch($payload));
    }

    private function topupPresentationStatus(object $topup): string
    {
        $hasSlip = $this->topupHasSlip($topup);

        if (in_array((string) $topup->status, ['pending', 'processing'], true)
            && ! $hasSlip
            && $this->topupPaymentExpired($topup)) {
            return 'expired';
        }

        return match ((string) $topup->status) {
            'pending' => $topup->channel === 'bank_transfer' || $hasSlip ? 'pending_review' : 'pending_payment',
            'processing' => $hasSlip ? 'pending_review' : 'pending_payment',
            'succeeded' => 'approved',
            'failed', 'reversed' => 'rejected',
            'cancelled' => 'cancelled',
            'expired' => 'expired',
            default => 'pending_payment',
        };
    }

    private function topupHasSlip(object $topup): bool
    {
        return trim((string) ($topup->slip_storage_path ?? '')) !== ''
            || trim((string) ($topup->slip_url ?? '')) !== ''
            || trim((string) ($topup->slip_thumb_url ?? '')) !== '';
    }

    private function markTopupPaymentReviewed(object $topup, string $status): void
    {
        $paymentId = trim((string) ($topup->payment_id ?? ''));

        if ($paymentId === '') {
            return;
        }

        $updates = [
            'status' => $status,
            'updated_at' => now(),
        ];

        if ($status === 'succeeded') {
            $updates['paid_at'] = now();
        }

        Payment::query()
            ->where('id', $paymentId)
            ->whereIn('status', ['pending', 'processing'])
            ->update($updates);
    }

    /**
     * @return array<int, string>
     */
    private function storedTopupStatusesForPresentation(string $presentation): array
    {
        return match ($presentation) {
            'pending_payment' => ['pending', 'processing'],
            'pending_review' => ['pending'],
            'approved' => ['succeeded'],
            'rejected' => ['failed', 'reversed'],
            'cancelled' => ['cancelled'],
            'expired' => ['expired'],
            default => [$presentation],
        };
    }

    private function auditAdmin(AdminSessionContext $actor, Request $request, string $action, string $targetType, string $targetId, array $payload, string $tenantId): void
    {
        $this->auditLogger->logAdminWrite(
            actorId: $actor->adminUser['id'],
            scopeType: 'tenant',
            action: $action,
            targetType: $targetType,
            targetId: $targetId,
            payload: [
                'idempotency_key' => $request->header('Idempotency-Key'),
                'payload' => $payload,
            ],
            tenantId: $tenantId,
            requestId: $request->header('X-Request-Id'),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }

    /**
     * @param array<string, mixed> $topup
     * @return array<string, mixed>
     */
    private function lineTopupVariables(string $tenantId, array $topup): array
    {
        $customerId = (string) ($topup['customer']['id'] ?? $topup['customer_id'] ?? '');
        $customer = $customerId !== '' ? Customer::query()->where('tenant_id', $tenantId)->where('id', $customerId)->first() : null;
        $amount = $topup['amount']['amount'] ?? $topup['amount'] ?? 0;
        $reason = trim((string) ($topup['admin_note'] ?? $topup['reason'] ?? ''));

        return [
            'event' => ['title' => 'แจ้งเตือนรายการเติมเงิน'],
            'tenant' => ['name' => (string) (PartnerTenant::query()->where('id', $tenantId)->value('name') ?: 'Partner')],
            'customer' => [
                'name' => (string) ($customer?->name ?? ''),
                'phone' => (string) ($customer?->phone ?? ''),
            ],
            'topup' => [
                'reference' => (string) ($topup['reference'] ?? $topup['id'] ?? ''),
                'amount_baht' => $this->lineBaht($amount),
                'status_label' => $this->lineStatusLabel((string) ($topup['status'] ?? '')),
                'reason' => $reason === '' ? '' : 'เหตุผล: '.$reason,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $topup
     * @return array<string, mixed>
     */
    private function telegramTopupVariables(string $tenantId, array $topup, ?array $adminUser = null): array
    {
        $customerId = (string) ($topup['customer']['id'] ?? $topup['customer_id'] ?? '');
        $amount = (int) ($topup['amount']['amount'] ?? $topup['amount'] ?? 0);
        $reason = trim((string) ($topup['admin_note'] ?? $topup['reason'] ?? ''));
        $status = (string) ($topup['status'] ?? '');
        $isStatusUpdate = in_array($status, ['succeeded', 'failed', 'cancelled', 'expired', 'reversed', 'approved', 'rejected'], true);

        return [
            'event' => [
                'title' => $isStatusUpdate ? 'ตรวจสอบรายการเติมเงินแล้ว' : 'มีรายการเติมเงินรอตรวจสอบ',
                'occurred_at' => $this->telegramNotifications->occurredAt(
                    $isStatusUpdate
                        ? ($topup['approved_at'] ?? $topup['rejected_at'] ?? $topup['updated_at'] ?? null)
                        : ($topup['created_at'] ?? null),
                ),
            ],
            'tenant' => ['name' => $this->telegramNotifications->tenantName($tenantId)],
            'admin' => $this->telegramNotifications->adminVariables($adminUser),
            'customer' => $this->telegramNotifications->customerVariables($tenantId, $customerId),
            'topup' => [
                'reference' => (string) ($topup['reference'] ?? $topup['id'] ?? ''),
                'amount_baht' => $this->telegramNotifications->baht($amount),
                'status_label' => $this->lineStatusLabel($status),
                'reason' => $reason === '' ? '' : 'เหตุผล: '.$reason,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lineOrderVariables(string $tenantId, string $orderId, int $ticketCount, int $totalAmount): array
    {
        $order = Order::query()->where('tenant_id', $tenantId)->where('id', $orderId)->first();
        $customer = $order === null ? null : Customer::query()->where('tenant_id', $tenantId)->where('id', $order->customer_id)->first();

        return [
            'event' => ['title' => 'ซื้อสลากสำเร็จ'],
            'tenant' => ['name' => (string) (PartnerTenant::query()->where('id', $tenantId)->value('name') ?: 'Partner')],
            'customer' => [
                'name' => (string) ($customer?->name ?? ''),
                'phone' => (string) ($customer?->phone ?? ''),
            ],
            'order' => [
                'reference' => (string) ($order?->reference ?: $orderId),
                'amount_baht' => $this->lineBaht($totalAmount),
                'ticket_count' => (string) $ticketCount,
            ],
        ];
    }

    private function lineStatusLabel(string $status): string
    {
        return match ($status) {
            'succeeded', 'approved' => 'อนุมัติแล้ว',
            'failed', 'rejected', 'reversed' => 'ไม่อนุมัติ',
            'cancelled' => 'ยกเลิก',
            'expired' => 'หมดอายุ',
            'processing' => 'กำลังดำเนินการ',
            default => 'รอตรวจสอบ',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function telegramOrderVariables(string $tenantId, string $orderId, int $ticketCount, int $totalAmount): array
    {
        $order = Order::query()->where('tenant_id', $tenantId)->where('id', $orderId)->first();
        $game = $order === null ? null : DB::table('games')->where('id', $order->game_id)->first(['name', 'draw_at']);

        return [
            'event' => [
                'title' => 'ลูกค้าซื้อสลากสำเร็จ',
                'occurred_at' => $this->telegramNotifications->occurredAt($order?->paid_at ?? $order?->created_at ?? null),
            ],
            'tenant' => ['name' => $this->telegramNotifications->tenantName($tenantId)],
            'customer' => $this->telegramNotifications->customerVariables($tenantId, $order?->customer_id === null ? null : (string) $order->customer_id),
            'order' => [
                'reference' => (string) ($order?->reference ?: $orderId),
                'ticket_count' => (string) $ticketCount,
                'amount_baht' => $this->telegramNotifications->baht($totalAmount),
                'draw_label' => $this->telegramDrawLabel($game),
            ],
        ];
    }

    private function telegramDrawLabel(?object $game): string
    {
        if ($game === null) {
            return '-';
        }

        if (($game->draw_at ?? null) !== null) {
            return Carbon::parse((string) $game->draw_at)->timezone('Asia/Bangkok')->format('d/m/Y');
        }

        return (string) ($game->name ?? '-');
    }

    private function lineBaht(mixed $amount): string
    {
        $value = is_array($amount) ? (int) ($amount['amount'] ?? 0) : (int) $amount;

        return number_format($value / 100, 2);
    }

    private function limit(mixed $value): int
    {
        $limit = filter_var($value, FILTER_VALIDATE_INT);

        if ($limit === false) {
            return 50;
        }

        return max(1, min(100, (int) $limit));
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonObject(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }

        if ($json === null || $json === '') {
            return [];
        }

        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function hashJsonValue(mixed $json): string
    {
        return hash('sha256', is_array($json) ? json_encode($json, JSON_THROW_ON_ERROR) : (string) $json);
    }
}
