<?php

namespace App\Services\Inventory;

use App\Models\InventoryActivityLog;
use App\Models\User;

class InventoryAudit
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function write(
        int $sessionId,
        string $subjectType,
        ?int $subjectId,
        string $action,
        ?User $user,
        ?array $old = null,
        ?array $new = null,
        ?string $ip = null,
    ): void {
        InventoryActivityLog::query()->create([
            'inventory_session_id' => $sessionId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'action' => $action,
            'old_values' => $this->encode($old),
            'new_values' => $this->encode($new),
            'user_id' => $user ? (int) $user->id : null,
            'ip_address' => $ip,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    private function encode(?array $values): ?string
    {
        if ($values === null) {
            return null;
        }
        unset(
            $values['book_quantity'],
            $values['book_quantity_updated_by_user_id'],
            $values['book_quantity_updated_at'],
        );
        if ($values === []) {
            return null;
        }

        return json_encode($values, JSON_UNESCAPED_UNICODE);
    }
}
