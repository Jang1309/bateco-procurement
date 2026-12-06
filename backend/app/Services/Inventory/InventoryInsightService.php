<?php

namespace App\Services\Inventory;

use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\InventorySessionMember;
use App\Models\User;
use App\Services\InternalAuthorizationService;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryInsightService
{
    /** Labels written to the report workbook; API keeps codes. */
    private const LINE_STATUS_LABELS = [
        'pending' => 'Chưa kiểm đếm',
        'counted' => 'Đã kiểm đếm',
        'pending_review' => 'Chờ xác nhận',
        'approved' => 'Đã xác nhận',
        'recount_required' => 'Yêu cầu đếm lại',
    ];

    private const EXPIRY_LABELS = [
        'expired' => 'HẾT HẠN',
        'urgent' => 'CẢNH BÁO KHẨN',
        'soon' => 'SẮP HẾT HẠN',
        'watch' => 'CẦN THEO DÕI',
        'valid' => 'CÒN HẠN',
        'unknown' => 'CHƯA XÁC ĐỊNH',
        'insufficient' => 'CHƯA ĐỦ DỮ LIỆU',
    ];

    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InternalAuthorizationService $authorization,
        private readonly InventoryChemicalCalculationService $calculator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array{warehouse_id?: int|string|null, session_id?: int|string|null}  $filters
     * @return array<string, mixed>
     */
    public function summary(User $user, array $filters = []): array
    {
        $this->authorization->authorize(
            $user,
            (string) config('auth.authz.MODULE_INVENTORY_DASHBOARD'),
            (string) config('auth.authz.FN_VIEW'),
        );
        $member = $this->memberSessionIds($user)->map(static fn ($id) => (int) $id)->unique()->values();
        $scope = $member;
        if (! empty($filters['warehouse_id']) || ! empty($filters['session_id'])) {
            // Filters only narrow the member scope; an id outside it yields an empty scope.
            $query = InventorySession::query()->whereIn('id', $member->isEmpty() ? [0] : $member->all());
            if (! empty($filters['warehouse_id'])) {
                $query->where('warehouse_id', (int) $filters['warehouse_id']);
            }
            if (! empty($filters['session_id'])) {
                $query->whereKey((int) $filters['session_id']);
            }
            $scope = $query->pluck('id');
        }
        $payload = $this->metrics($user, $scope, true);
        $payload['filter_options'] = $this->filterOptions($member);
        $payload['generated_at'] = now()->toIso8601String();

        return $payload;
    }

    /**
     * Warehouses and sessions the user may pick on the dashboard: only member sessions.
     *
     * @param  Collection<int, int>  $member
     * @return array{warehouses: list<array{id: int, code: string, name: string}>, sessions: list<array{id: int, code: string, name: string, warehouse_id: int}>}
     */
    private function filterOptions(Collection $member): array
    {
        if ($member->isEmpty()) {
            return ['warehouses' => [], 'sessions' => []];
        }
        $sessions = InventorySession::query()->with('warehouse')->whereIn('id', $member->all())->orderByDesc('id')
            ->get(['id', 'code', 'name', 'warehouse_id']);
        $warehouses = $sessions->pluck('warehouse')->filter()->unique('id')->sortBy('name')->values()
            ->map(static fn ($w) => ['id' => (int) $w->id, 'code' => (string) $w->code, 'name' => (string) $w->name])->all();

        return [
            'warehouses' => $warehouses,
            'sessions' => $sessions->map(static fn (InventorySession $row) => [
                'id' => (int) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'warehouse_id' => (int) $row->warehouse_id,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function statistics(User $user, int $sessionId): array
    {
        $this->access->assertAny($user, ['FN_VIEW']);
        $session = InventorySession::query()->find($sessionId);
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }

        return $this->metrics($user, collect([(int) $session->id]), false);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function report(User $user, array $filters, int $page, int $perPage): array
    {
        $this->authorization->authorize(
            $user,
            (string) config('auth.authz.MODULE_INVENTORY_REPORT'),
            (string) config('auth.authz.FN_VIEW'),
        );
        $rows = $this->reportRows($user, $filters, $this->access->canViewBookQuantity($user));
        $total = count($rows);

        return [
            'items' => array_slice($rows, max(0, ($page - 1) * $perPage), $perPage),
            'total' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function export(User $user, array $filters): StreamedResponse
    {
        $this->authorization->authorize(
            $user,
            (string) config('auth.authz.MODULE_INVENTORY_REPORT'),
            (string) config('auth.authz.FN_EXPORT'),
        );
        $withBook = $this->access->canViewBookQuantity($user) && $this->access->canExportBookQuantity($user);
        $rows = $this->reportRows($user, $filters, $withBook);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Bao cao');
        $headers = ['Kho', 'Đợt', 'Nhóm', 'Tên hàng', 'Mã Bravo', 'Batch/Lot', 'Serial', 'Trạng thái', 'Ngày kiểm đếm', 'Hạn sử dụng', 'Đánh giá hạn', 'Đề xuất xử lý', 'Số lượng thực tế', 'ĐVT'];
        if ($withBook) {
            $headers[] = 'Số lượng sổ sách';
        }
        foreach ($headers as $index => $header) {
            $sheet->setCellValueExplicit([$index + 1, 1], $header, DataType::TYPE_STRING);
        }
        foreach ($rows as $offset => $row) {
            $line = $offset + 2;
            $values = [
                $row['warehouse_name'],
                $row['session_code'],
                $row['item_type'] === 'equipment' ? 'Thiết bị' : 'Hóa chất',
                $row['item_name'],
                $row['bravo_item_code'],
                $row['batch_no'],
                $row['serial_no'],
                self::LINE_STATUS_LABELS[$row['status']] ?? $row['status'],
                $row['counting_date'],
                $row['expiry_date'],
                $row['expiry_status'] === null ? null : (self::EXPIRY_LABELS[$row['expiry_status']] ?? $row['expiry_status']),
                $row['proposed_action'],
                $row['quantity'],
                $row['unit'],
            ];
            if ($withBook) {
                $values[] = $row['book_quantity'] ?? null;
            }
            foreach ($values as $index => $value) {
                $sheet->setCellValueExplicit(
                    [$index + 1, $line],
                    $value === null ? '' : (string) $value,
                    DataType::TYPE_STRING,
                );
            }
        }

        return response()->streamDownload(function () use ($book): void {
            $writer = new Xlsx($book);
            $writer->setPreCalculateFormulas(false);
            $writer->save('php://output');
            $book->disconnectWorksheets();
        }, 'Bao_cao_kiem_ke.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  Collection<int, int>  $sessionIds
     * @return array<string, mixed>
     */
    private function metrics(User $user, Collection $sessionIds, bool $dashboard): array
    {
        $ids = $sessionIds->map(static fn ($id) => (int) $id)->unique()->values();
        $sessions = $ids->isEmpty()
            ? collect()
            : InventorySession::query()->with('warehouse')->whereIn('id', $ids)->get(['id', 'code', 'name', 'status', 'warehouse_id', 'start_date', 'end_date']);
        $today = now()->startOfDay();
        $open = [InventorySession::STATUS_DRAFT, InventorySession::STATUS_IN_PROGRESS, InventorySession::STATUS_PENDING_REVIEW];
        $isOverdue = static fn (InventorySession $session): bool => in_array($session->status, $open, true)
            && $session->end_date !== null && $session->end_date->lt($today);
        $chemicals = $ids->isEmpty()
            ? collect()
            : InventoryChemicalItem::query()->whereIn('inventory_session_id', $ids)->get([
                'inventory_session_id', 'status', 'item_name', 'expiry_date', 'counting_date', 'proposed_action_id',
            ]);
        $equipment = $ids->isEmpty()
            ? collect()
            : InventoryEquipmentItem::query()->whereIn('inventory_session_id', $ids)->get([
                'inventory_session_id', 'status', 'proposed_action_id',
            ]);
        $byStatus = [];
        foreach ([...$chemicals, ...$equipment] as $line) {
            $status = (string) $line->status;
            $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;
        }
        $total = array_sum($byStatus);
        $counted = $byStatus['counted'] ?? 0;
        $pendingReview = $byStatus['pending_review'] ?? 0;
        $approved = $byStatus['approved'] ?? 0;
        $payload = [
            'sessions' => [
                'total' => $sessions->count(),
                'in_progress' => $sessions->where('status', InventorySession::STATUS_IN_PROGRESS)->count(),
                'pending_review' => $sessions->where('status', InventorySession::STATUS_PENDING_REVIEW)->count(),
                'completed' => $sessions->where('status', InventorySession::STATUS_COMPLETED)->count(),
                'draft' => $sessions->where('status', InventorySession::STATUS_DRAFT)->count(),
                'cancelled' => $sessions->where('status', InventorySession::STATUS_CANCELLED)->count(),
                'overdue' => $sessions->filter($isOverdue)->count(),
            ],
            'lines' => [
                'chemicals' => $chemicals->count(),
                'equipment' => $equipment->count(),
                'pending' => $byStatus['pending'] ?? 0,
                'counted' => $counted,
                'pending_review' => $pendingReview,
                'approved' => $approved,
                'recount_required' => $byStatus['recount_required'] ?? 0,
                'total' => $total,
            ],
            'progress' => [
                'count_percent' => $total === 0 ? 0.0 : round((($counted + $pendingReview + $approved) / $total) * 100, 1),
                'approval_percent' => $total === 0 ? 0.0 : round(($approved / $total) * 100, 1),
                'no_data' => $total === 0,
            ],
            'expiry' => $this->expiry($chemicals),
            'proposed_actions' => $this->proposed($chemicals, $equipment),
        ];
        if ($dashboard) {
            $payload['active_sessions'] = $sessions
                ->whereIn('status', [InventorySession::STATUS_IN_PROGRESS, InventorySession::STATUS_PENDING_REVIEW])
                ->sortBy(static fn (InventorySession $session) => $session->end_date?->format('Y-m-d') ?? '9999-12-31')
                ->map(function (InventorySession $session) use ($chemicals, $equipment, $isOverdue) {
                    $lines = $chemicals->where('inventory_session_id', $session->id)
                        ->concat($equipment->where('inventory_session_id', $session->id));
                    $lineTotal = $lines->count();
                    $done = $lines->whereIn('status', ['counted', 'pending_review', 'approved'])->count();
                    $approvedLines = $lines->where('status', 'approved')->count();

                    return [
                        'id' => (int) $session->id,
                        'code' => $session->code,
                        'name' => $session->name,
                        'status' => $session->status,
                        'warehouse_name' => $session->warehouse?->name,
                        'start_date' => $session->start_date?->format('Y-m-d'),
                        'end_date' => $session->end_date?->format('Y-m-d'),
                        'line_total' => $lineTotal,
                        'recount_required' => $lines->where('status', 'recount_required')->count(),
                        'count_percent' => $lineTotal === 0 ? 0.0 : round(($done / $lineTotal) * 100, 1),
                        'approval_percent' => $lineTotal === 0 ? 0.0 : round(($approvedLines / $lineTotal) * 100, 1),
                        'overdue' => $isOverdue($session),
                    ];
                })
                ->values()
                ->all();
            $expiry = collect($payload['expiry'])->pluck('count', 'code');
            $payload['alerts'] = [
                ['code' => 'overdue_sessions', 'count' => $payload['sessions']['overdue']],
                ['code' => 'pending_review_sessions', 'count' => $payload['sessions']['pending_review']],
                ['code' => 'recount_lines', 'count' => $payload['lines']['recount_required']],
                ['code' => 'expired_chemicals', 'count' => (int) ($expiry['expired'] ?? 0)],
                ['code' => 'urgent_chemicals', 'count' => (int) ($expiry['urgent'] ?? 0)],
            ];
        }
        if ($this->access->canViewBookQuantity($user) && $total > 0) {
            $entered = InventoryChemicalItem::query()->whereIn('inventory_session_id', $ids)->whereNotNull('book_quantity')->count()
                + InventoryEquipmentItem::query()->whereIn('inventory_session_id', $ids)->whereNotNull('book_quantity')->count();
            $payload['book_progress'] = [
                'entered' => $entered,
                'total' => $total,
                'percent' => round(($entered / $total) * 100, 1),
            ];
        } elseif ($this->access->canViewBookQuantity($user)) {
            $payload['book_progress'] = ['entered' => 0, 'total' => 0, 'percent' => 0.0];
        }

        return $payload;
    }

    /**
     * @param  Collection<int, InventoryChemicalItem>  $chemicals
     * @return list<array{code: string, count: int}>
     */
    private function expiry(Collection $chemicals): array
    {
        $counts = [
            'expired' => 0,
            'urgent' => 0,
            'soon' => 0,
            'watch' => 0,
            'valid' => 0,
            'unknown' => 0,
            'insufficient' => 0,
        ];
        foreach ($chemicals as $line) {
            $calculated = $this->calculator->calculate($line->getAttributes());
            $counts[$this->expiryCode($calculated['expiry_status'] ?? null)]++;
        }

        return array_map(
            static fn (string $code, int $count) => ['code' => $code, 'count' => $count],
            array_keys($counts),
            array_values($counts),
        );
    }

    /**
     * @param  Collection<int, mixed>  $chemicals
     * @param  Collection<int, mixed>  $equipment
     * @return list<array{id: int|null, name: string|null, count: int}>
     */
    private function proposed(Collection $chemicals, Collection $equipment): array
    {
        $counts = [];
        foreach ([...$chemicals, ...$equipment] as $line) {
            $id = $line->proposed_action_id === null ? null : (int) $line->proposed_action_id;
            $key = $id === null ? 'none' : (string) $id;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $names = InventoryLookupValue::query()->whereIn('id', array_filter(array_map('intval', array_keys($counts))))->get()->keyBy('id');
        $rows = [];
        foreach ($counts as $key => $count) {
            $id = $key === 'none' ? null : (int) $key;
            $rows[] = [
                'id' => $id,
                'name' => $id === null ? null : ($names[$id]->name ?? null),
                'count' => $count,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function reportRows(User $user, array $filters, bool $withBook): array
    {
        $ids = $this->memberSessionIds($user);
        if ($ids->isEmpty()) {
            return [];
        }
        $sessions = InventorySession::query()->with('warehouse')->whereIn('id', $ids);
        if (! empty($filters['warehouse_id'])) {
            $sessions->where('warehouse_id', (int) $filters['warehouse_id']);
        }
        if (! empty($filters['session_id'])) {
            $sessions->whereKey((int) $filters['session_id']);
        }
        if (! empty($filters['date_from'])) {
            $sessions->whereDate('start_date', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $sessions->whereDate('start_date', '<=', $filters['date_to']);
        }
        $sessions = $sessions->get()->keyBy('id');
        if ($sessions->isEmpty()) {
            return [];
        }
        $kinds = match ($filters['item_group'] ?? null) {
            'chemical' => ['chemical'],
            'equipment' => ['equipment'],
            default => ['chemical', 'equipment'],
        };
        $names = InventoryLookupValue::query()->get()->keyBy('id');
        $rows = [];
        foreach ($kinds as $kind) {
            if (! empty($filters['serial']) && $kind === 'chemical') {
                continue;
            }
            if (! empty($filters['batch']) && $kind === 'equipment') {
                continue;
            }
            $query = $kind === 'chemical' ? InventoryChemicalItem::query() : InventoryEquipmentItem::query();
            $query->whereIn('inventory_session_id', $sessions->keys());
            if (! empty($filters['status'])) {
                $query->where('status', (string) $filters['status']);
            }
            if (! empty($filters['proposed_action_id'])) {
                $query->where('proposed_action_id', (int) $filters['proposed_action_id']);
            }
            if (! empty($filters['bravo'])) {
                $query->where('bravo_item_code', 'like', $this->like((string) $filters['bravo']));
            }
            if (! empty($filters['item_name'])) {
                $query->where('item_name', 'like', $this->like((string) $filters['item_name']));
            }
            if (! empty($filters['batch']) && $kind === 'chemical') {
                $query->where('batch_no', 'like', $this->like((string) $filters['batch']));
            }
            if (! empty($filters['serial']) && $kind === 'equipment') {
                $query->where('serial_no', 'like', $this->like((string) $filters['serial']));
            }
            $columns = [
                'id', 'inventory_session_id', 'item_name', 'bravo_item_code', 'status', 'counting_date',
                'proposed_action_id', 'unit_id',
            ];
            if ($kind === 'chemical') {
                $columns = [...$columns, 'batch_no', 'expiry_date', 'full_package_quantity', 'partial_package_quantity', 'partial_net_weight', 'net_weight_per_unit'];
            } else {
                $columns = [...$columns, 'serial_no', 'actual_quantity'];
            }
            if ($withBook) {
                $columns[] = 'book_quantity';
            }
            $query->select($columns)->chunkById(500, function ($lines) use ($kind, $filters, $sessions, $names, $withBook, &$rows): void {
                foreach ($lines as $line) {
                    $calculated = $kind === 'chemical' ? $this->calculator->calculate($line->getAttributes()) : ['expiry_status' => null, 'total_quantity' => null];
                    $expiry = $kind === 'chemical' ? $this->expiryCode($calculated['expiry_status'] ?? null) : null;
                    if (! empty($filters['expiry']) && $expiry !== $filters['expiry']) {
                        continue;
                    }
                    $session = $sessions->get((int) $line->inventory_session_id);
                    $row = [
                        'id' => (int) $line->id,
                        'item_type' => $kind,
                        'item_name' => $line->item_name,
                        'bravo_item_code' => $line->bravo_item_code,
                        'batch_no' => $kind === 'chemical' ? $line->batch_no : null,
                        'serial_no' => $kind === 'equipment' ? $line->serial_no : null,
                        'status' => $line->status,
                        'counting_date' => optional($line->counting_date)->format('Y-m-d'),
                        'expiry_date' => $kind === 'chemical' ? optional($line->expiry_date)->format('Y-m-d') : null,
                        'expiry_status' => $expiry,
                        'proposed_action' => $line->proposed_action_id === null ? null : ($names[(int) $line->proposed_action_id]->name ?? null),
                        'quantity' => $kind === 'chemical' ? ($calculated['total_quantity'] ?? null) : $line->actual_quantity,
                        'unit' => $line->unit_id === null ? null : ($names[(int) $line->unit_id]->name ?? null),
                        'session_id' => (int) $session->id,
                        'session_code' => $session->code,
                        'warehouse_id' => (int) $session->warehouse_id,
                        'warehouse_name' => $session->warehouse?->name,
                    ];
                    if ($withBook) {
                        $row['book_quantity'] = $line->book_quantity;
                    }
                    $rows[] = $row;
                }
            });
        }

        return $rows;
    }

    /**
     * @return Collection<int, int>
     */
    private function memberSessionIds(User $user): Collection
    {
        return InventorySessionMember::query()->where('user_id', (int) $user->id)->pluck('inventory_session_id');
    }

    private function like(string $value): string
    {
        return '%'.str_replace(['%', '_', '['], '', trim($value)).'%';
    }

    private function expiryCode(mixed $status): string
    {
        return match ($status) {
            'HẾT HẠN' => 'expired',
            'CẢNH BÁO KHẨN' => 'urgent',
            'SẮP HẾT HẠN' => 'soon',
            'CẦN THEO DÕI' => 'watch',
            'CÒN HẠN' => 'valid',
            'CHƯA XÁC ĐỊNH' => 'unknown',
            default => 'insufficient',
        };
    }
}
