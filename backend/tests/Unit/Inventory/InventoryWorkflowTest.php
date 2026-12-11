<?php

namespace Tests\Unit\Inventory;

use App\Models\ImportBatch;
use App\Models\ImportBatchRow;
use App\Models\InventoryActivityLog;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryLookupType;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\InventorySessionMember;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Repositories\Inventory\InventoryCatalogRepository;
use App\Services\AuthIdentityClient;
use App\Services\InternalAuthorizationService;
use App\Services\Inventory\InventoryBookQuantityService;
use App\Services\Inventory\InventoryImportService;
use App\Services\Inventory\InventoryInsightService;
use App\Services\Inventory\InventoryLineService;
use App\Services\Inventory\InventorySessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase as ApplicationTestCase;

class InventoryWorkflowTest extends ApplicationTestCase
{
    /** @var array<int, list<string>> */
    private array $grants = [];

    private int $identityCalls = 0;

    private bool $identityDown = false;

    private User $clerk;

    private User $counter;

    private User $outsider;

    private int $warehouseId;

    private InventorySessionService $sessions;

    private InventoryLineService $lines;

    private InventoryBookQuantityService $books;

    private InventoryInsightService $insights;

    private InventoryImportService $imports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clerk = $this->person(910011);
        $this->counter = $this->person(910012);
        $this->outsider = $this->person(910013);
        $this->allow($this->clerk, 'INVENTORY_SESSION', [
            'VIEW', 'CREATE', 'UPDATE', 'MANAGE_MEMBERS', 'START', 'SUBMIT', 'APPROVE', 'REJECT',
            'COMPLETE', 'CANCEL', 'ADD_LINE', 'VIEW_BOOK_QUANTITY', 'UPDATE_BOOK_QUANTITY', 'EXPORT_BOOK_QUANTITY',
        ]);
        $this->allow($this->clerk, 'INVENTORY_DASHBOARD', ['VIEW']);
        $this->allow($this->clerk, 'INVENTORY_REPORT', ['VIEW', 'EXPORT']);
        $this->allow($this->counter, 'INVENTORY_SESSION', [
            'VIEW', 'COUNT', 'SUBMIT', 'APPROVE', 'VIEW_BOOK_QUANTITY', 'UPDATE_BOOK_QUANTITY', 'EXPORT_BOOK_QUANTITY',
        ]);
        $this->allow($this->counter, 'INVENTORY_DASHBOARD', ['VIEW']);
        $this->allow($this->counter, 'INVENTORY_REPORT', ['VIEW', 'EXPORT']);
        $this->allow($this->outsider, 'INVENTORY_SESSION', ['VIEW', 'CREATE', 'ADD_LINE']);
        $this->allow($this->outsider, 'INVENTORY_DASHBOARD', ['VIEW']);
        $this->allow($this->outsider, 'INVENTORY_REPORT', ['VIEW', 'EXPORT']);

