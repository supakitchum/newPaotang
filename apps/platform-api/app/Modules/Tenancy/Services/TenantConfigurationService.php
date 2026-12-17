<?php

namespace App\Modules\Tenancy\Services;

use App\Models\PartnerTenant;
use App\Models\PartnerTenantDomain;
use App\Models\PartnerTenantFeatureFlag;
use App\Models\PartnerTenantSetting;
use App\Models\PartnerTenantTheme;
use App\Models\PlatformSystemSetting;
use App\Models\TenantLineChannel;
use App\Models\TenantPaymentSetting;
use App\Shared\Audit\AuditLogger;
use App\Shared\Auth\AdminSessionContext;
use App\Modules\Maintenance\Services\MaintenanceService;
use App\Shared\Tenancy\PartnerBoHostResolver;
use App\Shared\Tenancy\TenantHostNormalizer;
use App\Support\ExternalCheckoutPayment;
use App\Support\RealtimeUrl;
use App\Support\TenantPaymentMethods;
use App\Support\YoutubeLiveUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TenantConfigurationService
{
    private const SUSPENDED_PARTNER_MAINTENANCE_MESSAGE = 'ขณะนี้ระบบปิดให้บริการชั่วคราว กรุณากลับมาใหม่ภายหลัง';
    private const CUSTOMER_PRIMARY_COLOR = '#087FF0';
    private const CUSTOMER_SECONDARY_COLOR = '#19B8EF';
    private const CUSTOMER_ACCENT_COLOR = '#FFD10B';
    private const CUSTOMER_TEXT_COLOR = '#242833';
    private const CUSTOMER_FONT_FAMILY = 'Kanit';

    private const MAINTENANCE_MODES = [
        'full_site',
        'customer_web_only',
        'admin_only',
        'checkout_payment_only',
        'read_only',
        'scheduled',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly MaintenanceService $maintenance,
        private readonly PartnerBoHostResolver $partnerBoHosts,
    ) {
    }

    /**
     * @return array{data?: array<string, mixed>, error?: array{status: int, code: string, message: string}}
     */
    public function siteConfigForRequest(Request $request): array
    {
        $host = $this->normalizeHost((string) ($request->headers->get('Host') ?: $request->getHost()));
        $record = PartnerTenantDomain::query()
            ->join('partner_tenants', 'partner_tenants.id', '=', 'partner_tenant_domains.tenant_id')
            ->join('partners', 'partners.id', '=', 'partner_tenant_domains.partner_id')
            ->whereIn('partner_tenant_domains.host', TenantHostNormalizer::variants($host))
            ->select([
                'partner_tenant_domains.id as domain_id',
                'partner_tenant_domains.host',
                'partner_tenant_domains.type as domain_type',
                'partner_tenant_domains.status as domain_status',
                'partner_tenants.id as tenant_id',
                'partner_tenants.partner_id',
                'partner_tenants.name as tenant_name',
                'partner_tenants.status as tenant_status',
                'partners.status as partner_status',
            ])
            ->first();

        if ($record === null) {
            return ['error' => ['status' => 404, 'code' => 'tenant_not_found', 'message' => 'Tenant domain was not found.']];
        }

        $partnerSuspended = (string) $record->partner_status === 'suspended';

        if ($record->domain_status !== config('platform.tenant_resolution.active_domain_status', 'active') && ! $partnerSuspended) {
            return ['error' => ['status' => 409, 'code' => 'domain_not_active', 'message' => 'Tenant domain is not active.']];
        }

        if ($partnerSuspended) {
            return [
                'data' => $this->siteConfigResource($record, $this->suspendedPartnerMaintenanceState($record)),
            ];
        }

        if (
            $record->partner_status !== config('platform.tenant_resolution.active_partner_status', 'active')
            || ! in_array($record->tenant_status, ['active', 'maintenance'], true)
        ) {
            return ['error' => ['status' => 409, 'code' => 'tenant_inactive', 'message' => 'Tenant is not active.']];
        }

        return [
            'data' => $this->siteConfigResource($record),
        ];
    }

    /**
     * @return array{data?: array<string, mixed>, error?: array{status: int, code: string, message: string}}
     */
    public function adminSiteConfigForRequest(Request $request): array
    {
        $resolved = $this->partnerBoHosts->resolve($request);

        if ($resolved['error'] !== null) {
            return ['error' => $resolved['error']];
        }

        $context = $resolved['context'];

        if ($context === null) {
            return [
                'data' => [
                    'mode' => 'central',
                    'partner' => null,
                    'tenant' => null,
                    'domain' => null,
                    'brand' => [
                        'logo_url' => null,
                        'favicon_url' => null,
                    ],
                    'site' => [
                        'display_name' => 'Siamblend Back Office',
                    ],
                    'maintenance' => [
                        'active' => false,
                        'source' => null,
                    ],
                ],
            ];
        }

        $tenant = (object) [
            'id' => $context['tenant_id'],
            'partner_id' => $context['partner_id'],
            'name' => $context['tenant_name'],
        ];
        $settings = $this->settingsOrDefault($tenant);
        $theme = $this->themeOrDefault($tenant);
        $site = $this->sitePayload($settings);
        $displayName = $site['display_name'] ?: ($site['site_name'] ?: $context['tenant_name']);

        return [
            'data' => [
                'mode' => 'partner',
                'partner' => [
                    'id' => $context['partner_id'],
                    'code' => $context['partner_code'],
                    'name' => $context['partner_name'],
                ],
                'tenant' => [
                    'id' => $context['tenant_id'],
                    'code' => $context['tenant_code'],
                    'name' => $context['tenant_name'],
                ],
                'domain' => [
                    'storefront_host' => $context['storefront_host'],
                    'bo_host' => $context['bo_host'],
                ],
                'brand' => [
                    'logo_url' => $theme->logo_url,
                    'favicon_url' => $theme->favicon_url,
                ],
                'site' => [
                    'display_name' => $displayName,
                ],
                'maintenance' => $this->maintenance->stateForPartner((string) $context['partner_id']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function settingsForTenant(string $tenantId): ?array
    {
        $tenant = PartnerTenant::find($tenantId);

        if ($tenant === null) {
            return null;
        }

        $settings = $this->ensureSettings($tenant);

        return $this->settingsResource($tenant, $settings);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function themeForTenant(string $tenantId): ?array
    {
        $tenant = PartnerTenant::find($tenantId);

        if ($tenant === null) {
            return null;
        }

        $theme = $this->ensureTheme($tenant);

        return $this->themeResource($tenant, $theme);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, array<int, string>>
     */
    public function validateSettingsPayload(string $tenantId, array $payload): array
    {
        $errors = $this->tenantTamperErrors($tenantId, $payload);
        $updates = $this->settingsUpdates($payload);

        if (array_key_exists('features', $payload)) {
            if (! is_array($payload['features'])) {
                $errors['features'][] = 'The features field must be an object of boolean values.';
            } else {
                foreach ($payload['features'] as $key => $enabled) {
                    if (! array_key_exists($key, CustomerCommerceAvailability::DEFAULTS) || ! is_bool($enabled)) {
                        $errors['features'][] = 'Only customer_wallet and lottery_sales may be set, and each must be true or false.';
                        break;
                    }
                }
            }
        }

        if (array_key_exists('site_name', $updates) && trim((string) $updates['site_name']) === '') {
            $errors['site_name'][] = 'The site_name field must be a non-empty string.';
        }

        if (array_key_exists('support_email', $updates)) {
            $email = trim((string) $updates['support_email']);

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors['support_email'][] = 'The support_email field must be a valid email address.';
            }
        }

        if (array_key_exists('support_url', $updates) && ! $this->isAllowedHttpsUrlOrEmpty($updates['support_url'])) {
            $errors['support_url'][] = 'The support_url field must be a valid HTTPS URL.';
        }

        foreach (['lottery_product_label' => 32, 'ticket_image_watermark' => 64] as $field => $maxLength) {
            if (! array_key_exists($field, $updates) || $updates[$field] === null || $updates[$field] === '') {
                continue;
            }

            if (! is_string($updates[$field]) || mb_strlen(trim($updates[$field])) > $maxLength) {
                $errors[$field][] = 'The '.$field.' field must be a string with at most '.$maxLength.' characters.';
            }
        }

        if (array_key_exists('default_keywords_json', $updates) && ! is_array($updates['default_keywords_json'])) {
            $errors['default_keywords'][] = 'The default_keywords field must be an array of strings.';
        }

        foreach (['sitemap_enabled', 'robots_enabled', 'maintenance_active'] as $field) {
            if (array_key_exists($field, $updates) && ! is_bool($updates[$field])) {
                $errors[$field][] = 'The '.$field.' field must be true or false.';
            }
        }

        if (
            array_key_exists('maintenance_mode', $updates)
            && $updates['maintenance_mode'] !== null
            && ! in_array($updates['maintenance_mode'], self::MAINTENANCE_MODES, true)
        ) {
            $errors['maintenance_mode'][] = 'The maintenance_mode field is invalid.';
        }

        if (array_key_exists('waiting_result_youtube_url', $updates) && ! YoutubeLiveUrl::isAllowedOrEmpty($updates['waiting_result_youtube_url'])) {
            $errors['waiting_result_youtube_url'][] = 'The waiting_result_youtube_url field must be a valid YouTube URL.';
        }

        if (array_key_exists('realtime_url', $updates) && ! RealtimeUrl::isAllowedOrEmpty($updates['realtime_url'])) {
            $errors['realtime_url'][] = 'The realtime_url field must be an absolute http, https, ws, or wss URL without credentials or fragments.';
        }

        foreach (['terms_content', 'privacy_content'] as $field) {
            if (array_key_exists($field, $updates) && $updates[$field] !== null && ! is_string($updates[$field])) {
                $errors[$field][] = 'The '.$field.' field must be text.';
            }
        }

        foreach (['privacy_policy_url', 'account_deletion_url'] as $field) {
            if (array_key_exists($field, $updates) && ! $this->isAllowedLegalUrlOrEmpty($updates[$field])) {
                $errors[$field][] = 'The '.$field.' field must be a valid http or https URL.';
            }
        }

        foreach (['site_name_i18n', 'display_name_i18n', 'maintenance_message_i18n', 'terms_content_i18n', 'privacy_content_i18n'] as $field) {
            if (array_key_exists($field, $updates) && ! is_array($updates[$field])) {
                $errors[$field][] = 'The '.$field.' field must be an object keyed by locale.';
            }
        }

        foreach (['maintenance_allowed_routes_json', 'maintenance_blocked_route_patterns_json'] as $field) {
            if (array_key_exists($field, $updates) && ! is_array($updates[$field])) {
                $errors[$field][] = 'The '.$field.' field must be an array of strings.';
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, array<int, string>>
     */
    public function validateThemePayload(string $tenantId, array $payload): array
    {
        $errors = $this->tenantTamperErrors($tenantId, $payload);
        $updates = $this->themeUpdates($payload);

        foreach (['primary_color', 'secondary_color', 'accent_color', 'background_color', 'text_color'] as $field) {
            if (
                array_key_exists($field, $updates)
                && (! is_string($updates[$field]) || preg_match('/^#[0-9a-fA-F]{6}$/', $updates[$field]) !== 1)
            ) {
                $errors[$field][] = 'The '.$field.' field must be a 6-digit hex color.';
            }
        }

        foreach (['logo_url', 'favicon_url', 'og_image_url'] as $field) {
            if (array_key_exists($field, $updates) && $updates[$field] !== null && trim((string) $updates[$field]) === '') {
                $errors[$field][] = 'The '.$field.' field must not be blank.';
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function updateSettings(string $tenantId, array $payload, AdminSessionContext $actor, Request $request): ?array
    {
        return DB::transaction(function () use ($tenantId, $payload, $actor, $request): ?array {
            $tenant = PartnerTenant::query()->where('id', $tenantId)->lockForUpdate()->first();

            if ($tenant === null) {
                return null;
            }

            $settings = $this->ensureSettings($tenant);
            $updates = $this->settingsUpdates($payload);
            $features = $payload['features'] ?? [];
            $now = now();

            if ($features !== []) {
                $rows = [];
                foreach ($features as $key => $enabled) {
                    $rows[] = [
                        'id' => $this->stableId('pff', $tenantId.':'.$key),
                        'tenant_id' => $tenantId,
                        'feature_key' => $key,
                        'enabled' => $enabled,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                PartnerTenantFeatureFlag::query()->upsert($rows, ['tenant_id', 'feature_key'], ['enabled', 'updated_at']);
            }

            if ($updates !== [] || $features !== []) {
                $updates = $this->serializeSettingsUpdates($updates);
                $updates['config_version'] = ((int) $settings->config_version) + 1;
                $updates['updated_at'] = $now;

                PartnerTenantSetting::query()->where('tenant_id', $tenantId)->update($updates);
            }

            $this->auditConfigChange($actor, $request, $tenant, 'tenant_settings', 'settings.updated', $payload);

            return $this->settingsForTenant($tenantId);
        });
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function updateTheme(string $tenantId, array $payload, AdminSessionContext $actor, Request $request): ?array
    {
        return DB::transaction(function () use ($tenantId, $payload, $actor, $request): ?array {
            $tenant = PartnerTenant::query()->where('id', $tenantId)->lockForUpdate()->first();

            if ($tenant === null) {
                return null;
            }

            $theme = $this->ensureTheme($tenant);
            $updates = $this->themeUpdates($payload);

            if ($updates !== []) {
                $updates['config_version'] = ((int) $theme->config_version) + 1;
                $updates['updated_at'] = now();

                PartnerTenantTheme::query()->where('tenant_id', $tenantId)->update($updates);
            }

            $this->auditConfigChange($actor, $request, $tenant, 'tenant_theme', 'theme.updated', $payload);

            return $this->themeForTenant($tenantId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function siteConfigResource(object $record, ?array $maintenanceOverride = null): array
    {
        $tenant = (object) [
            'id' => $record->tenant_id,
            'partner_id' => $record->partner_id,
            'name' => $record->tenant_name,
            'status' => $record->tenant_status,
        ];
        $settings = $this->settingsOrDefault($tenant);
        $theme = $this->themeOrDefault($tenant);
        $features = $this->featuresForTenant((string) $record->tenant_id);
        $host = (string) $record->host;

        return [
            'partner_id' => (string) $record->partner_id,
            'tenant_id' => (string) $record->tenant_id,
            'status' => (string) $record->tenant_status,
            'site' => $this->sitePayload($settings),
            'domain' => [
                'host' => $host,
                'canonical_url' => $this->canonicalUrl($host),
                'type' => (string) $record->domain_type,
                'status' => (string) $record->domain_status,
                'https_required' => true,
                'cloudflare_proxy_required' => true,
            ],
            'brand' => $this->brandPayload($theme),
            'theme' => $this->themePayload($theme),
            'features' => $features,
            'seo' => $this->seoPayload($settings, $host),
            'maintenance' => $maintenanceOverride ?? $this->maintenance->stateForTenant((string) $record->tenant_id, (string) $record->tenant_status),
            'api' => $this->apiPayload($settings),
            'live' => $this->livePayload($settings),
            'legal' => $this->legalPayload($settings),
            'line' => $this->linePayload((string) $record->tenant_id),
            'payment' => $this->paymentPayload((string) $record->tenant_id, $features[CustomerCommerceAvailability::WALLET]),
            'timestamps' => [
                'config_version' => max((int) $settings->config_version, (int) $theme->config_version),
                'updated_at' => max((string) $settings->updated_at, (string) $theme->updated_at),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function suspendedPartnerMaintenanceState(object $record): array
    {
        $state = $this->maintenance->stateForTenant((string) $record->tenant_id, (string) $record->tenant_status);

        return array_replace($state, [
            'status' => 'active',
            'active' => true,
            'mode' => 'customer_web_only',
            'message' => $state['message'] ?: self::SUSPENDED_PARTNER_MAINTENANCE_MESSAGE,
            'reason' => $state['reason'] ?? 'partner_suspended',
            'reason_label' => $state['reason_label'] ?? 'Partner suspended',
            'allowed_routes' => [],
            'blocked_route_patterns' => [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsResource(object $tenant, object $settings): array
    {
        $host = $this->primaryHost((string) $tenant->id);

        return [
            'id' => (string) $settings->id,
            'tenant_id' => (string) $tenant->id,
            'status' => (string) $tenant->status,
            'created_at' => $settings->created_at,
            'updated_at' => $settings->updated_at,
            'site' => $this->sitePayload($settings),
            'features' => array_intersect_key(
                $this->featuresForTenant((string) $tenant->id),
                CustomerCommerceAvailability::DEFAULTS,
            ),
            'seo' => $this->seoPayload($settings, $host),
            'maintenance' => $this->maintenance->stateForTenant((string) $tenant->id, (string) $tenant->status),
            'api' => $this->apiPayload($settings),
            'live' => $this->livePayload($settings),
            'legal' => $this->legalPayload($settings),
            'config_version' => (int) $settings->config_version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function themeResource(object $tenant, object $theme): array
    {
        return [
            'id' => (string) $theme->id,
            'tenant_id' => (string) $tenant->id,
            'status' => (string) $tenant->status,
            'created_at' => $theme->created_at,
            'updated_at' => $theme->updated_at,
            'brand' => $this->brandPayload($theme),
            'theme' => $this->themePayload($theme),
            'config_version' => (int) $theme->config_version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function linePayload(string $tenantId): array
    {
        $empty = [
            'liff_id' => null,
            'liff_enabled' => false,
            'bot_basic_id' => null,
            'add_friend_url' => null,
        ];

        if (! Schema::hasTable('tenant_line_channels')) {
            return $empty;
        }

        $channel = TenantLineChannel::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->first();
        $liffId = trim((string) ($channel?->liff_id ?? ''));
        $botBasicId = trim((string) ($channel?->bot_basic_id ?? ''));

        return [
            'liff_id' => $liffId !== '' ? $liffId : null,
            'liff_enabled' => $liffId !== '',
            'bot_basic_id' => $botBasicId !== '' ? $botBasicId : null,
            'add_friend_url' => $botBasicId !== '' ? 'https://line.me/R/ti/p/@'.ltrim($botBasicId, '@') : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentPayload(string $tenantId, bool $walletEnabled): array
    {
        $checkoutMethods = $walletEnabled ? ['wallet'] : [];

        if (! Schema::hasTable('tenant_payment_settings')) {
            return TenantPaymentMethods::customerPayload(null) + [
                'checkout_payment_methods' => $checkoutMethods,
                'checkout_payment_method' => $checkoutMethods[0] ?? null,
            ];
        }

        $settings = TenantPaymentSetting::query()
            ->where('tenant_id', $tenantId)
            ->first();

        if ($settings !== null && ! in_array((string) $settings->status, ['active'], true)) {
            $disabled = TenantPaymentMethods::normalize(is_array($settings->config_json) ? $settings->config_json : []);
            foreach ($disabled as $key => $method) {
                $disabled[$key]['enabled'] = false;
            }

            return [
                'methods' => array_values($disabled),
                'enabled_methods' => [],
                'checkout_payment_methods' => $checkoutMethods,
                'checkout_payment_method' => $checkoutMethods[0] ?? null,
            ];
        }

        $config = is_array($settings?->config_json) ? $settings->config_json : [];
        $payload = TenantPaymentMethods::customerPayload($config);
        $external = ExternalCheckoutPayment::resolve(
            (bool) ($settings?->allow_external_payment ?? false),
            $config,
        );

        if ($external !== null) {
            $checkoutMethods[] = 'external_payment';
        }
        $checkoutMethodLabels = [];
        $externalLabel = trim((string) ($external['label'] ?? ''));
        if ($externalLabel !== '') {
            $checkoutMethodLabels['external_payment'] = $externalLabel;
        }

        $checkout = is_array($config['checkout'] ?? null) ? $config['checkout'] : [];
        $defaultMethod = trim((string) ($checkout['default_method'] ?? $checkout['defaultMethod'] ?? 'wallet'));
        if (! in_array($defaultMethod, $checkoutMethods, true)) {
            $defaultMethod = $checkoutMethods[0] ?? null;
        }

        return $payload + [
            'checkout_payment_methods' => $checkoutMethods,
            'checkout_payment_method' => $defaultMethod,
        ] + ($checkoutMethodLabels === [] ? [] : [
            'checkout_payment_method_labels' => $checkoutMethodLabels,
        ]);
    }

    private function ensureSettings(object $tenant): object
    {
        $settings = PartnerTenantSetting::query()->forTenant((string) $tenant->id)->first();

        if ($settings !== null) {
            return $settings;
        }

        $now = now();

        PartnerTenantSetting::query()->create([
            'id' => $this->stableId('pts', (string) $tenant->id),
            'tenant_id' => (string) $tenant->id,
            'site_name' => (string) $tenant->name,
            'site_name_i18n' => null,
            'display_name' => null,
            'display_name_i18n' => null,
            'locale' => 'th-TH',
            'timezone' => 'Asia/Bangkok',
            'support_email' => null,
            'support_phone' => null,
            'support_url' => null,
            'lottery_product_label' => null,
            'ticket_image_watermark' => null,
            'default_title' => (string) $tenant->name,
            'title_template' => null,
            'default_description' => null,
            'default_keywords_json' => json_encode([], JSON_THROW_ON_ERROR),
            'robots_default' => 'index,follow',
            'sitemap_enabled' => true,
            'robots_enabled' => true,
            'maintenance_active' => false,
            'maintenance_mode' => null,
            'maintenance_message' => null,
            'maintenance_message_i18n' => null,
            'maintenance_expected_end_at' => null,
            'maintenance_retry_after_seconds' => null,
            'maintenance_allowed_routes_json' => json_encode([], JSON_THROW_ON_ERROR),
            'maintenance_blocked_route_patterns_json' => json_encode([], JSON_THROW_ON_ERROR),
            'api_base_url' => '/api/v1',
            'realtime_url' => null,
            'asset_cdn_base_url' => $this->canonicalUrl($this->primaryHost((string) $tenant->id)),
            'waiting_result_youtube_url' => null,
            'terms_content' => null,
            'terms_content_i18n' => null,
            'privacy_content' => null,
            'privacy_content_i18n' => null,
            'privacy_policy_url' => null,
            'account_deletion_url' => null,
            'config_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return PartnerTenantSetting::query()->forTenant((string) $tenant->id)->first();
    }

    private function ensureTheme(object $tenant): object
    {
        $theme = PartnerTenantTheme::query()->forTenant((string) $tenant->id)->first();

        if ($theme !== null) {
            return $theme;
        }

        $now = now();

        PartnerTenantTheme::query()->create([
            'id' => $this->stableId('ptt', (string) $tenant->id),
            'tenant_id' => (string) $tenant->id,
            'logo_url' => null,
            'favicon_url' => null,
            'og_image_url' => null,
            'primary_color' => self::CUSTOMER_PRIMARY_COLOR,
            'secondary_color' => self::CUSTOMER_SECONDARY_COLOR,
            'accent_color' => self::CUSTOMER_ACCENT_COLOR,
            'background_color' => '#FFFFFF',
            'text_color' => self::CUSTOMER_TEXT_COLOR,
            'font_family' => self::CUSTOMER_FONT_FAMILY,
            'config_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return PartnerTenantTheme::query()->forTenant((string) $tenant->id)->first();
    }

    private function settingsOrDefault(object $tenant): object
    {
        $settings = PartnerTenantSetting::query()->forTenant((string) $tenant->id)->first();

        if ($settings !== null) {
            return $settings;
        }

        $now = now();

        return (object) [
            'id' => $this->stableId('pts', (string) $tenant->id),
            'tenant_id' => (string) $tenant->id,
            'site_name' => (string) $tenant->name,
            'site_name_i18n' => null,
            'display_name' => null,
            'display_name_i18n' => null,
            'locale' => 'th-TH',
            'timezone' => 'Asia/Bangkok',
            'support_email' => null,
            'support_phone' => null,
            'support_url' => null,
            'lottery_product_label' => null,
            'ticket_image_watermark' => null,
            'default_title' => (string) $tenant->name,
            'title_template' => null,
            'default_description' => null,
            'default_keywords_json' => '[]',
            'robots_default' => 'index,follow',
            'sitemap_enabled' => true,
            'robots_enabled' => true,
            'maintenance_active' => false,
            'maintenance_mode' => null,
            'maintenance_message' => null,
            'maintenance_message_i18n' => null,
            'maintenance_expected_end_at' => null,
            'maintenance_retry_after_seconds' => null,
            'maintenance_allowed_routes_json' => '[]',
            'maintenance_blocked_route_patterns_json' => '[]',
            'api_base_url' => '/api/v1',
            'realtime_url' => null,
            'asset_cdn_base_url' => $this->canonicalUrl($this->primaryHost((string) $tenant->id)),
            'waiting_result_youtube_url' => null,
            'terms_content' => null,
            'terms_content_i18n' => null,
            'privacy_content' => null,
            'privacy_content_i18n' => null,
            'privacy_policy_url' => null,
            'account_deletion_url' => null,
            'config_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function themeOrDefault(object $tenant): object
    {
        $theme = PartnerTenantTheme::query()->forTenant((string) $tenant->id)->first();

        if ($theme !== null) {
            return $theme;
        }

        $now = now();

        return (object) [
            'id' => $this->stableId('ptt', (string) $tenant->id),
            'tenant_id' => (string) $tenant->id,
            'logo_url' => null,
            'favicon_url' => null,
            'og_image_url' => null,
            'primary_color' => self::CUSTOMER_PRIMARY_COLOR,
            'secondary_color' => self::CUSTOMER_SECONDARY_COLOR,
            'accent_color' => self::CUSTOMER_ACCENT_COLOR,
            'background_color' => '#FFFFFF',
            'text_color' => self::CUSTOMER_TEXT_COLOR,
            'font_family' => self::CUSTOMER_FONT_FAMILY,
            'config_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function settingsUpdates(array $payload): array
    {
        $updates = [];
        $site = is_array($payload['site'] ?? null) ? $payload['site'] : [];
        $seo = is_array($payload['seo'] ?? null) ? $payload['seo'] : [];
        $maintenance = is_array($payload['maintenance'] ?? null) ? $payload['maintenance'] : [];
        $api = is_array($payload['api'] ?? null) ? $payload['api'] : [];
        $live = is_array($payload['live'] ?? null) ? $payload['live'] : [];
        $legal = is_array($payload['legal'] ?? null) ? $payload['legal'] : [];

        foreach ([
            'site_name',
            'display_name',
            'locale',
            'timezone',
            'support_email',
            'support_phone',
            'support_url',
            'lottery_product_label',
            'ticket_image_watermark',
        ] as $field) {
            if (array_key_exists($field, $payload) || array_key_exists($field, $site)) {
                $updates[$field] = $payload[$field] ?? $site[$field];
            }
        }

        foreach (['site_name_i18n', 'display_name_i18n'] as $field) {
            if (array_key_exists($field, $payload) || array_key_exists($field, $site)) {
                $updates[$field] = $payload[$field] ?? $site[$field];
            }
        }

        foreach (['default_title', 'title_template', 'default_description', 'robots_default', 'sitemap_enabled', 'robots_enabled'] as $field) {
            if (array_key_exists($field, $payload) || array_key_exists($field, $seo)) {
                $updates[$field] = $payload[$field] ?? $seo[$field];
            }
        }

        if (array_key_exists('default_keywords', $payload) || array_key_exists('default_keywords', $seo)) {
            $updates['default_keywords_json'] = $payload['default_keywords'] ?? $seo['default_keywords'];
        }

        $maintenanceMap = [
            'active' => 'maintenance_active',
            'mode' => 'maintenance_mode',
            'message' => 'maintenance_message',
            'expected_end_at' => 'maintenance_expected_end_at',
            'retry_after_seconds' => 'maintenance_retry_after_seconds',
            'allowed_routes' => 'maintenance_allowed_routes_json',
            'blocked_route_patterns' => 'maintenance_blocked_route_patterns_json',
        ];

        foreach ($maintenanceMap as $input => $column) {
            if (array_key_exists($input, $maintenance)) {
                $updates[$column] = $maintenance[$input];
            }
        }

        if (array_key_exists('message_i18n', $maintenance) || array_key_exists('maintenance_message_i18n', $maintenance)) {
            $updates['maintenance_message_i18n'] = $maintenance['message_i18n'] ?? $maintenance['maintenance_message_i18n'];
        }

        foreach ($maintenanceMap as $input => $column) {
            if (array_key_exists($column, $payload)) {
                $updates[$column] = $payload[$column];
            } elseif (array_key_exists($input, $payload)) {
                $updates[$column] = $payload[$input];
            }
        }

        $apiMap = [
            'base_url' => 'api_base_url',
            'realtime_url' => 'realtime_url',
            'asset_cdn_base_url' => 'asset_cdn_base_url',
        ];

        foreach ($apiMap as $input => $column) {
            if (array_key_exists($input, $api)) {
                $updates[$column] = $api[$input];
            }
        }

        foreach ($apiMap as $input => $column) {
            if (array_key_exists($column, $payload)) {
                $updates[$column] = $payload[$column];
            } elseif (array_key_exists($input, $payload)) {
                $updates[$column] = $payload[$input];
            }
        }

        foreach (['waiting_result_youtube_url', 'youtube_live_url'] as $field) {
            if (array_key_exists($field, $live)) {
                $updates['waiting_result_youtube_url'] = $live[$field];
            } elseif (array_key_exists($field, $payload)) {
                $updates['waiting_result_youtube_url'] = $payload[$field];
            }
        }

        if (array_key_exists('terms_content', $legal)) {
            $updates['terms_content'] = $legal['terms_content'] === null ? null : trim((string) $legal['terms_content']);
        } elseif (array_key_exists('terms_content', $payload)) {
            $updates['terms_content'] = $payload['terms_content'] === null ? null : trim((string) $payload['terms_content']);
        }

        if (array_key_exists('terms_content_i18n', $legal) || array_key_exists('terms_content_i18n', $payload)) {
            $updates['terms_content_i18n'] = $legal['terms_content_i18n'] ?? $payload['terms_content_i18n'];
        }

        if (array_key_exists('privacy_content', $legal)) {
            $updates['privacy_content'] = $legal['privacy_content'] === null ? null : trim((string) $legal['privacy_content']);
        } elseif (array_key_exists('privacy_content', $payload)) {
            $updates['privacy_content'] = $payload['privacy_content'] === null ? null : trim((string) $payload['privacy_content']);
        }

        if (array_key_exists('privacy_content_i18n', $legal) || array_key_exists('privacy_content_i18n', $payload)) {
            $updates['privacy_content_i18n'] = $legal['privacy_content_i18n'] ?? $payload['privacy_content_i18n'];
        }

        foreach (['privacy_policy_url', 'account_deletion_url'] as $field) {
            if (array_key_exists($field, $legal)) {
                $updates[$field] = $legal[$field] === null ? null : trim((string) $legal[$field]);
            } elseif (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field] === null ? null : trim((string) $payload[$field]);
            }
        }

        return $updates;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function themeUpdates(array $payload): array
    {
        $updates = [];
        $brand = is_array($payload['brand'] ?? null) ? $payload['brand'] : [];
        $theme = is_array($payload['theme'] ?? null) ? $payload['theme'] : [];

        foreach (['logo_url', 'favicon_url', 'og_image_url'] as $field) {
            if (array_key_exists($field, $payload) || array_key_exists($field, $brand)) {
                $updates[$field] = $payload[$field] ?? $brand[$field];
            }
        }

        foreach (['primary_color', 'secondary_color', 'accent_color', 'background_color', 'text_color', 'font_family'] as $field) {
            if (array_key_exists($field, $payload) || array_key_exists($field, $theme)) {
                $updates[$field] = $payload[$field] ?? $theme[$field];
            }
        }

        return $updates;
    }

    /**
     * @param array<string, mixed> $updates
     * @return array<string, mixed>
     */
    private function serializeSettingsUpdates(array $updates): array
    {
        foreach (['lottery_product_label', 'ticket_image_watermark'] as $field) {
            if (array_key_exists($field, $updates)) {
                $value = $updates[$field] === null ? '' : trim((string) $updates[$field]);
                $updates[$field] = $value === '' ? null : $value;
            }
        }

        foreach ([
            'default_keywords_json',
            'maintenance_allowed_routes_json',
            'maintenance_blocked_route_patterns_json',
        ] as $jsonField) {
            if (array_key_exists($jsonField, $updates)) {
                $updates[$jsonField] = json_encode($this->normalizedStringList($updates[$jsonField]), JSON_THROW_ON_ERROR);
            }
        }

        foreach (['site_name_i18n', 'display_name_i18n', 'maintenance_message_i18n', 'terms_content_i18n', 'privacy_content_i18n'] as $jsonField) {
            if (array_key_exists($jsonField, $updates)) {
                $updates[$jsonField] = json_encode($this->normalizedLocalizedText($updates[$jsonField]), JSON_THROW_ON_ERROR);
            }
        }

        return $updates;
    }

    /**
     * @return array<string, mixed>
     */
    private function sitePayload(object $settings): array
    {
        return [
            'site_name' => $this->localizedText($settings->site_name_i18n ?? null, (string) $settings->site_name),
            'display_name' => $this->localizedText($settings->display_name_i18n ?? null, $settings->display_name),
            'site_name_i18n' => $this->decodedLocalizedText($settings->site_name_i18n ?? null),
            'display_name_i18n' => $this->decodedLocalizedText($settings->display_name_i18n ?? null),
            'locale' => (string) $settings->locale,
            'timezone' => (string) $settings->timezone,
            'support_email' => $settings->support_email,
            'support_phone' => $settings->support_phone,
            'support_url' => $settings->support_url,
            'lottery_product_label' => $settings->lottery_product_label,
            'ticket_image_watermark' => $settings->ticket_image_watermark,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function brandPayload(object $theme): array
    {
        return [
            'logo_url' => $theme->logo_url,
            'favicon_url' => $theme->favicon_url,
            'og_image_url' => $theme->og_image_url,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function themePayload(object $theme): array
    {
        return [
            'primary_color' => (string) $theme->primary_color,
            'secondary_color' => (string) $theme->secondary_color,
            'accent_color' => (string) $theme->accent_color,
            'background_color' => (string) $theme->background_color,
            'text_color' => (string) $theme->text_color,
            'font_family' => (string) $theme->font_family,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seoPayload(object $settings, string $host): array
    {
        return [
            'default_title' => $settings->default_title ?: $settings->site_name,
            'title_template' => $settings->title_template,
            'default_description' => $settings->default_description,
            'default_keywords' => $this->decodeJsonList($settings->default_keywords_json),
            'robots_default' => (string) $settings->robots_default,
            'canonical_base_url' => $this->canonicalUrl($host),
            'sitemap_enabled' => (bool) $settings->sitemap_enabled,
            'robots_enabled' => (bool) $settings->robots_enabled,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function maintenancePayload(object $settings, string $tenantStatus): array
    {
        $active = (bool) $settings->maintenance_active || $tenantStatus === 'maintenance';

        return [
            'active' => $active,
            'mode' => $settings->maintenance_mode,
            'message' => $this->localizedText($settings->maintenance_message_i18n ?? null, $settings->maintenance_message),
            'message_i18n' => $this->decodedLocalizedText($settings->maintenance_message_i18n ?? null),
            'expected_end_at' => $settings->maintenance_expected_end_at,
            'retry_after_seconds' => $settings->maintenance_retry_after_seconds,
            'allowed_routes' => $this->decodeJsonList($settings->maintenance_allowed_routes_json),
            'blocked_route_patterns' => $this->decodeJsonList($settings->maintenance_blocked_route_patterns_json),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function apiPayload(object $settings): array
    {
        return [
            'base_url' => $settings->api_base_url,
            'realtime_url' => $settings->realtime_url,
            'asset_cdn_base_url' => $settings->asset_cdn_base_url,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function legalPayload(object $settings): array
    {
        return [
            'terms_content' => $this->termsContent($settings),
            'terms_content_i18n' => $this->decodedLocalizedText($settings->terms_content_i18n ?? null),
            'privacy_content' => $this->privacyContent($settings),
            'privacy_content_i18n' => $this->decodedLocalizedText($settings->privacy_content_i18n ?? null),
            'privacy_policy_url' => trim((string) ($settings->privacy_policy_url ?? '')),
            'account_deletion_url' => trim((string) ($settings->account_deletion_url ?? '')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function livePayload(object $settings): array
    {
        $centralUrl = $this->centralWaitingResultYoutubeUrl();
        $tenantUrl = trim((string) ($settings->waiting_result_youtube_url ?? ''));
        $resolvedUrl = $tenantUrl !== '' ? $tenantUrl : $centralUrl;

        return [
            'waiting_result_youtube_url' => $resolvedUrl,
            'waiting_result_youtube_embed_url' => YoutubeLiveUrl::embedUrl($resolvedUrl),
            'tenant_override_youtube_url' => $tenantUrl,
            'central_default_youtube_url' => $centralUrl,
            'source' => $tenantUrl !== '' ? 'tenant_override' : ($centralUrl !== '' ? 'central_default' : 'not_configured'),
        ];
    }

    private function centralWaitingResultYoutubeUrl(): string
    {
        $value = PlatformSystemSetting::query()
            ->where('key', 'waiting_result_youtube_url')
            ->where('status', 'active')
            ->first()
            ?->value_json;

        return is_string($value) ? trim($value) : '';
    }

    private function termsContent(object $settings): string
    {
        $custom = trim((string) $this->localizedText($settings->terms_content_i18n ?? null, $settings->terms_content ?? ''));

        return $custom !== '' ? $custom : $this->defaultTermsContent($this->siteDisplayName($settings));
    }

    private function privacyContent(object $settings): string
    {
        $custom = trim((string) $this->localizedText($settings->privacy_content_i18n ?? null, $settings->privacy_content ?? ''));

        return $custom !== '' ? $custom : $this->defaultPrivacyContent($this->siteDisplayName($settings));
    }

    private function siteDisplayName(object $settings): string
    {
        $displayName = trim((string) $this->localizedText($settings->display_name_i18n ?? null, $settings->display_name ?? ''));
        $siteName = trim((string) $this->localizedText($settings->site_name_i18n ?? null, $settings->site_name ?? ''));

        return $displayName !== '' ? $displayName : ($siteName !== '' ? $siteName : 'เว็บไซต์นี้');
    }

    private function defaultTermsContent(string $siteName): string
    {
        return implode("\n", [
            'ข้อตกลงการใช้งาน',
            '1. '.$siteName.'เป็นระบบจำหน่ายลอตเตอรี่ออนไลน์',
            '2. บริษัทไม่สนับสนุนการจำหน่ายสลากให้กับบุคคลที่มีอายุไม่ถึง 20 ปี',
            '3. บริษัทสนับสนุนผู้ไม่มีรายได้ ผู้พิการ ในการเป็นตัวแทนจำหน่ายลอตเตอรี่ออนไลน์',
            '4. บริษัทเก็บรักษาสลากที่ลูกค้าซื้อเพื่อความปลอดภัย รวมถึงการขึ้นรางวัลให้กับลูกค้า',
            '5. หากผู้ซื้อนำรูปภาพสลากหรือสลากจริงไปขายต่อ ทางบริษัทไม่มีส่วนเกี่ยวข้องและไม่รับผิดชอบความเสียหายในทุกกรณี',
            '6. หลังจาก ทำรายการ และ กดปุ่ม " ชำระเงิน " ทางบริษัทถือว่า ผู้สั่งซื้อได้รับทราบ ข้อตกลงและเงื่อนไขต่างๆของบริษัทเป็นที่เรียบร้อย',
            '7. บริษัทขอสงวนสิทธิ์ ขึ้นเงินรางวัลให้ลูกค้าที่ซื้อกับระบบ ในกรณีลูกค้าถูกรางวัล โดยไม่มีค่าใช้จ่ายใดๆ ทั้งสิ้น',
            '8. ลูกค้าสามารถยกเลิกการสั่งซื้อสลากได้ภายใน 15 นาทีทุกกรณี หากเกินระยะเวลาที่กำหนด บริษัทขอสงวนสิทธิ์ไม่คืนเงินค่าสลากทุกกรณี',
        ]);
    }

    private function defaultPrivacyContent(string $siteName): string
    {
        return implode("\n", [
            'นโยบายความเป็นส่วนตัว',
            '1. '.$siteName.' ใช้ข้อมูลส่วนบุคคลเพื่อให้บริการซื้อสลาก เติมเงิน รับเงินรางวัล และแจ้งเตือนรายการ',
            '2. ระบบเก็บข้อมูลเท่าที่จำเป็นตามกฎหมายและมาตรฐานความปลอดภัย',
            '3. ลูกค้าสามารถติดต่อร้านค้าเพื่อขอแก้ไข ส่งออก หรือลบข้อมูลบัญชีได้',
            '4. การลบบัญชีอาจยังต้องเก็บข้อมูลธุรกรรมที่กฎหมายกำหนดไว้',
        ]);
    }

    private function isAllowedLegalUrlOrEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        $url = trim((string) $value);
        if ($url === '') {
            return true;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    private function isAllowedHttpsUrlOrEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        $url = trim((string) $value);
        if ($url === '') {
            return true;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https'
            && trim((string) parse_url($url, PHP_URL_HOST)) !== ''
            && trim((string) parse_url($url, PHP_URL_USER)) === '';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, array<int, string>>
     */
    private function tenantTamperErrors(string $tenantId, array $payload): array
    {
        if (array_key_exists('tenant_id', $payload) && $payload['tenant_id'] !== $tenantId) {
            return [
                'tenant_id' => ['The tenant_id field must match the selected tenant.'],
            ];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function auditConfigChange(
        AdminSessionContext $actor,
        Request $request,
        object $tenant,
        string $targetType,
        string $changeType,
        array $payload,
    ): void {
        $this->auditLogger->logAdminWrite(
            actorId: $actor->adminUser['id'],
            scopeType: 'tenant',
            action: 'settings.changed',
            targetType: $targetType,
            targetId: (string) $tenant->id,
            payload: [
                'change_type' => $changeType,
                'idempotency_key' => $request->header('Idempotency-Key'),
                'payload' => $payload,
            ],
            tenantId: (string) $tenant->id,
            partnerId: (string) $tenant->partner_id,
            requestId: $request->header('X-Request-Id'),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }

    /**
     * @return array<string, bool>
     */
    private function featuresForTenant(string $tenantId): array
    {
        $features = [
            'affiliate' => false,
            'agent_network' => false,
            'topup_qr' => false,
            'topup_credit' => false,
            'cashback' => false,
            'reward_check' => true,
            'custom_theme' => true,
            'custom_domain' => false,
            'passkey_login' => (bool) config('passkeys.customer.enabled_default', true),
        ] + CustomerCommerceAvailability::DEFAULTS;

        $rows = PartnerTenantFeatureFlag::query()->forTenant($tenantId)->get(['feature_key', 'enabled']);

        foreach ($rows as $row) {
            $features[(string) $row->feature_key] = (bool) $row->enabled;
        }

        return $features;
    }

    private function primaryHost(string $tenantId): string
    {
        $host = PartnerTenantDomain::query()
            ->forTenant($tenantId)
            ->orderByDesc('is_primary')
            ->orderBy('host')
            ->value('host');

        if ($host !== null) {
            return (string) $host;
        }

        $tenantCode = PartnerTenant::whereKey($tenantId)->value('code');

        return ($tenantCode ?: $tenantId).'.newpaotang.test';
    }

    private function canonicalUrl(string $host): string
    {
        return 'https://'.$this->normalizeHost($host);
    }

    private function normalizeHost(string $host): string
    {
        return TenantHostNormalizer::normalize($host);
    }

    private function stableId(string $prefix, string $seed): string
    {
        return $prefix.'_'.substr(sha1($seed), 0, 20);
    }

    /**
     * @param mixed $value
     * @return array<int, string>
     */
    private function normalizedStringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $list = array_values(array_unique(array_filter(array_map(
            fn (mixed $item): string => is_string($item) ? trim($item) : '',
            $value,
        ), fn (string $item): bool => $item !== '')));

        sort($list);

        return $list;
    }

    /**
     * @param mixed $json
     * @return array<int, string>
     */
    private function decodeJsonList(mixed $json): array
    {
        if (is_array($json)) {
            return $this->normalizedStringList($json);
        }

        if ($json === null || $json === '') {
            return [];
        }

        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $this->normalizedStringList($decoded) : [];
    }

    /**
     * @param mixed $value
     * @return array<string, string>
     */
    private function normalizedLocalizedText(mixed $value): array
    {
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $locale => $text) {
            $canonicalLocale = $this->canonicalLocale($locale);
            $string = trim((string) $text);

            if ($canonicalLocale !== null && $string !== '') {
                $normalized[$canonicalLocale] = $string;
            }
        }

        return $normalized;
    }

    /**
     * @param mixed $value
     * @return array<string, string>
     */
    private function decodedLocalizedText(mixed $value): array
    {
        return $this->normalizedLocalizedText($value);
    }

    private function localizedText(mixed $localized, mixed $fallback): ?string
    {
        $translations = $this->normalizedLocalizedText($localized);
        $locale = $this->canonicalLocale(app()->getLocale()) ?? 'th-TH';
        $fallbackLocale = 'th-TH';
        $fallbackText = trim((string) $fallback);

        return $translations[$locale]
            ?? $translations[$fallbackLocale]
            ?? ($fallbackText !== '' ? $fallbackText : null);
    }

    private function canonicalLocale(mixed $value): ?string
    {
        $locale = str_replace('_', '-', strtolower(trim((string) $value)));

        return match ($locale) {
            'th', 'th-th' => 'th-TH',
            'en', 'en-us', 'en-gb' => 'en-US',
            default => null,
        };
    }
}
