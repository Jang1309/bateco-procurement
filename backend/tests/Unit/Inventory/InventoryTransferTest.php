<?php

namespace Tests\Unit\Inventory;

use App\Jobs\ProcessInventoryBookQuantitiesImportJob;
use App\Jobs\ProcessInventoryItemsImportJob;
use App\Jobs\ProcessPurchaseGoodsPriceImportJob;
use App\Models\ImportBatch;
use App\Models\ImportBatchError;
use App\Models\ImportBatchRow;
use App\Models\InventoryAttachment;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\InventoryWarehouse;
use App\Models\User;
use App\Services\AuthIdentityClient;
use App\Services\InternalAuthorizationService;
use App\Services\Inventory\InventoryAttachmentService;
use App\Services\Inventory\InventoryBookQuantityImportService;
use App\Services\Inventory\InventoryBookQuantityService;
use App\Services\Inventory\InventoryExportService;
use App\Services\Inventory\InventoryImportBatchStore;
use App\Services\Inventory\InventoryImportService;
use App\Services\Inventory\InventoryLineService;
use App\Services\Inventory\InventorySessionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase as ApplicationTestCase;

class InventoryTransferTest extends ApplicationTestCase
{
    /** @var array<int, list<string>> */
    private array $grants = [];

    /** @var list<string> */
    private array $files = [];

    private User $clerk;

    private User $counter;

    private User $outsider;

    private int $warehouseId;

    private string $warehouseCode;

    private string $warehouseName;

    private string $unitName;

    private InventorySessionService $sessions;

    private InventoryLineService $lines;

    private InventoryBookQuantityService $bookLines;

    private InventoryImportService $items;

    private InventoryBookQuantityImportService $bookImport;

    private InventoryImportBatchStore $batches;

    private InventoryExportService $exports;

    private InventoryAttachmentService $photos;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inventory.frontend_url' => 'http://frontend.test']);
        $this->clerk = $this->person(910011, 'clerk');
        $this->counter = $this->person(910012, 'counter');
        $this->outsider = $this->person(910013, 'outsider');
        $this->grant($this->clerk, [
            'VIEW', 'CREATE', 'UPDATE', 'MANAGE_MEMBERS', 'START', 'APPROVE', 'ADD_LINE', 'IMPORT',
            'VIEW_IMPORT_STATUS', 'VIEW_IMPORT_ERRORS', 'DOWNLOAD_ORIGINAL', 'EXPORT',
            'VIEW_BOOK_QUANTITY', 'UPDATE_BOOK_QUANTITY', 'IMPORT_BOOK_QUANTITY', 'EXPORT_BOOK_QUANTITY',
        ]);
        $this->grant($this->counter, [
            'VIEW', 'COUNT', 'IMPORT', 'VIEW_IMPORT_STATUS', 'VIEW_IMPORT_ERRORS',
            'DOWNLOAD_ORIGINAL', 'VIEW_BOOK_QUANTITY', 'UPDATE_BOOK_QUANTITY', 'IMPORT_BOOK_QUANTITY',
        ]);
        $this->grant($this->outsider, ['VIEW', 'EXPORT']);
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
            $known = [910011 => 'clerk', 910012 => 'counter', 910013 => 'outsider', 910014 => 'full_a', 910015 => 'full_b', 910016 => 'supervisor'];

