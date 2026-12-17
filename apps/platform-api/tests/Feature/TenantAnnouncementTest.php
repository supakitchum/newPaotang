<?php

namespace Tests\Feature;

use App\Jobs\FanoutCustomerNotificationRecipientsJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class TenantAnnouncementTest extends TestCase
{
    use PartnerStoreFixtures;
    use RefreshDatabase;

    public function test_public_number_mentions_are_filtered_and_replaced_with_each_edit(): void
    {
        $this->seedDefaultRbac();
        $this->insertActivePartnerTenantWithDomain('par_numbers', 'ten_numbers', 'numbers.example.test');
        $this->insertActivePartnerTenantWithDomain('par_numbers_other', 'ten_numbers_other', 'other-numbers.example.test');
        $admin = $this->createTenantSession('ten_numbers', 'par_numbers', ['announcement.view', 'announcement.manage']);
        $headers = ['X-Admin-Scope' => 'tenant', 'X-Tenant-Id' => 'ten_numbers'];
        $endpoint = '/api/v1/admin/tenant/announcements';
        $public = 'http://numbers.example.test/api/v1/public/news';

        $created = $this->withToken($admin['access_token'])->postJson($endpoint, [
            'title' => 'Numbers from a creator',
            'slug' => 'numbers-from-a-creator',
            'status' => 'active',
            'metadata' => [
                'unrelated' => 'keep me',
                'number_mentions' => ['source' => 'creator', 'source_name' => 'Example creator', 'numbers' => ['07', '064']],
            ],
        ], $headers + ['Idempotency-Key' => 'number-mentions-create'])->assertCreated();

        $this->withToken($admin['access_token'])->postJson($endpoint, [
            'title' => 'Scheduled numbers',
            'status' => 'active',
            'display_start_at' => now()->addDay()->toISOString(),
            'metadata' => ['number_mentions' => ['source' => 'creator', 'numbers' => ['24']]],
        ], $headers + ['Idempotency-Key' => 'number-mentions-scheduled'])->assertCreated();

        $this->getJson($public.'?number_source=creator')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.metadata.number_mentions.numbers', ['07', '064']);
        $this->getJson($public.'?number_source=news')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('http://other-numbers.example.test/api/v1/public/news?number_source=creator')
            ->assertOk()->assertJsonCount(0, 'data');

        $editPath = $endpoint.'/'.$created->json('id');
        $this->withToken($admin['access_token'])->patchJson($editPath, [
            'metadata' => ['number_mentions' => ['source' => 'news', 'numbers' => ['08']]],
        ], $headers + ['Idempotency-Key' => 'number-mentions-replace'])->assertOk()
            ->assertJsonPath('metadata.unrelated', 'keep me')
            ->assertJsonPath('metadata.number_mentions.numbers', ['08']);
        $this->getJson($public.'?number_source=creator')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($public.'?number_source=news')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.url', '/news/numbers-from-a-creator');

        $this->withToken($admin['access_token'])->patchJson($editPath, [
            'metadata' => ['number_mentions' => ['source' => 'news', 'numbers' => [9, 'abcd']]],
        ], $headers + ['Idempotency-Key' => 'number-mentions-invalid'])->assertUnprocessable();

        $this->withToken($admin['access_token'])->patchJson($editPath, [
            'metadata' => ['number_mentions' => null],
        ], $headers + ['Idempotency-Key' => 'number-mentions-clear'])->assertOk();
        $this->getJson($public.'?number_source=news')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($public)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_tenant_admin_manages_announcements_and_public_reads_active_scheduled_news(): void
    {
        $this->seedDefaultRbac();
        $this->insertActivePartnerTenantWithDomain('par_ann', 'ten_ann', 'ann.example.test');
        $this->insertActivePartnerTenantWithDomain('par_other_ann', 'ten_other_ann', 'other-ann.example.test');
        $admin = $this->createTenantSession('ten_ann', 'par_ann', ['announcement.view', 'announcement.manage'], 'adm_ann', 'tenant-ann@example.test');
        $headers = [
            'X-Admin-Scope' => 'tenant',
            'X-Tenant-Id' => 'ten_ann',
        ];

        $future = $this->withToken($admin['access_token'])
            ->postJson('/api/v1/admin/tenant/announcements', [
                'title' => 'Future Promotion',
                'summary' => 'Future summary',
                'body' => 'Future body',
                'status' => 'active',
                'modal_enabled' => true,
                'display_start_at' => now()->addDay()->toISOString(),
                'sort_order' => 1,
            ], $headers + ['Idempotency-Key' => 'ann-create-future'])
            ->assertCreated()
            ->assertJsonPath('slug', 'future-promotion')
            ->json();

        $this->getJson('http://ann.example.test/api/v1/public/news')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('content_source_status', 'empty');

        $updated = $this->withToken($admin['access_token'])
            ->patchJson('/api/v1/admin/tenant/announcements/'.$future['id'], [
                'display_start_at' => now()->subMinute()->toISOString(),
                'display_end_at' => now()->addDay()->toISOString(),
                'important' => false,
            ], $headers + ['Idempotency-Key' => 'ann-update-future-active'])
            ->assertOk()
            ->assertJsonPath('title', 'Future Promotion')
            ->json();

        $this->getJson('http://ann.example.test/api/v1/public/news')
            ->assertOk()
            ->assertJsonPath('data.0.id', $updated['id'])
            ->assertJsonPath('data.0.cover', null)
            ->assertJsonPath('content_source_status', 'configured');

        $important = $this->withToken($admin['access_token'])
            ->postJson('/api/v1/admin/tenant/announcements', [
                'title' => 'Important QR News',
                'slug' => 'important-qr-news',
                'summary' => 'Important summary',
                'body' => "Line one\nLine two",
                'status' => 'active',
                'modal_enabled' => true,
                'important' => true,
                'display_start_at' => now()->subHour()->toISOString(),
                'sort_order' => 99,
            ], $headers + ['Idempotency-Key' => 'ann-create-important'])
            ->assertCreated()
            ->assertJsonPath('important', true)
            ->json();

        Storage::fake('lottery_images');

        $withImage = $this->withToken($admin['access_token'])
            ->post('/api/v1/admin/tenant/announcements/'.$important['id'].'/image', [
                'file' => UploadedFile::fake()->create('qr-guide.png', 32, 'image/png'),
            ], $headers)
            ->assertOk()
            ->assertJsonPath('id', $important['id'])
            ->json();

        $this->assertNotEmpty($withImage['image_full_url']);
        $this->assertNotEmpty($withImage['image_thumb_url']);
        $this->assertDatabaseCount('platform_assets', 2);
        $this->assertDatabaseHas('platform_assets', [
            'tenant_id' => 'ten_ann',
            'purpose' => 'tenant_announcement_image',
            'status' => 'committed',
        ]);

        $this->getJson('http://ann.example.test/api/v1/public/news/modal')
            ->assertOk()
            ->assertJsonPath('data.id', $important['id'])
            ->assertJsonPath('data.slug', 'important-qr-news')
            ->assertJsonPath('data.body', null);

        $this->getJson('http://ann.example.test/api/v1/public/news/important-qr-news')
            ->assertOk()
            ->assertJsonPath('id', $important['id'])
            ->assertJsonPath('body', "Line one\nLine two");

        $this->getJson('http://other-ann.example.test/api/v1/public/news/important-qr-news')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'news_not_found');

        $this->withToken($admin['access_token'])
            ->deleteJson('/api/v1/admin/tenant/announcements/'.$important['id'], [
                'reason' => 'Campaign ended',
            ], $headers + ['Idempotency-Key' => 'ann-delete-important'])
            ->assertNoContent();

        $this->assertDatabaseHas('tenant_announcements', [
            'id' => $important['id'],
            'status' => 'archived',
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'announcement.created', 'target_id' => $important['id']]);
        $this->assertSame(2, DB::table('platform_assets')->where('tenant_id', 'ten_ann')->where('purpose', 'tenant_announcement_image')->count());
    }

    public function test_customer_notification_requires_explicit_publish_transition_opt_in(): void
    {
        $this->seedDefaultRbac();
        $this->insertActivePartnerTenantWithDomain('par_ann_notify', 'ten_ann_notify', 'ann-notify.example.test');
        $admin = $this->createTenantSession(
            'ten_ann_notify',
            'par_ann_notify',
            ['announcement.view', 'announcement.manage'],
            'adm_ann_notify',
            'tenant-ann-notify@example.test',
        );
        $headers = [
            'X-Admin-Scope' => 'tenant',
            'X-Tenant-Id' => 'ten_ann_notify',
        ];
        Queue::fake();

        $this->withToken($admin['access_token'])
            ->postJson('/api/v1/admin/tenant/announcements', [
                'title' => 'Published without notification',
                'summary' => 'No customer notification requested.',
                'status' => 'active',
                'notify_customers' => false,
            ], $headers + ['Idempotency-Key' => 'ann-notify-active-off'])
            ->assertCreated();

        $draft = $this->withToken($admin['access_token'])
            ->postJson('/api/v1/admin/tenant/announcements', [
                'title' => 'Draft with notification selected',
                'summary' => 'The draft must not notify yet.',
                'status' => 'draft',
                'notify_customers' => true,
            ], $headers + ['Idempotency-Key' => 'ann-notify-draft'])
            ->assertCreated()
            ->json();

        $this->assertDatabaseCount('customer_notifications', 0);
        Queue::assertNotPushed(FanoutCustomerNotificationRecipientsJob::class);

        $published = $this->withToken($admin['access_token'])
            ->patchJson('/api/v1/admin/tenant/announcements/'.$draft['id'], [
                'status' => 'active',
                'notify_customers' => true,
            ], $headers + ['Idempotency-Key' => 'ann-notify-publish'])
            ->assertOk()
            ->json();

        $this->assertDatabaseHas('customer_notifications', [
            'tenant_id' => 'ten_ann_notify',
            'event_key' => 'content.news.published',
            'action_key' => 'news',
            'action_entity_id' => $published['slug'],
            'subject_type' => 'tenant_announcement',
            'subject_id' => $draft['id'],
        ]);
        Queue::assertPushed(FanoutCustomerNotificationRecipientsJob::class, 1);

        $this->withToken($admin['access_token'])
            ->patchJson('/api/v1/admin/tenant/announcements/'.$draft['id'], [
                'summary' => 'Editing active content must not resend.',
                'notify_customers' => true,
            ], $headers + ['Idempotency-Key' => 'ann-notify-active-edit'])
            ->assertOk();

        $this->assertDatabaseCount('customer_notifications', 1);
        Queue::assertPushed(FanoutCustomerNotificationRecipientsJob::class, 1);
    }
}
