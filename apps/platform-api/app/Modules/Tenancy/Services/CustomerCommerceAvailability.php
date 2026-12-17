<?php

namespace App\Modules\Tenancy\Services;

use App\Models\PartnerTenantFeatureFlag;

final class CustomerCommerceAvailability
{
    public const WALLET = 'customer_wallet';

    public const LOTTERY_SALES = 'lottery_sales';

    public const DEFAULTS = [
        self::WALLET => true,
        self::LOTTERY_SALES => true,
    ];

    public static function enabled(string $tenantId, string $feature): bool
    {
        $flag = PartnerTenantFeatureFlag::query()
            ->forTenant($tenantId)
            ->where('feature_key', $feature)
            ->first(['enabled']);

        return $flag?->enabled ?? self::DEFAULTS[$feature];
    }
}
