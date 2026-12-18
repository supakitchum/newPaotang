<?php

namespace App\Shared\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A restrictive channel, never a credential or a replacement for tenant or session checks. */
final class SiamblendPlay
{
    public const HEADER = 'X-Siamblend-Channel';
    public const CHANNEL = 'android-play-v1';
    public const IOS_CHANNEL = 'ios-store-v1';

    public static function active(): bool
    {
        return in_array(request()->header(self::HEADER), [self::CHANNEL, self::IOS_CHANNEL], true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::active()) {
            return $next($request);
        }

        $route = $request->route()->uri();
        if (! preg_match('~^api/v1/(?:public/(?:mobile/bootstrap|news(?:/\{slug\})?|creator-posts(?:/\{post\}/images/\{index\})?|results/[^/]+)|customer/(?:auth/.*|profile|account-deletion(?:/[^/]+)?|creator-rules|creator-posts(?:/\{post\}(?:/(?:block|reports|follow))?)?))$~D', $route)) {
            return response()->json(['error' => ['code' => 'channel_unavailable']], 403);
        }

        if ($route === 'api/v1/customer/profile' && $request->isMethod('PATCH')
            && array_diff(array_keys($request->all()), ['preferred_locale']) !== []) {
            return response()->json(['error' => ['code' => 'channel_unavailable']], 403);
        }

        // A shared login form must not attribute an affiliate conversion.
        foreach (array_keys($request->all()) as $key) {
            if (preg_match('/affiliate|referr|commission|reward_bank|reward_payout|auto_reward/i', $key)) {
                return response()->json(['error' => ['code' => 'channel_unavailable']], 403);
            }
        }
        $response = $next($request);
        if ($response instanceof JsonResponse && $response->isSuccessful()) {
            $data = $response->getData(true);
            if ($route === 'api/v1/public/mobile/bootstrap') {
                $data['data'] = $this->bootstrap($data['data']);
            } elseif (str_starts_with($route, 'api/v1/customer/auth/') || $route === 'api/v1/customer/profile') {
                $data = $this->account($data);
            }
            $response->setData($data);
        }
        $response->headers->set(self::HEADER, $request->header(self::HEADER));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setVary(self::HEADER, false);

        return $response;
    }

    private function bootstrap(array $data): array
    {
        $off = array_fill_keys([
            'lottery_sales', 'customer_wallet', 'wallet', 'topup_qr', 'topup_credit', 'topup',
            'activities', 'activity_claims', 'affiliate', 'commission', 'reward_claims',
            'cart', 'checkout', 'tickets', 'store_stock', 'notifications', 'support',
        ], false);
        $data['features'] = $off + ($data['features'] ?? []);
        $data['mobile']['feature_flags'] = $off + $data['mobile']['feature_flags'];
        $data['mobile']['realtime'] = ['enabled' => false];
        unset($data['mobile']['line']['add_friend_url'], $data['mobile']['ticket_image_watermark'],
            $data['mobile']['lottery_product_label']);
        $data['site'] = array_intersect_key($data['site'] ?? [], array_flip([
            'name', 'site_name', 'brand_name', 'default_locale', 'available_locales', 'maintenance', 'maintenance_mode',
        ]));

        return array_intersect_key($data, array_flip([
            'mobile', 'features', 'tenant_id', 'site', 'domain', 'maintenance', 'locale', 'locales', 'languages',
        ]));
    }

    private function account(array $data): array
    {
        foreach ($data as $key => $value) {
            if (preg_match('/wallet|balance|commission|affiliate|referral|reward_bank|reward_payout|auto_reward|bank_account/i', $key)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->account($value);
            }
        }

        return $data;
    }
}
