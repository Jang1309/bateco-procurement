<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use App\Jobs\ProcessPurchaseGoodsPriceImportJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GoodsPurchaseValueStatementController extends Controller
{
    public function list(Request $request)
    {
        $startRow = $request->hasAny(['startRow', 'start_row'])
            ? (int) $request->input('startRow', $request->input('start_row', 0))
            : null;
        $endRow = $request->hasAny(['endRow', 'end_row'])
            ? (int) $request->input('endRow', $request->input('end_row', 50))
            : null;

        if ($startRow === null || $endRow === null) {
            $page = max(1, (int) $request->input('page', 1));
            $perPage = min(max((int) $request->input('per_page', 50), 1), 500);
            $startRow = ($page - 1) * $perPage;
            $limit = $perPage;
        } else {
            $startRow = max($startRow, 0);
            $endRow = max($endRow, $startRow + 50);
            $limit = min(max($endRow - $startRow, 1), 500);
        }

        $query = DB::connection('procurement')->table('goods_purchase_value_statements')
            ->join('import_batches', 'import_batches.id', '=', 'goods_purchase_value_statements.import_batch_id')
            ->select([
            'goods_purchase_value_statements.id',
            'goods_purchase_value_statements.import_batch_id',
            'goods_purchase_value_statements.import_batch_row_id',

            'import_batches.original_file_name as import_file_name',
            'goods_purchase_value_statements.source_id',
            'goods_purchase_value_statements.source_row_id',

            'goods_purchase_value_statements.doc_date',
            'goods_purchase_value_statements.doc_no',
            'goods_purchase_value_statements.doc_code',
            'goods_purchase_value_statements.doc_group',
            'goods_purchase_value_statements.business_code',
            'goods_purchase_value_statements.invoice_no',
            'goods_purchase_value_statements.attached_doc_no',
            'goods_purchase_value_statements.invoice_ref_no',
            'goods_purchase_value_statements.doc_serial_no',
            'goods_purchase_value_statements.description',
            'goods_purchase_value_statements.description_ref',

            'goods_purchase_value_statements.currency_code',
            'goods_purchase_value_statements.exchange_rate',

            'goods_purchase_value_statements.supplier_id',
            'goods_purchase_value_statements.supplier_code',
            'goods_purchase_value_statements.supplier_name',

            'goods_purchase_value_statements.item_id',
            'goods_purchase_value_statements.item_code',
            'goods_purchase_value_statements.item_name',
            'goods_purchase_value_statements.unit_name',

            'goods_purchase_value_statements.product_id',
            'goods_purchase_value_statements.product_code',
            'goods_purchase_value_statements.product_name',
            'goods_purchase_value_statements.product_file_no',

            'goods_purchase_value_statements.quantity',
            'goods_purchase_value_statements.unit_cost',
            'goods_purchase_value_statements.original_unit_cost',
            'goods_purchase_value_statements.unit_price',
            'goods_purchase_value_statements.original_unit_price',
            'goods_purchase_value_statements.total_cost',

            'goods_purchase_value_statements.amount',
            'goods_purchase_value_statements.amount2',
            'goods_purchase_value_statements.amount3',
            'goods_purchase_value_statements.amount4',
            'goods_purchase_value_statements.amount5',

            'goods_purchase_value_statements.expense_amount',
            'goods_purchase_value_statements.original_amount',
            'goods_purchase_value_statements.original_amount2',
            'goods_purchase_value_statements.original_amount3',
            'goods_purchase_value_statements.original_expense_amount',

            'goods_purchase_value_statements.trans_cost',
            'goods_purchase_value_statements.trans_amount',
            'goods_purchase_value_statements.total_amount',

            'goods_purchase_value_statements.note',
            'goods_purchase_value_statements.created_at',
            'goods_purchase_value_statements.updated_at',
        ]);

        $this->applyFilters($query, $request);
        $this->applySorting($query, $request);

        $skipTotal = $request->boolean('skip_total', false);
        $total = $skipTotal ? null : (clone $query)->count();

        $items = $query->offset($startRow)->limit($limit)->get();

        return response()->json([
            'success' => true,
            'message' => __('api.purchase_goods_price.list_ok'),
            'data' => [
                'items' => $items,
                'pagination' => [
                    'total' => $total,
                ],
            ],
        ]);
    }

    private function applySorting(Builder $query, Request $request): void
    {
        $allowedSortColumns = [
            'id',
            'import_file_name',

            'doc_date',
            'doc_no',
            'doc_code',
            'invoice_no',
            'attached_doc_no',
            'invoice_ref_no',

            'supplier_code',
            'supplier_name',

            'item_code',
            'item_name',

            'product_code',
            'product_name',
            'product_file_no',

            'quantity',
            'unit_cost',
            'original_unit_cost',
            'unit_price',
            'original_unit_price',
            'total_cost',

            'amount',
            'expense_amount',
            'trans_amount',
            'total_amount',

            'created_at',
            'updated_at',
        ];

        $sortModel = $request->input('sortModel', $request->input('sort_model', []));

        if (is_string($sortModel)) {
            $decoded = json_decode($sortModel, true);
            $sortModel = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($sortModel) || count($sortModel) === 0) {
            $sort = $request->input('sort');
            $order = strtolower((string) $request->input('order', 'asc'));

            if (is_string($sort) && in_array($sort, $allowedSortColumns, true)) {
                $order = in_array($order, ['asc', 'desc'], true) ? $order : 'asc';
                $query->orderBy($this->resolveSortColumn((string) $sort), $order);
                if ($sort !== 'doc_date') {
                    $query->orderByDesc('doc_date');
                }
                if ($sort !== 'id') {
                    $query->orderByDesc('id');
                }

                return;
            }

            $query->orderByDesc('doc_date')
                ->orderByDesc('id');

            return;
        }

        $sortedColumns = [];
        foreach ($sortModel as $sort) {
            if (! is_array($sort)) {
                continue;
            }

            $column = $sort['colId'] ?? $sort['field'] ?? null;
            $direction = strtolower((string) ($sort['sort'] ?? 'asc'));

            if (! in_array($column, $allowedSortColumns, true)) {
                continue;
            }

            if (! in_array($direction, ['asc', 'desc'], true)) {
                $direction = 'asc';
            }

            $query->orderBy($this->resolveSortColumn((string) $column), $direction);
            $sortedColumns[] = (string) $column;
        }

        if (! in_array('doc_date', $sortedColumns, true)) {
            $query->orderByDesc('goods_purchase_value_statements.doc_date');
        }
        if (! in_array('id', $sortedColumns, true)) {
            $query->orderByDesc('goods_purchase_value_statements.id');
        }
    }

    private function resolveSortColumn(string $column): string
    {
        return match ($column) {
            'import_file_name' => 'import_batches.original_file_name',
            'id' => 'goods_purchase_value_statements.id',
            default => 'goods_purchase_value_statements.' . $column,
        };
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        $filters = $request->input('filters', $request->input('filterModel', []));

        if (is_string($filters)) {
            $decoded = json_decode($filters, true);
            $filters = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($filters) || count($filters) === 0) {
            return;
        }

        $textColumns = [
            'import_file_name',
            'source_id',
            'source_row_id',

            'doc_no',
            'doc_code',
            'doc_group',
            'business_code',
            'invoice_no',
            'attached_doc_no',
            'invoice_ref_no',
            'doc_serial_no',
            'description',
            'description_ref',

            'currency_code',

            'supplier_id',
            'supplier_code',
            'supplier_name',

            'item_id',
            'item_code',
            'item_name',
            'unit_name',

            'product_id',
            'product_code',
            'product_name',
            'product_file_no',

            'note',
        ];

        $numberColumns = [
            'exchange_rate',

            'quantity',
            'unit_cost',
            'original_unit_cost',
            'unit_price',
            'original_unit_price',
            'total_cost',

            'amount',
            'amount2',
            'amount3',
            'amount4',
            'amount5',

            'expense_amount',
            'original_amount',
            'original_amount2',
            'original_amount3',
            'original_expense_amount',

            'trans_cost',
            'trans_amount',
            'total_amount',
        ];

        $dateColumns = [
            'doc_date',
            'created_at',
            'updated_at',
        ];

        foreach ($filters as $field => $filter) {
            if (! is_array($filter)) {
                continue;
            }

            if (in_array($field, $textColumns, true)) {
                $this->applyTextFilter($query, $field, $filter);
                continue;
            }

            if (in_array($field, $numberColumns, true)) {
                $this->applyNumberFilter($query, $field, $filter);
                continue;
            }

            if (in_array($field, $dateColumns, true)) {
                $this->applyDateFilter($query, $field, $filter);
                continue;
            }
        }
    }

    private function applyTextFilter(Builder $query, string $field, array $filter): void
    {
        $type = $filter['type'] ?? 'contains';
        $value = $filter['filter'] ?? null;

        if ($value === null || $value === '') {
            return;
        }

        $value = trim((string) $value);

        $dbField = $field === 'import_file_name'
            ? 'import_batches.original_file_name'
            : $field;

        match ($type) {
            'equals' => $query->where($dbField, $value),
            'notEqual' => $query->where($dbField, '<>', $value),
            'startsWith' => $query->where($dbField, 'like', $this->escapeLike($value) . '%'),
            'endsWith' => $query->where($dbField, 'like', '%' . $this->escapeLike($value)),
            'notContains' => $query->where($dbField, 'not like', '%' . $this->escapeLike($value) . '%'),
            default => $query->where($dbField, 'like', '%' . $this->escapeLike($value) . '%'),
        };
    }

    private function applyNumberFilter(Builder $query, string $field, array $filter): void
    {
        $type = $filter['type'] ?? 'equals';
        $value = $filter['filter'] ?? null;
        $valueTo = $filter['filterTo'] ?? null;

        if ($value === null || $value === '') {
            return;
        }

        $number = $this->toNumber($value);

        if ($number === null) {
            return;
        }

        match ($type) {
            'notEqual' => $query->where($field, '<>', $number),
            'lessThan' => $query->where($field, '<', $number),
            'lessThanOrEqual' => $query->where($field, '<=', $number),
            'greaterThan' => $query->where($field, '>', $number),
            'greaterThanOrEqual' => $query->where($field, '>=', $number),
            'inRange' => $this->applyNumberRangeFilter($query, $field, $number, $valueTo),
            default => $query->where($field, '=', $number),
        };
    }

    private function applyNumberRangeFilter(Builder $query, string $field, float|int $from, mixed $to): void
    {
        $to = $this->toNumber($to);

        if ($to === null) {
            $query->where($field, '>=', $from);
            return;
        }

        $query->whereBetween($field, [$from, $to]);
    }

    private function applyDateFilter(Builder $query, string $field, array $filter): void
    {
        $type = $filter['type'] ?? 'equals';
        $dateFrom = $filter['dateFrom'] ?? $filter['filter'] ?? null;
        $dateTo = $filter['dateTo'] ?? $filter['filterTo'] ?? null;

        if (! $dateFrom) {
            return;
        }

        $dateFrom = substr((string) $dateFrom, 0, 10);
        $dateTo = $dateTo ? substr((string) $dateTo, 0, 10) : null;

        match ($type) {
            'notEqual' => $query->whereDate($field, '<>', $dateFrom),
            'lessThan' => $query->whereDate($field, '<', $dateFrom),
            'greaterThan' => $query->whereDate($field, '>', $dateFrom),
            'inRange' => $dateTo
                ? $query->whereBetween($field, [$dateFrom, $dateTo])
                : $query->whereDate($field, '>=', $dateFrom),
            default => $query->whereDate($field, '=', $dateFrom),
        };
    }

    private function toNumber(mixed $value): float|int|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return $value + 0;
        }

        $value = trim((string) $value);
        $value = str_replace(' ', '', $value);
        $value = str_replace(',', '', $value);

        return is_numeric($value) ? $value + 0 : null;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $value
        );
    }

    public function store(Request $request)
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'max:2097152',
                'mimes:xls,xlsx',
            ],
            'chunk_size' => [
                'nullable',
                'integer',
                'min:100',
                'max:5000',
            ],
        ], [
            'file.required' => __('validation.fields.purchase_goods_price.file_required'),
            'file.file' => __('validation.fields.purchase_goods_price.file_invalid'),
            'file.max' => __('validation.fields.purchase_goods_price.file_max'),
            'file.mimes' => __('validation.fields.purchase_goods_price.file_mimes'),
        ]);

        $user = $request->user();
        $file = $request->file('file');

        $disk = 'local';
        $folder = 'imports/purchase_goods_price';

        $extension = strtolower($file->getClientOriginalExtension());

        $storedFileName = now()->format('Ymd_His') . '_' . Str::random(16) . '.' . $extension;

        $filePath = $file->storeAs($folder, $storedFileName, $disk);

        $batchId = DB::connection('procurement')->table('import_batches')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'import_type' => 'purchase_goods_price',
            'original_file_name' => $file->getClientOriginalName(),
            'disk' => $disk,
            'file_path' => $filePath,
            'file_size' => $file->getSize(),
            'file_hash' => null,
            'detected_format' => null,
            'status' => 'queued',
            'chunk_size' => (int) ($request->input('chunk_size') ?: 1000),
            'options' => json_encode(['source' => 'api'], JSON_UNESCAPED_UNICODE),
            'queued_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $batch = DB::connection('procurement')->table('import_batches')->where('id', $batchId)->first();
        if (! $batch) {
            abort(500, 'Failed to create import batch.');
        }

        ProcessPurchaseGoodsPriceImportJob::dispatch((int) $batchId);

        return response()->json([
            'message' => __('api.purchase_goods_price.import_queued'),
            'data' => [
                'uuid' => (string) $batch->uuid,
                'status' => (string) $batch->status,
                'original_file_name' => (string) $batch->original_file_name,
                'progress_percent' => 0,
            ],
        ], 202);
    }

    public function show(Request $request, string $uuid)
    {
        $batch = DB::connection('procurement')->table('import_batches')
            ->where('uuid', $uuid)
            ->where('user_id', $request->user()->id)
            ->first();
        if (! $batch) {
            abort(404);
        }

        return response()->json([
            'data' => [
                'uuid' => (string) $batch->uuid,
                'import_type' => (string) $batch->import_type,
                'original_file_name' => (string) $batch->original_file_name,
                'status' => (string) $batch->status,
                'total_rows' => (int) $batch->total_rows,
                'processed_rows' => (int) $batch->processed_rows,
                'success_rows' => (int) $batch->success_rows,
                'failed_rows' => (int) $batch->failed_rows,
                'skipped_rows' => (int) $batch->skipped_rows,
                'progress_percent' => ((int) ($batch->total_rows ?? 0)) > 0
                    ? round(((int) $batch->processed_rows / (int) $batch->total_rows) * 100, 2)
                    : 0,
                'error_message' => $batch->error_message,
                'queued_at' => $batch->queued_at ? (string) $batch->queued_at : null,
                'started_at' => $batch->started_at ? (string) $batch->started_at : null,
                'finished_at' => $batch->finished_at ? (string) $batch->finished_at : null,
                'created_at' => $batch->created_at ? (string) $batch->created_at : null,
            ],
        ]);
    }

    public function errors(Request $request, string $uuid)
    {
        $batch = DB::connection('procurement')->table('import_batches')
            ->where('uuid', $uuid)
            ->where('user_id', $request->user()->id)
            ->first();
        if (! $batch) {
            abort(404);
        }

        $perPage = (int) $request->input('per_page', 50);
        $perPage = min(max($perPage, 1), 500);
        $page = max(1, (int) $request->input('page', 1));

        $base = DB::connection('procurement')->table('import_batch_errors')
            ->where('import_batch_id', (int) $batch->id);
        $total = (clone $base)->count();

        $items = $base
            ->orderBy('row_number')
            ->orderBy('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return response()->json([
            'data' => $items,
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => (int) $total,
            'last_page' => (int) ceil(((int) $total) / $perPage),
        ]);
    }

    public function downloadOriginalFile(Request $request, string $uuid)
    {
        $batch = DB::connection('procurement')->table('import_batches')
            ->where('uuid', $uuid)
            ->where('user_id', $request->user()->id)
            ->first();
        if (! $batch) {
            abort(404);
        }

        if (! Storage::disk((string) $batch->disk)->exists((string) $batch->file_path)) {
            abort(404, __('api.purchase_goods_price.original_file_not_found'));
        }

        return Storage::disk((string) $batch->disk)->download(
            (string) $batch->file_path,
            (string) $batch->original_file_name
        );
    }
}
