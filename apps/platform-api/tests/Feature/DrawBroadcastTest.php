<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class DrawBroadcastTest extends TestCase
{
    use PartnerStoreFixtures;
    use RefreshDatabase;

    public function test_draw_links_are_updated_independently_and_validated(): void
    {
        $this->seedDefaultRbac();
        $session = $this->createCentralSession(['game.view', 'game.create', 'game.update']);
        $this->withToken($session['access_token']);
        $headers = ['X-Admin-Scope' => 'central'];
        $game = $this->postJson('/api/v1/admin/central/games', [
            'name' => 'Broadcast draw',
            'sale_start_at' => '2026-12-10T09:00:00+07:00',
            'close_at' => '2026-12-16T14:00:00+07:00',
            'draw_at' => '2026-12-16T15:00:00+07:00',
            'youtube_live_url' => 'https://www.youtube.com/live/M7lc1UVf-VE?si=tracking',
        ], $headers + ['Idempotency-Key' => 'draw-youtube-create'])
            ->assertCreated()
            ->assertJsonPath('youtube_live_url', 'https://www.youtube.com/watch?v=M7lc1UVf-VE');
        $path = '/api/v1/admin/central/games/'.$game->json('id');

        $this->patchJson($path, ['youtube_live_url' => 'https://youtube.com.example.test/live/M7lc1UVf-VE'],
            $headers + ['Idempotency-Key' => 'draw-youtube-invalid'])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['youtube_live_url']]]]);

        $this->patchJson($path, ['name' => 'Renamed draw'], $headers + ['Idempotency-Key' => 'draw-rename'])
            ->assertOk()
            ->assertJsonPath('youtube_live_url', 'https://www.youtube.com/watch?v=M7lc1UVf-VE');

        $this->patchJson($path, ['youtube_live_url' => 'https://youtu.be/dQw4w9WgXcQ'],
            $headers + ['Idempotency-Key' => 'draw-youtube-replace'])
            ->assertOk()
            ->assertJsonPath('youtube_live_url', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        $this->patchJson($path, ['youtube_live_url' => ''], $headers + ['Idempotency-Key' => 'draw-youtube-clear'])
            ->assertOk()
            ->assertJsonPath('youtube_live_url', null);
    }

    public function test_feed_moves_a_live_draw_into_the_three_newest_replays_when_published(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16T15:00:00+07:00'));
        $this->insertActivePartnerTenantWithDomain();
        $this->draw('active', 'closed', now()->addMinute(), 'https://www.youtube.com/watch?v=M7lc1UVf-VE');
        $this->draw('next', 'open', now()->addDays(15), 'https://www.youtube.com/watch?v=xxxxxxxxxxx');
        $this->draw('no_video', 'reward_published', now()->subDay());
        $this->draw('stale', 'closed', now()->subHours(2), 'https://www.youtube.com/watch?v=yyyyyyyyyyy');
        foreach (range(1, 4) as $index) {
            $this->draw('replay_'.$index, 'reward_published', now()->subDays($index + 1), 'https://www.youtube.com/watch?v=aaaaaaaaaa'.$index);
        }

        $endpoint = '/api/v1/public/games/broadcasts';
        $headers = ['X-Tenant-Host' => 'store.newpaotang.test'];
        $this->getJson($endpoint, $headers)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('current.game_id', 'active')
            ->assertJsonPath('current.status', 'scheduled')
            ->assertJsonPath('history.0.game_id', 'replay_1')
            ->assertJsonPath('history.2.game_id', 'replay_3')
            ->assertJsonCount(3, 'history');

        $this->travel(2)->minutes();
        $this->getJson($endpoint, $headers)->assertOk()
            ->assertJsonPath('current.game_id', 'active')
            ->assertJsonPath('current.status', 'live')
            ->assertJsonPath('current.youtube_url', 'https://www.youtube.com/watch?v=M7lc1UVf-VE');

        $this->publishResult('active');
        $this->getJson($endpoint, $headers)->assertOk()
            ->assertJsonPath('current.game_id', 'next')
            ->assertJsonPath('current.status', 'scheduled')
            ->assertJsonPath('history.0.game_id', 'active')
            ->assertJsonPath('history.0.youtube_url', 'https://www.youtube.com/watch?v=M7lc1UVf-VE')
            ->assertJsonPath('history.2.game_id', 'replay_2')
            ->assertJsonCount(3, 'history');
    }

    private function draw(string $id, string $status, Carbon $at, ?string $url = null): void
    {
        $this->insertGame($id, $status);
        DB::table('games')->where('id', $id)->update(['draw_at' => $at, 'youtube_live_url' => $url]);
        if ($status === 'reward_published') {
            $this->publishResult($id);
        }
    }

    private function publishResult(string $gameId): void
    {
        DB::table('reward_results')->insert([
            'id' => 'rwd_'.$gameId,
            'game_id' => $gameId,
            'status' => 'published',
            'version' => 1,
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
