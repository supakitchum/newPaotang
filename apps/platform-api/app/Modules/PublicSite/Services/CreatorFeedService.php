<?php

namespace App\Modules\PublicSite\Services;

use App\Modules\AdminOperations\Services\TenantAnnouncementService;
use App\Shared\Auth\CustomerSessionContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CreatorFeedService
{
    public function __construct(
        private readonly TenantAnnouncementService $announcements,
        private readonly CreatorPostService $posts,
    ) {
    }

    public function page(string $tenant, ?string $viewer, string $filter, int $limit, ?string $cursor): array
    {
        $creators = $this->announcements->activeCreators($tenant);
        $members = $this->posts->visible($tenant, $viewer);
        $following = DB::table('creator_follows')->where('tenant_id', $tenant)->where('customer_id', $viewer);
        if ($filter === 'following') {
            $creators->whereIn('metadata_json->number_mentions->source_name', (clone $following)->select('source_name'));
        }

        // Page the combined timeline before loading photos and localized news resources.
        $official = (clone $creators)->toBase()->selectRaw("id, updated_at as published_at, 'creator' as kind");
        $shared = (clone $members)->selectRaw("id, created_at as published_at, 'member' as kind");
        $timeline = match ($filter) {
            'members' => $shared,
            'creators', 'following' => $official,
            default => $official->unionAll($shared),
        };
        $page = DB::query()->fromSub($timeline, 'timeline')->orderByDesc('published_at')->orderByDesc('id');
        if ($cursor) {
            [$timestamp, $id] = explode(':', $cursor, 2);
            $date = Carbon::createFromTimestampUTC((int) $timestamp)->toIso8601String();
            $page->where(fn ($q) => $q->where('published_at', '<', $date)
                ->orWhere(fn ($q) => $q->where('published_at', $date)->where('id', '<', $id)));
        }
        $rows = $page->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $items = $creators->whereIn('id', $rows->where('kind', 'creator')->pluck('id'))->get()->keyBy('id');
        $posts = $members->whereIn('id', $rows->where('kind', 'member')->pluck('id'))->get()->keyBy('id');
        $names = $items->map(fn ($item) => $item->metadata_json['number_mentions']['source_name'] ?? '')->all();
        $followed = $viewer && $names ? $following->whereIn('source_name', $names)->pluck('source_name')->all() : [];

        $data = [];
        foreach ($rows as $row) {
            if ($row->kind === 'member') {
                if ($post = $posts->get($row->id)) {
                    $data[] = $this->posts->resource($post, $viewer);
                }
                continue;
            }
            if (! ($item = $items->get($row->id))) {
                continue;
            }
            $news = $this->announcements->publicResource($item);
            $mention = $news['metadata']['number_mentions'];
            $name = $mention['source_name'] ?? '';
            $data[] = [
                'id' => $item->id, 'kind' => 'creator', 'author' => $name ?: $news['title'],
                'published_at' => $news['updated_at'], 'body' => $news['summary'] ?: $news['title'],
                'images' => $news['image_full_url'] ? [$news['image_full_url']] : [],
                'numbers' => $mention['numbers'] ?? [], 'slug' => $news['slug'],
                'can_follow' => trim($name) !== '', 'following' => in_array($name, $followed, true),
            ];
        }
        $last = $rows->last();

        return ['data' => $data, 'meta' => [
            'has_more' => $hasMore,
            'next_cursor' => $hasMore ? Carbon::parse($last->published_at)->timestamp.':'.$last->id : null,
        ]];
    }

    public function follow(CustomerSessionContext $session, string $id, bool $follow): bool
    {
        $item = $this->announcements->activeCreators($session->tenantId())->whereKey($id)->first();
        $name = $item?->metadata_json['number_mentions']['source_name'] ?? '';
        if (trim($name) === '') {
            return false;
        }
        $key = ['tenant_id' => $session->tenantId(), 'customer_id' => $session->customerId(), 'source_name' => $name];
        if ($follow) {
            DB::table('creator_follows')->insertOrIgnore($key);
        } else {
            DB::table('creator_follows')->where($key)->delete();
        }

        return true;
    }
}