            return collect(array_map('intval', $args['ids'] ?? []))
                ->filter(fn (int $id) => isset($known[$id]))
                ->map(fn (int $id) => (new AuthIdentityClient)->userFromRow(['id' => $id, 'username' => $known[$id], 'type' => 'internal']))
                ->values();
        });
        $this->app->instance(InternalAuthorizationService::class, $authorization);
        $this->app->instance(AuthIdentityClient::class, $identity);
        DB::connection('procurement')->beginTransaction();
        $this->warehouseCode = 'T'.random_int(100000, 999999);
        $this->warehouseName = 'Kho thử '.$this->warehouseCode;
        $warehouse = InventoryWarehouse::query()->create([
            'code' => $this->warehouseCode,
            'name' => $this->warehouseName,
            'is_active' => true,
        ]);
        $this->warehouseId = (int) $warehouse->id;
        $this->unitName = (string) InventoryLookupValue::query()
            ->whereHas('type', fn ($query) => $query->where('code', 'UNIT'))
            ->where('is_active', true)
            ->value('name_vi');
        $this->sessions = $this->app->make(InventorySessionService::class);
        $this->lines = $this->app->make(InventoryLineService::class);
        $this->bookLines = $this->app->make(InventoryBookQuantityService::class);
        $this->items = $this->app->make(InventoryImportService::class);
        $this->bookImport = $this->app->make(InventoryBookQuantityImportService::class);
        $this->batches = $this->app->make(InventoryImportBatchStore::class);
        $this->exports = $this->app->make(InventoryExportService::class);
        $this->photos = $this->app->make(InventoryAttachmentService::class);
    }

    protected function tearDown(): void
    {
        DB::connection('procurement')->rollBack();
        foreach ($this->files as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_item_import_reads_both_sheets_and_keeps_text_dates_and_secrets_out(): void
    {
        $beforeWarehouses = InventoryWarehouse::query()->count();
        $session = $this->openSession();
        $existing = $this->lines->create($this->clerk, $session['id'], 'chemical', ['item_name' => 'Giữ nguyên'], null);
        $this->bookLines->update($this->clerk, 'chemical', $existing['id'], ['book_quantity' => '5', 'version' => 1], null);
        $serial = Date::dateTimeToExcel(new \DateTimeImmutable('2026-12-09'));
        $file = $this->workbook(function (Spreadsheet $book) use ($serial): void {
            $chemical = $book->getActiveSheet()->setTitle('Nhóm Hóa chất');
            $chemical->setCellValue('C5', 'KHONG-DOC');
            $chemical->setCellValueExplicit('B6', '000123', DataType::TYPE_STRING);
            $chemical->setCellValueExplicit('C6', '=1+1', DataType::TYPE_STRING);
            $chemical->setCellValueExplicit('E6', '000123', DataType::TYPE_STRING);
            $chemical->setCellValue('F6', $serial);
            $chemical->getStyle('F6')->getNumberFormat()->setFormatCode('DD/MM/YYYY');
            $chemical->setCellValueExplicit('G6', '09/12/2027', DataType::TYPE_STRING);
            $chemical->setCellValue('H6', '=10+2');
            $chemical->setCellValue('I6', $this->unitName);
            $chemical->setCellValue('J6', $this->warehouseName);
            $chemical->setCellValueExplicit('K6', '03/04/2026', DataType::TYPE_STRING);
            $chemical->setCellValue('L6', 4);
            $chemical->setCellValue('Q6', 424242.5);
            $chemical->setCellValue('W6', 'https://evil.example/a.jpg');
            $chemical->setCellValue('AC6', '910012');
            $chemical->setCellValueExplicit('B7', '000123', DataType::TYPE_STRING);
            $chemical->setCellValue('C7', 'Hàng trùng');
            $chemical->setCellValueExplicit('E7', 'LOT-02', DataType::TYPE_STRING);
            $chemical->setCellValueExplicit('G7', '03/04/2026', DataType::TYPE_STRING);
            $chemical->setCellValue('J7', $this->warehouseName);
            $chemical->setCellValueExplicit('E8', 'LOT-03', DataType::TYPE_STRING);
            $chemical->setCellValue('J8', $this->warehouseName);
            $chemical->setCellValue('C9', 'Sai kho');
            $chemical->setCellValue('J9', 'Kho khác');
            $chemical->setCellValue('A10', '=IF(C10="","",ROW()-5)');
            $chemical->setCellValue('O10', '=IF(COUNT(L10:M10)<2,"",SUM(L10:M10))');
            $chemical->setCellValue('C11', 'Hàng ISO');
            $chemical->setCellValueExplicit('F11', '2026-01-15', DataType::TYPE_STRING);
            $chemical->setCellValue('J11', $this->warehouseCode);
            $equipment = $book->createSheet()->setTitle('Nhóm thiết bị');
            $equipment->setCellValueExplicit('C6', '000888', DataType::TYPE_STRING);
            $equipment->setCellValue('D6', 'Thiết bị');
            $equipment->setCellValueExplicit('F6', '00099', DataType::TYPE_STRING);
            $equipment->setCellValue('K6', $this->warehouseName);
            $equipment->setCellValue('L6', 111.25);
        });

        $preview = $this->items->preview($this->clerk, $session['id'], $file, false);
        $again = $this->items->preview($this->clerk, $session['id'], $file, false);
        $this->assertSame($preview['uuid'], $again['uuid']);
        $this->assertSame('inventory_items', $preview['import_type']);
        $this->assertSame($session['id'], $preview['inventory_session_id']);
        $this->assertSame(6, $preview['total_rows']);
        $this->assertSame(4, $preview['valid_rows']);
        $this->assertSame(2, $preview['error_rows']);
        $this->assertGreaterThan(0, $preview['warning_rows']);
        $this->assertStringContainsString('URL', $preview['image_notice']);
        $this->assertArrayNotHasKey('file_path', $preview);
        $encoded = json_encode($preview, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('424242', (string) $encoded);
        $this->assertStringNotContainsString('111.25', (string) $encoded);
        $batch = ImportBatch::query()->where('uuid', $preview['uuid'])->firstOrFail();
        $this->remember($batch->file_path);
        $this->assertSame(0, ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('row_number', 5)->count());
        $this->assertSame(0, ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('row_number', 10)->count());
        $stored = json_encode(ImportBatchRow::query()->where('import_batch_id', $batch->id)->pluck('raw_data'), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('424242', (string) $stored);
        $this->assertStringNotContainsString('book_quantity', (string) $stored);
        $errorValues = ImportBatchError::query()->where('import_batch_id', $batch->id)->pluck('value')->implode(' ');
        $this->assertStringNotContainsString('424242', $errorValues);
        $messages = ImportBatchError::query()->where('import_batch_id', $batch->id)->pluck('message')->implode(' ');
        $this->assertStringContainsString('URL', $messages);
        $this->items->runPreview((int) $batch->id);
        $this->assertSame(6, ImportBatchRow::query()->where('import_batch_id', $batch->id)->count());

        $confirmed = $this->items->confirm($this->clerk, $session['id'], $preview['uuid']);
        $this->assertContains($confirmed['status'], ['completed', 'completed_with_errors']);
        $this->items->runConfirm((int) $batch->id);
        $this->items->confirm($this->clerk, $session['id'], $preview['uuid']);
        $this->assertSame(4, InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->count());
        $this->assertSame(1, InventoryEquipmentItem::query()->where('inventory_session_id', $session['id'])->count());
        $kept = InventoryChemicalItem::query()->findOrFail($existing['id']);
        $this->assertSame('Giữ nguyên', $kept->item_name);
        $this->assertSame(5.0, (float) $kept->book_quantity);
        $imported = InventoryChemicalItem::query()->where('item_name', '=1+1')->firstOrFail();
        $this->assertSame('000123', $imported->bravo_item_code);
        $this->assertSame('000123', $imported->batch_no);
        $this->assertSame('2026-12-09', $imported->manufacturing_date->format('Y-m-d'));
        $this->assertSame('2027-12-09', $imported->expiry_date->format('Y-m-d'));
        $this->assertNull($imported->net_weight_per_unit);
        $this->assertNull($imported->full_package_quantity);
        $this->assertNull($imported->book_quantity);
        $this->assertNull($imported->counted_by_user_id);
        $this->assertSame('pending', $imported->status);
        $this->assertSame('import', $imported->source_type);
        $duplicate = InventoryChemicalItem::query()->where('item_name', 'Hàng trùng')->firstOrFail();
        $this->assertSame('2026-04-03', $duplicate->expiry_date->format('Y-m-d'));
        $this->assertSame('00099', InventoryEquipmentItem::query()->where('item_name', 'Thiết bị')->value('serial_no'));
        $this->assertNull(InventoryEquipmentItem::query()->where('item_name', 'Thiết bị')->value('book_quantity'));
        $this->assertSame(0, InventoryAttachment::query()->count());
        $this->assertSame($beforeWarehouses, InventoryWarehouse::query()->count());
        $this->expectHttp(404, fn () => $this->items->confirm($this->clerk, $this->openSession()['id'], $preview['uuid']));
    }

    public function test_import_accepts_more_than_five_hundred_rows_and_export_extends_formulas(): void
    {
        $session = $this->openSession();
        $file = $this->workbook(function (Spreadsheet $book): void {
            $sheet = $book->getActiveSheet()->setTitle('Nhóm Hóa chất');
            $book->createSheet()->setTitle('Nhóm thiết bị');
            for ($row = 6; $row <= 506; $row++) {
                $sheet->setCellValue('C'.$row, 'Hàng '.$row);
                $sheet->setCellValue('J'.$row, $this->warehouseName);
            }
        });
        $preview = $this->items->preview($this->clerk, $session['id'], $file, false);
        $this->remember(ImportBatch::query()->where('uuid', $preview['uuid'])->value('file_path'));
        $this->assertSame(501, $preview['valid_rows']);
        $this->items->confirm($this->clerk, $session['id'], $preview['uuid']);
        $this->assertSame(501, InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->count());

        $bytes = $this->exportBytes($this->clerk, $session['id'], null);
        $loaded = $this->load($bytes);
        $sheet = $loaded->getSheetByName('Nhóm Hóa chất');
        $this->assertStringContainsString('L506', (string) $sheet->getCell('O506')->getValue());
        $this->assertTrue($sheet->dataValidationExists('I506'));
        $loaded->disconnectWorksheets();
    }

    public function test_full_lifecycle_with_excel_import_and_two_full_permission_members(): void
    {
        $full = [
            'VIEW', 'CREATE', 'UPDATE', 'DELETE', 'MANAGE_MEMBERS', 'START', 'SUBMIT', 'APPROVE', 'REJECT',
            'COMPLETE', 'CANCEL', 'ADD_LINE', 'DELETE_LINE', 'COUNT', 'IMPORT', 'EXPORT', 'VIEW_IMPORT_STATUS',
            'VIEW_IMPORT_ERRORS', 'DOWNLOAD_ORIGINAL', 'VIEW_BOOK_QUANTITY', 'UPDATE_BOOK_QUANTITY',
            'IMPORT_BOOK_QUANTITY', 'EXPORT_BOOK_QUANTITY',
        ];
        $first = $this->person(910014, 'full_a');
        $second = $this->person(910015, 'full_b');
        $this->grant($first, $full);
        $this->grant($second, $full);

        // 1. Tạo đợt.
        $session = $this->sessions->create($first, [
            'name' => 'Vòng đời đầy đủ',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ], null);
        $this->assertSame('draft', $session['status']);

        // 2. Import Excel.
        $preview = $this->items->preview($first, $session['id'], $this->itemFile('Hóa chất import'), false);
        $this->remember(ImportBatch::query()->where('uuid', $preview['uuid'])->value('file_path'));
        $this->assertSame(1, $preview['valid_rows']);
        $this->items->confirm($first, $session['id'], $preview['uuid']);
        $line = InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->firstOrFail();
        $this->assertSame('Hóa chất import', $line->item_name);
        $line = $this->lines->update($first, 'chemical', (int) $line->id, ['net_weight_per_unit' => 1, 'version' => (int) $line->version], null);

        // 3. Phân công thành viên, 4. Bắt đầu.
        $this->sessions->syncMembers($first, $session['id'], [910014, 910015], null);
        $this->assertSame('in_progress', $this->sessions->start($first, $session['id'], null)['status']);

        // 5. Kiểm đếm (mù: không có số sổ), 6. Gửi xác nhận dòng và đợt.
        $counted = $this->lines->count($first, 'chemical', (int) $line['id'], [
            'version' => (int) $line['version'],
            'counting_date' => '2026-12-02',
            'full_package_quantity' => 3,
            'partial_package_quantity' => 0,
            'partial_net_weight' => 0,
        ], null);
        $this->assertArrayNotHasKey('book_quantity', $counted);
        $submitted = $this->lines->transition($first, 'chemical', (int) $line['id'], 'submit', ['version' => $counted['version']], null);
        $this->assertSame('pending_review', $this->sessions->submit($first, $session['id'], null)['status']);

        // 7. Phê duyệt: người đếm không tự duyệt, người còn lại duyệt được.
        $this->expectHttp(403, fn () => $this->lines->transition($first, 'chemical', (int) $line['id'], 'approve', ['version' => $submitted['version']], null));
        $approved = $this->lines->transition($second, 'chemical', (int) $line['id'], 'approve', ['version' => $submitted['version']], null);
        $this->assertSame('approved', $approved['status']);

        // 8. Hoàn thành.
        $this->assertSame('completed', $this->sessions->complete($first, $session['id'], null)['status']);
        $this->assertSame(910015, (int) InventoryChemicalItem::query()->findOrFail($line['id'])->supervised_by_user_id);
        $this->assertSame(910014, (int) InventoryChemicalItem::query()->findOrFail($line['id'])->counted_by_user_id);
    }

    public function test_locked_and_expired_previews_do_not_write(): void
    {
        $session = $this->openSession();
        $file = $this->itemFile('Một dòng');
        $preview = $this->items->preview($this->clerk, $session['id'], $file, false);
        $batch = ImportBatch::query()->where('uuid', $preview['uuid'])->firstOrFail();
        $this->remember($batch->file_path);
        InventorySession::query()->whereKey($session['id'])->update(['status' => 'completed']);
        $this->expectHttp(423, fn () => $this->items->runConfirm((int) $batch->id));
        $this->assertSame('preview_ready', $batch->fresh()->status);
        $this->assertSame(0, InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->count());

        InventorySession::query()->whereKey($session['id'])->update(['status' => 'draft']);
        $options = $batch->fresh()->options;
        $options['expires_at'] = now()->subHour()->toIso8601String();
        $batch->options = $options;
        $batch->save();
        $this->expectHttp(422, fn () => $this->items->confirm($this->clerk, $session['id'], $preview['uuid']));
        $this->assertSame('expired', $batch->fresh()->status);
        $this->assertSame(0, InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->count());
    }

    public function test_count_mode_imports_quantities_without_confirming_the_line(): void
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $file = $this->workbook(function (Spreadsheet $book): void {
            $sheet = $book->getActiveSheet()->setTitle('Nhóm Hóa chất');
            $book->createSheet()->setTitle('Nhóm thiết bị');
            $sheet->setCellValue('C6', 'Có kiểm đếm');
            $sheet->setCellValue('J6', $this->warehouseName);
            $sheet->setCellValue('L6', 4);
            $sheet->setCellValue('AC6', '910012');
        });
        $preview = $this->items->preview($this->counter, $session['id'], $file, true);
        $this->remember(ImportBatch::query()->where('uuid', $preview['uuid'])->value('file_path'));
        $this->items->confirm($this->counter, $session['id'], $preview['uuid']);
        $line = InventoryChemicalItem::query()->where('item_name', 'Có kiểm đếm')->firstOrFail();
        $this->assertSame(4.0, (float) $line->full_package_quantity);
        $this->assertSame('pending', $line->status);
        $this->assertNull($line->counted_by_user_id);
        $this->assertNull($line->book_quantity);
    }

    public function test_book_import_updates_only_one_matching_line_and_keeps_zero(): void
    {
        $session = $this->openSession();
        $other = $this->openSession();
        $keep = $this->chemical($session['id'], 'Giữ sổ', 'KEEP', 'B1');
        $zero = $this->chemical($session['id'], 'Về không', 'ZERO', 'B2');
        $first = $this->chemical($session['id'], 'Trùng một', 'AMBIG', 'A1');
        $second = $this->chemical($session['id'], 'Trùng hai', 'AMBIG', 'A2');
        $foreign = $this->chemical($other['id'], 'Phiên khác', 'OTHER', 'O1');
        $versioned = $this->chemical($session['id'], 'Đổi phiên bản', 'VER', 'V1');
        $equipment = $this->lines->create($this->clerk, $session['id'], 'equipment', [
            'item_name' => 'Máy',
            'serial_no' => 'S1',
            'actual_quantity' => '3',
        ], null);
        $this->bookLines->update($this->clerk, 'chemical', $keep['id'], ['book_quantity' => '5', 'version' => 1], null);
        InventoryChemicalItem::query()->whereKey($zero['id'])->update([
            'full_package_quantity' => 8,
            'counted_by_user_id' => 910012,
            'status' => 'pending',
        ]);
        $file = $this->bookFile([
            [$keep['id'], 'chemical', 'KEEP', 'Giữ sổ', 'B1', $this->unitName, null, 2],
            [$zero['id'], 'chemical', 'ZERO', 'Về không', 'B2', '', 0, 1],
            [$zero['id'], 'chemical', 'ZERO', 'Về không', 'B2', '', 4, 1],
            [null, 'chemical', 'AMBIG', '', '', '', 3, null],
            [$foreign['id'], 'chemical', 'OTHER', 'Phiên khác', 'O1', '', 6, 1],
            [$versioned['id'], 'chemical', 'VER', 'Đổi phiên bản', 'V1', '', 9, 1],
            [$equipment['id'], 'equipment', '', 'Máy', 'S1', '', 2, 1],
            [null, 'chemical', 'MISSING', 'Không có', '', '', 1, null],
        ]);
        $preview = $this->bookImport->preview($this->clerk, $session['id'], $file);
        $batch = ImportBatch::query()->where('uuid', $preview['uuid'])->firstOrFail();
        $this->remember($batch->file_path);
        $this->assertSame('inventory_book_quantities', $preview['import_type']);
        $this->assertGreaterThan(0, $preview['error_rows']);
        $this->bookLines->update($this->clerk, 'chemical', $versioned['id'], ['book_quantity' => '4', 'version' => 1], null);
        $this->bookImport->confirm($this->clerk, $session['id'], $preview['uuid']);
        $this->bookImport->runConfirm((int) $batch->id);
        $this->bookImport->confirm($this->clerk, $session['id'], $preview['uuid']);

        $this->assertSame(5.0, (float) InventoryChemicalItem::query()->find($keep['id'])->book_quantity);
        $this->assertSame(0.0, (float) InventoryChemicalItem::query()->find($zero['id'])->book_quantity);
        $this->assertSame(2, (int) InventoryChemicalItem::query()->find($zero['id'])->version);
        $this->assertSame(8.0, (float) InventoryChemicalItem::query()->find($zero['id'])->full_package_quantity);
        $this->assertSame(910012, (int) InventoryChemicalItem::query()->find($zero['id'])->counted_by_user_id);
        $this->assertSame('pending', InventoryChemicalItem::query()->find($zero['id'])->status);
        $this->assertNull(InventoryChemicalItem::query()->find($first['id'])->book_quantity);
        $this->assertNull(InventoryChemicalItem::query()->find($second['id'])->book_quantity);
        $this->assertNull(InventoryChemicalItem::query()->find($foreign['id'])->book_quantity);
        $this->assertSame(4.0, (float) InventoryChemicalItem::query()->find($versioned['id'])->book_quantity);
        $machine = InventoryEquipmentItem::query()->findOrFail($equipment['id']);
        $this->assertSame(2.0, (float) $machine->book_quantity);
        $this->assertSame(3.0, (float) $machine->actual_quantity);
        $this->assertSame('pending', $machine->status);
        $this->assertNull($machine->counted_by_user_id);
        $this->assertSame(5, InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->count());
        $ambiguous = ImportBatchError::query()->where('import_batch_id', $batch->id)->where('error_code', 'bravo_item_code')->pluck('message')->implode(' ');
        $this->assertStringContainsString('Bravo', $ambiguous);
    }

    public function test_book_batches_and_original_files_stay_hidden_without_book_permission(): void
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012, 910013], null);
        $line = $this->chemical($session['id'], 'Sổ', 'BOOK', 'B1');
        $bookFile = $this->bookFile([[$line['id'], 'chemical', 'BOOK', 'Sổ', 'B1', '', 77.5, 1]]);
        $bookPreview = $this->bookImport->preview($this->clerk, $session['id'], $bookFile);
        $bookBatch = ImportBatch::query()->where('uuid', $bookPreview['uuid'])->firstOrFail();
        $this->remember($bookBatch->file_path);
        $itemFile = $this->itemFile('Hàng thường');
        $itemPreview = $this->items->preview($this->clerk, $session['id'], $itemFile, false);
        $itemBatch = ImportBatch::query()->where('uuid', $itemPreview['uuid'])->firstOrFail();
        $this->remember($itemBatch->file_path);

        $this->expectHttp(403, fn () => $this->readableBook($this->counter, $bookPreview['uuid']));
        $this->expectHttp(403, fn () => $this->batches->download($this->counter, $itemBatch));
        $this->expectHttp(403, fn () => $this->batches->download($this->outsider, $itemBatch));
        $this->expectHttp(403, fn () => $this->readableBook($this->outsider, $itemPreview['uuid']));
        $status = $this->batches->summary($itemBatch, true, false);
        $this->assertArrayNotHasKey('file_path', $status);
        $this->assertStringNotContainsString('inventory-imports', (string) json_encode($status));
        $download = $this->batches->download($this->clerk, $itemBatch);
        ob_start();
        $download->sendContent();
        $this->assertNotSame('', ob_get_clean());
    }

    public function test_export_hides_book_numbers_unless_both_book_permissions_are_present(): void
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012, 910013], null);
        $chemical = $this->lines->create($this->clerk, $session['id'], 'chemical', [
            'item_name' => '=1+1',
            'bravo_item_code' => '000123',
            'full_package_quantity' => '2',
            'partial_package_quantity' => '1',
            'net_weight_per_unit' => '10',
            'partial_net_weight' => '4',
        ], null);
        InventoryChemicalItem::query()->whereKey($chemical['id'])->update([
            'book_quantity' => 98765.125,
            'counted_by_user_id' => 910011,
        ]);
        $equipment = $this->lines->create($this->clerk, $session['id'], 'equipment', ['item_name' => 'Máy'], null);
        InventoryEquipmentItem::query()->whereKey($equipment['id'])->update(['book_quantity' => 98765.125]);
        $this->sessions->start($this->clerk, $session['id'], null);
        $photo = $this->photos->store($this->counterMember(), 'chemical', $chemical['id'], $this->png('anh.png'));
        $this->remember(InventoryAttachment::query()->findOrFail($photo['id'])->file_path);

        $hidden = $this->load($this->exportBytes($this->outsider, $session['id'], null));
        $this->assertStringNotContainsString('98765', $this->xml($hidden));
        $this->assertNull($hidden->getSheetByName('Nhóm Hóa chất')->getCell('Q6')->getValue());
        $this->assertNull($hidden->getSheetByName('Nhóm thiết bị')->getCell('L6')->getValue());
        $hidden->disconnectWorksheets();

        $visible = $this->load($this->exportBytes($this->clerk, $session['id'], null));
        $chemicalSheet = $visible->getSheetByName('Nhóm Hóa chất');
        $equipmentSheet = $visible->getSheetByName('Nhóm thiết bị');
        $this->assertEqualsWithDelta(98765.125, (float) $chemicalSheet->getCell('Q6')->getValue(), 0.0001);
        $this->assertEqualsWithDelta(98765.125, (float) $equipmentSheet->getCell('L6')->getValue(), 0.0001);
        $this->assertSame(30, $this->headers($chemicalSheet, 'AD'));
        $this->assertSame(26, $this->headers($equipmentSheet, 'Z'));
        $this->assertStringNotContainsString('chênh lệch', mb_strtolower($chemicalSheet->getCell('A4')->getValue().$chemicalSheet->getCell('AE5')->getValue()));
        $this->assertSame(DataType::TYPE_STRING, $chemicalSheet->getCell('C6')->getDataType());
        $this->assertSame('=1+1', $chemicalSheet->getCell('C6')->getValue());
        $this->assertFalse($chemicalSheet->getCell('C6')->isFormula());
        $this->assertStringContainsString('L6', (string) $chemicalSheet->getCell('O6')->getValue());
        $this->assertStringContainsString('H6', (string) $chemicalSheet->getCell('P6')->getValue());
        $this->assertStringContainsString('G6', (string) $chemicalSheet->getCell('R6')->getValue());
        $this->assertStringContainsString('IF', strtoupper((string) $chemicalSheet->getCell('S6')->getValue()));
        $this->assertStringContainsString('ROW()', strtoupper((string) $chemicalSheet->getCell('A6')->getValue()));
        $this->assertSame('clerk', $chemicalSheet->getCell('AC6')->getValue());
        $link = (string) $chemicalSheet->getCell('W6')->getValue();
        $this->assertSame('Xem ảnh (1)', $link);
        $this->assertSame('http://frontend.test/pmsx/inventory/sessions/'.$session['id'].'/images/chemical/'.$chemical['id'], $chemicalSheet->getCell('W6')->getHyperlink()->getUrl());
        $this->assertFalse($chemicalSheet->getCell('W6')->isFormula());
        $this->assertSame('', (string) $equipmentSheet->getCell('S6')->getValue());
        $this->assertSame('', $equipmentSheet->getCell('S6')->getHyperlink()->getUrl());
        $this->assertStringNotContainsString('/api/inventory/', $this->xml($visible));
        $this->assertStringNotContainsString('inventory/attachments', $this->xml($visible));
        $this->assertStringNotContainsString('token=', $this->xml($visible));
        $formula = (string) $chemicalSheet->getDataValidation('U6')->getFormula1();
        $this->assertStringContainsString('_lists', $formula);
        $this->assertStringNotContainsString(',', $formula);
        $lists = $visible->getSheetByName('_lists');
        $this->assertSame('veryHidden', $lists->getSheetState());
        $labels = [];
        foreach ($lists->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $labels[] = (string) $cell->getValue();
            }
        }
        $this->assertTrue(collect($labels)->contains(fn (string $label) => str_contains($label, ',')));
        $this->assertFalse(collect($labels)->contains(fn (string $label) => str_contains($label, '98765')));
        $visible->disconnectWorksheets();

        $partial = $this->load($this->exportBytes($this->clerk, $session['id'], 'chemicals'));
        $this->assertSame('=1+1', $partial->getSheetByName('Nhóm Hóa chất')->getCell('C6')->getValue());
        $this->assertNull($partial->getSheetByName('Nhóm thiết bị')->getCell('D6')->getValue());
        $partial->disconnectWorksheets();
    }

    public function test_attachments_reject_fake_files_and_other_sessions(): void
    {
        $session = $this->openSession();
        $other = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $this->sessions->syncMembers($this->clerk, $other['id'], [910011, 910013], null);
        $line = $this->lines->create($this->clerk, $session['id'], 'chemical', ['item_name' => 'Có ảnh'], null);
        $this->sessions->start($this->clerk, $session['id'], null);
        $this->expectHttp(422, fn () => $this->photos->store($this->counter, 'chemical', $line['id'], $this->uploaded('not an image', 'photo.png', 'image/png')));
        $stored = $this->photos->store($this->counter, 'chemical', $line['id'], $this->png('../../etc/passwd.png'));
        config(['inventory.attachments.max_width' => 0]);
        $this->expectHttp(422, fn () => $this->photos->store($this->counter, 'chemical', $line['id'], $this->png('rong.png')));
        config(['inventory.attachments.max_width' => 8000, 'inventory.attachments.max_files' => 1]);
        $attachment = InventoryAttachment::query()->findOrFail($stored['id']);
        $this->remember($attachment->file_path);
        $this->assertMatchesRegularExpression('#^inventory/attachments/[0-9a-f-]+\.png$#', $attachment->file_path);
        $this->assertStringNotContainsString('..', $attachment->file_path);
        $this->assertSame('passwd.png', $attachment->original_name);
        $this->assertStringNotContainsString('/', $attachment->original_name);
        $this->assertStringNotContainsString('..', $attachment->original_name);
        $this->assertArrayNotHasKey('file_path', $stored);
        $shown = $this->lines->show($this->counter, 'chemical', $line['id']);
        $this->assertArrayNotHasKey('file_path', $shown['attachments'][0]);
        $this->assertStringNotContainsString('inventory/attachments/', (string) json_encode($shown['attachments']));
        $this->expectHttp(422, fn () => $this->photos->store($this->counter, 'chemical', $line['id'], $this->png('thu-hai.png')));
        InventoryChemicalItem::query()->whereKey($line['id'])->update(['status' => 'approved']);
        $this->expectHttp(422, fn () => $this->photos->store($this->counter, 'chemical', $line['id'], $this->png('khoa.png')));
        InventoryChemicalItem::query()->whereKey($line['id'])->update(['status' => 'pending']);
        InventorySession::query()->whereKey($session['id'])->update(['status' => 'completed']);
        $this->expectHttp(423, fn () => $this->photos->store($this->counter, 'chemical', $line['id'], $this->png('dot-khoa.png')));
        InventorySession::query()->whereKey($session['id'])->update(['status' => 'in_progress']);
        $this->expectHttp(404, fn () => $this->photos->download($this->outsider, $stored['id']));
        $stranger = $this->person(910014, 'stranger');
        $this->expectHttp(403, fn () => $this->photos->download($stranger, $stored['id']));
        $this->expectHttp(403, fn () => $this->photos->download($stranger, 999999991));
        $this->expectHttp(404, fn () => $this->photos->download($this->clerk, 999999991));
        $this->expectHttp(403, fn () => $this->photos->delete($this->clerk, $stored['id']));
        $orphan = 'inventory/attachments/'.Str::uuid().'.png';
        Storage::disk('local')->put($orphan, 'orphan');
        $this->assertSame(1, $this->photos->pruneOrphans());
        $this->assertFalse(Storage::disk('local')->exists($orphan));
        $this->assertTrue(Storage::disk('local')->exists($attachment->file_path));
        $this->photos->delete($this->counter, $stored['id']);
        $this->assertFalse(Storage::disk('local')->exists($attachment->file_path));
        $this->expectHttp(404, fn () => $this->photos->download($this->counter, $stored['id']));
    }

    public function test_phone_photos_with_mz_bytes_are_accepted_and_disguised_files_are_not(): void
    {
        $supervisor = $this->person(910016, 'supervisor');
        $this->grant($supervisor, ['VIEW', 'APPROVE', 'REJECT']);
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012, 910016], null);
        $line = $this->lines->create($this->clerk, $session['id'], 'equipment', ['item_name' => 'Máy chụp ảnh'], null);
        $this->sessions->start($this->clerk, $session['id'], null);

        // Ảnh JPEG hợp lệ có 2 byte "MZ" nằm giữa dữ liệu (rất phổ biến với ảnh chụp nhiều MB).
        $first = $this->photos->store($this->counter, 'equipment', $line['id'], $this->uploaded($this->jpegWith('..MZ..'), 'IMG_0001.JPG', 'image/jpeg'));
        $second = $this->photos->store($this->counter, 'equipment', $line['id'], $this->uploaded($this->jpegWith('khac'), 'IMG_0002.jpeg', 'image/jpeg'));
        foreach ([$first, $second] as $photo) {
            $this->remember(InventoryAttachment::query()->findOrFail($photo['id'])->file_path);
        }
        $this->assertCount(2, $this->lines->show($this->counter, 'equipment', $line['id'])['attachments']);

        // File thực thi hoặc SVG đội lốt ảnh vẫn bị chặn.
        $this->expectHttp(422, fn () => $this->photos->store($this->counter, 'equipment', $line['id'], $this->uploaded('MZ'.$this->jpegWith('x'), 'virus.jpg', 'image/jpeg')));
        $this->expectHttp(422, fn () => $this->photos->store($this->counter, 'equipment', $line['id'], $this->uploaded('<svg xmlns="http://www.w3.org/2000/svg"/>', 'logo.png', 'image/png')));

        // Người giám sát xem được ảnh khi xác nhận, không thêm hay xóa được ảnh.
        $response = $this->photos->download($supervisor, $first['id']);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertCount(2, $this->photos->gallery($supervisor, $session['id'], 'equipment', $line['id'])['attachments']);
        $this->expectHttp(403, fn () => $this->photos->store($supervisor, 'equipment', $line['id'], $this->png('giam-sat.png')));
        $this->expectHttp(403, fn () => $this->photos->delete($supervisor, $first['id']));

        // Người đếm xóa được ảnh khi dòng còn đang đếm.
        $this->photos->delete($this->counter, $second['id']);
        $this->assertCount(1, $this->lines->show($this->counter, 'equipment', $line['id'])['attachments']);
    }

    public function test_purchase_goods_price_import_contract_stays_intact(): void
    {
        $job = new ProcessPurchaseGoodsPriceImportJob(1);
        $this->assertSame('imports', $job->queue);
        $this->assertSame('imports', (new ProcessInventoryItemsImportJob(1))->queue);
        $this->assertSame('imports', (new ProcessInventoryBookQuantitiesImportJob(1))->queue);
        $source = (string) file_get_contents(base_path('app/Http/Controllers/Api/GoodsPurchaseValueStatementController.php'));
        $this->assertStringContainsString("'import_type' => 'purchase_goods_price'", $source);
        $goods = (string) file_get_contents(base_path('app/Jobs/ProcessPurchaseGoodsPriceImportJob.php'));
        $this->assertStringContainsString("onQueue('imports')", $goods);
        $batch = ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => 910011,
            'import_type' => 'purchase_goods_price',
            'inventory_session_id' => null,
            'original_file_name' => 'goods.xlsx',
            'disk' => 'local',
            'file_path' => 'imports/purchase_goods_price/regression.xlsx',
            'status' => 'queued',
            'options' => ['source' => 'api'],
        ]);
        $this->assertNull($batch->fresh()->inventory_session_id);
        $this->assertSame('purchase_goods_price', $batch->import_type);
    }

    public function test_transfer_routes_reject_a_request_without_a_token(): void
    {
        $this->getJson('/api/inventory/imports/'.Str::uuid())->assertUnauthorized();
        $this->getJson('/api/inventory/sessions/1/export')->assertUnauthorized();
        $this->getJson('/api/inventory/attachments/1/download')->assertUnauthorized();
        $this->getJson('/api/inventory/sessions/1/images/chemical/1')->assertUnauthorized();
        $this->getJson('/api/inventory/sessions/1/images/chemical/1/attachments/1')->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function chemical(int $sessionId, string $name, string $bravo, string $batch): array
    {
        return $this->lines->create($this->clerk, $sessionId, 'chemical', [
            'item_name' => $name,
            'bravo_item_code' => $bravo,
            'batch_no' => $batch,
        ], null);
    }

    /**
     * @return array<string, mixed>
     */
    private function openSession(): array
    {
        return $this->sessions->create($this->clerk, [
            'name' => 'Đợt nhập',
            'warehouse_id' => $this->warehouseId,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ], null);
    }

    private function itemFile(string $name): UploadedFile
    {
        return $this->workbook(function (Spreadsheet $book) use ($name): void {
            $sheet = $book->getActiveSheet()->setTitle('Nhóm Hóa chất');
            $book->createSheet()->setTitle('Nhóm thiết bị');
            $sheet->setCellValue('C6', $name);
            $sheet->setCellValue('J6', $this->warehouseName);
        });
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     */
    private function bookFile(array $rows): UploadedFile
    {
        return $this->workbook(function (Spreadsheet $book) use ($rows): void {
            $sheet = $book->getActiveSheet();
            $sheet->fromArray(['inventory_item_id', 'item_type', 'bravo', 'item_name', 'batch_or_serial', 'unit', 'book_quantity', 'version']);
            foreach ($rows as $index => $row) {
                foreach ($row as $column => $value) {
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $sheet->setCellValue([$column + 1, $index + 2], $value);
                }
            }
        });
    }

    public function test_blank_gap_and_oversized_sheet_are_not_silent(): void
    {
        $session = $this->openSession();
        $gap = $this->workbook(function (Spreadsheet $book): void {
            $sheet = $book->getActiveSheet()->setTitle('Nhóm Hóa chất');
            $book->createSheet()->setTitle('Nhóm thiết bị');
            $sheet->setCellValue('C6', 'Dòng đầu');
            $sheet->setCellValue('J6', $this->warehouseName);
            $sheet->getCell('A50')->setValueExplicit('=ROW()', DataType::TYPE_FORMULA);
            $sheet->setCellValue('C107', 'Sau 100 dòng trống');
            $sheet->setCellValue('J107', $this->warehouseName);
        });
        $preview = $this->items->preview($this->clerk, $session['id'], $gap, false);
        $batch = ImportBatch::query()->where('uuid', $preview['uuid'])->firstOrFail();
        $this->remember($batch->file_path);
        $this->assertSame(2, $preview['valid_rows']);
        $this->assertEqualsCanonicalizing([6, 107], ImportBatchRow::query()->where('import_batch_id', $batch->id)->pluck('row_number')->all());

        $huge = $this->workbook(function (Spreadsheet $book): void {
            $sheet = $book->getActiveSheet()->setTitle('Nhóm Hóa chất');
            $book->createSheet()->setTitle('Nhóm thiết bị');
            $sheet->setCellValue('C10006', 'Quá trần');
        });
        $failed = $this->items->preview($this->clerk, $session['id'], $huge, false);
        $failedBatch = ImportBatch::query()->where('uuid', $failed['uuid'])->firstOrFail();
        $this->remember($failedBatch->file_path);
        $this->assertSame('failed', $failedBatch->status);
        $this->assertSame(__('api.inventory.import_sheet_too_large'), $failedBatch->error_message);
    }

    public function test_redelivered_import_resumes_without_duplicating_lines(): void
    {
        $session = $this->openSession();
        $file = $this->workbook(function (Spreadsheet $book): void {
            $sheet = $book->getActiveSheet()->setTitle('Nhóm Hóa chất');
            $book->createSheet()->setTitle('Nhóm thiết bị');
            $sheet->setCellValue('C6', 'Hàng nhập lại');
            $sheet->setCellValue('J6', $this->warehouseName);
        });
        $preview = $this->items->preview($this->clerk, $session['id'], $file, false);
        $batch = ImportBatch::query()->where('uuid', $preview['uuid'])->firstOrFail();
        $this->remember($batch->file_path);
        $reader = $this->person(910014, 'reader');
        $this->grant($reader, ['VIEW', 'VIEW_IMPORT_ERRORS']);
        $this->expectHttp(404, fn () => $this->readableBook($reader, $preview['uuid']));
        $this->expectHttp(404, fn () => $this->readableBook($this->clerk, (string) Str::uuid()));
        ImportBatchRow::query()->where('import_batch_id', $batch->id)->delete();
        $options = is_array($batch->options) ? $batch->options : [];
        $options['lease_token'] = (string) Str::uuid();
        $options['lease_until'] = now()->addMinutes(3)->toIso8601String();
        $batch->options = $options;
        $batch->status = 'processing';
        $batch->save();
        $this->assertSame('busy', $this->items->runPreview((int) $batch->id));
        $this->assertSame(0, ImportBatchRow::query()->where('import_batch_id', $batch->id)->count());
        $approved = $this->lines->create($this->clerk, $session['id'], 'chemical', ['item_name' => 'Đã duyệt'], null);
        InventoryChemicalItem::query()->whereKey($approved['id'])->update(['status' => 'approved']);
        InventorySession::query()->whereKey($session['id'])->update(['status' => 'pending_review']);
        $this->grants[(int) $this->clerk->id][] = 'INVENTORY_SESSION|COMPLETE';
        try {
            $this->sessions->complete($this->clerk, $session['id'], null);
            $this->fail('Expected a running import to block completion');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertSame(__('api.inventory.import_in_progress'), $exception->getMessage());
        }
        InventoryChemicalItem::query()->whereKey($approved['id'])->delete();
        InventorySession::query()->whereKey($session['id'])->update(['status' => 'draft']);
        $options['lease_until'] = now()->subMinute()->toIso8601String();
        $batch->options = $options;
        $batch->save();
        $this->items->runPreview((int) $batch->id);
        $this->assertSame(1, ImportBatchRow::query()->where('import_batch_id', $batch->id)->count());
        $this->assertSame('preview_ready', $batch->fresh()->status);

        $batch->status = 'confirming';
        $batch->save();
        $this->items->runConfirm((int) $batch->id);
        $this->items->runConfirm((int) $batch->id);
        $this->assertSame(1, InventoryChemicalItem::query()->where('inventory_session_id', $session['id'])->count());
    }

    public function test_queue_give_up_does_not_leave_a_stale_batch_open(): void
    {
        $session = $this->openSession();
        $batch = ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => 910011,
            'import_type' => 'inventory_items',
            'inventory_session_id' => $session['id'],
            'original_file_name' => 'stale.xlsx',
            'disk' => 'local',
            'file_path' => 'imports/stale.xlsx',
            'status' => 'processing',
            'options' => [
                'lease_token' => 'alive',
                'lease_until' => now()->addMinutes(3)->toIso8601String(),
            ],
        ]);
        $this->batches->releaseExpiredLease((int) $batch->id);
        $this->assertSame('processing', $batch->fresh()->status);

        $batch->options = [
            'lease_token' => 'gone',
            'lease_until' => now()->subMinute()->toIso8601String(),
        ];
        $batch->save();
        $this->batches->releaseExpiredLease((int) $batch->id);
        $failed = $batch->fresh();
        $this->assertSame('failed', $failed->status);
        $this->assertSame(__('api.inventory.import_worker_stopped'), $failed->error_message);
        $this->assertArrayNotHasKey('lease_token', (array) $failed->options);

        $batch->status = 'confirming';
        $batch->options = [
            'lease_token' => 'gone',
            'lease_until' => now()->subMinute()->toIso8601String(),
        ];
        $batch->finished_at = null;
        $batch->save();
        $this->batches->releaseExpiredLease((int) $batch->id);
        $this->assertSame('preview_ready', $batch->fresh()->status);

        $batch = $batch->fresh();
        $batch->status = 'confirming';
        $batch->options = [
            'lease_token' => 'gone',
            'lease_until' => now()->subMinute()->toIso8601String(),
        ];
        $batch->save();
        ImportBatchRow::query()->create([
            'import_batch_id' => $batch->id,
            'row_number' => 6,
            'status' => 'imported',
            'raw_data' => [],
        ]);
        ImportBatchRow::query()->create([
            'import_batch_id' => $batch->id,
            'row_number' => 7,
            'status' => 'valid',
            'raw_data' => [],
        ]);
        $this->batches->releaseExpiredLease((int) $batch->id);
        $this->assertSame('preview_ready', $batch->fresh()->status);

        $batch = $batch->fresh();
        ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('status', 'valid')->delete();
        $batch->status = 'confirming';
        $batch->options = [
            'lease_token' => 'gone',
            'lease_until' => now()->subMinute()->toIso8601String(),
        ];
        $batch->save();
        $this->batches->releaseExpiredLease((int) $batch->id);
        $closed = $batch->fresh();
        $this->assertSame('completed', $closed->status);
        $this->assertNotNull($closed->finished_at);
    }

    public function test_gallery_and_workbook_link_one_frontend_page_per_line(): void
    {
        $session = $this->openSession();
        $other = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $this->sessions->syncMembers($this->clerk, $other['id'], [910011], null);
        $chemical = $this->lines->create($this->clerk, $session['id'], 'chemical', [
            'item_name' => 'Axit',
            'bravo_item_code' => 'HC-1',
            'batch_no' => 'LOT-9',
        ], null);
        $equipment = $this->lines->create($this->clerk, $session['id'], 'equipment', [
            'item_name' => 'Máy',
            'bravo_item_code' => 'TB-1',
            'model_no' => 'M1',
            'serial_no' => 'SN1',
        ], null);
        InventoryChemicalItem::query()->whereKey($chemical['id'])->update(['book_quantity' => 98765.125]);
        $this->sessions->start($this->clerk, $session['id'], null);
        $first = $this->photos->store($this->counterMember(), 'chemical', $chemical['id'], $this->png('mot.png'));
        $second = $this->photos->store($this->counterMember(), 'chemical', $chemical['id'], $this->png('hai.png'));
        $machine = $this->photos->store($this->counterMember(), 'equipment', $equipment['id'], $this->png('may.png'));
        $this->remember(InventoryAttachment::query()->findOrFail($first['id'])->file_path);
        $this->remember(InventoryAttachment::query()->findOrFail($second['id'])->file_path);
        $this->remember(InventoryAttachment::query()->findOrFail($machine['id'])->file_path);

        $book = $this->load($this->exportBytes($this->clerk, $session['id'], null));
        $chemicalCell = $book->getSheetByName('Nhóm Hóa chất')->getCell('W6');
        $this->assertSame('Xem ảnh (2)', $chemicalCell->getValue());
        $this->assertSame(
            'http://frontend.test/pmsx/inventory/sessions/'.$session['id'].'/images/chemical/'.$chemical['id'],
            $chemicalCell->getHyperlink()->getUrl()
        );
        $this->assertStringNotContainsString('/attachments/', $chemicalCell->getHyperlink()->getUrl());
        $this->assertStringEndsNotWith('/'.$first['id'], $chemicalCell->getHyperlink()->getUrl());
        $this->assertFalse($chemicalCell->isFormula());
        $book->disconnectWorksheets();

        config(['inventory.frontend_url' => '']);
        $this->expectHttp(500, fn () => $this->exportBytes($this->clerk, $session['id'], null));
        config(['inventory.frontend_url' => 'http://frontend.test']);

        $gallery = $this->photos->gallery($this->clerk, $session['id'], 'chemical', $chemical['id']);
        $encoded = (string) json_encode($gallery);
        $this->assertSame('LOT-9', $gallery['batch_no']);
        $this->assertCount(2, $gallery['attachments']);
        $this->assertSame('counter', $gallery['attachments'][0]['uploaded_by']);
        $this->assertArrayNotHasKey('book_quantity', $gallery);
        $this->assertStringNotContainsString('98765', $encoded);
        $this->assertStringNotContainsString('inventory/attachments', $encoded);
        $this->assertStringNotContainsString('token', $encoded);
        $equipmentGallery = $this->photos->gallery($this->clerk, $session['id'], 'equipment', $equipment['id']);
        $this->assertSame('SN1', $equipmentGallery['serial_no']);
        $this->assertSame('M1', $equipmentGallery['model_no']);
        $this->assertCount(1, $equipmentGallery['attachments']);
        $this->expectHttp(404, fn () => $this->photos->gallery($this->outsider, $session['id'], 'chemical', $chemical['id']));
        $stranger = $this->person(910014, 'stranger');
        $this->expectHttp(403, fn () => $this->photos->gallery($stranger, $session['id'], 'chemical', $chemical['id']));
        $this->expectHttp(404, fn () => $this->photos->gallery($this->clerk, $other['id'], 'chemical', $chemical['id']));
        $this->expectHttp(404, fn () => $this->photos->gallery($this->clerk, $session['id'], 'tool', $chemical['id']));
        $this->expectHttp(404, fn () => $this->photos->fileForItem($this->clerk, $session['id'], 'equipment', $equipment['id'], $first['id']));
        $file = $this->photos->fileForItem($this->clerk, $session['id'], 'chemical', $chemical['id'], $first['id']);
        $cache = (string) $file->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
        InventorySession::query()->whereKey($session['id'])->update(['status' => 'completed']);
        $this->assertCount(2, $this->photos->gallery($this->clerk, $session['id'], 'chemical', $chemical['id'])['attachments']);
        $this->expectHttp(423, fn () => $this->photos->delete($this->counter, $first['id']));
    }

    public function test_export_keeps_each_isolation_label_on_its_sheet_and_loads_links_once(): void
    {
        $session = $this->openSession();
        $this->sessions->syncMembers($this->clerk, $session['id'], [910011, 910012], null);
        $chemical = $this->lines->create($this->clerk, $session['id'], 'chemical', ['item_name' => 'Hóa chất'], null);
        $equipment = $this->lines->create($this->clerk, $session['id'], 'equipment', ['item_name' => 'Thiết bị'], null);
        $chemicalAction = InventoryLookupValue::query()->where('code', 'cach_ly_cho_danh_gia')->value('id');
        $equipmentAction = InventoryLookupValue::query()->where('code', 'cach_ly_cho_danh_gia_khong_phay')->value('id');
        $this->expectValidation('proposed_action_id', fn () => $this->lines->update($this->clerk, 'chemical', $chemical['id'], [
            'version' => 1,
            'item_name' => 'Hóa chất',
            'proposed_action_id' => $equipmentAction,
        ], null));
        $this->expectValidation('proposed_action_id', fn () => $this->lines->update($this->clerk, 'equipment', $equipment['id'], [
            'version' => 1,
            'item_name' => 'Thiết bị',
            'proposed_action_id' => $chemicalAction,
        ], null));
        $this->sessions->start($this->clerk, $session['id'], null);
        $chemicalPhoto = $this->photos->store($this->counterMember(), 'chemical', $chemical['id'], $this->png('a.png'));
        $equipmentPhoto = $this->photos->store($this->counterMember(), 'equipment', $equipment['id'], $this->png('b.png'));
        $this->remember(InventoryAttachment::query()->findOrFail($chemicalPhoto['id'])->file_path);
        $this->remember(InventoryAttachment::query()->findOrFail($equipmentPhoto['id'])->file_path);

        $queries = 0;
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains(strtolower($query->sql), 'inventory_attachments')) {
                $queries++;
            }
        });
        $book = $this->load($this->exportBytes($this->clerk, $session['id'], null));
        $this->assertSame(1, $queries);
        $chemicalLink = $book->getSheetByName('Nhóm Hóa chất')->getCell('W6');
        $equipmentLink = $book->getSheetByName('Nhóm thiết bị')->getCell('S6');
        $this->assertSame('Xem ảnh (1)', $chemicalLink->getValue());
        $this->assertSame('Xem ảnh (1)', $equipmentLink->getValue());
        $this->assertStringContainsString('/images/chemical/'.$chemical['id'], $chemicalLink->getHyperlink()->getUrl());
        $this->assertStringContainsString('/images/equipment/'.$equipment['id'], $equipmentLink->getHyperlink()->getUrl());
        $this->assertNotSame($chemicalLink->getHyperlink()->getUrl(), $equipmentLink->getHyperlink()->getUrl());
        $this->assertNotSame('FF1D4ED8', $book->getSheetByName('Nhóm Hóa chất')->getStyle('C6')->getFont()->getColor()->getARGB());
        $chemicalList = $this->listLabels($book, (string) $book->getSheetByName('Nhóm Hóa chất')->getDataValidation('AA6')->getFormula1());
        $equipmentList = $this->listLabels($book, (string) $book->getSheetByName('Nhóm thiết bị')->getDataValidation('W6')->getFormula1());
        $this->assertContains('Cách ly, chờ đánh giá', $chemicalList);
        $this->assertNotContains('Cách ly chờ đánh giá', $chemicalList);
        $this->assertContains('Cách ly chờ đánh giá', $equipmentList);
        $this->assertNotContains('Cách ly, chờ đánh giá', $equipmentList);
        $book->disconnectWorksheets();
    }

    private function workbook(callable $build): UploadedFile
    {
        $book = new Spreadsheet;
        $build($book);
        $path = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $book->disconnectWorksheets();
        $this->files[] = $path;

        return new UploadedFile($path, 'kiem-ke.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * @return list<string>
     */
    private function listLabels(Spreadsheet $book, string $formula): array
    {
        preg_match('/\$([A-Z]+)\$1:\$[A-Z]+\$(\d+)/', $formula, $matched);
        $labels = [];
        for ($row = 1; $row <= (int) ($matched[2] ?? 0); $row++) {
            $value = (string) $book->getSheetByName('_lists')->getCell($matched[1].$row)->getValue();
            if ($value !== '') {
                $labels[] = $value;
            }
        }

        return $labels;
    }

    private function exportBytes(User $user, int $sessionId, ?string $only): string
    {
        $response = $this->exports->download($user, $sessionId, $only);
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    private function load(string $bytes): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'out').'.xlsx';
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return IOFactory::load($path);
    }

    private function xml(Spreadsheet $book): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xml').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $this->files[] = $path;
        $zip = new \ZipArchive;
        $zip->open($path);
        $blob = '';
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $blob .= $zip->getFromIndex($index);
        }
        $zip->close();

        return $blob;
    }

    private function headers(Worksheet $sheet, string $last): int
    {
        $count = 0;
        $column = 'A';
        while (true) {
            if (trim((string) $sheet->getCell($column.'5')->getValue()) !== '') {
                $count++;
            }
            if ($column === $last) {
                return $count;
            }
            $column++;
        }
    }

    /** JPEG thật (GD) có chèn đoạn comment chứa $marker ngay sau SOI. */
    private function jpegWith(string $marker): string
    {
        $image = imagecreatetruecolor(64, 48);
        imagefilledrectangle($image, 0, 0, 63, 47, (int) imagecolorallocate($image, 30, 120, 200));
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        $comment = "\xFF\xFE".pack('n', strlen($marker) + 2).$marker;

        return substr($bytes, 0, 2).$comment.substr($bytes, 2);
    }

    private function png(string $name): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return $this->uploaded($bytes, $name, 'image/png');
    }

    private function uploaded(string $bytes, string $name, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bin');
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function remember(?string $path): void
    {
        if ($path !== null) {
            $this->files[] = Storage::disk('local')->path($path);
        }
    }

    private function rememberedExtension(int $id): string
    {
        return (string) InventoryAttachment::query()->findOrFail($id)->file_name;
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

    private function counterMember(): User
    {
        return $this->counter;
    }

    private function readableBook(User $user, string $uuid): void
    {
        $this->batches->assertImport($user, 'FN_VIEW_IMPORT_ERRORS');
        $batch = $this->batches->findReadable($user, $uuid);
        if ($batch->import_type === InventoryImportBatchStore::TYPE_BOOK) {
            $this->batches->assertBookReader($user);
        }
    }

    /**
     * @param  list<string>  $functions
     */
    private function grant(User $user, array $functions): void
    {
        $this->grants[(int) $user->id] = array_map(
            static fn (string $function) => 'INVENTORY_SESSION|'.$function,
            $functions,
        );
    }

    private function person(int $id, string $username): User
    {
        $user = new User;
        $user->id = $id;
        $user->type = 'internal';
        $user->username = $username;

        return $user;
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
}
