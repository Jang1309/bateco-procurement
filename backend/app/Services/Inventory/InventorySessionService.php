<?php

namespace App\Services\Inventory;

use App\Models\ImportBatch;
use App\Models\InventoryActivityLog;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventorySession;
use App\Models\InventorySessionMember;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\AuthIdentityClient;
use App\Services\InternalAuthorizationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventorySessionService
{
    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InternalAuthorizationService $authorization,
        private readonly AuthIdentityClient $identity,
        private readonly InventoryAudit $audit,
        private readonly InventoryValueParser $values,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(User $user, int $page, int $perPage, array $query): array
    {
        $this->authorize($user, 'FN_VIEW');
        $builder = InventorySession::query()
            ->whereHas('members', fn ($members) => $members->where('user_id', (int) $user->id))
            ->with('warehouse:id,code,name');

        $search = trim((string) ($query['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $search).'%';
            $builder->where(function ($inner) use ($like): void {
                $inner->where('code', 'like', $like)->orWhere('name', 'like', $like);
            });
        }
        if (! empty($query['warehouse_id'])) {
            $builder->where('warehouse_id', (int) $query['warehouse_id']);
        }
        if (! empty($query['status'])) {
            $builder->where('status', (string) $query['status']);
        }
        if (! empty($query['date_from'])) {
            $builder->whereDate('end_date', '>=', (string) $query['date_from']);
        }
        if (! empty($query['date_to'])) {
            $builder->whereDate('start_date', '<=', (string) $query['date_to']);
        }
        $this->applyGridFilters($builder, is_array($query['filters'] ?? null) ? $query['filters'] : []);

        $sort = in_array($query['sort'] ?? '', ['code', 'name', 'start_date', 'end_date', 'status', 'created_at'], true)
            ? (string) $query['sort']
            : 'created_at';
        $order = ($query['order'] ?? '') === 'asc' ? 'asc' : 'desc';
        $total = (clone $builder)->count();
        $rows = $builder->orderBy($sort, $order)->forPage($page, $perPage)->get();
        $names = $this->names($rows->pluck('created_by_user_id')->all());

        return [
            'items' => $rows->map(fn (InventorySession $session) => $this->summary($session, $names))->all(),
            'total' => $total,
        ];
    }

    /**
     * AG Grid column filters from the session list. Unknown columns and
     * filter types are ignored; a filter that cannot match returns no rows.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<InventorySession>  $builder
     * @param  array<string, mixed>  $filters
     */
    private function applyGridFilters($builder, array $filters): void
    {
        foreach ($filters as $column => $model) {
            if (! is_array($model)) {
                continue;
            }
            match ((string) $column) {
                'code', 'name' => $this->applyTextFilter($builder, (string) $column, $model),
                'warehouse' => $this->applyWarehouseFilter($builder, $model),
                'start_date', 'end_date' => $this->applyDateFilter($builder, (string) $column, $model),
                'status' => $this->applyStatusFilter($builder, $model),
                'creator' => $this->applyCreatorFilter($builder, $model),
                default => null,
            };
        }
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array{0: string, 1: string}|null  [type, value]
     */
    private function textCondition(array $model): ?array
    {
        if (($model['filterType'] ?? null) !== 'text') {
            return null;
        }
        $value = trim((string) ($model['filter'] ?? ''));
        $type = (string) ($model['type'] ?? 'contains');
        if ($value === '' || mb_strlen($value) > 200 || ! in_array($type, ['contains', 'equals'], true)) {
            return null;
        }

        return [$type, $value];
    }

    private function likePattern(string $value): string
    {
        return '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $value).'%';
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function applyTextFilter($builder, string $column, array $model): void
    {
        $condition = $this->textCondition($model);
        if ($condition === null) {
            return;
        }
        [$type, $value] = $condition;
        $type === 'equals'
            ? $builder->where($column, $value)
            : $builder->where($column, 'like', $this->likePattern($value));
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function applyWarehouseFilter($builder, array $model): void
    {
        $condition = $this->textCondition($model);
        if ($condition === null) {
            return;
        }
        [$type, $value] = $condition;
        $builder->whereHas('warehouse', function ($warehouse) use ($type, $value): void {
            if ($type === 'equals') {
                $warehouse->where(fn ($inner) => $inner->where('code', $value)->orWhere('name', $value));

                return;
            }
            $like = $this->likePattern($value);
            $warehouse->where(fn ($inner) => $inner->where('code', 'like', $like)->orWhere('name', 'like', $like));
        });
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function applyDateFilter($builder, string $column, array $model): void
    {
        if (($model['filterType'] ?? null) !== 'date') {
            return;
        }
        $from = $this->filterDate($model['dateFrom'] ?? null);
        $to = $this->filterDate($model['dateTo'] ?? null);
        match ((string) ($model['type'] ?? '')) {
            'equals' => $from === null ? null : $builder->whereDate($column, '=', $from),
            'notEqual' => $from === null ? null : $builder->whereDate($column, '<>', $from),
            'lessThan' => $from === null ? null : $builder->whereDate($column, '<', $from),
            'greaterThan' => $from === null ? null : $builder->whereDate($column, '>', $from),
            'inRange' => $from === null || $to === null ? null : $builder->whereDate($column, '>=', $from)->whereDate($column, '<=', $to),
            default => null,
        };
    }

    private function filterDate(mixed $value): ?string
    {
        $date = substr(trim((string) $value), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
            ? $date
            : null;
    }

    /**
     * The grid shows translated labels, so the page sends the matching codes.
     *
     * @param  array<string, mixed>  $model
     */
    private function applyStatusFilter($builder, array $model): void
    {
        if (($model['filterType'] ?? null) !== 'set' || ! is_array($model['values'] ?? null)) {
            return;
        }
        $allowed = [
            InventorySession::STATUS_DRAFT,
            InventorySession::STATUS_IN_PROGRESS,
            InventorySession::STATUS_PENDING_REVIEW,
            InventorySession::STATUS_COMPLETED,
            InventorySession::STATUS_CANCELLED,
        ];
        $codes = array_values(array_intersect($allowed, array_map('strval', $model['values'])));
        $codes === [] ? $builder->whereRaw('1 = 0') : $builder->whereIn('status', $codes);
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function applyCreatorFilter($builder, array $model): void
    {
        $condition = $this->textCondition($model);
        if ($condition === null) {
            return;
        }
        try {
            $ids = User::idsByUsername($condition[0], $condition[1]);
        } catch (\Throwable) {
            $ids = [];
        }
        $ids === [] ? $builder->whereRaw('1 = 0') : $builder->whereIn('created_by_user_id', $ids);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function create(User $user, array $input, ?string $ip): array
    {
        $this->authorize($user, 'FN_CREATE');
        $this->values->rejectUnknown($input, ['name', 'warehouse_id', 'start_date', 'end_date', 'description']);
        $payload = $this->sessionPayload($input, null);

        return DB::connection('procurement')->transaction(function () use ($user, $payload, $ip) {
            $warehouse = $this->activeWarehouse((int) $payload['warehouse_id']);
            $session = InventorySession::query()->create([
                ...$payload,
                'code' => $this->nextCode($warehouse, $payload['start_date']),
                'status' => InventorySession::STATUS_DRAFT,
                'created_by_user_id' => (int) $user->id,
            ]);
            InventorySessionMember::query()->create([
                'inventory_session_id' => $session->id,
                'user_id' => (int) $user->id,
            ]);
            $this->audit->write((int) $session->id, 'session', (int) $session->id, 'session_created', $user, null, [
                'status' => InventorySession::STATUS_DRAFT,
            ], $ip);

            return $this->present($session->fresh(['warehouse']) ?? $session);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, int $id): array
    {
        $session = $this->visibleSession($user, $id);
        $names = $this->names([(int) $session->created_by_user_id]);

        return $this->summary($session, $names, true);
    }

    private function present(InventorySession $session): array
    {
        $names = $this->names([(int) $session->created_by_user_id]);

        return $this->summary($session, $names, true);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function update(User $user, int $id, array $input, ?string $ip): array
    {
        $this->authorize($user, 'FN_UPDATE');
        $this->values->rejectUnknown($input, ['name', 'warehouse_id', 'start_date', 'end_date', 'description']);

        return DB::connection('procurement')->transaction(function () use ($user, $id, $input, $ip) {
            $session = $this->lockVisible($user, $id);
            $this->assertDraft($session);
            $payload = $this->sessionPayload($input, $session);
            if ((int) $payload['warehouse_id'] !== (int) $session->warehouse_id && $this->hasLines($session)) {
                throw ValidationException::withMessages([
                    'warehouse_id' => __('api.inventory.warehouse_locked'),
                ]);
            }
            if ((int) $payload['warehouse_id'] !== (int) $session->warehouse_id) {
                $this->activeWarehouse((int) $payload['warehouse_id']);
            }
            $session->fill($payload);
            $session->save();
            $this->audit->write((int) $session->id, 'session', (int) $session->id, 'session_updated', $user, null, [
                'status' => $session->status,
            ], $ip);

            return $this->present($session->fresh(['warehouse']) ?? $session);
        });
    }

    public function delete(User $user, int $id): void
    {
        $this->authorize($user, 'FN_DELETE');
        DB::connection('procurement')->transaction(function () use ($user, $id): void {
            $session = $this->lockVisible($user, $id);
            if ($session->status === InventorySession::STATUS_COMPLETED) {
                abort(422, __('api.inventory.completed_cannot_delete'));
            }
            $this->assertDraft($session);
            if ($this->hasLines($session)) {
                throw ValidationException::withMessages([
                    'id' => __('api.inventory.session_has_lines'),
                ]);
            }
            $session->delete();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function members(User $user, int $id): array
    {
        $session = $this->visibleSession($user, $id);
        $ids = $session->members()->orderBy('id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $names = $this->names($ids);

        return array_map(fn (int $memberId) => [
            'user_id' => $memberId,
            'name' => $names[$memberId] ?? (string) $memberId,
            'is_creator' => $memberId === (int) $session->created_by_user_id,
        ], $ids);
    }

    /**
     * @param  list<int>  $userIds
     * @return list<array<string, mixed>>
     */
    public function syncMembers(User $user, int $id, array $userIds, ?string $ip): array
    {
        $this->authorize($user, 'FN_MANAGE_MEMBERS');
        $ids = array_map(static fn ($value) => (int) $value, $userIds);
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'user_ids' => __('api.inventory.duplicate_member'),
            ]);
        }
        if ($ids === []) {
            throw ValidationException::withMessages([
                'user_ids' => __('api.inventory.member_required'),
            ]);
        }
        $this->assertInternalUsers($ids);

        DB::connection('procurement')->transaction(function () use ($user, $id, $ids, $ip): void {
            $session = $this->lockVisible($user, $id);
            $this->access->assertUnlocked($session);
            $session->members()->delete();
            foreach ($ids as $memberId) {
                InventorySessionMember::query()->create([
                    'inventory_session_id' => $session->id,
                    'user_id' => $memberId,
                ]);
            }
            $this->audit->write((int) $session->id, 'members', (int) $session->id, 'members_updated', $user, null, [
                'user_ids' => $ids,
            ], $ip);
        });

        $names = $this->names($ids);
        $creatorId = (int) InventorySession::query()->whereKey($id)->value('created_by_user_id');

        return array_map(fn (int $memberId) => [
            'user_id' => $memberId,
            'name' => $names[$memberId] ?? (string) $memberId,
            'is_creator' => $memberId === $creatorId,
        ], $ids);
    }

    /**
     * @return array<string, mixed>
     */
    public function start(User $user, int $id, ?string $ip): array
    {
        $this->authorize($user, 'FN_START');
        // Gọi Identity một lần, ngoài transaction, để không giữ khóa đợt trong lúc chờ mạng.
        $people = $this->reviewTeamPeople($user, $id);

        return DB::connection('procurement')->transaction(function () use ($user, $id, $ip, $people) {
            $session = $this->lockVisible($user, $id);
            if ($this->access->sessionIsLocked((string) $session->status)) {
                $this->access->assertUnlocked($session);
            }
            $this->assertDraft($session);
            $this->activeWarehouse((int) $session->warehouse_id);
            $this->assertReviewTeam($session, $people);
            $session->status = InventorySession::STATUS_IN_PROGRESS;
            $session->save();
            $this->audit->write((int) $session->id, 'session', (int) $session->id, 'session_started', $user, [
                'status' => InventorySession::STATUS_DRAFT,
            ], ['status' => InventorySession::STATUS_IN_PROGRESS], $ip);

            return $this->present($session->fresh(['warehouse']) ?? $session);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function submit(User $user, int $id, ?string $ip): array
    {
        $this->authorize($user, 'FN_SUBMIT');

        return DB::connection('procurement')->transaction(function () use ($user, $id, $ip) {
            $session = $this->lockVisible($user, $id);
            if ($session->status !== InventorySession::STATUS_IN_PROGRESS) {
                abort(422, __('api.inventory.status_not_allowed'));
            }
            $statuses = $this->lineStatuses($session);
            if ($statuses === []) {
                abort(422, __('api.inventory.submit_requires_lines'));
            }
            $blocked = array_diff($statuses, ['pending_review', 'approved']);
            if ($blocked !== []) {
                abort(422, __('api.inventory.submit_requires_review'));
            }
            $session->status = InventorySession::STATUS_PENDING_REVIEW;
            $session->save();
            $this->audit->write((int) $session->id, 'session', (int) $session->id, 'session_submitted', $user, [
                'status' => InventorySession::STATUS_IN_PROGRESS,
            ], ['status' => InventorySession::STATUS_PENDING_REVIEW], $ip);

            return $this->present($session->fresh(['warehouse']) ?? $session);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function complete(User $user, int $id, ?string $ip): array
    {
        $this->authorize($user, 'FN_COMPLETE');

        return DB::connection('procurement')->transaction(function () use ($user, $id, $ip) {
            $session = $this->lockVisible($user, $id);
            if ($session->status !== InventorySession::STATUS_PENDING_REVIEW) {
                abort(422, __('api.inventory.status_not_allowed'));
            }
            $progress = $this->progress($session);
            if ($progress['total'] < 1 || $progress['approved'] !== $progress['total'] || ($progress['by_status']['recount_required'] ?? 0) > 0) {
                abort(422, __('api.inventory.complete_requires_approval'));
            }
            if (ImportBatch::query()
                ->where('inventory_session_id', $session->id)
                ->whereIn('import_type', ['inventory_items', 'inventory_book_quantities'])
                ->whereIn('status', ['queued', 'processing', 'confirming'])
                ->exists()) {
                abort(422, __('api.inventory.import_in_progress'));
            }
            $session->status = InventorySession::STATUS_COMPLETED;
            $session->completed_by_user_id = (int) $user->id;
            $session->completed_at = now();
            $session->save();
            $this->audit->write((int) $session->id, 'session', (int) $session->id, 'session_completed', $user, [
                'status' => InventorySession::STATUS_PENDING_REVIEW,
            ], ['status' => InventorySession::STATUS_COMPLETED], $ip);
            $payload = $this->present($session->fresh(['warehouse']) ?? $session);
            $missingBook = InventoryChemicalItem::query()->where('inventory_session_id', $session->id)->whereNull('book_quantity')->count()
                + InventoryEquipmentItem::query()->where('inventory_session_id', $session->id)->whereNull('book_quantity')->count();
            if ($missingBook > 0 && $this->access->canViewBookQuantity($user)) {
                $payload['warnings'] = [[
                    'code' => 'book_quantity_missing',
                    'message' => __('api.inventory.book_quantity_missing', ['count' => $missingBook]),
                ]];
            }

            return $payload;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(User $user, int $id, string $reason, ?string $ip): array
    {
        $this->authorize($user, 'FN_CANCEL');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => __('api.inventory.required'),
            ]);
        }

        return DB::connection('procurement')->transaction(function () use ($user, $id, $reason, $ip) {
            $session = $this->lockVisible($user, $id);
            if ($this->access->sessionIsLocked((string) $session->status)) {
                $this->access->assertUnlocked($session);
            }
            if (! in_array($session->status, [
                InventorySession::STATUS_DRAFT,
                InventorySession::STATUS_IN_PROGRESS,
            ], true)) {
                abort(422, __('api.inventory.status_not_allowed'));
            }
            $from = $session->status;
            $session->status = InventorySession::STATUS_CANCELLED;
            $session->cancelled_by_user_id = (int) $user->id;
            $session->cancelled_at = now();
            $session->cancel_reason = $reason;
            $session->save();
            $this->audit->write((int) $session->id, 'session', (int) $session->id, 'session_cancelled', $user, [
                'status' => $from,
            ], ['status' => InventorySession::STATUS_CANCELLED], $ip);

            return $this->present($session->fresh(['warehouse']) ?? $session);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function activity(User $user, int $id): array
    {
        return $this->activityLogs($user, $id, 1, 200, null)['items'];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function activityLogs(User $user, int $id, int $page, int $perPage, ?string $search): array
    {
        $session = $this->visibleSession($user, $id);
        $query = InventoryActivityLog::query()->where('inventory_session_id', $session->id);
        $needle = trim((string) $search);
        if ($needle !== '') {
            $like = '%'.str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $needle).'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('action', 'like', $like)->orWhere('subject_type', 'like', $like);
            });
        }
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('id')->forPage($page, $perPage)->get();
        $names = $this->names($rows->pluck('user_id')->all());
        $canBook = $this->access->canViewBookQuantity($user);

        return [
            'items' => $rows->map(function (InventoryActivityLog $row) use ($names, $canBook) {
                return [
                    'id' => (int) $row->id,
                    'action' => $row->action,
                    'subject_type' => $row->subject_type,
                    'subject_id' => $row->subject_id === null ? null : (int) $row->subject_id,
                    'user_id' => $row->user_id === null ? null : (int) $row->user_id,
                    'user_name' => $row->user_id === null ? null : ($names[(int) $row->user_id] ?? (string) $row->user_id),
                    'old_values' => $this->maskLog($row->old_values, $canBook),
                    'new_values' => $this->maskLog($row->new_values, $canBook),
                    'created_at' => optional($row->created_at)->toDateTimeString(),
                ];
            })->all(),
            'total' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, warehouse_id: int, start_date: string, end_date: string, description: ?string}
     */
    private function sessionPayload(array $input, ?InventorySession $current): array
    {
        $name = $this->values->text($input['name'] ?? $current?->name, 'name', 255, true);
        $start = $this->values->date($input['start_date'] ?? optional($current?->start_date)->toDateString(), 'start_date');
        $end = $this->values->date($input['end_date'] ?? optional($current?->end_date)->toDateString(), 'end_date');
        if ($start === null || $end === null) {
            throw ValidationException::withMessages([
                'start_date' => __('api.inventory.date_invalid'),
            ]);
        }
        if ($end < $start) {
            throw ValidationException::withMessages([
                'end_date' => __('api.inventory.date_order'),
            ]);
        }
        $warehouseId = (int) ($input['warehouse_id'] ?? $current?->warehouse_id ?? 0);
        if ($warehouseId < 1) {
            throw ValidationException::withMessages([
                'warehouse_id' => __('api.inventory.required'),
            ]);
        }

        return [
            'name' => (string) $name,
            'warehouse_id' => $warehouseId,
            'start_date' => $start,
            'end_date' => $end,
            'description' => $this->values->text($input['description'] ?? $current?->description, 'description', 4000),
        ];
    }

    private function activeWarehouse(int $id): InventoryWarehouse
    {
        $warehouse = InventoryWarehouse::query()->whereKey($id)->where('is_active', true)->first();
        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => __('api.inventory.warehouse_inactive'),
            ]);
        }

        return $warehouse;
    }

    private function nextCode(InventoryWarehouse $warehouse, string $startDate): string
    {
        $month = substr($startDate, 0, 4).substr($startDate, 5, 2);
        $prefix = 'KK-'.$warehouse->code.'-'.$month.'-';
        if (mb_strlen($prefix) + 3 > 50) {
            throw ValidationException::withMessages([
                'warehouse_id' => __('api.inventory.code_too_long'),
            ]);
        }
        $locked = DB::connection('procurement')->selectOne(
            'SET NOCOUNT ON; DECLARE @result int; EXEC @result = sp_getapplock @Resource = ?, @LockMode = ?, @LockOwner = ?, @LockTimeout = ?; SELECT @result AS lock_result;',
            ['inventory-session:'.$prefix, 'Exclusive', 'Transaction', 15000]
        );
        if ((int) ($locked->lock_result ?? -1) < 0) {
            abort(409, __('api.inventory.version_conflict'));
        }
        $like = str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $prefix).'%';
        $latest = InventorySession::query()->where('code', 'like', $like)->orderByDesc('id')->value('code');
        $sequence = 1;
        if (is_string($latest) && str_starts_with($latest, $prefix)) {
            $sequence = ((int) substr($latest, strlen($prefix))) + 1;
        }

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    private function visibleSession(User $user, int $id): InventorySession
    {
        $this->authorize($user, 'FN_VIEW');
        $session = InventorySession::query()->with('warehouse:id,code,name')->find($id);
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }

        return $session;
    }

    private function lockVisible(User $user, int $id): InventorySession
    {
        $this->authorize($user, 'FN_VIEW');
        $session = InventorySession::query()->whereKey($id)->lockForUpdate()->first();
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }

        return $session;
    }

    /**
     * Tra Identity một lần cho toàn bộ thành viên đợt nháp.
     * Đợt không còn nháp thì không gọi: transaction sẽ trả đúng lỗi trạng thái.
     *
     * @return array<int, User>
     */
    private function reviewTeamPeople(User $user, int $id): array
    {
        $session = $this->visibleSession($user, $id);
        if ($session->status !== InventorySession::STATUS_DRAFT) {
            return [];
        }
        $memberIds = $this->memberIds($session);
        if ($memberIds === []) {
            return [];
        }
        try {
            $users = $this->identity->users(['ids' => $memberIds, 'types' => ['internal', 'other']]);
        } catch (\Throwable $exception) {
            report($exception);
            abort(503, __('api.inventory.identity_unavailable'));
        }
        $people = [];
        foreach ($users as $person) {
            if ($person instanceof User && in_array((int) $person->id, $memberIds, true)) {
                $people[(int) $person->id] = $person;
            }
        }

        return $people;
    }

    /**
     * @return list<int>
     */
    private function memberIds(InventorySession $session): array
    {
        return $session->members()->pluck('user_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Quyền phụ thuộc type + username (resolve phòng ban/chức danh), nên chỉ đánh giá trên user thật từ Identity.
     * Thành viên Identity không trả về (bị khóa/xóa, hoặc được thêm sau lúc tra) không được tính.
     *
     * @param  array<int, User>  $people
     */
    private function assertReviewTeam(InventorySession $session, array $people): void
    {
        $module = (string) config('auth.authz.MODULE_INVENTORY_SESSION');
        $counters = [];
        $approvers = [];
        foreach ($this->memberIds($session) as $memberId) {
            $person = $people[$memberId] ?? null;
            if ($person === null) {
                continue;
            }
            if ($this->authorization->can($person, $module, (string) config('auth.authz.FN_COUNT'))) {
                $counters[] = $memberId;
            }
            if ($this->authorization->can($person, $module, (string) config('auth.authz.FN_APPROVE'))) {
                $approvers[] = $memberId;
            }
        }
        foreach ($counters as $counter) {
            foreach ($approvers as $approver) {
                if ($counter !== $approver) {
                    return;
                }
            }
        }

        throw ValidationException::withMessages([
            'members' => __('api.inventory.review_team_required'),
        ]);
    }

    /**
     * @return list<string>
     */
    private function lineStatuses(InventorySession $session): array
    {
        return [
            ...InventoryChemicalItem::query()->where('inventory_session_id', $session->id)->pluck('status')->values()->all(),
            ...InventoryEquipmentItem::query()->where('inventory_session_id', $session->id)->pluck('status')->values()->all(),
        ];
    }

    private function maskLog(mixed $value, bool $canBook): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        $decoded = is_array($value) ? $value : json_decode((string) $value, true);
        if (! is_array($decoded)) {
            return null;
        }
        if (! $canBook) {
            unset($decoded['book_quantity'], $decoded['book_quantity_updated_by_user_id'], $decoded['book_quantity_updated_at']);
        }

        return $decoded === [] ? null : $decoded;
    }

    private function assertDraft(InventorySession $session): void
    {
        if ($session->status !== InventorySession::STATUS_DRAFT) {
            abort(422, __('api.inventory.status_not_allowed'));
        }
    }

    private function hasLines(InventorySession $session): bool
    {
        return $session->chemicals()->exists() || $session->equipment()->exists();
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function summary(InventorySession $session, array $names, bool $detailed = false): array
    {
        $session->loadMissing('warehouse:id,code,name');
        $progress = $this->progress($session);
        $payload = [
            'id' => (int) $session->id,
            'code' => $session->code,
            'name' => $session->name,
            'warehouse' => $session->warehouse === null ? null : [
                'id' => (int) $session->warehouse->id,
                'code' => $session->warehouse->code,
                'name' => $session->warehouse->name,
            ],
            'start_date' => optional($session->start_date)->toDateString(),
            'end_date' => optional($session->end_date)->toDateString(),
            'status' => $session->status,
            'description' => $session->description,
            'created_by' => [
                'id' => (int) $session->created_by_user_id,
                'name' => $names[(int) $session->created_by_user_id] ?? (string) $session->created_by_user_id,
            ],
            'line_count' => $progress['total'],
            'progress' => $progress,
        ];
        if ($detailed) {
            $payload['cancel_reason'] = $session->cancel_reason;
            $payload['completed_at'] = optional($session->completed_at)->toDateTimeString();
            $payload['cancelled_at'] = optional($session->cancelled_at)->toDateTimeString();
        }

        return $payload;
    }

    /**
     * @return array{total: int, approved: int, percent: float, by_status: array<string, int>}
     */
    private function progress(InventorySession $session): array
    {
        $counts = [];
        foreach ([InventoryChemicalItem::query(), InventoryEquipmentItem::query()] as $query) {
            $rows = $query->where('inventory_session_id', $session->id)
                ->select('status', DB::raw('count(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status');
            foreach ($rows as $status => $total) {
                $counts[(string) $status] = ($counts[(string) $status] ?? 0) + (int) $total;
            }
        }
        $total = array_sum($counts);
        $approved = $counts['approved'] ?? 0;

        return [
            'total' => $total,
            'approved' => $approved,
            'percent' => $total === 0 ? 0.0 : round(($approved / $total) * 100, 1),
            'by_status' => $counts,
        ];
    }

    /**
     * @param  list<mixed>  $ids
     * @return array<int, string>
     */
    private function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn ($id) => (int) $id, $ids))));
        if ($ids === []) {
            return [];
        }
        try {
            $users = $this->identity->users(['ids' => $ids, 'types' => ['internal', 'other']]);
        } catch (\Throwable) {
            return [];
        }
        $names = [];
        foreach ($users as $person) {
            $names[(int) $person->id] = (string) ($person->username !== '' ? $person->username : $person->id);
        }

        return $names;
    }

    /**
     * @param  list<int>  $ids
     */
    private function assertInternalUsers(array $ids): void
    {
        $users = $this->identity->users(['ids' => $ids, 'types' => ['internal']]);
        $found = [];
        foreach ($users as $person) {
            if ((string) $person->type === 'internal') {
                $found[] = (int) $person->id;
            }
        }
        $missing = array_values(array_diff($ids, $found));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'user_ids' => __('api.inventory.member_invalid'),
            ]);
        }
    }

    private function authorize(User $user, string $functionKey): void
    {
        $this->authorization->authorize(
            $user,
            (string) config('auth.authz.MODULE_INVENTORY_SESSION'),
            (string) config('auth.authz.'.$functionKey),
        );
    }
}
