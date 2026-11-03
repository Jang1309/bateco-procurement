<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class SupplierAccessService
{
    /** @var array<int, int> */
    private array $customerIdCache = [];

    public function currentCustomerId(?User $user): int
    {
        if ($user === null || (string) $user->type !== 'supplier') {
            return 0;
        }

        if (! $user->can_login_procurement) {
            return 0;
        }

        $userId = (int) $user->id;
        if (array_key_exists($userId, $this->customerIdCache)) {
            return $this->customerIdCache[$userId];
        }

        $fromProfile = (int) ($user->profile?->customer_id ?? 0);
        if ($fromProfile > 0) {
            return $this->customerIdCache[$userId] = $fromProfile;
        }

        $row = app(\App\Services\AuthIdentityClient::class)->call('findById', ['id' => $userId]);

        return $this->customerIdCache[$userId] = (int) (is_array($row) ? ($row['customer_id'] ?? 0) : 0);
    }

    public function requireCustomerId(?User $user): int
    {
        $customerId = $this->currentCustomerId($user);
        abort_if($customerId < 1, 403, __('api.supplier_portal.no_customer_id'));

        return $customerId;
    }

    public function belongsToCustomer(?User $user, int $customerId): bool
    {
        $current = $this->currentCustomerId($user);

        return $current > 0 && $current === $customerId;
    }

    public function authorizeCustomer(?User $user, int $customerId): void
    {
        abort_unless(
            $this->belongsToCustomer($user, $customerId),
            403,
            __('api.exceptions.forbidden')
        );
    }

    public function isActiveSupplierOfCustomer(int $userId, int $customerId): bool
    {
        if ($userId < 1 || $customerId < 1) {
            return false;
        }

        return (bool) app(\App\Services\AuthIdentityClient::class)->call('isActiveSupplierUserOfCustomer', [
            'user_id' => $userId,
            'customer_id' => $customerId,
        ]);
    }
}
