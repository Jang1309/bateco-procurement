<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsPurchaseValueStatement extends Model
{
    protected $connection = 'procurement';

    protected $table = 'goods_purchase_value_statements';

    protected $fillable = [
        'import_batch_id',
        'import_batch_row_id',

        'source_id',
        'source_row_id',

        'doc_date',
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
        'exchange_rate',

        'supplier_id',
        'supplier_code',
        'supplier_name',

        'person',
        'trans_code',
        'expense_category_id',
        'department_id',
        'employee_id',

        'item_id',
        'item_code',
        'item_name',
        'unit_name',
        'warehouse_id',
        'tax_code',

        'product_id',
        'product_code',
        'product_name',
        'product_file_no',

        'purchase_order_id',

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

        'stt',
        'delivered_gift_quantity',
        'gift_item_id',

        'note',
    ];

    protected $casts = [
        'doc_date' => 'date',

        'exchange_rate' => 'decimal:6',

        'quantity' => 'decimal:6',

        'unit_cost' => 'decimal:6',
        'original_unit_cost' => 'decimal:6',
        'unit_price' => 'decimal:6',
        'original_unit_price' => 'decimal:6',
        'total_cost' => 'decimal:6',

        'amount' => 'decimal:2',
        'amount2' => 'decimal:2',
        'amount3' => 'decimal:2',
        'amount4' => 'decimal:2',
        'amount5' => 'decimal:2',

        'expense_amount' => 'decimal:2',
        'original_amount' => 'decimal:2',
        'original_amount2' => 'decimal:2',
        'original_amount3' => 'decimal:2',
        'original_expense_amount' => 'decimal:2',

        'trans_cost' => 'decimal:6',
        'trans_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',

        'delivered_gift_quantity' => 'decimal:6',
    ];

    public function batch()
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function importRow()
    {
        return $this->belongsTo(ImportBatchRow::class, 'import_batch_row_id');
    }
}