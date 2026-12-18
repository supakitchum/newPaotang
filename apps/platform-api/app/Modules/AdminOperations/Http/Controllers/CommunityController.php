<?php

namespace App\Modules\AdminOperations\Http\Controllers;

use App\Modules\PublicSite\Services\CreatorPostService;
use App\Modules\Rbac\Services\PermissionService;
use App\Shared\Auth\AdminSessionContext;
use App\Shared\Auth\ApiErrorResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class CommunityController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly CreatorPostService $posts,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $context = $this->tenantContext($request, 'community.moderate');
        if ($context instanceof JsonResponse) {
            return $context;
        }
        $tenant = $context->activeTenantId();
        $request->validate([
            'queue' => ['required', 'in:reports,pending,all,history'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $queue = $request->input('queue');
        if ($queue === 'history') {
            $rows = DB::table('creator_decisions')->where('tenant_id', $tenant)
                ->select('post_id', 'report_id', 'admin_id', 'action', 'reason', 'created_at')
                ->orderByDesc('id')->simplePaginate(20);

            return response()->json(['data' => $rows->items(), 'more' => $rows->hasMorePages()]);
        }

        $posts = DB::table('creator_posts as p')->where('p.tenant_id', $tenant)
            ->leftJoin('creator_members as m', fn ($q) => $q->on('m.tenant_id', 'p.tenant_id')->on('m.customer_id', 'p.customer_id'))
            ->select('p.*', 'm.suspended_at');
        if ($queue === 'reports') {
            $posts->join('creator_reports as r', fn ($q) => $q->on('r.post_id', 'p.id')->on('r.tenant_id', 'p.tenant_id'))
                ->whereNull('r.resolved_at')->addSelect('r.id as report_id', 'r.target', 'r.reason', 'r.created_at as reported_at')
                ->orderBy('r.id');
        } elseif ($queue === 'pending') {
            $posts->whereNull('p.hidden_at')->whereNull('p.play_approved_at')->whereNull('m.suspended_at')->orderBy('p.id');
        } else {
            $posts->orderByDesc('p.id');
        }
        $rows = $posts->simplePaginate(15);
        $items = $rows->map(fn ($row) => $this->posts->resource($row, null) + [
            'report_id' => $row->report_id ?? null, 'target' => $row->target ?? null,
            'reason' => $row->reason ?? null, 'reported_at' => $row->reported_at ?? null,
            'hidden' => (bool) $row->hidden_at, 'suspended' => (bool) $row->suspended_at,
            'approved' => (bool) $row->play_approved_at,
        ]);

        return response()->json(['data' => $items, 'more' => $rows->hasMorePages()]);
    }

    public function image(Request $request, string $post, int $index): JsonResponse
    {
        $context = $this->tenantContext($request, 'community.moderate');
        if ($context instanceof JsonResponse) {
            return $context;
        }
        $bytes = $this->posts->moderationPhoto($context->activeTenantId(), $post, $index);

        return $bytes ? response()->json(['image' => 'data:image/webp;base64,'.base64_encode($bytes)])
            ->header('Cache-Control', 'private, no-store') : ApiErrorResponse::notFound($request);
    }

    public function decide(Request $request, string $post): JsonResponse
    {
        $context = $this->tenantContext($request, 'community.moderate');
        if ($context instanceof JsonResponse) {
            return $context;
        }
        $tenant = $context->activeTenantId();
        $input = $request->validate([
            'action' => ['required', 'in:approve,hide,restore,suspend,reinstate,dismiss'],
            'reason' => ['required', 'string', 'max:500'],
            'report_id' => ['required_if:action,dismiss', 'nullable', 'integer'],
        ]);

        return DB::transaction(function () use ($request, $context, $tenant, $post, $input) {
            $query = DB::table('creator_posts')->where('tenant_id', $tenant)->where('id', $post);
            $row = (clone $query)->lockForUpdate()->first();
            if (! $row) {
                return ApiErrorResponse::notFound($request);
            }
            $key = ['tenant_id' => $tenant, 'customer_id' => $row->customer_id];
            $action = $input['action'];
            if ($id = $input['report_id'] ?? null) {
                $report = DB::table('creator_reports')->where('tenant_id', $tenant)->where('id', $id)
                    ->where('post_id', $post)->whereNull('resolved_at');
                if (! in_array($action, ['hide', 'suspend', 'dismiss'], true) || ! $report->update(['resolved_at' => now()])) {
                    return ApiErrorResponse::notFound($request);
                }
            }
            if ($action === 'approve') {
                if ($row->hidden_at || DB::table('creator_members')->where($key)->whereNotNull('suspended_at')->exists()) {
                    return ApiErrorResponse::permissionDenied($request);
                }
                $query->update(['play_approved_at' => now()]);
            }
            if (in_array($action, ['hide', 'restore'], true)) {
                $query->update(['hidden_at' => $action === 'hide' ? now() : null, 'play_approved_at' => null]);
            }
            if (in_array($action, ['suspend', 'reinstate'], true)) {
                DB::table('creator_members')->upsert([$key + [
                    'suspended_at' => $action === 'suspend' ? now() : null,
                ]], array_keys($key), ['suspended_at']);
            }
            DB::table('creator_decisions')->insert($key + $input + [
                'post_id' => $post, 'admin_id' => $context->adminUser['id'],
            ]);

            return response()->json(['action' => $action]);
        });
    }

    private function tenantContext(Request $request, string $permissionCode): AdminSessionContext|JsonResponse
    {
        $context = $request->attributes->get('admin_session');

        if (! $context instanceof AdminSessionContext) {
            return ApiErrorResponse::authenticationRequired($request);
        }

        if ($context->activeScope() !== 'tenant' || $context->activeTenantId() === null || $context->activeTenantId() === '') {
            return ApiErrorResponse::permissionDenied($request);
        }

        if (! $this->permissions->adminHasPermission(
            $context->adminUser['id'],
            'tenant',
            $context->activeScopeId(),
            $permissionCode,
            $context->activeTenantId(),
        )) {
            return ApiErrorResponse::permissionDenied($request);
        }

        return $context;
    }

}
