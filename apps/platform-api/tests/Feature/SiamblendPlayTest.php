<?php

namespace Tests\Feature;

use Database\Seeders\DefaultRbacMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class SiamblendPlayTest extends TestCase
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

    public function test_community_migration_only_grants_active_tenant_owners_and_is_repeatable(): void
    {
        $permission = DB::table('permissions')->where('scope_type', 'tenant')->where('code', 'community.moderate')->sole();
        $menu = DB::table('admin_menus')->where('scope_type', 'tenant')->where('code', 'community')->sole();
        $this->assertSame($permission->code, $menu->required_permission_code);
        $this->assertSame('/admin/tenant/community', $menu->route);

        foreach (['owner', 'owner_partner', 'operator', 'inactive'] as $code) {
            DB::table('roles')->insert([
                'id' => 'rol_'.$code, 'scope_type' => 'tenant', 'name' => $code,
                'tenant_id' => $code === 'inactive' ? 'ten_other' : 'ten_feed',
                'code' => $code === 'inactive' ? 'owner' : $code,
                'status' => $code === 'inactive' ? 'inactive' : 'active',
            ]);
        }
        $seeder = new DefaultRbacMenuSeeder;
        $seeder->installCommunity();
        $seeder->installCommunity();
        $owners = ['rol_owner', 'rol_owner_partner'];
        $this->assertEqualsCanonicalizing($owners, DB::table('role_permissions')->where('permission_id', $permission->id)->pluck('role_id')->all());
        $this->assertEqualsCanonicalizing($owners, DB::table('role_menus')->where('menu_id', $menu->id)->pluck('role_id')->all());
    }

    private function accepted(string $token): self
    {
        $this->withToken($token)->postJson(self::HOST.'/api/v1/customer/creator-rules', [
            'version' => '2026-12-18', 'accepted' => true,
        ])->assertOk();

        return $this;
    }

    public static function channels(): iterable
    {
        yield 'Google Play' => [['X-Siamblend-Channel' => 'android-play-v1']];
        yield 'App Store' => [['X-Siamblend-Channel' => 'ios-store-v1']];
    }

    private const BO = '/api/v1/admin/tenant/community';
    private const ADMIN = ['X-Admin-Scope' => 'tenant', 'X-Tenant-Id' => 'ten_feed'];

    #[DataProvider('channels')]
    public function test_channel_rejects_transactions_for_everyone_and_preserves_standard_routes(array $channel): void
    {
        $path = self::HOST.'/api/v1/';
        $token = $this->issueCustomerToken('ten_feed');
        foreach (['public/activities', 'public/stock/search', 'public/news/modal', 'customer/cart', 'customer/wallet', 'customer/notifications'] as $url) {
            $this->getJson($path.$url, $channel)->assertForbidden()->assertJsonPath('error.code', 'channel_unavailable');
            $this->withToken($token)->getJson($path.$url, $channel)->assertForbidden();
        }
        $this->patchJson($path.'customer/profile', ['reward_payout_bank_account' => []], $channel)
            ->assertForbidden()->assertJsonPath('error.code', 'channel_unavailable');
        $this->getJson($path.'public/results/live/latest', $channel)->assertForbidden();
        $this->postJson($path.'customer/checkout', [], $channel)->assertForbidden();
        $this->postJson($path.'customer/notification-devices', [], $channel)->assertForbidden();
        $this->getJson($path.'public/activities')->assertOk();
        $this->getJson($path.'public/mobile/bootstrap', $channel)->assertOk()
            ->assertHeader('X-Siamblend-Channel', $channel['X-Siamblend-Channel'])
            ->assertJsonPath('data.features.lottery_sales', false)
            ->assertJsonPath('data.mobile.feature_flags.customer_wallet', false)
            ->assertJsonPath('data.mobile.feature_flags.affiliate', false);
        $this->getJson($path.'public/results/history', $channel)->assertOk();
    }

    #[DataProvider('channels')]
    public function test_news_needs_explicit_review_with_source_and_loses_approval_on_edit(array $channel): void
    {
        $this->seedDefaultRbac();
        $editor = $this->createTenantSession('ten_feed', 'par_feed', ['announcement.manage', 'announcement.view']);
        $this->withToken($editor['access_token']);
        $path = '/api/v1/admin/tenant/announcements';
        $list = self::HOST.'/api/v1/public/news';
        $id = $this->postJson($path, [
            'title' => 'Draw notes', 'slug' => 'draw-notes', 'status' => 'active',
            'metadata' => ['url' => '/internal-note', 'number_mentions' => ['source' => 'creator', 'numbers' => ['07']]],
        ], self::ADMIN + ['Idempotency-Key' => 'play-news-create'])->assertCreated()->json('id');
        $this->getJson($list, $channel)->assertJsonCount(0, 'data');
        $this->getJson($list.'/draw-notes', $channel)->assertNotFound();
        $this->getJson(self::PUBLIC_URL, $channel)->assertJsonCount(0, 'data');
        $this->getJson($list)->assertJsonCount(1, 'data');
        $path .= '/'.$id;
        $approval = ['approve_play' => true, 'play_source' => 'Local newsroom'];
        $this->patchJson($path, $approval + ['body' => 'เติมเงิน'], self::ADMIN + ['Idempotency-Key' => 'play-news-unsafe'])->assertUnprocessable();
        $this->patchJson($path, $approval + ['metadata' => ['url' => '/buy']], self::ADMIN + ['Idempotency-Key' => 'play-news-link'])->assertUnprocessable();
        $this->patchJson($path, $approval, self::ADMIN + ['Idempotency-Key' => 'play-news-approve'])->assertOk();
        $this->getJson($list, $channel)->assertJsonPath('data.0.play_source', 'Local newsroom')->assertJsonMissingPath('data.0.metadata.url');
        $this->getJson($list.'/draw-notes', $channel)->assertOk();
        $this->getJson(self::PUBLIC_URL, $channel)->assertJsonCount(1, 'data');
        $this->patchJson($path, ['title' => 'Edited'], self::ADMIN + ['Idempotency-Key' => 'play-news-edit'])->assertOk();
        $this->getJson($list, $channel)->assertJsonCount(0, 'data');
        $this->getJson($list)->assertJsonCount(1, 'data');
    }

    #[DataProvider('channels')]
    public function test_community_rules_moderation_reports_blocks_and_photos(array $channel): void
    {
        Storage::fake(config('lottery_images.disk', 'lottery_images'));
        $this->seedDefaultRbac();
        $mod = $this->createTenantSession('ten_feed', 'par_feed', ['community.moderate'])['access_token'];
        $editor = $this->createTenantSession('ten_feed', 'par_feed', ['announcement.manage'], 'adm_edit', 'edit@example.test')['access_token'];
        $foreign = $this->createTenantSession('ten_other', 'par_other', ['community.moderate'], 'adm_other', 'other@example.test')['access_token'];
        $author = $this->issueCustomerToken('ten_feed', 'cus_author');
        $reader = $this->issueCustomerToken('ten_feed', 'cus_reader');
        $rules = self::HOST.'/api/v1/customer/creator-rules';
        $this->withToken($author)->getJson($rules, $channel)->assertOk()->assertJsonPath('accepted', false);
        $this->postJson($rules, ['accepted' => true, 'version' => 'expired'], $channel)->assertUnprocessable();
        $this->postJson(self::MEMBER_URL, ['body' => 'Hello'], $channel)->assertForbidden()->assertJsonPath('error.code', 'rules_required');
        $this->accepted($author)->getJson($rules, $channel)->assertJsonPath('accepted', true);
        $id = $this->post(self::MEMBER_URL, ['body' => 'Hello', 'images' => [
            UploadedFile::fake()->image('photo.jpg'),
        ]], $channel + ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('pending', true)->json('id');
        $this->getJson(self::MEMBER_URL, $channel)->assertJsonPath('data.0.pending', true)
            ->assertJsonMissingPath('data.0.body')->assertJsonMissingPath('data.0.images');
        $url = self::MEMBER_URL.'/'.$id;
        $photo = self::PUBLIC_URL.'/'.$id.'/images/0';
        $this->getJson(self::PUBLIC_URL, $channel)->assertJsonCount(0, 'data');
        $this->get($photo, $channel)->assertNotFound();
        $this->get($photo)->assertNotFound();
        $this->getJson(self::PUBLIC_URL)->assertJsonCount(0, 'data');
        $this->withToken($editor)->getJson(self::BO.'?queue=pending', self::ADMIN)->assertForbidden();
        $other = ['X-Admin-Scope' => 'tenant', 'X-Tenant-Id' => 'ten_other'];
        $this->withToken($foreign)->getJson(self::BO.'/'.$id.'/images/0', $other)->assertNotFound();
        $this->postJson(self::BO.'/'.$id, ['action' => 'hide', 'reason' => 'test'], $other)->assertNotFound();
        $this->withToken($mod)->getJson(self::BO.'?queue=pending', self::ADMIN)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson(self::BO.'/'.$id.'/images/0', self::ADMIN)->assertOk()->assertJsonStructure(['image']);
        $this->postJson(self::BO.'/'.$id, ['action' => 'approve', 'reason' => 'Reviewed photo'], self::ADMIN)->assertOk();
        $this->get($photo, $channel)->assertOk();
        $this->withToken($author)->postJson($url.'/block', [], $channel)->assertNotFound();
        $this->withToken($reader)->getJson(self::MEMBER_URL, $channel)->assertJsonCount(1, 'data');
        foreach (['post', 'user'] as $target) {
            $this->postJson($url.'/reports', ['target' => $target, 'reason' => 'spam'], $channel)->assertOk();
        }
        $this->postJson($url.'/block', ['author_id' => 'cus_reader'], $channel)->assertOk();
        $this->getJson(self::MEMBER_URL.'?filter=members&limit=1', $channel)->assertJsonCount(0, 'data');
        $this->getJson(self::PUBLIC_URL, $channel)->assertJsonCount(1, 'data');
        $reports = $this->withToken($mod)->getJson(self::BO.'?queue=reports', self::ADMIN)->assertOk()->assertJsonCount(2, 'data');
        foreach (['hide', 'suspend'] as $i => $action) {
            $this->postJson(self::BO.'/'.$id, [
                'report_id' => $reports->json('data.'.$i.'.report_id'), 'action' => $action, 'reason' => 'Verified abuse',
            ], self::ADMIN)->assertOk();
            $this->get($photo)->assertNotFound();
        }
        $this->getJson(self::BO.'?queue=history', self::ADMIN)->assertOk()->assertJsonCount(3, 'data');
        $this->getJson(self::BO.'?queue=reports', self::ADMIN)->assertJsonCount(0, 'data');
        $this->getJson(self::PUBLIC_URL)->assertJsonCount(0, 'data');
        $this->withToken($author)->postJson(self::MEMBER_URL, ['body' => 'again'], $channel)
            ->assertForbidden()->assertJsonPath('error.code', 'community_suspended');
    }
}