        $authorization = \Mockery::mock(InternalAuthorizationService::class);
        $authorization->shouldReceive('can')->andReturnUsing(function ($user, string $module, string $function): bool {
            // Giống InternalAuthorizationService thật: user không phải internal/other luôn bị từ chối.
            if ($user === null || ! $user->isInternalLike()) {
                return false;
            }

            return in_array($module.'|'.$function, $this->grants[(int) $user->id] ?? [], true);
        });
        $authorization->shouldReceive('authorize')->andReturnUsing(function ($user, string $module, string $function): void {
            if (! in_array($module.'|'.$function, $this->grants[(int) $user->id] ?? [], true)) {
                abort(403);
            }
        });
        $identity = \Mockery::mock(AuthIdentityClient::class);
        $identity->shouldReceive('users')->andReturnUsing(function (array $args) {
            $this->identityCalls++;
            if ($this->identityDown) {
                abort(503, 'identity down');
            }
            $known = [910011 => 'clerk', 910012 => 'counter', 910013 => 'outsider', 910014 => 'full_a', 910015 => 'full_b'];

            return collect(array_map('intval', $args['ids'] ?? []))
                ->filter(fn (int $id) => isset($known[$id]))
                ->map(fn (int $id) => (new AuthIdentityClient)->userFromRow(['id' => $id, 'username' => $known[$id], 'type' => 'internal']))
                ->values();
        });
        $this->app->instance(InternalAuthorizationService::class, $authorization);
        $this->app->instance(AuthIdentityClient::class, $identity);
        DB::connection('procurement')->beginTransaction();
        $warehouse = InventoryWarehouse::query()->create([
            'code' => 'T'.random_int(100000, 999999),
            'name' => 'Kho quy trình',
            'is_active' => true,
        ]);
        $this->warehouseId = (int) $warehouse->id;
        $this->sessions = $this->app->make(InventorySessionService::class);
        $this->lines = $this->app->make(InventoryLineService::class);
        $this->books = $this->app->make(InventoryBookQuantityService::class);
        $this->insights = $this->app->make(InventoryInsightService::class);
        $this->imports = $this->app->make(InventoryImportService::class);
    }

    protected function tearDown(): void
    {
        DB::connection('procurement')->rollBack();
        parent::tearDown();
    }

    public function test_two_members_with_full_permissions_can_run_the_whole_lifecycle(): void
    {
        $full = [
            'VIEW', 'CREATE', 'UPDATE', 'DELETE', 'MANAGE_MEMBERS', 'START', 'SUBMIT', 'APPROVE', 'REJECT',
            'COMPLETE', 'CANCEL', 'ADD_LINE', 'DELETE_LINE', 'COUNT', 'IMPORT', 'EXPORT',
            'VIEW_BOOK_QUANTITY', 'UPDATE_BOOK_QUANTITY', 'EXPORT_BOOK_QUANTITY', 'IMPORT_BOOK_QUANTITY',
        ];
        $first = $this->person(910014);
        $second = $this->person(910015);
        $this->allow($first, 'INVENTORY_SESSION', $full);
        $this->allow($second, 'INVENTORY_SESSION', $full);

        $session = $this->sessions->create($first, [
            'name' => 'Đợt hai người full quyền',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ], null);
        // Một người full quyền vẫn không được tự kiểm đếm và tự xác nhận.
        $this->sessions->syncMembers($first, $session['id'], [910014], null);
        $this->expectValidation('members', fn () => $this->sessions->start($first, $session['id'], null));

        $this->sessions->syncMembers($first, $session['id'], [910014, 910015], null);
        $chemical = $this->lines->create($first, $session['id'], 'chemical', ['item_name' => 'Axit', 'net_weight_per_unit' => 1], null);
        $equipment = $this->lines->create($first, $session['id'], 'equipment', ['item_name' => 'Máy'], null);
        $this->assertSame('in_progress', $this->sessions->start($first, $session['id'], null)['status']);

        // Kiểm kê mù: người có quyền COUNT không thấy số sổ sách dù được cấp quyền xem.
        $listed = $this->lines->list($first, $session['id'], 'chemical', 1, 50, []);
        $this->assertArrayNotHasKey('book_quantity', $listed['items'][0]);

        $chemicalCount = $this->lines->count($first, 'chemical', $chemical['id'], [
            'version' => 1,
            'counting_date' => '2026-12-02',
            'full_package_quantity' => 1,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null);
        $equipmentCount = $this->lines->count($second, 'equipment', $equipment['id'], [
            'version' => 1,
            'counting_date' => '2026-12-02',
            'actual_quantity' => 2,
        ], null);
        $chemicalSubmitted = $this->lines->transition($first, 'chemical', $chemical['id'], 'submit', ['version' => $chemicalCount['version']], null);
        $equipmentSubmitted = $this->lines->transition($second, 'equipment', $equipment['id'], 'submit', ['version' => $equipmentCount['version']], null);
        $this->assertSame('pending_review', $this->sessions->submit($first, $session['id'], null)['status']);

        // Không ai được xác nhận dòng do chính mình kiểm đếm.
        $this->expectHttp(403, fn () => $this->lines->transition($first, 'chemical', $chemical['id'], 'approve', ['version' => $chemicalSubmitted['version']], null));
        $this->expectHttp(403, fn () => $this->lines->transition($second, 'equipment', $equipment['id'], 'approve', ['version' => $equipmentSubmitted['version']], null));
        $this->assertSame('approved', $this->lines->transition($second, 'chemical', $chemical['id'], 'approve', ['version' => $chemicalSubmitted['version']], null)['status']);
        $this->assertSame('approved', $this->lines->transition($first, 'equipment', $equipment['id'], 'approve', ['version' => $equipmentSubmitted['version']], null)['status']);

        $this->assertSame('completed', $this->sessions->complete($second, $session['id'], null)['status']);
    }

    public function test_start_ignores_a_member_that_identity_does_not_return(): void
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        // Thành viên đã bị khóa/xóa khỏi Identity thì không được tính vào cặp kiểm đếm/xác nhận.
        InventorySessionMember::query()->where('inventory_session_id', $session['id'])->where('user_id', 910012)->update(['user_id' => 919999]);
        $this->grants[919999] = $this->grants[910012];
        $this->expectValidation('members', fn () => $this->sessions->start($this->clerk, $session['id'], null));
    }

    public function test_start_reports_identity_outage_without_starting_or_holding_the_session(): void
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $this->identityDown = true;
        $this->expectHttp(503, fn () => $this->sessions->start($this->clerk, $session['id'], null));
        $this->assertSame('draft', InventorySession::query()->findOrFail($session['id'])->status);
        $this->identityDown = false;
        $this->assertSame('in_progress', $this->sessions->start($this->clerk, $session['id'], null)['status']);
    }

    public function test_start_requires_count_and_approve_on_different_members(): void
    {
        $approverOnly = $this->person(910014);
        $this->allow($approverOnly, 'INVENTORY_SESSION', ['VIEW', 'APPROVE']);
        $session = $this->openSession();
        // Hai thành viên đều chỉ có APPROVE, không ai có COUNT.
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910014], null);
        $this->expectValidation('members', fn () => $this->sessions->start($this->clerk, $session['id'], null));
        $this->assertSame('draft', InventorySession::query()->findOrFail($session['id'])->status);
    }

    public function test_start_calls_identity_once_and_not_for_a_started_session(): void
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $this->identityCalls = 0;
        $this->sessions->start($this->clerk, $session['id'], null);
        // 1 lần tra quyền cả đội + 1 lần lấy tên người tạo cho response (present()).
        $this->assertSame(2, $this->identityCalls);
        $this->expectHttp(422, fn () => $this->sessions->start($this->clerk, $session['id'], null));
        $this->assertSame(2, $this->identityCalls);
    }

    public function test_valid_and_invalid_session_and_line_transitions(): void
    {
        $session = $this->openSession();
        $this->expectValidation('members', fn () => $this->sessions->start($this->clerk, $session['id'], null));
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011], null);
        $this->expectValidation('members', fn () => $this->sessions->start($this->clerk, $session['id'], null));
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $started = $this->sessions->start($this->clerk, $session['id'], null);
        $this->assertSame('in_progress', $started['status']);
        $this->expectHttp(422, fn () => $this->sessions->start($this->clerk, $session['id'], null));
        $this->expectHttp(422, fn () => $this->sessions->submit($this->clerk, $session['id'], null));
        $this->expectHttp(422, fn () => $this->sessions->complete($this->clerk, $session['id'], null));
        $this->expectValidation('cancel_reason', fn () => $this->sessions->cancel($this->clerk, $session['id'], '   ', null));

        $chemical = $this->lines->create($this->clerk, $session['id'], 'chemical', [
            'item_name' => 'Axit',
            'net_weight_per_unit' => 0,
        ], null);
        $counted = $this->lines->count($this->counter, 'chemical', $chemical['id'], [
            'version' => 1,
            'counting_date' => '2026-12-01',
            'full_package_quantity' => 0,
            'partial_package_quantity' => 0,
        ], null);
        $this->assertNull(InventoryChemicalItem::query()->find($chemical['id'])?->partial_net_weight);
        $this->expectValidation('partial_net_weight', fn () => $this->lines->transition($this->clerk, 'chemical', $chemical['id'], 'submit', [
            'version' => $counted['version'],
        ], null));
        $counted = $this->lines->count($this->counter, 'chemical', $chemical['id'], [
            'version' => $counted['version'],
            'counting_date' => '2026-12-01',
            'full_package_quantity' => 0,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null);
        $this->expectHttp(403, fn () => $this->lines->transition($this->counter, 'chemical', $chemical['id'], 'approve', [
            'version' => $counted['version'],
        ], null));
        $submitted = $this->lines->transition($this->clerk, 'chemical', $chemical['id'], 'submit', [
            'version' => $counted['version'],
        ], null);
        $this->assertSame('pending_review', $submitted['status']);
        $this->expectValidation('reject_reason', fn () => $this->lines->transition($this->clerk, 'chemical', $chemical['id'], 'reject', [
            'version' => $submitted['version'],
        ], null));

        $equipment = $this->lines->create($this->clerk, $session['id'], 'equipment', ['item_name' => 'Máy'], null);
        $this->expectHttp(422, fn () => $this->sessions->submit($this->clerk, $session['id'], null));
        $equipmentCount = $this->lines->count($this->counter, 'equipment', $equipment['id'], [
            'version' => 1,
            'counting_date' => '2026-12-02',
            'actual_quantity' => 0,
        ], null);
        $equipmentSubmitted = $this->lines->transition($this->clerk, 'equipment', $equipment['id'], 'submit', [
            'version' => $equipmentCount['version'],
        ], null);
        $review = $this->sessions->submit($this->clerk, $session['id'], null);
        $this->assertSame('pending_review', $review['status']);
        $this->expectHttp(422, fn () => $this->sessions->cancel($this->clerk, $session['id'], 'Không hủy khi đang chờ', null));
        $this->expectHttp(422, fn () => $this->sessions->complete($this->clerk, $session['id'], null));

        $recount = $this->lines->transition($this->clerk, 'chemical', $chemical['id'], 'reject', [
            'version' => $submitted['version'],
            'reject_reason' => 'Cân lại bao lẻ',
        ], null);
        $this->assertSame('recount_required', $recount['status']);
        $this->assertSame('in_progress', $this->sessions->show($this->clerk, $session['id'])['status']);
        $this->assertSame('item_recount_requested', InventoryActivityLog::query()->where('subject_id', $chemical['id'])->orderByDesc('id')->value('action'));
        $again = $this->lines->count($this->counter, 'chemical', $chemical['id'], [
            'version' => $recount['version'],
            'counting_date' => '2026-12-03',
            'full_package_quantity' => 1,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null);
        $submitted = $this->lines->transition($this->clerk, 'chemical', $chemical['id'], 'submit', [
            'version' => $again['version'],
        ], null);
        $this->sessions->submit($this->clerk, $session['id'], null);
        $this->expectHttp(403, fn () => $this->lines->transition($this->counter, 'chemical', $chemical['id'], 'approve', [
            'version' => $submitted['version'],
        ], null));
        $approved = $this->lines->transition($this->clerk, 'chemical', $chemical['id'], 'approve', [
            'version' => $submitted['version'],
        ], null);
        $equipmentApproved = $this->lines->transition($this->clerk, 'equipment', $equipment['id'], 'approve', [
            'version' => $equipmentSubmitted['version'],
        ], null);
        $this->expectHttp(403, fn () => $this->lines->transition($this->clerk, 'chemical', $chemical['id'], 'reject', [
            'version' => $approved['version'],
            'reject_reason' => 'Không đếm lại dòng đã xác nhận',
        ], null));
        $this->expectHttp(403, fn () => $this->lines->count($this->counter, 'chemical', $chemical['id'], [
            'version' => $approved['version'],
            'counting_date' => '2026-12-04',
            'full_package_quantity' => 2,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null));

        $book = $this->books->update($this->clerk, 'chemical', $chemical['id'], [
            'book_quantity' => 4,
            'version' => $approved['version'],
        ], null);
        $this->assertSame('approved', $book['status']);
        $stored = InventoryChemicalItem::query()->findOrFail($chemical['id']);
        $this->assertSame('1.000000', (string) $stored->full_package_quantity);
        $this->assertSame('4.000000', (string) $stored->book_quantity);

        $this->books->update($this->clerk, 'chemical', $chemical['id'], [
            'book_quantity' => null,
            'version' => $book['version'],
        ], null);
        $completed = $this->sessions->complete($this->clerk, $session['id'], null);
        $this->assertSame('completed', $completed['status']);
        $this->assertSame(910011, (int) InventorySession::query()->find($session['id'])?->completed_by_user_id);
        $this->assertNull(InventoryChemicalItem::query()->find($chemical['id'])?->book_quantity);
        $this->assertSame('book_quantity_missing', $completed['warnings'][0]['code']);
        $this->assertStringContainsString('2', $completed['warnings'][0]['message']);
        $this->expectHttp(423, fn () => $this->sessions->cancel($this->clerk, $session['id'], 'Mở lại', null));
        $this->expectHttp(423, fn () => $this->sessions->start($this->clerk, $session['id'], null));
        $this->expectHttp(423, fn () => $this->books->update($this->clerk, 'equipment', $equipment['id'], [
            'book_quantity' => 1,
            'version' => $equipmentApproved['version'],
        ], null));
        $this->assertNull(InventoryChemicalItem::query()->find($chemical['id'])?->book_quantity);
    }

    public function test_cancel_keeps_history_and_only_starts_from_open_sessions(): void
    {
        $draft = $this->openSession();
        $cancelled = $this->sessions->cancel($this->clerk, $draft['id'], 'Ngừng kế hoạch', null);
        $this->assertSame('cancelled', $cancelled['status']);
        $this->assertSame('Ngừng kế hoạch', $cancelled['cancel_reason']);
        $this->assertNotEmpty($this->sessions->activity($this->clerk, $draft['id']));
        $this->expectHttp(423, fn () => $this->sessions->start($this->clerk, $draft['id'], null));

        $running = $this->readySession();
        $cancelled = $this->sessions->cancel($this->clerk, $running['id'], 'Dừng giữa chừng', null);
        $this->assertSame('cancelled', $cancelled['status']);
        $this->assertSame(1, InventoryChemicalItem::query()->where('inventory_session_id', $running['id'])->count());
    }

    public function test_completed_session_rejects_a_later_count_and_import(): void
    {
        $session = $this->finishSession();
        $line = InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->firstOrFail();
        $before = (string) $line->full_package_quantity;
        $this->expectHttp(423, fn () => $this->lines->count($this->counter, 'chemical', (int) $line->id, [
            'version' => (int) $line->version,
            'counting_date' => '2026-12-20',
            'full_package_quantity' => 9,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null));
        $this->assertSame($before, (string) InventoryChemicalItem::query()->find($line->id)?->full_package_quantity);

        $batch = ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => 910011,
            'import_type' => 'inventory_items',
            'original_file_name' => 'sau-khoa.xlsx',
            'file_path' => 'inventory-imports/sau-khoa.xlsx',
            'status' => 'preview_ready',
            'inventory_session_id' => $session['id'],
        ]);
        ImportBatchRow::query()->create([
            'import_batch_id' => $batch->id,
            'sheet_name' => 'Nhóm Hóa chất',
            'row_number' => 6,
            'row_type' => 'chemical',
            'raw_data' => ['kind' => 'chemical', 'fields' => ['item_name' => 'Nhập sau khóa']],
            'status' => 'valid',
        ]);
        $this->expectHttp(423, fn () => $this->imports->runConfirm((int) $batch->id));
        $this->assertSame('preview_ready', ImportBatch::query()->find($batch->id)?->status);
        $this->assertSame('valid', ImportBatchRow::query()->where('import_batch_id', $batch->id)->value('status'));
        $this->assertSame(1, InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->count());
    }

    public function test_complete_waits_for_an_import_that_is_still_writing(): void
    {
        $session = $this->readySession();
        $line = InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->firstOrFail();
        $counted = $this->lines->count($this->counter, 'chemical', (int) $line->id, [
            'version' => 1,
            'counting_date' => '2026-12-01',
            'full_package_quantity' => 1,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null);
        $submitted = $this->lines->transition($this->clerk, 'chemical', (int) $line->id, 'submit', ['version' => $counted['version']], null);
        $this->lines->transition($this->clerk, 'chemical', (int) $line->id, 'approve', ['version' => $submitted['version']], null);
        $this->sessions->submit($this->clerk, $session['id'], null);
        $batch = ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => 910011,
            'import_type' => 'inventory_items',
            'original_file_name' => 'dang-ghi.xlsx',
            'file_path' => 'inventory-imports/dang-ghi.xlsx',
            'status' => 'confirming',
            'inventory_session_id' => $session['id'],
        ]);
        $this->expectHttp(422, fn () => $this->sessions->complete($this->clerk, $session['id'], null));
        $this->assertSame('pending_review', InventorySession::query()->find($session['id'])?->status);
        ImportBatch::query()->whereKey($batch->id)->update(['status' => 'preview_ready']);
        $this->assertSame('completed', $this->sessions->complete($this->clerk, $session['id'], null)['status']);
    }

    public function test_activity_logs_mask_book_quantities_and_do_not_search_them(): void
    {
        $session = $this->readySession();
        InventoryActivityLog::query()->create([
            'inventory_session_id' => $session['id'],
            'subject_type' => 'chemical',
            'subject_id' => 1,
            'action' => 'book_quantity_updated',
            'old_values' => json_encode(['status' => 'approved', 'book_quantity' => '98765.125'], JSON_UNESCAPED_UNICODE),
            'new_values' => json_encode(['book_quantity' => '11111.000'], JSON_UNESCAPED_UNICODE),
            'user_id' => 910011,
        ]);
        $hidden = $this->sessions->activityLogs($this->counter, $session['id'], 1, 50, null);
        $encoded = (string) json_encode($hidden);
        $this->assertStringNotContainsString('98765', $encoded);
        $this->assertStringNotContainsString('11111', $encoded);
        $this->assertSame('approved', $hidden['items'][0]['old_values']['status']);
        $this->assertNull($hidden['items'][0]['new_values']);
        $visible = $this->sessions->activityLogs($this->clerk, $session['id'], 1, 50, null);
        $this->assertSame('98765.125', $visible['items'][0]['old_values']['book_quantity']);
        $this->assertSame(0, $this->sessions->activityLogs($this->clerk, $session['id'], 1, 50, '98765.125')['total']);
        $this->assertGreaterThan(0, $this->sessions->activityLogs($this->counter, $session['id'], 1, 50, 'book_quantity_updated')['total']);
    }

    public function test_dashboard_and_report_stay_inside_session_membership(): void
    {
        $before = $this->insights->summary($this->clerk);
        $visible = $this->readySession();
        $line = InventoryChemicalItem::query()->where('inventory_session_id', $visible['id'])->firstOrFail();
        $line->expiry_date = '2025-12-31';
        $line->counting_date = '2026-01-01';
        $line->book_quantity = '98765.125';
        $line->save();
        $hidden = $this->sessions->create($this->outsider, [
            'name' => 'Đợt ngoài phạm vi',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ], null);
        $this->lines->create($this->outsider, $hidden['id'], 'chemical', ['item_name' => 'Hàng ngoài phạm vi'], null);
        InventoryChemicalItem::query()->where('inventory_session_id', $hidden['id'])->update(['book_quantity' => '55555.000']);

        $summary = $this->insights->summary($this->clerk);
        $this->assertSame($before['sessions']['total'] + 1, $summary['sessions']['total']);
        $this->assertSame($before['lines']['chemicals'] + 1, $summary['lines']['chemicals']);
        $this->assertSame($before['expiry'][0]['count'] + 1, $summary['expiry'][0]['count']);
        $this->assertSame('expired', $summary['expiry'][0]['code']);
        $this->assertArrayNotHasKey('book_quantity', $summary);
        $this->assertArrayHasKey('book_progress', $summary);
        $counterSummary = $this->insights->summary($this->counter);
        $this->assertArrayNotHasKey('book_progress', $counterSummary);
        $stats = $this->insights->statistics($this->clerk, $visible['id']);
        $this->assertSame(0.0, $stats['progress']['count_percent']);
        $this->assertSame(0.0, $stats['progress']['approval_percent']);
        $this->assertFalse($stats['progress']['no_data']);
        $this->assertSame(1, $stats['lines']['pending']);
        $empty = $this->openSession();
        $emptyStats = $this->insights->statistics($this->clerk, $empty['id']);
        $this->assertTrue($emptyStats['progress']['no_data']);
        $this->assertSame(0.0, $emptyStats['progress']['count_percent']);
        $this->expectHttp(404, fn () => $this->insights->statistics($this->outsider, $visible['id']));
        $stranger = $this->person(910014);
        $this->expectHttp(403, fn () => $this->insights->statistics($stranger, $visible['id']));
        $this->expectHttp(403, fn () => $this->insights->statistics($stranger, 999999991));
        $this->expectHttp(404, fn () => $this->insights->statistics($this->clerk, 999999991));

        $own = $this->insights->report($this->clerk, ['session_id' => $visible['id']], 1, 50);
        $this->assertSame('Axit', $own['items'][0]['item_name']);
        $this->assertSame('98765.125', $this->number($own['items'][0]['book_quantity']));
        $this->assertSame(0, $this->insights->report($this->clerk, ['session_id' => $hidden['id']], 1, 50)['total']);
        $blind = $this->insights->report($this->counter, ['session_id' => $visible['id']], 1, 50);
        $this->assertArrayNotHasKey('book_quantity', $blind['items'][0]);
        $this->assertStringNotContainsString('98765', (string) json_encode($blind));
        $this->assertStringNotContainsString('55555', (string) json_encode($this->insights->report($this->clerk, ['item_name' => 'Hàng ngoài'], 1, 50)));

        ob_start();
        $this->insights->export($this->counter, ['session_id' => $visible['id']])->sendContent();
        $hiddenFile = $this->sheetText((string) ob_get_clean());
        $this->assertStringNotContainsString('98765', $hiddenFile);
        $this->assertStringNotContainsString('Số lượng sổ sách', $hiddenFile);
        ob_start();
        $this->insights->export($this->clerk, ['session_id' => $visible['id']])->sendContent();
        $visibleFile = $this->sheetText((string) ob_get_clean());
        $this->assertStringContainsString('98765.125', $visibleFile);
        $this->assertStringNotContainsString('chênh lệch', mb_strtolower($visibleFile));
    }

    public function test_dashboard_filters_stay_inside_membership_and_report_active_sessions(): void
    {
        $visible = $this->readySession();
        $late = $this->sessions->create($this->clerk, [
            'name' => 'Đợt quá hạn',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ], null);
        $hidden = $this->sessions->create($this->outsider, [
            'name' => 'Đợt ngoài phạm vi',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ], null);

        $all = $this->insights->summary($this->clerk);
        $this->assertGreaterThanOrEqual(1, $all['sessions']['overdue']);
        $this->assertGreaterThanOrEqual(1, $all['sessions']['draft']);
        $this->assertArrayHasKey('generated_at', $all);
        $alerts = collect($all['alerts'])->pluck('count', 'code');
        $this->assertSame($all['sessions']['overdue'], $alerts['overdue_sessions']);
        $optionIds = collect($all['filter_options']['sessions'])->pluck('id')->all();
        $this->assertContains($visible['id'], $optionIds);
        $this->assertContains($late['id'], $optionIds);
        $this->assertNotContains($hidden['id'], $optionIds);

        $one = $this->insights->summary($this->clerk, ['session_id' => $visible['id']]);
        $this->assertSame(1, $one['sessions']['total']);
        $this->assertSame(1, $one['sessions']['in_progress']);
        $this->assertSame(0, $one['sessions']['overdue']);
        $this->assertSame(1, $one['lines']['total']);
        $this->assertCount(1, $one['active_sessions']);
        $active = $one['active_sessions'][0];
        $this->assertSame($visible['id'], $active['id']);
        $this->assertSame(1, $active['line_total']);
        $this->assertSame(0.0, $active['approval_percent']);
        $this->assertFalse($active['overdue']);
        $this->assertNotNull($active['warehouse_name']);
        $this->assertSame('2026-12-31', $active['end_date']);

        $outside = $this->insights->summary($this->clerk, ['session_id' => $hidden['id']]);
        $this->assertSame(0, $outside['sessions']['total']);
        $this->assertSame(0, $outside['lines']['total']);
        $this->assertTrue($outside['progress']['no_data']);
        $this->assertSame([], $outside['active_sessions']);

        $late2 = $this->insights->summary($this->clerk, ['session_id' => $late['id']]);
        $this->assertSame(1, $late2['sessions']['overdue']);
        $this->assertSame([], $late2['active_sessions']);

        ob_start();
        $this->insights->export($this->clerk, ['session_id' => $visible['id']])->sendContent();
        $file = $this->sheetText((string) ob_get_clean());
        $this->assertStringContainsString('Chưa kiểm đếm', $file);
        $this->assertStringNotContainsString('>pending<', $file);
    }

    public function test_session_list_applies_grid_column_filters_inside_membership(): void
    {
        $open = $this->readySession();
        $late = $this->sessions->create($this->clerk, [
            'name' => 'Đợt lọc cột tháng một',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ], null);
        $hidden = $this->sessions->create($this->outsider, [
            'name' => 'Đợt lọc cột tháng một ngoài phạm vi',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ], null);
        $list = fn (array $filters) => collect($this->sessions->list($this->clerk, 1, 200, ['filters' => $filters])['items'])->pluck('id')->all();

        $byName = $list(['name' => ['filterType' => 'text', 'type' => 'contains', 'filter' => 'lọc cột tháng']]);
        $this->assertSame([$late['id']], $byName);
        $this->assertSame([$late['id']], $list(['code' => ['filterType' => 'text', 'type' => 'equals', 'filter' => $late['code']]]));
        $this->assertSame([], $list(['name' => ['filterType' => 'text', 'type' => 'contains', 'filter' => '100%_[x']]));

        $byStatus = $list(['status' => ['filterType' => 'set', 'values' => ['in_progress']]]);
        $this->assertContains($open['id'], $byStatus);
        $this->assertNotContains($late['id'], $byStatus);
        $this->assertSame([], $list(['status' => ['filterType' => 'set', 'values' => ['__none__']]]));

        $byRange = $list(['start_date' => ['filterType' => 'date', 'type' => 'inRange', 'dateFrom' => '2026-01-01 00:00:00', 'dateTo' => '2026-01-01 00:00:00']]);
        $this->assertContains($late['id'], $byRange);
        $this->assertNotContains($open['id'], $byRange);
        $this->assertNotContains($hidden['id'], $byRange);
        $this->assertNotContains($late['id'], $list(['end_date' => ['filterType' => 'date', 'type' => 'greaterThan', 'dateFrom' => '2026-01-31']]));

        $warehouse = InventoryWarehouse::query()->findOrFail($this->warehouseId);
        $byWarehouse = $list(['warehouse' => ['filterType' => 'text', 'type' => 'equals', 'filter' => $warehouse->code]]);
        $this->assertContains($late['id'], $byWarehouse);
        $this->assertNotContains($hidden['id'], $byWarehouse);

        $ignored = $list(['line_count' => ['filterType' => 'number', 'type' => 'equals', 'filter' => 1], 'name' => ['filterType' => 'text', 'type' => 'notContains', 'filter' => 'x']]);
        $this->assertContains($late['id'], $ignored);
        $this->assertContains($open['id'], $ignored);
    }

    public function test_catalog_lists_apply_grid_column_filters(): void
    {
        $catalog = $this->app->make(InventoryCatalogRepository::class);
        $tag = 'F'.random_int(100000, 999999);
        InventoryWarehouse::query()->create(['code' => $tag.'A', 'name' => 'Kho lọc 50%', 'address' => 'Bình Dương', 'is_active' => true]);
        InventoryWarehouse::query()->create(['code' => $tag.'B', 'name' => 'Kho lọc phụ', 'address' => 'Hà Nội', 'is_active' => false]);
        $codes = fn (array $filters) => collect($catalog->warehouses(1, 200, ['filters' => $filters], true)['items'])
            ->pluck('code')->filter(fn ($code) => str_starts_with($code, $tag))->sort()->values()->all();

        $this->assertSame([$tag.'A', $tag.'B'], $codes(['code' => ['filterType' => 'text', 'type' => 'contains', 'filter' => $tag]]));
        $this->assertSame([$tag.'A'], $codes(['name' => ['filterType' => 'text', 'type' => 'contains', 'filter' => '50%']]));
        $this->assertSame([$tag.'B'], $codes(['address' => ['filterType' => 'text', 'type' => 'equals', 'filter' => 'Hà Nội'], 'code' => ['filterType' => 'text', 'type' => 'contains', 'filter' => $tag]]));
        $this->assertSame([$tag.'B'], $codes(['is_active' => ['filterType' => 'set', 'values' => ['0']]]));
        $this->assertSame([], $codes(['is_active' => ['filterType' => 'set', 'values' => ['__none__']]]));
        $this->assertSame([$tag.'A', $tag.'B'], $codes(['is_active' => ['filterType' => 'set', 'values' => ['1', '0']], 'unknown' => ['filterType' => 'text', 'filter' => 'x']]));

        $type = InventoryLookupType::query()->create(['code' => $tag, 'name' => 'Nhóm lọc']);
        foreach ([1, 5, 9] as $order) {
            InventoryLookupValue::query()->create(['lookup_type_id' => $type->id, 'code' => 'v'.$order, 'name_vi' => 'Giá trị '.$order, 'name_en' => 'Value '.$order, 'sort_order' => $order, 'is_active' => true]);
        }
        $values = fn (array $filters) => collect($catalog->lookupValues($tag, 1, 200, ['filters' => $filters], true)['items'])->pluck('code')->all();

        $this->assertSame(['v5', 'v9'], $values(['sort_order' => ['filterType' => 'number', 'type' => 'greaterThan', 'filter' => 1]]));
        $this->assertSame(['v1', 'v5'], $values(['sort_order' => ['filterType' => 'number', 'type' => 'inRange', 'filter' => 1, 'filterTo' => 5]]));
        $this->assertSame(['v9'], $values(['name_en' => ['filterType' => 'text', 'type' => 'equals', 'filter' => 'Value 9']]));
    }

    public function test_expiry_report_includes_a_match_after_ten_thousand_rows(): void
    {
        $session = $this->openSession();
        $now = now();
        $rows = [];
        for ($index = 0; $index < 10000; $index++) {
            $rows[] = [
                'inventory_session_id' => $session['id'],
                'item_name' => 'Nen',
                'expiry_date' => null,
                'counting_date' => null,
                'status' => 'pending',
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            InventoryChemicalItem::query()->insert($chunk);
        }
        InventoryChemicalItem::query()->insert([
            'inventory_session_id' => $session['id'],
            'item_name' => 'Hang sau muoi nghin',
            'expiry_date' => '2020-01-01',
            'counting_date' => '2026-12-01',
            'status' => 'pending',
            'version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $report = $this->insights->report($this->clerk, [
            'session_id' => $session['id'],
            'expiry' => 'expired',
        ], 1, 50);
        $this->assertSame(1, $report['total']);
        $this->assertSame('Hang sau muoi nghin', $report['items'][0]['item_name']);
        $this->assertSame(0, $this->insights->report($this->outsider, [
            'session_id' => $session['id'],
            'expiry' => 'expired',
        ], 1, 50)['total']);
        ob_start();
        $this->insights->export($this->clerk, [
            'session_id' => $session['id'],
            'expiry' => 'expired',
        ])->sendContent();
        $this->assertStringContainsString('Hang sau muoi nghin', $this->sheetText((string) ob_get_clean()));
    }

    public function test_new_workflow_routes_reject_a_request_without_a_token(): void
    {
        $this->getJson('/api/inventory/dashboard/summary')->assertUnauthorized();
        $this->getJson('/api/inventory/reports')->assertUnauthorized();
        $this->postJson('/api/inventory/sessions/1/submit')->assertUnauthorized();
        $this->postJson('/api/inventory/chemicals/1/request-recount')->assertUnauthorized();
        $this->postJson('/api/inventory/equipment/1/request-recount')->assertUnauthorized();
    }

    /**
     * @param  list<string>  $functions
     */
    public function test_line_row_numbers_follow_id_order_across_pages_filters_and_sorting(): void
    {
        $session = $this->sessions->create($this->clerk, [
            'name' => 'Số thứ tự', 'warehouse_id' => $this->warehouseId, 'start_date' => '2026-12-03', 'end_date' => '2026-12-20',
        ], null);
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $ids = [];
        foreach (['E', 'B', 'D', 'A', 'C'] as $name) {
            $ids[$name] = $this->lines->create($this->clerk, $session['id'], 'chemical', ['item_name' => $name], null)['id'];
        }
        InventoryChemicalItem::query()->whereIn('id', [$ids['B'], $ids['A']])->update(['status' => 'counted']);
        $numbers = fn (array $result) => array_combine(array_column($result['items'], 'item_name'), array_column($result['items'], 'row_number'));

        $this->assertSame(['D' => 3, 'A' => 4], $numbers($this->lines->list($this->clerk, $session['id'], 'chemical', 2, 2, [])));
        $this->assertSame(['B' => 2, 'A' => 4], $numbers($this->lines->list($this->clerk, $session['id'], 'chemical', 1, 50, ['status' => 'counted'])));
        $this->assertSame(['E' => 1, 'D' => 3, 'C' => 5, 'B' => 2, 'A' => 4], $numbers($this->lines->list($this->clerk, $session['id'], 'chemical', 1, 50, ['sort' => 'item_name', 'order' => 'desc'])));
        $this->assertSame(3, $this->lines->show($this->clerk, 'chemical', $ids['D'])['row_number']);
        $this->assertSame([], $this->lines->list($this->clerk, $session['id'], 'chemical', 9, 50, [])['items']);
    }

    public function test_lookup_batch_returns_each_type_like_the_single_type_endpoint(): void
    {
        $codes = [];
        foreach (['A', 'B'] as $suffix) {
            $code = 'TB'.$suffix.random_int(10000, 99999);
            $type = InventoryLookupType::query()->create(['code' => $code, 'name' => 'Nhóm '.$suffix]);
            InventoryLookupValue::query()->create(['lookup_type_id' => $type->id, 'code' => 'on', 'name_vi' => 'Đang dùng '.$suffix, 'sort_order' => 1, 'is_active' => true]);
            InventoryLookupValue::query()->create(['lookup_type_id' => $type->id, 'code' => 'off', 'name_vi' => 'Ngừng '.$suffix, 'sort_order' => 2, 'is_active' => false]);
            $codes[] = $code;
        }
        $controller = $this->app->make(\App\Http\Controllers\Api\Inventory\InventoryCatalogController::class);
        $call = function (User $user, string $types) use ($controller) {
            \Illuminate\Support\Facades\Auth::setUser($user);

            return $controller->lookupBatch(\Illuminate\Http\Request::create('/api/inventory/lookups', 'GET', ['types' => $types]))->getData(true)['data'];
        };

        $data = $call($this->clerk, $codes[0].', '.$codes[1]);
        $this->assertSame([$codes[0], $codes[1]], array_keys($data));
        $this->assertSame(['Đang dùng A'], array_column($data[$codes[0]], 'name'));
        $this->assertSame(['Đang dùng B'], array_column($data[$codes[1]], 'name'));

        try {
            $call($this->person(910099), $codes[0]);
            $this->fail('user không có quyền vẫn đọc được danh mục');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        try {
            $call($this->clerk, ' , ');
            $this->fail('danh sách rỗng vẫn được nhận');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
    }

    private function allow(User $user, string $module, array $functions): void
    {
        foreach ($functions as $function) {
            $this->grants[(int) $user->id][] = $module.'|'.$function;
        }
    }

    private function person(int $id): User
    {
        $user = new User;
        $user->id = $id;
        $user->type = 'internal';
        $user->username = 'user'.$id;

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function openSession(): array
    {
        return $this->sessions->create($this->clerk, [
            'name' => 'Đợt quy trình',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ], null);
    }

    /**
     * @return array<string, mixed>
     */
    private function readySession(): array
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $this->lines->create($this->clerk, $session['id'], 'chemical', [
            'item_name' => 'Axit',
            'net_weight_per_unit' => 1,
        ], null);
        $this->sessions->start($this->clerk, $session['id'], null);

        return $session;
    }

    /**
     * @return array<string, mixed>
     */
    private function finishSession(): array
    {
        $session = $this->readySession();
        $line = InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->firstOrFail();
        $counted = $this->lines->count($this->counter, 'chemical', (int) $line->id, [
            'version' => 1,
            'counting_date' => '2026-12-01',
            'full_package_quantity' => 1,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null);
        $submitted = $this->lines->transition($this->clerk, 'chemical', (int) $line->id, 'submit', ['version' => $counted['version']], null);
        $approved = $this->lines->transition($this->clerk, 'chemical', (int) $line->id, 'approve', ['version' => $submitted['version']], null);
        $this->sessions->submit($this->clerk, $session['id'], null);
        $this->sessions->complete($this->clerk, $session['id'], null);
        $this->assertSame('approved', $approved['status']);

        return $session;
    }

    private function sheetText(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bao');
        file_put_contents((string) $path, $bytes);
        $book = IOFactory::load((string) $path);
        $text = '';
        foreach ($book->getActiveSheet()->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $text .= ' '.$cell->getValue();
            }
        }
        $book->disconnectWorksheets();
        unlink((string) $path);

        return $text;
    }

    private function number(mixed $value): string
    {
        $text = rtrim(rtrim((string) $value, '0'), '.');

        return $text === '' ? '0' : $text;
    }

    private function expectHttp(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpException $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }
    }

    private function expectValidation(string $field, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected a validation error on '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
