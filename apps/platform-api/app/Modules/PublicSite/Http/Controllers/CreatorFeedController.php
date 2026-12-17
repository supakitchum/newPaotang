<?php

namespace App\Modules\PublicSite\Http\Controllers;

use App\Models\PartnerTenantFeatureFlag;
use App\Modules\PartnerStore\Services\PartnerStoreService;
use App\Modules\PublicSite\Services\CreatorFeedService;
use App\Modules\PublicSite\Services\CreatorPostService;
use App\Shared\Auth\ApiErrorResponse;
use App\Shared\Auth\CustomerSessionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

class CreatorFeedController extends Controller
{
    public function __construct(
        private readonly PartnerStoreService $store,
        private readonly CreatorFeedService $feed,
        private readonly CreatorPostService $posts,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        if ($tenant instanceof JsonResponse) {
            return $tenant;
        }
        $input = $request->validate([
            'limit' => ['sometimes', 'integer', 'between:1,30'],
            'filter' => ['sometimes', 'in:all,members,creators,following'],
            'cursor' => ['nullable', 'string', 'regex:/\A[0-9]{1,11}:[A-Za-z0-9_-]{1,30}\z/'],
        ]);
        $viewer = $request->attributes->get('customer_session')?->customerId();
        $filter = $input['filter'] ?? 'all';
        if ($filter === 'following' && ! $viewer) {
            return ApiErrorResponse::authenticationRequired($request);
        }

        return response()->json($this->feed->page(
            $tenant, $viewer, $filter, (int) ($input['limit'] ?? 10), $input['cursor'] ?? null,
        ))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $session = $this->member($request);
        if ($session instanceof JsonResponse) {
            return $session;
        }
        $input = $request->validate([
            'body' => ['nullable', 'string', 'max:1500', 'required_without:images'],
            'images' => ['sometimes', 'array', 'list', 'min:1', 'max:6'],
            'images.*' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
        ]);
        $body = trim($input['body'] ?? '');
        if ($body === '' && empty($input['images'])) {
            return ApiErrorResponse::validationFailed($request, ['body' => ['Add text or photos.']]);
        }

        return response()->json($this->posts->create($session, $body, $input['images'] ?? []), 201);
    }

    public function image(Request $request, string $post, int $index): JsonResponse|Response
    {
        $tenant = $this->tenant($request);
        if ($tenant instanceof JsonResponse) {
            return $tenant;
        }
        $bytes = $this->posts->photo($tenant, $post, $index);

        return $bytes ? response($bytes, 200, [
            'Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-cache',
        ]) : ApiErrorResponse::notFound($request);
    }

    public function destroy(Request $request, string $post): JsonResponse
    {
        $session = $this->member($request);
        if ($session instanceof JsonResponse) {
            return $session;
        }

        return $this->posts->remove($session->tenantId(), $session->customerId(), $post)
            ? response()->json([], 204) : ApiErrorResponse::notFound($request);
    }

    public function follow(Request $request, string $post): JsonResponse
    {
        $session = $this->member($request);
        if ($session instanceof JsonResponse) {
            return $session;
        }
        $request->validate(['following' => ['required', 'boolean']]);
        $following = $request->boolean('following');

        return $this->feed->follow($session, $post, $following)
            ? response()->json(['following' => $following]) : ApiErrorResponse::notFound($request);
    }

    private function member(Request $request): CustomerSessionContext|JsonResponse
    {
        $session = $request->attributes->get('customer_session');
        if (! $session instanceof CustomerSessionContext) {
            return ApiErrorResponse::authenticationRequired($request);
        }
        $tenant = $this->tenant($request);

        if ($tenant instanceof JsonResponse) {
            return $tenant;
        }

        $action = $request->route()->getActionMethod();
        $key = 'creator-write:'.$tenant.':'.$session->customerId().':'.$action;
        if (RateLimiter::increment($key, 60) > ($action === 'store' ? 6 : 30)) {
            return ApiErrorResponse::make($request, 429, 'rate_limited', 'Please try again later.');
        }

        return $session;
    }

    private function tenant(Request $request): string|JsonResponse
    {
        $tenant = $request->attributes->get('customer_session')?->tenantId();
        if (! $tenant) {
            $result = $this->store->tenantContextForRequest($request, true);
            if (isset($result['error'])) {
                $error = $result['error'];

                return ApiErrorResponse::make($request, $error['status'], $error['code'], $error['message']);
            }
            $tenant = $result['context']['tenant_id'];
        }
        $disabled = PartnerTenantFeatureFlag::query()->forTenant($tenant)
            ->whereIn('feature_key', ['news', 'announcements'])->where('enabled', false)->exists();

        return $disabled ? ApiErrorResponse::notFound($request) : $tenant;
    }
}
