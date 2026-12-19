<?php

namespace App\Modules\PublicSite\Services;

use App\Modules\StorageConnections\Services\RuntimeStorageService;
use App\Shared\Auth\CustomerSessionContext;
use App\Shared\Auth\StoreReviewAccount;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CreatorPostService
{
    private const STORAGE = RuntimeStorageService::ROUTE_CUSTOMER_COMMUNICATION_IMAGES;

    public function __construct(
        private readonly RuntimeStorageService $storage,
        private readonly StoreReviewAccount $reviewAccount,
    ) {
    }

    public function visible(string $tenant, ?string $viewer = null): Builder
    {
        return DB::table('creator_posts')->where('tenant_id', $tenant)
            ->whereNull('hidden_at')
            ->where(function ($query) use ($viewer) {
                $query->whereNotNull('play_approved_at');
                if (! \App\Shared\Http\SiamblendPlay::active()) {
                    $query->orWhere('requires_review', false);
                }
                if ($viewer) {
                    $query->orWhere('customer_id', $viewer);
                }
            })
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('creator_members')
                ->whereColumn('creator_members.tenant_id', 'creator_posts.tenant_id')
                ->whereColumn('creator_members.customer_id', 'creator_posts.customer_id')->whereNotNull('suspended_at'))
            ->when($viewer, fn ($q) => $q->whereNotExists(fn ($blocked) => $blocked->selectRaw('1')->from('creator_blocks')
                ->whereColumn('creator_blocks.tenant_id', 'creator_posts.tenant_id')
                ->where('creator_blocks.customer_id', $viewer)
                ->whereColumn('creator_blocks.blocked_id', 'creator_posts.customer_id')))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('customers')
                ->whereColumn('customers.id', 'creator_posts.customer_id')
                ->whereColumn('customers.tenant_id', 'creator_posts.tenant_id')
                ->where('customers.status', 'active'));
    }

    /** @param list<UploadedFile> $files */
    public function create(CustomerSessionContext $session, string $body, array $files): array
    {
        $id = 'cpo_'.Str::ulid();
        $tenant = $session->tenantId();
        $driver = $files ? $this->storage->driverForRoute(self::STORAGE) : null;
        $keys = [];
        try {
            foreach ($files as $index => $file) {
                $key = $this->storage->putUsingDriver(
                    self::STORAGE, "creator-posts/$tenant/$id/$index.webp",
                    $this->encodeImage($file), ['ContentType' => 'image/webp'], $driver,
                );
                $keys[] = $key;
                if (! $this->storage->existsUsingDriver(self::STORAGE, $key, $driver)) {
                    throw new RuntimeException('Could not store the photo.');
                }
            }

            $row = [
                'id' => $id, 'tenant_id' => $tenant, 'customer_id' => $session->customerId(),
                // Shared review credentials must never publish directly, even on the web.
                'requires_review' => \App\Shared\Http\SiamblendPlay::active() || $this->reviewAccount->matchesContext($session),
                'body' => $body, 'images' => json_encode($keys, JSON_THROW_ON_ERROR),
                'storage_driver' => $driver, 'created_at' => now(),
            ];
            DB::table('creator_posts')->insert($row);
        } catch (Throwable $error) {
            $this->storage->deleteUsingDriver(self::STORAGE, $keys, $driver);
            throw $error;
        }

        return $this->resource((object) $row, $session->customerId());
    }

    private function encodeImage(UploadedFile $file): string
    {
        // Only the re-encoded pixels are served. Drop EXIF, including GPS, and any appended data.
        $size = @getimagesize($file->getRealPath());
        if (! $size || $size[0] * $size[1] > 20_000_000 ||
            ! ($image = @imagecreatefromstring($file->get()))) {
            throw ValidationException::withMessages(['images' => ['Invalid or oversized image.']]);
        }
        $scale = min(1, 1600 / max($size[0], $size[1]));
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
        ob_start();
        try {
            $ok = imagewebp($canvas, null, 84);
        } finally {
            $bytes = ob_get_clean();
        }
        if (! $ok || ! $bytes) {
            throw new RuntimeException('Could not encode the photo.');
        }

        return $bytes;
    }

    public function resource(object $post, ?string $viewer): array
    {
        $alias = hash_hmac('sha256', 'community:'.$post->tenant_id.':'.$post->customer_id, config('app.key'));
        $images = [];
        foreach (json_decode($post->images, true) as $i => $key) {
            $images[] = "/api/v1/public/creator-posts/$post->id/images/$i";
        }

        if ($viewer !== null && ($post->requires_review || \App\Shared\Http\SiamblendPlay::active())
            && empty($post->play_approved_at)) {
            return [
                'id' => $post->id, 'pending' => true, 'mine' => true, 'author' => strtoupper(substr($alias, 0, 8)),
                'published_at' => Carbon::parse($post->created_at)->toISOString(),
            ];
        }

        return [
            'id' => $post->id, 'kind' => 'member', 'author' => strtoupper(substr($alias, 0, 8)),
            'mine' => $viewer === $post->customer_id, 'body' => $post->body,
            'images' => $images, 'published_at' => Carbon::parse($post->created_at)->toISOString(),
        ];
    }

    public function photo(string $tenant, string $post, int $index): ?string
    {
        $row = $this->visible($tenant)->where('id', $post)->first();
        return $this->readPhoto($row, $index);
    }

    public function moderationPhoto(string $tenant, string $post, int $index): ?string
    {
        return $this->readPhoto(DB::table('creator_posts')->where('tenant_id', $tenant)->where('id', $post)->first(), $index);
    }

    private function readPhoto(?object $row, int $index): ?string
    {
        $key = $row ? json_decode($row->images, true)[$index] ?? null : null;

        return $key ? $this->storage->getUsingDriver(self::STORAGE, $key, $row->storage_driver) : null;
    }

    // Called for both individual removals and account erasure.
    public function remove(string $tenant, string $customer, ?string $id = null): bool
    {
        $query = DB::table('creator_posts')->where('tenant_id', $tenant)->where('customer_id', $customer)
            ->when($id !== null, fn ($q) => $q->where('id', $id));
        $removed = false;
        foreach ($query->lazyById(100) as $post) {
            if (! (clone $query)->where('id', $post->id)->delete()) {
                continue;
            }
            $removed = true;
            DB::afterCommit(fn () => $this->storage->deleteUsingDriver(
                self::STORAGE, json_decode($post->images, true), $post->storage_driver,
            ));
        }

        return $removed;
    }
}
