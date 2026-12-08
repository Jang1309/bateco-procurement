<?php

namespace App\Services\Inventory;

use App\Models\InventoryAttachment;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\InventorySessionMember;
use App\Models\User;
use App\Services\InternalAuthorizationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryLineService
{
    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InternalAuthorizationService $authorization,
        private readonly InventoryAudit $audit,
        private readonly InventoryValueParser $values,
        private readonly InventoryChemicalCalculationService $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(User $user, int $sessionId, string $kind, int $page, int $perPage, array $query): array
    {
        $session = $this->readableSession($user, $sessionId);
        $this->rejectBookQuery($user, $query);
        $builder = $this->query($kind)->where('inventory_session_id', $session->id);
        $search = trim((string) ($query['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $search).'%';
            $builder->where(function ($inner) use ($kind, $like): void {
                $inner->where('item_name', 'like', $like)->orWhere('bravo_item_code', 'like', $like);
                if ($kind === 'chemical') {
                    $inner->orWhere('batch_no', 'like', $like);
                } else {
                    $inner->orWhere('serial_no', 'like', $like);
                }
            });
        }
        if (! empty($query['status'])) {
            $builder->where('status', (string) $query['status']);
        }
        $sort = $this->sortColumn($user, $kind, (string) ($query['sort'] ?? ''));
        $order = ($query['order'] ?? '') === 'desc' ? 'desc' : 'asc';
        $total = (clone $builder)->count();
        $builder->orderBy($sort, $order);
        if ($sort !== 'id') {
            $builder->orderBy('id');
        }
        $rows = $builder->forPage($page, $perPage)->get();
        $canBook = $this->access->canViewBookQuantity($user);

        return [
            'items' => $this->presentMany($session, $kind, $rows->all(), $canBook),
            'total' => $total,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, string $kind, int $id): array
    {
        $this->access->assertAny($user, ['FN_VIEW']);
        $line = $this->scopedLine($user, $kind, $id);
        $session = InventorySession::query()->findOrFail($line->inventory_session_id);

        return $this->presentMany($session, $kind, [$line], $this->access->canViewBookQuantity($user))[0];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function create(User $user, int $sessionId, string $kind, array $input, ?string $ip): array
    {
        $this->values->rejectUnknown($input, $this->writeFields($kind));
        $this->access->assertAny($user, ['FN_ADD_LINE']);

        return DB::connection('procurement')->transaction(function () use ($user, $sessionId, $kind, $input, $ip) {
            $session = $this->lockSession($user, $sessionId);
            if (! $this->access->lineActionAllowed($user, (string) $session->status, 'pending', 'add_line')) {
                abort(403, __('api.exceptions.forbidden'));
            }
            $fields = $this->fields($kind, $input, null);
            /** @var Model $line */
            $line = $this->query($kind)->create([
                ...$fields,
                'inventory_session_id' => $session->id,
                'status' => 'pending',
                'source_type' => 'manual',
                'version' => 1,
                'created_by_user_id' => (int) $user->id,
                'updated_by_user_id' => (int) $user->id,
            ]);
            $this->audit->write((int) $session->id, $kind, (int) $line->id, 'item_created', $user, null, [
                'status' => 'pending',
            ], $ip);

            return $this->withWarnings($session, $kind, $line, $user);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function update(User $user, string $kind, int $id, array $input, ?string $ip): array
    {
        $this->values->rejectUnknown($input, [...$this->writeFields($kind), 'version']);
        $this->access->assertAny($user, ['FN_UPDATE', 'FN_ADD_LINE']);
        $version = $this->values->version($input['version'] ?? null);

        return DB::connection('procurement')->transaction(function () use ($user, $kind, $id, $input, $version, $ip) {
            [$session, $line] = $this->lockLine($user, $kind, $id);
            $this->assertPendingEdit($user, $session, $line);
            $this->assertVersion($line, $version);
            $line->fill($this->fields($kind, $input, $line));
            $line->version = (int) $line->version + 1;
            $line->updated_by_user_id = (int) $user->id;
            $line->save();
            $this->audit->write((int) $session->id, $kind, (int) $line->id, 'item_updated', $user, null, [
                'status' => $line->status,
            ], $ip);

            return $this->withWarnings($session, $kind, $line, $user);
        });
    }

    public function delete(User $user, string $kind, int $id, ?string $ip): void
    {
        $this->access->assertAny($user, ['FN_DELETE_LINE']);
        DB::connection('procurement')->transaction(function () use ($user, $kind, $id, $ip): void {
            [$session, $line] = $this->lockLine($user, $kind, $id);
            if (! $this->access->lineActionAllowed($user, (string) $session->status, (string) $line->status, 'delete_line')) {
                $this->deny($session);
            }
            $lineId = (int) $line->id;
            $line->delete();
            $this->audit->write((int) $session->id, $kind, $lineId, 'item_deleted', $user, [
                'status' => 'pending',
            ], null, $ip);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function count(User $user, string $kind, int $id, array $input, ?string $ip): array
    {
        $this->values->rejectUnknown($input, $this->countFields($kind));
        $this->access->assertAny($user, ['FN_COUNT']);
        $version = $this->values->version($input['version'] ?? null);

        return DB::connection('procurement')->transaction(function () use ($user, $kind, $id, $input, $version, $ip) {
            [$session, $line] = $this->lockLine($user, $kind, $id);
            if (! $this->access->lineActionAllowed($user, (string) $session->status, (string) $line->status, 'count')) {
                $this->deny($session);
            }
            $this->assertVersion($line, $version);
            $line->fill($this->countPayload($kind, $input, $line));
            $line->status = 'counted';
            $line->counted_by_user_id = (int) $user->id;
            $line->counted_at = now();
            $line->version = (int) $line->version + 1;
            $line->updated_by_user_id = (int) $user->id;
            $line->save();
            $this->audit->write((int) $session->id, $kind, (int) $line->id, 'item_counted', $user, null, [
                'status' => 'counted',
            ], $ip);

            return $this->presentMany($session, $kind, [$line->fresh() ?? $line], false)[0];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function transition(User $user, string $kind, int $id, string $action, array $input, ?string $ip): array
    {
        $this->values->rejectUnknown($input, $action === 'reject' ? ['version', 'reject_reason'] : ['version']);
        $this->access->assertAny($user, [$action === 'submit' ? 'FN_SUBMIT' : ($action === 'approve' ? 'FN_APPROVE' : 'FN_REJECT')]);
        $version = $this->values->version($input['version'] ?? null);

        return DB::connection('procurement')->transaction(function () use ($user, $kind, $id, $action, $input, $version, $ip) {
            [$session, $line] = $this->lockLine($user, $kind, $id);
            if (! $this->access->lineActionAllowed($user, (string) $session->status, (string) $line->status, $action, $line->counted_by_user_id === null ? null : (int) $line->counted_by_user_id)) {
                $this->deny($session);
            }
            if ($action === 'approve' && $line->counted_by_user_id === null) {
                abort(403, __('api.exceptions.forbidden'));
            }
            $this->assertVersion($line, $version);
            $from = (string) $line->status;
            if ($action === 'submit') {
                $this->assertReadyToSubmit($kind, $line);
                $line->status = 'pending_review';
            } elseif ($action === 'approve') {
                $line->status = 'approved';
                $line->supervised_by_user_id = (int) $user->id;
                $line->supervised_at = now();
            } else {
                $line->status = 'recount_required';
                $line->supervised_by_user_id = null;
                $line->supervised_at = null;
                $line->reject_reason = $this->values->text($input['reject_reason'] ?? null, 'reject_reason', 1000, true);
                if ($session->status === InventorySession::STATUS_PENDING_REVIEW) {
                    $session->status = InventorySession::STATUS_IN_PROGRESS;
                    $session->save();
                }
            }
            $line->version = (int) $line->version + 1;
            $line->updated_by_user_id = (int) $user->id;
            $line->save();
            $this->audit->write((int) $session->id, $kind, (int) $line->id, match ($action) {
                'submit' => 'item_submitted',
                'approve' => 'item_approved',
                default => 'item_recount_requested',
            }, $user, [
                'status' => $from,
            ], [
                'status' => $line->status,
                ...($action === 'reject' ? ['reject_reason' => $line->reject_reason] : []),
            ], $ip);

            return $this->presentMany($session, $kind, [$line->fresh() ?? $line], $this->access->canViewBookQuantity($user))[0];
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function fields(string $kind, array $input, ?Model $current): array
    {
        $creating = $current === null;
        $spec = $this->spec($kind);
        $parsed = [];
        if ($creating || array_key_exists('item_name', $input)) {
            $parsed['item_name'] = $this->values->text($input['item_name'] ?? null, 'item_name', 500, true);
        }
        foreach ($spec['strings'] as $field => $max) {
            if (! $creating && ! array_key_exists($field, $input)) {
                continue;
            }
            $parsed[$field] = $this->values->text($input[$field] ?? null, $field, $max);
        }
        foreach ($spec['decimals'] as $field) {
            if (! $creating && ! array_key_exists($field, $input)) {
                continue;
            }
            $parsed[$field] = $this->values->decimal($input[$field] ?? null, $field);
        }
        foreach ($spec['dates'] as $field) {
            if (! $creating && ! array_key_exists($field, $input)) {
                continue;
            }
            $parsed[$field] = $this->values->date($input[$field] ?? null, $field);
        }
        $this->values->requireDateOrder(
            array_key_exists('manufacturing_date', $parsed) ? $parsed['manufacturing_date'] : $this->storedDate($current, 'manufacturing_date'),
            array_key_exists('expiry_date', $parsed) ? $parsed['expiry_date'] : $this->storedDate($current, 'expiry_date'),
        );
        if ($kind === 'equipment' && ($creating || array_key_exists('manufacturing_year', $input))) {
            $year = $input['manufacturing_year'] ?? null;
            if ($year === null || $year === '') {
                $parsed['manufacturing_year'] = null;
            } elseif (! is_numeric($year) || (int) $year < 1900 || (int) $year > 2100) {
                throw ValidationException::withMessages([
                    'manufacturing_year' => __('api.inventory.date_invalid'),
                ]);
            } else {
                $parsed['manufacturing_year'] = (int) $year;
            }
        }
        foreach ($spec['lookups'] as $field => $type) {
            if (! $creating && ! array_key_exists($field, $input)) {
                continue;
            }
            $currentId = $current?->getAttribute($field);
            $parsed[$field] = $this->lookup($input[$field] ?? null, $type, $field, $currentId === null ? null : (int) $currentId, $kind);
        }

        return $parsed;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function countPayload(string $kind, array $input, Model $current): array
    {
        $parsed = [];
        foreach ($this->spec($kind)['count_decimals'] as $field) {
            $parsed[$field] = $this->values->decimal($input[$field] ?? null, $field);
        }
        $parsed['counting_date'] = $this->values->date($input['counting_date'] ?? null, 'counting_date');
        $parsed['remark'] = $this->values->text($input['remark'] ?? null, 'remark', 4000);
        foreach ($this->spec($kind)['count_lookups'] as $field => $type) {
            $currentId = $current->getAttribute($field);
            $parsed[$field] = $this->lookup($input[$field] ?? null, $type, $field, $currentId === null ? null : (int) $currentId, $kind);
        }

        return $parsed;
    }

    private function storedDate(?Model $current, string $field): ?string
    {
        if ($current === null) {
            return null;
        }
        $value = $current->getAttribute($field);
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value === null || $value === '' ? null : substr((string) $value, 0, 10);
    }

    private function lookup(mixed $value, string $type, string $field, ?int $currentId, string $kind): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_int($value) && ! (is_string($value) && preg_match('/^[1-9]\d*$/', $value))) {
            throw ValidationException::withMessages([
                $field => __('api.inventory.lookup_invalid'),
            ]);
        }
        $id = (int) $value;
        $match = InventoryLookupValue::query()
            ->whereKey($id)
            ->whereHas('type', fn ($query) => $query->where('code', $type))
            ->where(function ($query) use ($currentId, $id): void {
                $query->where('is_active', true);
                if ($currentId !== null && $currentId === $id) {
                    $query->orWhere('id', $currentId);
                }
            })
            ->exists();
        if (! $match) {
            throw ValidationException::withMessages([
                $field => __('api.inventory.lookup_invalid'),
            ]);
        }
        if ($field === 'proposed_action_id') {
            $code = (string) InventoryLookupValue::query()->whereKey($id)->value('code');
            $blocked = $kind === 'chemical' ? 'cach_ly_cho_danh_gia_khong_phay' : 'cach_ly_cho_danh_gia';
            if ($code === $blocked) {
                throw ValidationException::withMessages([
                    $field => __('api.inventory.lookup_invalid'),
                ]);
            }
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function rejectBookQuery(User $user, array $query): void
    {
        if ($this->access->canViewBookQuantity($user)) {
            return;
        }
        $sort = (string) ($query['sort'] ?? '');
        $filters = is_array($query['filters'] ?? null) ? $query['filters'] : [];
        if ($sort === 'book_quantity' || array_key_exists('book_quantity', $filters)) {
            abort(422, __('api.inventory.book_filter_forbidden'));
        }
    }

    private function sortColumn(User $user, string $kind, string $sort): string
    {
        $allowed = ['id', 'item_name', 'bravo_item_code', 'status', 'created_at'];
        if ($kind === 'chemical') {
            $allowed[] = 'batch_no';
        } else {
            $allowed[] = 'serial_no';
        }
        if ($sort === 'book_quantity' && $this->access->canViewBookQuantity($user)) {
            return 'book_quantity';
        }

        return in_array($sort, $allowed, true) ? $sort : 'id';
    }

    /**
     * Số thứ tự của dòng trong đợt (theo id tăng dần), chỉ cho các dòng đang trả về.
     * Trước đây mỗi trang đọc toàn bộ id của đợt về PHP, nên trang càng chậm khi đợt càng lớn.
     *
     * @param  list<Model>  $rows
     * @return array<int, int>
     */
    private function rowNumbers(InventorySession $session, string $kind, array $rows): array
    {
        $ids = array_values(array_unique(array_map(static fn (Model $row): int => (int) $row->getAttribute('id'), $rows)));
        if ($ids === []) {
            return [];
        }
        $min = min($ids);
        $max = max($ids);
        $base = $this->query($kind)->where('inventory_session_id', $session->id);
        // Số dòng đứng trước dòng nhỏ nhất của trang, rồi đánh số tiếp trong khoảng id của trang.
        // Trang sắp theo id (mặc định) chỉ đọc đúng các id của trang; sắp theo cột khác thì khoảng rộng hơn.
        $number = (clone $base)->where('id', '<', $min)->count();
        $rank = [];
        foreach ((clone $base)->whereBetween('id', [$min, $max])->orderBy('id')->pluck('id') as $id) {
            $rank[(int) $id] = ++$number;
        }

        return $rank;
    }

    /**
     * @param  list<Model>  $rows
     * @return list<array<string, mixed>>
     */
    private function presentMany(InventorySession $session, string $kind, array $rows, bool $canBook): array
    {
        $rank = $this->rowNumbers($session, $kind, $rows);
        $lookupIds = [];
        foreach ($rows as $row) {
            foreach (array_keys($this->spec($kind)['lookups']) as $field) {
                if ($row->getAttribute($field) !== null) {
                    $lookupIds[] = (int) $row->getAttribute($field);
                }
            }
        }
        $lookups = InventoryLookupValue::query()->whereIn('id', array_unique($lookupIds))->get()->keyBy('id');
        $lineIds = array_map(static fn (Model $row): int => (int) $row->getAttribute('id'), $rows);
        $attachments = $lineIds === []
            ? collect()
            : InventoryAttachment::query()
                ->where('attachable_type', $kind)
                ->whereIn('attachable_id', $lineIds)
                ->orderBy('id')
                ->get(['id', 'attachable_id', 'original_name', 'mime_type', 'file_size'])
                ->groupBy('attachable_id');
        $presented = [];
        foreach ($rows as $row) {
            $item = [
                'id' => (int) $row->getAttribute('id'),
                'inventory_session_id' => (int) $row->getAttribute('inventory_session_id'),
                'row_number' => $rank[(int) $row->getAttribute('id')] ?? null,
                'status' => $row->getAttribute('status'),
                'source_type' => $row->getAttribute('source_type'),
                'version' => (int) $row->getAttribute('version'),
                'remark' => $row->getAttribute('remark'),
                'reject_reason' => $row->getAttribute('reject_reason'),
                'counted_by_user_id' => $row->getAttribute('counted_by_user_id'),
                'supervised_by_user_id' => $row->getAttribute('supervised_by_user_id'),
                'counted_at' => optional($row->getAttribute('counted_at'))->toDateTimeString(),
                'supervised_at' => optional($row->getAttribute('supervised_at'))->toDateTimeString(),
            ];
            foreach ([...array_keys($this->spec($kind)['strings']), 'item_name', ...$this->spec($kind)['decimals'], ...$this->spec($kind)['dates']] as $field) {
                $value = $row->getAttribute($field);
                $item[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
            }
            if ($kind === 'equipment') {
                $item['manufacturing_year'] = $row->getAttribute('manufacturing_year');
            }
            foreach ($this->spec($kind)['lookups'] as $field => $type) {
                $lookupId = $row->getAttribute($field);
                $lookup = $lookupId === null ? null : $lookups->get((int) $lookupId);
                $item[$field] = $lookupId === null ? null : (int) $lookupId;
                $item[$field.'_name'] = $lookup?->name;
            }
            if ($kind === 'chemical') {
                $item = [...$item, ...$this->calculator->calculate($row->getAttributes())];
            }
            $item['attachments'] = ($attachments->get((int) $row->getAttribute('id')) ?? collect())
                ->map(fn (InventoryAttachment $file) => [
                    'id' => (int) $file->id,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'file_size' => (int) $file->file_size,
                ])->values()->all();
            if ($canBook) {
                $item['book_quantity'] = $row->getAttribute('book_quantity');
                $item['book_quantity_updated_by_user_id'] = $row->getAttribute('book_quantity_updated_by_user_id');
                $item['book_quantity_updated_at'] = optional($row->getAttribute('book_quantity_updated_at'))->toDateTimeString();
            }
            $presented[] = $item;
        }

        return $presented;
    }

    /**
     * @return array<string, mixed>
     */
    private function withWarnings(InventorySession $session, string $kind, Model $line, User $user): array
    {
        $presented = $this->presentMany($session, $kind, [$line->fresh() ?? $line], $this->access->canViewBookQuantity($user))[0];
        $presented['warnings'] = $this->warnings($kind, $line);

        return $presented;
    }

    /**
     * @return list<array{code: string, message: string}>
     */
    private function warnings(string $kind, Model $line): array
    {
        if ($kind === 'chemical') {
            $bravo = trim((string) $line->getAttribute('bravo_item_code'));
            $batch = trim((string) $line->getAttribute('batch_no'));
            if ($bravo === '' || $batch === '') {
                return [];
            }
            $duplicate = $this->query($kind)
                ->where('inventory_session_id', $line->getAttribute('inventory_session_id'))
                ->where('bravo_item_code', $bravo)
                ->where('batch_no', $batch)
                ->where('id', '!=', $line->getAttribute('id'))
                ->exists();

            return $duplicate ? [['code' => 'duplicate_batch', 'message' => __('api.inventory.duplicate_batch')]] : [];
        }
        $serial = trim((string) $line->getAttribute('serial_no'));
        if ($serial === '') {
            return [];
        }
        $duplicate = $this->query($kind)
            ->where('inventory_session_id', $line->getAttribute('inventory_session_id'))
            ->where('serial_no', $serial)
            ->where('id', '!=', $line->getAttribute('id'))
            ->exists();

        return $duplicate ? [['code' => 'duplicate_serial', 'message' => __('api.inventory.duplicate_serial')]] : [];
    }

    private function assertReadyToSubmit(string $kind, Model $line): void
    {
        if (trim((string) $line->getAttribute('item_name')) === '') {
            throw ValidationException::withMessages(['item_name' => __('api.inventory.required')]);
        }
        if ($line->getAttribute('counting_date') === null) {
            throw ValidationException::withMessages(['counting_date' => __('api.inventory.required')]);
        }
        if ($kind === 'equipment') {
            if ($line->getAttribute('actual_quantity') === null) {
                throw ValidationException::withMessages(['actual_quantity' => __('api.inventory.required')]);
            }

            return;
        }
        foreach (['full_package_quantity', 'partial_package_quantity', 'partial_net_weight', 'net_weight_per_unit'] as $field) {
            if ($line->getAttribute($field) === null) {
                throw ValidationException::withMessages([$field => __('api.inventory.required')]);
            }
        }
    }

    private function assertPendingEdit(User $user, InventorySession $session, Model $line): void
    {
        if ($this->access->sessionIsLocked((string) $session->status)) {
            abort(423, __('api.inventory.session_locked'));
        }
        $module = (string) config('auth.authz.MODULE_INVENTORY_SESSION');
        $allowed = $this->authorization->can($user, $module, (string) config('auth.authz.FN_UPDATE'))
            || $this->authorization->can($user, $module, (string) config('auth.authz.FN_ADD_LINE'));
        if (! $allowed) {
            abort(403, __('api.exceptions.forbidden'));
        }
        if (! in_array($session->status, [InventorySession::STATUS_DRAFT, InventorySession::STATUS_IN_PROGRESS], true) || $line->getAttribute('status') !== 'pending') {
            abort(422, __('api.inventory.status_not_allowed'));
        }
    }

    private function assertVersion(Model $line, int $version): void
    {
        if ((int) $line->getAttribute('version') !== $version) {
            abort(409, __('api.inventory.version_conflict'));
        }
    }

    private function deny(InventorySession $session): void
    {
        if ($this->access->sessionIsLocked((string) $session->status)) {
            abort(423, __('api.inventory.session_locked'));
        }
        abort(403, __('api.exceptions.forbidden'));
    }

    /**
     * @return array{0: InventorySession, 1: Model}
     */
    private function lockLine(User $user, string $kind, int $id): array
    {
        $existing = $this->scopedLine($user, $kind, $id);
        $session = InventorySession::query()->whereKey($existing->inventory_session_id)->lockForUpdate()->first();
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        $line = $this->query($kind)->whereKey($id)->where('inventory_session_id', $session->id)->lockForUpdate()->first();
        if ($line === null) {
            abort(404);
        }

        return [$session, $line];
    }

    private function scopedLine(User $user, string $kind, int $id): Model
    {
        $sessions = InventorySessionMember::query()->where('user_id', (int) $user->id)->select('inventory_session_id');
        $line = $this->query($kind)->whereKey($id)->whereIn('inventory_session_id', $sessions)->first();
        if ($line === null) {
            abort(404);
        }

        return $line;
    }

    private function lockSession(User $user, int $sessionId): InventorySession
    {
        $session = InventorySession::query()->whereKey($sessionId)->lockForUpdate()->first();
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }

        return $session;
    }

    private function readableSession(User $user, int $sessionId): InventorySession
    {
        $this->access->assertAny($user, ['FN_VIEW']);
        $session = InventorySession::query()->find($sessionId);
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }

        return $session;
    }

    private function query(string $kind)
    {
        return $kind === 'chemical' ? InventoryChemicalItem::query() : InventoryEquipmentItem::query();
    }

    /**
     * @return list<string>
     */
    private function writeFields(string $kind): array
    {
        $spec = $this->spec($kind);

        return [
            'item_name',
            ...array_keys($spec['strings']),
            ...$spec['decimals'],
            ...$spec['dates'],
            ...array_keys($spec['lookups']),
            ...($kind === 'equipment' ? ['manufacturing_year'] : []),
        ];
    }

    /**
     * @return list<string>
     */
    private function countFields(string $kind): array
    {
        $spec = $this->spec($kind);

        return ['version', 'counting_date', 'remark', ...$spec['count_decimals'], ...array_keys($spec['count_lookups'])];
    }

    /**
     * @return array{strings: array<string, int>, decimals: list<string>, dates: list<string>, lookups: array<string, string>, count_decimals: list<string>, count_lookups: array<string, string>}
     */
    private function spec(string $kind): array
    {
        if ($kind === 'chemical') {
            return [
                'strings' => [
                    'bravo_item_code' => 100,
                    'manufacturer' => 255,
                    'batch_no' => 100,
                    'branch' => 255,
                    'sales_person' => 255,
                    'customer_project' => 500,
                    'remark' => 4000,
                ],
                'decimals' => ['net_weight_per_unit', 'full_package_quantity', 'partial_package_quantity', 'partial_net_weight'],
                'dates' => ['manufacturing_date', 'expiry_date', 'counting_date'],
                'lookups' => [
                    'unit_id' => 'UNIT',
                    'packaging_status_id' => 'PACKAGING_STATUS',
                    'label_status_id' => 'LABEL_STATUS',
                    'appearance_status_id' => 'CHEMICAL_APPEARANCE',
                    'proposed_action_id' => 'PROPOSED_ACTION',
                ],
                'count_decimals' => ['full_package_quantity', 'partial_package_quantity', 'partial_net_weight'],
                'count_lookups' => [
                    'packaging_status_id' => 'PACKAGING_STATUS',
                    'label_status_id' => 'LABEL_STATUS',
                    'appearance_status_id' => 'CHEMICAL_APPEARANCE',
                ],
            ];
        }

        return [
            'strings' => [
                'bravo_item_code' => 100,
                'model_no' => 100,
                'serial_no' => 100,
                'manufacturer' => 255,
                'country_of_origin' => 100,
                'department_branch' => 255,
                'sales_person' => 255,
                'customer_project' => 500,
                'remark' => 4000,
            ],
            'decimals' => ['actual_quantity'],
            'dates' => ['counting_date'],
            'lookups' => [
                'category_id' => 'EQUIPMENT_CATEGORY',
                'unit_id' => 'UNIT',
                'usage_status_id' => 'USAGE_STATUS',
                'packaging_status_id' => 'PACKAGING_STATUS',
                'appearance_status_id' => 'EQUIPMENT_APPEARANCE',
                'completeness_status_id' => 'COMPLETENESS_STATUS',
                'proposed_action_id' => 'PROPOSED_ACTION',
            ],
            'count_decimals' => ['actual_quantity'],
            'count_lookups' => [
                'usage_status_id' => 'USAGE_STATUS',
                'packaging_status_id' => 'PACKAGING_STATUS',
                'appearance_status_id' => 'EQUIPMENT_APPEARANCE',
                'completeness_status_id' => 'COMPLETENESS_STATUS',
            ],
        ];
    }
}
