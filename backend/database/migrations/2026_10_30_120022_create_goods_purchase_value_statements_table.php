<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('goods_purchase_value_statements')) {
            return;
        }

        Schema::create('goods_purchase_value_statements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('import_batch_id')->index();
            $table->unsignedBigInteger('import_batch_row_id');
            $table->string('source_id')->nullable();
            $table->string('source_row_id')->nullable();
            $table->date('doc_date')->index();
            $table->string('doc_no')->index();
            $table->string('doc_code')->nullable()->index();
            $table->string('doc_group')->nullable();
            $table->string('business_code')->nullable();
            $table->string('invoice_no')->nullable()->index();
            $table->string('attached_doc_no')->nullable()->index();
            $table->string('invoice_ref_no')->nullable()->index();
            $table->string('doc_serial_no')->nullable();
            $table->text('description')->nullable();
            $table->text('description_ref')->nullable();
            $table->string('currency_code')->nullable();
            $table->decimal('exchange_rate', 24, 6)->default(1);
            $table->string('supplier_id')->nullable();
            $table->string('supplier_code')->nullable()->index();
            $table->string('supplier_name')->nullable();
            $table->string('person')->nullable();
            $table->string('trans_code')->nullable();
            $table->string('expense_category_id')->nullable();
            $table->string('department_id')->nullable();
            $table->string('employee_id')->nullable();
            $table->string('item_id')->nullable();
            $table->string('item_code')->index();
            $table->string('item_name')->nullable();
            $table->string('unit_name')->nullable();
            $table->string('warehouse_id')->nullable();
            $table->string('tax_code')->nullable();
            $table->string('product_id')->nullable();
            $table->string('product_code')->nullable()->index();
            $table->string('product_name')->nullable();
            $table->string('product_file_no')->nullable()->index();
            $table->string('purchase_order_id')->nullable()->index();
            $table->decimal('quantity', 24, 6)->default(0);
            $table->decimal('unit_cost', 24, 6)->default(0);
            $table->decimal('original_unit_cost', 24, 6)->default(0);
            $table->decimal('unit_price', 24, 6)->default(0);
            $table->decimal('original_unit_price', 24, 6)->default(0);
            $table->decimal('total_cost', 24, 6)->default(0);
            $table->decimal('amount', 24, 2)->default(0);
            $table->decimal('amount2', 24, 2)->default(0);
            $table->decimal('amount3', 24, 2)->default(0);
            $table->decimal('amount4', 24, 2)->default(0);
            $table->decimal('amount5', 24, 2)->default(0);
            $table->decimal('expense_amount', 24, 2)->default(0);
            $table->decimal('original_amount', 24, 2)->default(0);
            $table->decimal('original_amount2', 24, 2)->default(0);
            $table->decimal('original_amount3', 24, 2)->default(0);
            $table->decimal('original_expense_amount', 24, 2)->default(0);
            $table->decimal('trans_cost', 24, 6)->default(0);
            $table->decimal('trans_amount', 24, 2)->default(0);
            $table->decimal('total_amount', 24, 2)->default(0);
            $table->string('stt')->nullable();
            $table->decimal('delivered_gift_quantity', 24, 6)->default(0);
            $table->string('gift_item_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique('import_batch_row_id', 'uq_purchase_price_import_row');
            $table->index(['item_code', 'doc_date'], 'idx_price_item_date');
            $table->index(['supplier_code', 'doc_date'], 'idx_price_supplier_date');
            $table->index(['product_code', 'doc_date'], 'idx_price_product_date');
            $table->index(['item_code', 'supplier_code', 'doc_date'], 'idx_price_item_supplier_date');
            $table->foreign('import_batch_id')->references('id')->on('import_batches');
            $table->foreign('import_batch_row_id')->references('id')->on('import_batch_rows');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_purchase_value_statements');
    }
};
