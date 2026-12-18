<?php

namespace App\Shared\Auth;

use App\Models\Customer;

/** Fail-closed exception for one explicitly provisioned, tenant-scoped account. */
class StoreReviewAccount
{
    public function isDedicated(?object $customer): bool
    {
        return $customer !== null && str_starts_with((string) ($customer->id ?? ''), 'cus_review_');
    }

    public function matches(?object $customer): bool
    {
        if (! config('platform.store_review.enabled', false) || ! $this->isDedicated($customer)
            || (string) ($customer->status ?? '') !== 'active') {
            return false;
        }

        foreach (['tenant_id', 'customer_id', 'phone'] as $key) {
            $expected = trim((string) config('platform.store_review.'.$key, ''));
            $attribute = $key === 'customer_id' ? 'id' : $key;
            $actual = (string) ($customer->{$attribute} ?? '');
            if ($expected === '' || ! hash_equals($expected, $actual)) {
                return false;
            }
        }

        return true;
    }

    public function matchesContext(CustomerSessionContext $context): bool
    {
        return $this->matches((object) $context->customer)
            && hash_equals($context->tenantId(), (string) ($context->customer['tenant_id'] ?? ''))
            && hash_equals($context->customerId(), (string) ($context->customer['id'] ?? ''));
    }

    public function matchesPhone(string $tenantId, string $phone): bool
    {
        if (! config('platform.store_review.enabled', false)
            || $tenantId !== (string) config('platform.store_review.tenant_id')
            || $phone !== (string) config('platform.store_review.phone')) {
            return false;
        }

        return $this->matches(Customer::query()->where('tenant_id', $tenantId)
            ->where('id', (string) config('platform.store_review.customer_id'))
            ->where('phone', $phone)->first());
    }
}
