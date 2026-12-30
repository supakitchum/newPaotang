<?php

namespace App\Modules\RewardRisk\Services;

use App\Models\RewardPrize;
use App\Models\RewardResult;
use App\Models\RewardRiskFinding;
use App\Models\RewardRiskFindingTicket;
use App\Models\RewardRiskRun;
use App\Models\TenantRewardRiskSetting;
use App\Models\Ticket;
use App\Modules\PartnerStore\Services\VirtualLotteryImageService;
use App\Modules\RewardRisk\Events\RewardRiskAssessmentUpdated;
use App\Modules\StorageConnections\Services\RuntimeStorageService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Auth\AdminSessionContext;
use App\Shared\Idempotency\IdempotencyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RewardRiskReviewService
{
    private const ROUTE = 'admin.tenant.reward-risk.findings.approve';
    private const PERMISSION = 'reward_risk.manage';

    public function __construct(
        private readonly IdempotencyService $idempotency,
        private readonly AuditLogger $audit,
        private readonly VirtualLotteryImageService $images,
        private readonly RuntimeStorageService $storage,
    ) {
    }

    public function firstFrontPrize(string $resultId): ?string
    {
        return RewardPrize::query()->where('reward_result_id', $resultId)
            ->where('prize_type', 'front3')->orderBy('sort_order')->orderBy('id')
            ->pluck('prize_number')
            ->first(fn ($number): bool => preg_match('/^[0-9]{3}$/D', (string) $number) === 1);
    }

    // Unrelated live updates can replace a run without changing what an owner reviewed.
    public function reviewKey(RewardRiskRun $run, RewardResult $result, array $finding, ?string $front3): string
    {
        $evidence = array_map(static fn (array $match): array => [
            $match['ticket_id'], $match['prize_type'], $match['prize_number'], $match['amount'], $match['currency'],
        ], $finding['matches']);
        sort($evidence);

        return hash('sha256', json_encode([
            $run->tenant_id, $run->game_id, $result->id, $result->version, $result->corrected_at,
            $run->settings_snapshot_json['version'], $finding['customer_id'], $finding['full_number'],
            $finding['purchase_amount'], $finding['threshold_amount'], $front3, $evidence,
        ], JSON_THROW_ON_ERROR));
    }

    public function withReviews(Builder $query, string $filter = ''): Builder
    {
        $query->leftJoin('reward_risk_approvals as approval', function ($join): void {
            $join->on('approval.tenant_id', '=', 'reward_risk_findings.tenant_id')
                ->on('approval.review_key', '=', 'reward_risk_findings.review_key');
        })->leftJoin('admin_users as reviewer', 'reviewer.id', '=', 'approval.approved_by_admin_id')
            ->leftJoin('tenant_reward_risk_settings as review_settings', function ($join): void {
                $join->on('review_settings.tenant_id', '=', 'reward_risk_runs.tenant_id')
                    ->where('review_settings.enabled', true)
                    ->whereRaw("CAST(reward_risk_runs.settings_snapshot_json ->> 'version' AS INTEGER) = review_settings.version");
            })->leftJoin('reward_results as review_result', function ($join): void {
                $join->on('review_result.id', '=', 'reward_risk_runs.reward_result_id')
                    ->on('review_result.version', '=', 'reward_risk_runs.reward_version')
                    ->where('reward_risk_runs.is_current', true)
                    ->where('reward_risk_runs.status', 'completed')
                    ->whereRaw("((reward_risk_runs.phase = 'final' AND review_result.status = 'published')
                        OR (reward_risk_runs.phase = 'provisional' AND review_result.status IN ('draft', 'recorded', 'checking', 'summary_ready', 'verified')))");
            })->addSelect([
                'review_result.id as active_result_id', 'review_settings.id as active_settings_id',
                'approval.finding_id as approved_finding_id', 'approval.approved_by_admin_id',
                'approval.approved_at', 'approval.audit_log_id', 'reviewer.name as approver_name',
            ]);

        if ($filter === 'open') {
            $query->whereNotNull('review_result.id')->whereNotNull('review_settings.id')
                ->whereNotNull('reward_risk_findings.review_key')->whereNotNull('reward_risk_findings.customer_id')
                ->whereNull('approval.finding_id');
        } elseif ($filter === 'approved') {
            // Show the actual approval once, even when several runs reuse its evidence.
            $query->whereColumn('approval.finding_id', 'reward_risk_findings.id');
        }

        return $query;
    }

    public function summary(string $tenantId): array
    {
        $query = RewardRiskFinding::query()->forTenant($tenantId)
            ->join('reward_risk_runs', 'reward_risk_runs.id', '=', 'reward_risk_findings.run_id');
        $counts = $this->withReviews($query, 'open')
            ->select(DB::raw('COUNT(*) as total, COUNT(reward_risk_findings.review_front3) as ready'))
            ->first();

        return ['pending' => (int) $counts->ready, 'waiting' => (int) $counts->total - (int) $counts->ready];
    }

    public function resource(object $finding): array
    {
        $active = $finding->active_result_id && $finding->active_settings_id && $finding->review_key && $finding->customer_id;
        $status = match (true) {
            $finding->approved_finding_id !== null => 'approved',
            ! $active => 'archived',
            $finding->review_front3 === null => 'waiting',
            default => 'pending',
        };

        return [
            'status' => $status,
            'front3' => $finding->review_front3,
            'approved_by_admin_id' => $finding->approved_by_admin_id,
            'approved_by_name' => $finding->approver_name,
            'approved_at' => $finding->approved_at ? Carbon::parse($finding->approved_at)->toISOString() : null,
            'audit_log_id' => $finding->audit_log_id,
            'approved_finding_id' => $finding->approved_finding_id,
        ];
    }

    public function approve(string $findingId, AdminSessionContext $actor, Request $request): array
    {
        $tenantId = (string) $actor->activeTenantId();
        $actorId = (string) $actor->adminUser['id'];
        $key = (string) $request->header('Idempotency-Key');
        $payload = ['finding_id' => $findingId];

        return DB::transaction(function () use ($tenantId, $actorId, $key, $payload, $request, $findingId): array {
            $finding = RewardRiskFinding::query()->forTenant($tenantId)->whereKey($findingId)->sharedLock()->first();
            if (! $finding) {
                return ['error' => 'not_found'];
            }

            $settings = TenantRewardRiskSetting::query()->forTenant($tenantId)->lockForUpdate()->first();
            $replay = $this->idempotency->replayOrConflict($tenantId, 'tenant_admin', $actorId, self::ROUTE, $key, $payload, self::PERMISSION, true);
            if ($replay !== null) {
                return is_array($replay) ? ['resource' => $replay['body']] : ['error' => $replay];
            }

            $runQuery = RewardRiskRun::query()->forTenant($tenantId)->whereKey($finding->run_id);
            $result = RewardResult::query()->whereKey((clone $runQuery)->value('reward_result_id'))->sharedLock()->first();
            $run = $runQuery->lockForUpdate()->first();
            if (! $settings?->enabled || ! $result || ! $run || $finding->review_front3 === null
                || $this->firstFrontPrize((string) $result->id) !== $finding->review_front3) {
                return ['error' => 'resource_conflict'];
            }
            $source = (string) data_get($result->summary_json, 'source.payload_hash', '');
            if ($run->phase === 'provisional' && $source !== ''
                && ! hash_equals($run->source_hash, RewardRiskRun::sourceHash($source, $run->phase, $settings->version, $result))) {
                return ['error' => 'resource_conflict'];
            }
            $query = RewardRiskFinding::query()->forTenant($tenantId)->whereKey($findingId)
                ->join('reward_risk_runs', 'reward_risk_runs.id', '=', 'reward_risk_findings.run_id');
            if (! $this->withReviews(clone $query, 'open')->exists()) {
                return ['error' => 'resource_conflict'];
            }

            $tickets = $this->lockReviewedTickets($finding, $run, $result);
            if ($tickets === null) {
                return ['error' => 'resource_conflict'];
            }

            $oldImagePaths = [];
            $receipts = [];
            foreach ($tickets as $ticket) {
                $nextNumber = (string) $finding->review_front3.substr((string) $ticket->full_number, 3);
                $previous = is_array($ticket->image_render_snapshot_json) ? $ticket->image_render_snapshot_json : [];
                $oldImagePaths[] = $previous['image_storage_path'] ?? $ticket->localStockItem->image_storage_path;
                $oldImagePaths[] = $previous['image_thumb_storage_path'] ?? $ticket->localStockItem->image_thumb_storage_path;

                $rendered = $this->renderReplacement($ticket, $nextNumber);
                $ticket->fill([
                    'full_number' => $nextNumber,
                    'image_url' => $rendered['image_url'] ?? null,
                    'image_thumb_url' => $rendered['image_thumb_url'] ?? null,
                    'image_render_snapshot_json' => $rendered['snapshot'] ?? null,
                ])->saveOrFail();
                $receipts[] = [
                    'ticket_id' => $ticket->id,
                    'number' => $nextNumber,
                    'image' => $rendered['image_storage_path'] ?? null,
                    'thumbnail' => $rendered['image_thumb_storage_path'] ?? null,
                ];
            }

            $approvedAt = now()->startOfSecond();
            $auditId = $this->audit->logAdminWrite(
                actorId: $actorId,
                scopeType: 'tenant',
                action: 'reward_risk.ticket.approved',
                targetType: 'reward_risk_finding',
                targetId: $findingId,
                payload: [
                    'run_id' => $run->id, 'game_id' => $run->game_id, 'reward_version' => $run->reward_version,
                    'phase' => $run->phase, 'review_key' => $finding->review_key, 'front3' => $finding->review_front3,
                    'ticket_ids' => $tickets->modelKeys(), 'receipts' => $receipts,
                ],
                tenantId: $tenantId,
                requestId: $request->header('X-Request-Id'),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
            );
            DB::table('reward_risk_approvals')->insert([
                'tenant_id' => $tenantId, 'review_key' => $finding->review_key, 'finding_id' => $findingId,
                'approved_by_admin_id' => $actorId, 'approved_at' => $approvedAt, 'audit_log_id' => $auditId,
            ]);
            $resource = $this->resource($this->withReviews($query->select('reward_risk_findings.*'))->firstOrFail());
            $this->idempotency->storeResponse($tenantId, 'tenant_admin', $actorId, self::ROUTE, $key, $payload, 200, $resource, self::PERMISSION);
            DB::afterCommit(function () use ($run): void {
                try {
                    RewardRiskAssessmentUpdated::dispatch($run->tenant_id, $run->id, $run->game_id, $run->phase, $run->status, $run->finding_count);
                } catch (\Throwable) {
                    // Clients also refresh the persisted queue on reconnect.
                }
            });
            $oldImagePaths = array_values(array_unique(array_filter($oldImagePaths)));
            DB::afterCommit(function () use ($oldImagePaths): void {
                $this->storage->delete(RuntimeStorageService::ROUTE_LOTTERY_IMAGES, $oldImagePaths);
            });

            return ['resource' => $resource];
        });
    }

    /** @return Collection<int, Ticket>|null */
    private function lockReviewedTickets(RewardRiskFinding $finding, RewardRiskRun $run, RewardResult $result): ?Collection
    {
        $evidence = RewardRiskFindingTicket::query()->forTenant($finding->tenant_id)
            ->where('finding_id', $finding->id)->where('run_id', $run->id)
            ->orderBy('id')->sharedLock()->get();
        $ids = $evidence->pluck('ticket_id')->unique()->values();
        if ($ids->isEmpty() || $ids->contains(null) || $ids->count() !== $finding->ticket_count
            || $finding->game_id !== $run->game_id || $result->game_id !== $run->game_id
            || preg_match('/^[0-9]{6}$/D', (string) $finding->full_number) !== 1) {
            return null;
        }

        $key = $this->reviewKey($run, $result, [
            'customer_id' => $finding->customer_id, 'full_number' => $finding->full_number,
            'purchase_amount' => $finding->purchase_amount, 'threshold_amount' => $finding->threshold_amount,
            'matches' => $evidence->toArray(),
        ], $finding->review_front3);
        if (! hash_equals((string) $finding->review_key, $key)) {
            return null;
        }

        $tickets = Ticket::query()->forTenant($finding->tenant_id)
            ->join('orders', function ($join): void {
                $join->on('orders.id', '=', 'tickets.order_id')
                    ->on('orders.tenant_id', '=', 'tickets.tenant_id')
                    ->on('orders.customer_id', '=', 'tickets.customer_id')
                    ->on('orders.game_id', '=', 'tickets.game_id');
            })
            ->join('order_items', function ($join): void {
                $join->on('order_items.ticket_id', '=', 'tickets.id')
                    ->on('order_items.tenant_id', '=', 'tickets.tenant_id')
                    ->on('order_items.order_id', '=', 'orders.id')
                    ->on('order_items.local_stock_item_id', '=', 'tickets.local_stock_item_id');
            })
            ->where('orders.payment_status', 'paid')->where('orders.status', 'paid')
            ->whereNull('orders.refunded_at')->whereNull('orders.cancelled_at')
            ->where('order_items.status', 'sold')->where('tickets.status', 'active')
            ->where('tickets.customer_id', $finding->customer_id)->where('tickets.game_id', $finding->game_id)
            ->where('tickets.full_number', $finding->full_number)->whereIn('tickets.id', $ids)
            ->with(['localStockItem' => fn ($q) => $q->forTenant($finding->tenant_id)
                ->where('game_id', $finding->game_id)->where('full_number', $finding->full_number)
                ->where('status', 'sold')->orderBy('id')->sharedLock()])
            ->orderBy('tickets.id')->lockForUpdate()->get(['tickets.*']);

        if ($tickets->count() !== $ids->count() || $tickets->contains(fn (Ticket $ticket) => ! $ticket->localStockItem)) {
            return null;
        }

        return $tickets;
    }

    private function renderReplacement(Ticket $ticket, string $number): array
    {
        $version = Str::ulid()->toBase32();
        $stock = clone $ticket->localStockItem;
        $stock->full_number = $number;
        $paths = $this->images->soldTicketStoragePaths($ticket->game_id, $ticket->id, $version);
        $rendered = $this->images->renderSoldTicketImages($ticket->id, $stock, $version);

        return array_replace($rendered, [
            'image_storage_path' => $rendered['image_storage_path'] ?? $paths[0],
            'image_thumb_storage_path' => $rendered['image_thumb_storage_path'] ?? $paths[1],
        ]);
    }
}
