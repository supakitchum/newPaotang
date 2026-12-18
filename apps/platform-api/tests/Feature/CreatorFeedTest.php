<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class CreatorFeedTest extends TestCase
{
    use PartnerStoreFixtures;
    use RefreshDatabase;

    private const HOST = 'http://feed.example.test';
    private const PUBLIC_URL = self::HOST.'/api/v1/public/creator-posts';
    private const MEMBER_URL = self::HOST.'/api/v1/customer/creator-posts';
    private const OTHER = 'http://other.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertActivePartnerTenantWithDomain('par_feed', 'ten_feed', 'feed.example.test');
        $this->insertActivePartnerTenantWithDomain('par_other', 'ten_other', 'other.example.test');
    }

    private function accepted(string $token): self
    {
        $this->withToken($token)->postJson(self::HOST.'/api/v1/customer/creator-rules', [
            'version' => '2026-12-18', 'accepted' => true,
        ])->assertOk();

        return $this;
    }

    public function test_text_posts_are_public_without_account_details_and_paged_with_a_stable_cursor(): void
    {
        $this->postJson(self::MEMBER_URL, ['body' => 'test'])->assertUnauthorized();
        $this->freezeSecond();
        $this->accepted($this->issueCustomerToken('ten_feed', 'cus_'.bin2hex(random_bytes(6))));
        foreach (['first', 'second', 'third'] as $body) {
            $this->postJson(self::MEMBER_URL, ['body' => $body, 'kind' => 'creator', 'author' => 'fake'])
                ->assertCreated()->assertJsonPath('kind', 'member')->assertJsonPath('mine', true);
        }
        $first = $this->getJson(self::PUBLIC_URL.'?limit=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'third')->assertJsonPath('data.0.mine', false)
            ->assertJsonMissingPath('data.0.customer_id')->assertJsonMissingPath('data.0.phone');
        $this->assertNotSame('fake', $first->json('data.0.author'));
        $this->assertSame($first->json('data.0.author'), $first->json('data.1.author'));
        $this->postJson(self::MEMBER_URL, ['body' => 'new'])->assertCreated();
        $this->getJson(self::PUBLIC_URL.'?limit=2&cursor='.$first->json('meta.next_cursor'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'first')->assertJsonPath('meta.has_more', false);
        $this->getJson(self::PUBLIC_URL.'?cursor=bad')->assertUnprocessable();
        $this->getJson(self::OTHER.'/api/v1/public/creator-posts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::OTHER.'/api/v1/customer/creator-posts')->assertForbidden();
        $this->getJson(self::MEMBER_URL)->assertOk()->assertJsonPath('data.0.mine', true);
    }

    public function test_only_active_creators_are_followable_and_following_is_personal(): void
    {
        foreach (['lotus', 'old', 'future', 'news', 'other', 'draft'] as $id) {
            DB::table('tenant_announcements')->insert([
                'id' => $id, 'slug' => $id, 'title' => $id, 'tenant_id' => $id === 'other' ? 'ten_other' : 'ten_feed',
                'status' => $id === 'draft' ? 'draft' : 'active',
                'display_start_at' => $id === 'future' ? now()->addDay() : null,
                'display_end_at' => $id === 'old' ? now()->subDay() : null,
                'metadata_json' => json_encode(['number_mentions' => [
                    'source' => $id === 'news' ? 'news' : 'creator', 'source_name' => 'Lotus', 'numbers' => ['07', '001'],
                ]]),
                'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
            ]);
        }
        $this->getJson(self::PUBLIC_URL)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.numbers', ['07', '001'])->assertJsonPath('data.0.slug', 'lotus');
        $this->getJson(self::PUBLIC_URL.'?filter=following')->assertUnauthorized();
        $token = $this->issueCustomerToken('ten_feed', 'cus_'.bin2hex(random_bytes(6)));
        $this->accepted($token)->postJson(self::MEMBER_URL, ['body' => 'member'])->assertCreated();
        $first = $this->getJson(self::MEMBER_URL.'?limit=1')->assertOk()->assertJsonPath('data.0.kind', 'member');
        $this->getJson(self::MEMBER_URL.'?cursor='.$first->json('meta.next_cursor'))->assertOk()
            ->assertJsonPath('data.0.kind', 'creator');
        $this->getJson(self::MEMBER_URL.'?filter=members')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::MEMBER_URL.'?filter=creators')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson(self::MEMBER_URL.'/old/follow', ['following' => true])->assertNotFound();
        $this->postJson(self::MEMBER_URL.'/lotus/follow', ['following' => true])->assertOk();
        $this->getJson(self::MEMBER_URL.'?filter=following')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.following', true);
        $this->withToken($this->issueCustomerToken('ten_feed', 'cus_second'))
            ->getJson(self::MEMBER_URL.'?filter=following')->assertOk()->assertJsonCount(0, 'data');
        $this->accepted($token)->postJson(self::MEMBER_URL.'/lotus/follow', ['following' => false])->assertOk();
        $this->getJson(self::MEMBER_URL.'?filter=following')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_photos_are_reencoded_tenant_scoped_and_removed_only_by_owner(): void
    {
        $disk = Storage::fake(config('lottery_images.disk', 'lottery_images'));
        $token = $this->issueCustomerToken('ten_feed', 'cus_'.bin2hex(random_bytes(6)));
        $result = $this->accepted($token)->post(self::MEMBER_URL, ['images' => [
            UploadedFile::fake()->image('one.jpg', 60, 30), UploadedFile::fake()->image('two.png'),
        ]], ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(2, 'images');
        $this->assertCount(2, $disk->allFiles());
        $url = $result->json('images.0');
        $this->get(self::HOST.$url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(self::OTHER.$url)->assertNotFound();
        $path = self::MEMBER_URL.'/'.$result->json('id');
        $this->withToken($this->issueCustomerToken('ten_feed', 'cus_second'))->deleteJson($path)->assertNotFound();
        $this->withToken($token)->deleteJson($path)->assertNoContent();
        $this->get(self::HOST.$url)->assertNotFound();
        $this->assertCount(0, $disk->allFiles());
    }

    public function test_post_limit_is_per_account_and_pin_is_required(): void
    {
        $author = 'cus_'.bin2hex(random_bytes(6));
        $this->accepted($this->issueCustomerToken('ten_feed', $author));
        for ($i = 0; $i < 6; $i++) {
            $this->postJson(self::MEMBER_URL, ['body' => 'Message '.$i])->assertCreated();
        }
        $this->postJson(self::MEMBER_URL, ['body' => 'Blocked'])->assertStatus(429);
        $other = 'cus_'.bin2hex(random_bytes(6));
        $this->accepted($this->issueCustomerToken('ten_feed', $other))
            ->postJson(self::MEMBER_URL, ['body' => 'Different member'])->assertCreated();
        DB::table('customer_auth_sessions')->where('customer_id', $other)->update(['pin_verified_at' => null]);
        $this->postJson(self::MEMBER_URL, ['body' => 'Locked'])->assertForbidden()->assertJsonPath('error.code', 'pin_required');
        $this->assertDatabaseCount('creator_posts', 7);
    }

    public function test_invalid_posts_are_rejected_and_news_switch_applies(): void
    {
        $this->accepted($this->issueCustomerToken('ten_feed', 'cus_'.bin2hex(random_bytes(6))));
        $this->postJson(self::MEMBER_URL, ['body' => '   '])->assertUnprocessable();
        $this->postJson(self::MEMBER_URL, ['body' => str_repeat('ก', 1501)])->assertUnprocessable();
        foreach ([
            [UploadedFile::fake()->createWithContent('fake.png', 'not an image')],
            [UploadedFile::fake()->image('big.jpg')->size(5121)],
            array_fill(0, 7, UploadedFile::fake()->image('many.jpg')),
        ] as $images) {
            $this->post(self::MEMBER_URL, ['images' => $images], ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $this->assertDatabaseCount('creator_posts', 0);
        DB::table('partner_tenant_feature_flags')->insert([
            'id' => 'flag_news', 'tenant_id' => 'ten_feed', 'feature_key' => 'news', 'enabled' => false,
        ]);
        $this->getJson(self::PUBLIC_URL)->assertNotFound();
        $this->postJson(self::MEMBER_URL, ['body' => 'hidden'])->assertNotFound();
    }
}
