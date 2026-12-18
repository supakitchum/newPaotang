<?php

namespace Tests\Feature;

use App\Models\LotteryImageBackgroundAssetSet;
use App\Models\PlatformAsset;
use App\Models\StockItem;
use App\Modules\CentralStock\Services\LotteryImageGenerator;
use App\Modules\StorageConnections\Services\RuntimeStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class LotteryImageLegacyProfileTest extends TestCase
{
    use PartnerStoreFixtures;
    use RefreshDatabase;

    private string $assetRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assetRoot = storage_path('framework/testing/legacy-lottery/'.Str::random(8));
        config(['lottery_images.asset_root' => $this->assetRoot, 'lottery_images.render_profile' => 'legacy-v1']);
        $this->insertGame('gam_legacy_profile', 'open');
        foreach (['odd', 'even', 'charity'] as $type) {
            $this->png('games/gam_legacy_profile/backgrounds/v1/'.$type.'/001.png', 2798, 1372, [250, 250, 250]);
        }
        $this->png('system/v1/beside/001.png', 214, 1372, [230, 20, 20]);
        $this->png('system/v1/number/1.png', 25, 20, [20, 220, 20]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->assetRoot);
        parent::tearDown();
    }

    public function test_original_aspect_ratio_and_native_beside_order_are_preserved_for_all_set_types(): void
    {
        foreach (['odd', 'even', 'charity'] as $type) {
            $images = app(LotteryImageGenerator::class);
            $full = $images->renderCentralImage($this->stock($type), 'full');
            $thumb = $images->renderCentralImage($this->stock($type), 'thumb');
            $this->assertSame([450, 221], array_slice(getimagesizefromstring($full), 0, 2));
            $this->assertSame([280, 137], array_slice(getimagesizefromstring($thumb), 0, 2));
            $image = imagecreatefromstring($full);
            $this->assertColor($image, 15, 100, [230, 20, 20]);
            $this->assertColor($image, 37, 100, [250, 250, 250]);
            $this->assertColor($image, 240, 24, [20, 220, 20]);
            $this->assertColor($image, 240, 40, [250, 250, 250]);
            imagedestroy($image);
        }
        $this->assertSame(0, DB::table('stock_items')->count());
    }

    public function test_registered_original_is_used_instead_of_the_stretched_full_variant(): void
    {
        $original = file_get_contents($this->assetRoot.'/games/gam_legacy_profile/backgrounds/v1/odd/001.png');
        $storage = new class($original) extends RuntimeStorageService {
            public array $reads = [];

            public function __construct(private readonly string $original) {}

            public function driverForRoute(string $routeKey): string
            {
                return self::DRIVER_LOCAL;
            }

            public function existsUsingDriver(string $routeKey, string $key, ?string $driver = null): bool
            {
                return $key === 'lottery-image-assets/legacy/source.png';
            }

            public function getUsingDriver(string $routeKey, string $key, ?string $driver = null): ?string
            {
                $this->reads[] = $key;

                return $key === 'lottery-image-assets/legacy/source.png' ? $this->original : null;
            }
        };
        PlatformAsset::query()->create([
            'id' => 'ast_legacy_source', 'scope_type' => 'central', 'purpose' => 'lottery_background_source',
            'file_name' => 'source.png', 'content_type' => 'image/png', 'size_bytes' => strlen($original),
            'status' => 'committed', 'storage_key' => 'lottery-image-assets/legacy/source.png',
        ]);
        LotteryImageBackgroundAssetSet::query()->create([
            'id' => 'bg_legacy_source', 'game_id' => 'gam_legacy_profile', 'version' => 'v1',
            'set_type' => 'odd', 'position' => 1, 'status' => 'ready',
            'source_asset_id' => 'ast_legacy_source', 'full_asset_id' => 'ast_legacy_source', 'thumb_asset_id' => 'ast_legacy_source',
            'source_storage_path' => 'lottery-image-assets/legacy/source.png',
            'full_storage_path' => 'lottery-image-assets/legacy/full.webp',
            'thumb_storage_path' => 'lottery-image-assets/legacy/thumb.webp',
            'metadata_json' => ['storage_driver' => 'local'],
        ]);
        $bytes = (new LotteryImageGenerator($storage))->renderCentralImage($this->stock('odd'), 'full');
        $this->assertSame([450, 221], array_slice(getimagesizefromstring($bytes), 0, 2));
        $this->assertSame(['lottery-image-assets/legacy/source.png'], $storage->reads);
    }

    public function test_legacy_preview_and_layout_do_not_overwrite_standard_settings_or_stock(): void
    {
        $this->seedDefaultRbac();
        $central = $this->createCentralSession(['asset.manage', 'stock.view'], 'adm_legacy_layout', 'legacy-layout@example.test');
        $old = DB::table('platform_system_settings')->where('key', LotteryImageGenerator::LAYOUT_SETTING_KEY)->first();
        $headers = ['X-Admin-Scope' => 'central'];
        $this->withToken($central['access_token'])->getJson('/api/v1/admin/central/lottery-images/layout', $headers)
            ->assertOk()->assertJsonPath('key', LotteryImageGenerator::LEGACY_LAYOUT_SETTING_KEY)
            ->assertJsonPath('layout.number_digits.y', 23)->assertJsonPath('layout.emoji_1.width', 24)
            ->assertJsonPath('layout.beside.height', 1372);
        $beforeStocks = DB::table('stock_items')->count();
        $this->withToken($central['access_token'])->postJson('/api/v1/admin/central/lottery-images/preview', [
            'game_id' => 'gam_legacy_profile', 'set_type' => 'even', 'lottery_number' => '111111',
            'layout' => LotteryImageGenerator::defaultLayout(),
        ], $headers)->assertOk()->assertJsonPath('width', 450)->assertJsonPath('height', 221);
        $this->assertSame($beforeStocks, DB::table('stock_items')->count());
        $this->assertSame(0, DB::table('platform_system_settings')->where('key', LotteryImageGenerator::LEGACY_LAYOUT_SETTING_KEY)->count());
        $this->withToken($central['access_token'])->putJson('/api/v1/admin/central/lottery-images/layout', [
            'layout' => ['number_digits' => ['y' => 24]],
        ], [...$headers, 'Idempotency-Key' => 'legacy-layout-save'])->assertOk()->assertJsonPath('layout.number_digits.y', 24);
        $this->assertEquals($old, DB::table('platform_system_settings')->where('key', LotteryImageGenerator::LAYOUT_SETTING_KEY)->first());
    }

    public function test_standard_profile_remains_available_for_rollback(): void
    {
        config(['lottery_images.render_profile' => 'standard']);
        $images = app(LotteryImageGenerator::class);
        $bytes = $images->renderCentralImage($this->stock('odd'), 'full');
        $this->assertSame([500, 280], array_slice(getimagesizefromstring($bytes), 0, 2));
        $this->assertSame(LotteryImageGenerator::LAYOUT_SETTING_KEY, $images->layoutSettingKey());
        $this->assertSame(36, LotteryImageGenerator::defaultLayout()['number_digits']['y']);
    }

    private function stock(string $type): StockItem
    {
        return new StockItem([
            'id' => 'legacy_unsaved', 'game_id' => 'gam_legacy_profile', 'batch_id' => 'legacy_unsaved',
            'full_number' => '111111', 'background_set_type' => $type, 'background_asset_version' => 'v1', 'background_asset_index' => 1,
        ]);
    }

    private function png(string $relative, int $width, int $height, array $rgb): void
    {
        $path = $this->assetRoot.'/'.$relative;
        File::ensureDirectoryExists(dirname($path));
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        imagepng($image, $path);
        imagedestroy($image);
    }

    private function assertColor(mixed $image, int $x, int $y, array $expected): void
    {
        $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        foreach (['red', 'green', 'blue'] as $index => $channel) {
            $this->assertEqualsWithDelta($expected[$index], $color[$channel], 20);
        }
    }
}
