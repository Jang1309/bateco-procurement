<?php

namespace App\Services\Inventory;

use App\Models\InventorySession;
use App\Models\InventorySessionMember;
use App\Models\User;
use App\Services\InternalAuthorizationService;

class InventoryAccessService
{
    public function __construct(
        private readonly InternalAuthorizationService $authorization,
    ) {}

    public function sessionIsLocked(string $status): bool
    {
        return in_array($status, [
            InventorySession::STATUS_COMPLETED,
            InventorySession::STATUS_CANCELLED,
        ], true);
    }

    public function isMember(User $user, int $sessionId): bool
    {
        if ($sessionId < 1) {
            return false;
        }

        return InventorySessionMember::query()
            ->where('inventory_session_id', $sessionId)
            ->where('user_id', (int) $user->id)
            ->exists();
    }

    public function assertMember(User $user, InventorySession $session): void
    {
        abort_unless(
            $this->isMember($user, (int) $session->id),
            403,
            __('api.inventory.not_member')
        );
    }

    public function assertUnlocked(InventorySession $session): void
    {
        abort_unless(
            ! $this->sessionIsLocked((string) $session->status),
            423,
            __('api.inventory.session_locked')
        );
    }

    public function assertCanViewSession(User $user, InventorySession $session): void
    {
        $this->assertAny($user, ['FN_VIEW']);
        if (! $this->isMember($user, (int) $session->id)) {
            abort(404);
        }
    }

    /**
     * @param  list<string>  $functionKeys
     */
    public function assertAny(User $user, array $functionKeys): void
    {
        $module = $this->module('MODULE_INVENTORY_SESSION');
        foreach ($functionKeys as $functionKey) {
            if ($this->authorization->can($user, $module, $this->fn($functionKey))) {
                return;
            }
        }
        abort(403, __('api.exceptions.forbidden'));
    }

    public function canViewBookQuantity(?User $user): bool
    {
        if ($user === null || $this->hasCountPermission($user)) {
            return false;
        }

        return $this->authorization->can(
            $user,
            $this->module('MODULE_INVENTORY_SESSION'),
            $this->fn('FN_VIEW_BOOK_QUANTITY')
        );
    }

    public function canExportBookQuantity(?User $user): bool
    {
        if ($user === null || $this->hasCountPermission($user)) {
            return false;
        }

        return $this->authorization->can(
            $user,
            $this->module('MODULE_INVENTORY_SESSION'),
            $this->fn('FN_EXPORT_BOOK_QUANTITY')
        );
    }

    public function assertCanViewBookQuantity(User $user): void
    {
        abort_unless($this->canViewBookQuantity($user), 403, __('api.inventory.book_forbidden'));
    }

    public function assertCanExportBookQuantity(User $user): void
    {
        abort_unless($this->canExportBookQuantity($user), 403, __('api.inventory.book_forbidden'));
    }

    public function canReadLookups(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $session = $this->module('MODULE_INVENTORY_SESSION');

        return $this->authorization->can($user, $this->module('MODULE_INVENTORY_CATALOG'), $this->fn('FN_VIEW'))
            || $this->authorization->can($user, $session, $this->fn('FN_VIEW'))
            || $this->authorization->can($user, $session, $this->fn('FN_COUNT'))
            || $this->authorization->can($user, $session, $this->fn('FN_ADD_LINE'));
    }

    public function assertCanReadLookups(User $user): void
    {
        abort_unless($this->canReadLookups($user), 403, __('api.exceptions.forbidden'));
    }

    public function canReadWarehouses(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $session = $this->module('MODULE_INVENTORY_SESSION');

        return $this->authorization->can($user, $this->module('MODULE_INVENTORY_CATALOG'), $this->fn('FN_VIEW'))
            || $this->authorization->can($user, $session, $this->fn('FN_VIEW'))
            || $this->authorization->can($user, $session, $this->fn('FN_CREATE'));
    }

    public function assertCanReadWarehouses(User $user): void
    {
        abort_unless($this->canReadWarehouses($user), 403, __('api.exceptions.forbidden'));
    }

    public function canManageCatalog(?User $user): bool
    {
        return $user !== null && $this->authorization->can(
            $user,
            $this->module('MODULE_INVENTORY_CATALOG'),
            $this->fn('FN_VIEW')
        );
    }

    /**
     * Quyền thao tác trên một dòng. Membership và khóa đợt được kiểm tra riêng.
     */
    public function lineActionAllowed(
        User $user,
        string $sessionStatus,
        string $lineStatus,
        string $action,
        ?int $countedByUserId = null,
    ): bool {
        if ($this->sessionIsLocked($sessionStatus)) {
            return false;
        }

        $session = $this->module('MODULE_INVENTORY_SESSION');
        $open = [
            InventorySession::STATUS_DRAFT,
            InventorySession::STATUS_IN_PROGRESS,
        ];

        return match ($action) {
            'add_line' => in_array($sessionStatus, $open, true)
                && $this->authorization->can($user, $session, $this->fn('FN_ADD_LINE')),
            'delete_line' => in_array($sessionStatus, $open, true)
                && $lineStatus === 'pending'
                && $this->authorization->can($user, $session, $this->fn('FN_DELETE_LINE')),
            'count' => $sessionStatus === InventorySession::STATUS_IN_PROGRESS
                && in_array($lineStatus, ['pending', 'counted', 'recount_required'], true)
                && $this->authorization->can($user, $session, $this->fn('FN_COUNT')),
            'submit' => $sessionStatus === InventorySession::STATUS_IN_PROGRESS
                && $lineStatus === 'counted'
                && $this->authorization->can($user, $session, $this->fn('FN_SUBMIT')),
            'approve' => in_array($sessionStatus, [InventorySession::STATUS_IN_PROGRESS, InventorySession::STATUS_PENDING_REVIEW], true)
                && $lineStatus === 'pending_review'
                && (int) $countedByUserId !== (int) $user->id
                && $this->authorization->can($user, $session, $this->fn('FN_APPROVE')),
            'reject' => in_array($sessionStatus, [InventorySession::STATUS_IN_PROGRESS, InventorySession::STATUS_PENDING_REVIEW], true)
                && $lineStatus === 'pending_review'
                && $this->authorization->can($user, $session, $this->fn('FN_REJECT')),
            default => false,
        };
    }

    public function assertLineAction(
        User $user,
        InventorySession $session,
        string $lineStatus,
        string $action,
        ?int $countedByUserId = null,
    ): void {
        $this->assertMember($user, $session);
        abort_unless(
            $this->lineActionAllowed($user, (string) $session->status, $lineStatus, $action, $countedByUserId),
            $this->sessionIsLocked((string) $session->status) ? 423 : 403,
            $this->sessionIsLocked((string) $session->status)
                ? __('api.inventory.session_locked')
                : __('api.exceptions.forbidden')
        );
    }

    private function hasCountPermission(User $user): bool
    {
        return $this->authorization->can(
            $user,
            $this->module('MODULE_INVENTORY_SESSION'),
            $this->fn('FN_COUNT')
        );
    }

    private function module(string $key): string
    {
        return (string) config('auth.authz.'.$key);
    }

    private function fn(string $key): string
    {
        return (string) config('auth.authz.'.$key);
    }
}
