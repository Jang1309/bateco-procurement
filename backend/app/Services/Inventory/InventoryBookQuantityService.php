<?php

namespace App\Services\Inventory;

use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\InventorySessionMember;
use App\Models\User;
use App\Services\InternalAuthorizationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class InventoryBookQuantityService
{
    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InternalAuthorizationService $authorization,
        private readonly InventoryAudit $audit,
        private readonly InventoryValueParser $values,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(User $user, int $sessionId, int $page, int $perPage, ?string $kind, ?string $search): array
    {
        $session = $this->session($user, $sessionId);
        $this->access->assertCanViewBookQuantity($user);
        $needle = $search === null ? '' : trim($search);
        $chemicalQuery = $kind === 'equipment' ? null : $this->bookQuery(InventoryChemicalItem::query(), (int) $session->id, $needle, 'chemical');
        $equipmentQuery = $kind === 'chemical' ? null : $this->bookQuery(InventoryEquipmentItem::query(), (int) $session->id, $needle, 'equipment');
        $chemicalTotal = $chemicalQuery === null ? 0 : (clone $chemicalQuery)->count();
        $equipmentTotal = $equipmentQuery === null ? 0 : (clone $equipmentQuery)->count();
        $offset = max(0, ($page - 1) * $perPage);
        $items = [];
        if ($chemicalQuery !== null && $offset < $chemicalTotal) {
            foreach ((clone $chemicalQuery)->orderBy('id')->skip($offset)->take($perPage)->get() as $row) {
                $items[] = $this->row('chemical', $row);
            }
        }
        $remaining = $perPage - count($items);
        if ($equipmentQuery !== null && $remaining > 0) {
            foreach ((clone $equipmentQuery)->orderBy('id')->skip(max(0, $offset - $chemicalTotal))->take($remaining)->get() as $row) {
                $items[] = $this->row('equipment', $row);
            }
        }

        return [
            'items' => $items,
            'total' => $chemicalTotal + $equipmentTotal,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function update(User $user, string $kind, int $id, array $input, ?string $ip): array
    {
        $this->values->rejectUnknown($input, ['book_quantity', 'version']);
        $this->assertCanUpdateBook($user);
        $version = $this->values->version($input['version'] ?? null);
        $quantity = $this->values->decimal($input['book_quantity'] ?? null, 'book_quantity');

        return DB::connection('procurement')->transaction(function () use ($user, $kind, $id, $version, $quantity, $ip) {
            $model = $kind === 'chemical' ? InventoryChemicalItem::query() : InventoryEquipmentItem::query();
            $sessions = InventorySessionMember::query()->where('user_id', (int) $user->id)->select('inventory_session_id');
            $existing = $model->whereKey($id)->whereIn('inventory_session_id', $sessions)->first();
            if ($existing === null) {
                abort(404);
            }
            $session = InventorySession::query()->whereKey($existing->inventory_session_id)->lockForUpdate()->first();
            if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
                abort(404);
            }
            $this->access->assertUnlocked($session);
            $this->assertCanUpdateBook($user);
            $line = $model->whereKey($id)->lockForUpdate()->first();
            if ($line === null || (int) $line->version !== $version) {
                abort(409, __('api.inventory.version_conflict'));
            }
            $line->book_quantity = $quantity;
            $line->book_quantity_updated_by_user_id = (int) $user->id;
            $line->book_quantity_updated_at = now();
            $line->version = (int) $line->version + 1;
            $line->save();
            $this->audit->write((int) $session->id, $kind, (int) $line->id, 'book_quantity_updated', $user, null, null, $ip);

            return $this->row($kind, $line);
        });
    }

    private function assertCanUpdateBook(User $user): void
    {
        $module = (string) config('auth.authz.MODULE_INVENTORY_SESSION');
        if ($this->authorization->can($user, $module, (string) config('auth.authz.FN_COUNT'))) {
            abort(403, __('api.inventory.book_forbidden'));
        }
        if (! $this->authorization->can($user, $module, (string) config('auth.authz.FN_UPDATE_BOOK_QUANTITY'))) {
            abort(403, __('api.exceptions.forbidden'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $kind, Model $line): array
    {
        $unitId = $line->getAttribute('unit_id');
        $unit = $unitId === null ? null : InventoryLookupValue::query()->find($unitId);

        return [
            'id' => (int) $line->getAttribute('id'),
            'kind' => $kind,
            'bravo_item_code' => $line->getAttribute('bravo_item_code'),
            'item_name' => $line->getAttribute('item_name'),
            'batch_no' => $kind === 'chemical' ? $line->getAttribute('batch_no') : null,
            'serial_no' => $kind === 'equipment' ? $line->getAttribute('serial_no') : null,
            'unit_name' => $unit?->name,
            'book_quantity' => $line->getAttribute('book_quantity'),
            'book_entered' => $line->getAttribute('book_quantity') !== null,
            'version' => (int) $line->getAttribute('version'),
            'status' => $line->getAttribute('status'),
        ];
    }

    private function bookQuery(Builder $query, int $sessionId, string $needle, string $kind): Builder
    {
        $query->where('inventory_session_id', $sessionId);
        if ($needle === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $needle).'%';
        $query->where(function ($inner) use ($like, $kind): void {
            $inner->where('item_name', 'like', $like)->orWhere('bravo_item_code', 'like', $like);
            if ($kind === 'chemical') {
                $inner->orWhere('batch_no', 'like', $like);
            } else {
                $inner->orWhere('serial_no', 'like', $like);
            }
        });

        return $query;
    }

    private function session(User $user, int $sessionId): InventorySession
    {
        $this->access->assertCanViewBookQuantity($user);
        $session = InventorySession::query()->find($sessionId);
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }

        return $session;
    }
}
