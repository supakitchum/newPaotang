<?php

namespace App\Modules\PublicSite\Services;

use App\Models\Game;
use Illuminate\Database\Eloquent\Builder;

class DrawBroadcastService
{
    private const LIVE_WINDOW_MINUTES = 90;

    /** @return array{current: array|null, history: array} */
    public function broadcasts(): array
    {
        $now = now();
        $published = static fn (Builder $query) => $query->where('status', 'published');
        $configured = Game::query()->whereNotNull('youtube_live_url')->whereNotNull('draw_at');
        $pending = (clone $configured)
            ->whereIn('status', ['open', 'closed', 'reward_recorded', 'reward_checking', 'reward_verified'])
            ->whereDoesntHave('rewardResult', $published);

        $live = (clone $pending)
            ->where('draw_at', '>', $now->copy()->subMinutes(self::LIVE_WINDOW_MINUTES))
            ->where('draw_at', '<=', $now)
            ->orderByDesc('draw_at')
            ->orderByDesc('id')
            ->first();
        $current = $live ?? $pending->where('draw_at', '>', $now)->orderBy('draw_at')->orderBy('id')->first();
        $history = $configured
            ->where('draw_at', '<=', $now)
            ->when($current !== null, fn (Builder $query) => $query->whereKeyNot($current->id))
            ->whereHas('rewardResult', $published)
            ->orderByDesc('draw_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get()
            ->map(fn (Game $game): array => $this->resource($game, 'replay'))
            ->all();

        return [
            'current' => $current === null ? null : $this->resource($current, $live === null ? 'scheduled' : 'live'),
            'history' => $history,
        ];
    }

    private function resource(Game $game, string $status): array
    {
        return [
            'game_id' => (string) $game->id,
            'game_name' => (string) $game->name,
            'draw_at' => $game->draw_at->toISOString(),
            'youtube_url' => $game->youtube_live_url,
            'status' => $status,
        ];
    }
}
