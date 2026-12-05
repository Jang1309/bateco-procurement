<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'procurement';

    public function up(): void
    {
        $this->createWarehouses();
        $this->createLookupTypes();
        $this->createLookupValues();
        $this->createSessions();
        $this->createMembers();
        $this->createChemicalItems();
        $this->createEquipmentItems();
        $this->createAttachments();
        $this->createActivityLogs();
    }

    public function down(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        $schema->dropIfExists('inventory_activity_logs');
        $schema->dropIfExists('inventory_attachments');
        $schema->dropIfExists('inventory_equipment_items');
        $schema->dropIfExists('inventory_chemical_items');
        $schema->dropIfExists('inventory_session_members');
        $schema->dropIfExists('inventory_sessions');
        $schema->dropIfExists('inventory_lookup_values');
        $schema->dropIfExists('inventory_lookup_types');
        $schema->dropIfExists('inventory_warehouses');
    }

    private function createWarehouses(): void
    {
        $this->createIfMissing('inventory_warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 255);
            $table->string('address', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        $this->assertColumns('inventory_warehouses', [
            'id', 'code', 'name', 'address', 'is_active', 'created_at', 'updated_at',
        ]);
    }

    private function createLookupTypes(): void
    {
        $this->createIfMissing('inventory_lookup_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name', 255);
            $table->timestamps();
        });
        $this->assertColumns('inventory_lookup_types', [
            'id', 'code', 'name', 'created_at', 'updated_at',
        ]);
    }

    private function createLookupValues(): void
    {
        $this->createIfMissing('inventory_lookup_values', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('lookup_type_id');
            $table->string('code', 100);
            $table->string('name_vi', 255);
            $table->string('name_en', 255)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['lookup_type_id', 'code'], 'uq_inv_lookup_values_type_code');
            $table->foreign('lookup_type_id', 'fk_inv_lookup_values_type')
                ->references('id')->on('inventory_lookup_types');
        });
        $this->assertColumns('inventory_lookup_values', [
            'id', 'lookup_type_id', 'code', 'name_vi', 'name_en', 'sort_order', 'is_active', 'created_at', 'updated_at',
        ]);
    }

    private function createSessions(): void
    {
        $this->createIfMissing('inventory_sessions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 255);
            $table->unsignedBigInteger('warehouse_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 30)->default('draft')->index();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('created_by_user_id');
            $table->unsignedBigInteger('completed_by_user_id')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->unsignedBigInteger('cancelled_by_user_id')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'status'], 'idx_inv_sessions_wh_status');
            $table->foreign('warehouse_id', 'fk_inv_sessions_warehouse')
                ->references('id')->on('inventory_warehouses');
        });
        $this->assertColumns('inventory_sessions', [
            'id', 'code', 'name', 'warehouse_id', 'start_date', 'end_date', 'status', 'description',
            'created_by_user_id', 'completed_by_user_id', 'completed_at', 'cancelled_by_user_id',
            'cancelled_at', 'cancel_reason', 'created_at', 'updated_at',
        ]);
    }

    private function createMembers(): void
    {
        $this->createIfMissing('inventory_session_members', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('inventory_session_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();

            $table->unique(['inventory_session_id', 'user_id'], 'uq_inv_members_session_user');
            $table->foreign('inventory_session_id', 'fk_inv_members_session')
                ->references('id')->on('inventory_sessions')
                ->cascadeOnDelete();
        });
        $this->assertColumns('inventory_session_members', [
            'id', 'inventory_session_id', 'user_id', 'created_at', 'updated_at',
        ]);
    }

    private function createChemicalItems(): void
    {
        $this->createIfMissing('inventory_chemical_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('inventory_session_id');
            $table->string('bravo_item_code', 100)->nullable();
            $table->string('item_name', 500);
            $table->string('manufacturer', 255)->nullable();
            $table->string('batch_no', 100)->nullable();
            $table->date('manufacturing_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('net_weight_per_unit', 18, 6)->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->date('counting_date')->nullable();
            $table->decimal('full_package_quantity', 18, 6)->nullable();
            $table->decimal('partial_package_quantity', 18, 6)->nullable();
            $table->decimal('partial_net_weight', 18, 6)->nullable();
            $table->decimal('book_quantity', 18, 6)->nullable();
            $table->unsignedBigInteger('book_quantity_updated_by_user_id')->nullable();
            $table->dateTime('book_quantity_updated_at')->nullable();
            $table->unsignedBigInteger('packaging_status_id')->nullable();
            $table->unsignedBigInteger('label_status_id')->nullable();
            $table->unsignedBigInteger('appearance_status_id')->nullable();
            $table->string('branch', 255)->nullable();
            $table->string('sales_person', 255)->nullable();
            $table->string('customer_project', 500)->nullable();
            $table->unsignedBigInteger('proposed_action_id')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('counted_by_user_id')->nullable();
            $table->unsignedBigInteger('supervised_by_user_id')->nullable();
            $table->dateTime('counted_at')->nullable();
            $table->dateTime('supervised_at')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('source_type', 20)->default('manual');
            $table->string('reject_reason', 1000)->nullable();
            $table->integer('version')->default(1);
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['inventory_session_id', 'status'], 'idx_inv_chem_session_status');
            $table->index(['inventory_session_id', 'bravo_item_code'], 'idx_inv_chem_session_bravo');
            $table->index(['inventory_session_id', 'batch_no'], 'idx_inv_chem_session_batch');
            $table->foreign('inventory_session_id', 'fk_inv_chem_session')
                ->references('id')->on('inventory_sessions')
                ->cascadeOnDelete();
            $this->lookupForeign($table, 'unit_id', 'fk_inv_chem_unit');
            $this->lookupForeign($table, 'packaging_status_id', 'fk_inv_chem_pack');
            $this->lookupForeign($table, 'label_status_id', 'fk_inv_chem_label');
            $this->lookupForeign($table, 'appearance_status_id', 'fk_inv_chem_appear');
            $this->lookupForeign($table, 'proposed_action_id', 'fk_inv_chem_action');
        });
        $this->assertColumns('inventory_chemical_items', [
            'id', 'inventory_session_id', 'bravo_item_code', 'item_name', 'batch_no', 'book_quantity',
            'unit_id', 'status', 'source_type', 'version', 'created_at', 'updated_at',
        ]);
    }

    private function createEquipmentItems(): void
    {
        $this->createIfMissing('inventory_equipment_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('inventory_session_id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('bravo_item_code', 100)->nullable();
            $table->string('item_name', 500);
            $table->string('model_no', 100)->nullable();
            $table->string('serial_no', 100)->nullable();
            $table->string('manufacturer', 255)->nullable();
            $table->string('country_of_origin', 100)->nullable();
            $table->smallInteger('manufacturing_year')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->date('counting_date')->nullable();
            $table->decimal('actual_quantity', 18, 6)->nullable();
            $table->decimal('book_quantity', 18, 6)->nullable();
            $table->unsignedBigInteger('book_quantity_updated_by_user_id')->nullable();
            $table->dateTime('book_quantity_updated_at')->nullable();
            $table->unsignedBigInteger('usage_status_id')->nullable();
            $table->unsignedBigInteger('packaging_status_id')->nullable();
            $table->unsignedBigInteger('appearance_status_id')->nullable();
            $table->unsignedBigInteger('completeness_status_id')->nullable();
            $table->string('department_branch', 255)->nullable();
            $table->string('sales_person', 255)->nullable();
            $table->string('customer_project', 500)->nullable();
            $table->unsignedBigInteger('proposed_action_id')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('counted_by_user_id')->nullable();
            $table->unsignedBigInteger('supervised_by_user_id')->nullable();
            $table->dateTime('counted_at')->nullable();
            $table->dateTime('supervised_at')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('source_type', 20)->default('manual');
            $table->string('reject_reason', 1000)->nullable();
            $table->integer('version')->default(1);
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['inventory_session_id', 'status'], 'idx_inv_equip_session_status');
            $table->index(['inventory_session_id', 'bravo_item_code'], 'idx_inv_equip_session_bravo');
            $table->index(['inventory_session_id', 'serial_no'], 'idx_inv_equip_session_serial');
            $table->foreign('inventory_session_id', 'fk_inv_equip_session')
                ->references('id')->on('inventory_sessions')
                ->cascadeOnDelete();
            $this->lookupForeign($table, 'category_id', 'fk_inv_equip_category');
            $this->lookupForeign($table, 'unit_id', 'fk_inv_equip_unit');
            $this->lookupForeign($table, 'usage_status_id', 'fk_inv_equip_usage');
            $this->lookupForeign($table, 'packaging_status_id', 'fk_inv_equip_pack');
            $this->lookupForeign($table, 'appearance_status_id', 'fk_inv_equip_appear');
            $this->lookupForeign($table, 'completeness_status_id', 'fk_inv_equip_complete');
            $this->lookupForeign($table, 'proposed_action_id', 'fk_inv_equip_action');
        });
        $this->assertColumns('inventory_equipment_items', [
            'id', 'inventory_session_id', 'category_id', 'serial_no', 'actual_quantity', 'book_quantity',
            'status', 'version', 'created_at', 'updated_at',
        ]);
    }

    private function createAttachments(): void
    {
        $this->createIfMissing('inventory_attachments', function (Blueprint $table): void {
            $table->id();
            $table->string('attachable_type', 30);
            $table->unsignedBigInteger('attachable_id');
            $table->string('original_name', 255);
            $table->string('file_name', 255);
            $table->string('file_path', 500);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('uploaded_by_user_id');
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id'], 'idx_inv_attach_morph');
        });
        $this->assertColumns('inventory_attachments', [
            'id', 'attachable_type', 'attachable_id', 'original_name', 'file_name', 'file_path',
            'mime_type', 'file_size', 'uploaded_by_user_id', 'created_at', 'updated_at',
        ]);
    }

    private function createActivityLogs(): void
    {
        $this->createIfMissing('inventory_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('inventory_session_id');
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('action', 50);
            $table->text('old_values')->nullable();
            $table->text('new_values')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['inventory_session_id', 'created_at'], 'idx_inv_logs_session_created');
            $table->foreign('inventory_session_id', 'fk_inv_logs_session')
                ->references('id')->on('inventory_sessions')
                ->cascadeOnDelete();
        });
        $this->assertColumns('inventory_activity_logs', [
            'id', 'inventory_session_id', 'subject_type', 'subject_id', 'action',
            'old_values', 'new_values', 'user_id', 'ip_address', 'created_at',
        ]);
        $columns = Schema::connection(self::CONNECTION)->getColumnListing('inventory_activity_logs');
        if (in_array('updated_at', $columns, true)) {
            throw new RuntimeException('inventory_activity_logs must stay immutable and must not have updated_at.');
        }
    }

    private function lookupForeign(Blueprint $table, string $column, string $name): void
    {
        $table->foreign($column, $name)
            ->references('id')->on('inventory_lookup_values');
    }

    private function createIfMissing(string $table, Closure $callback): void
    {
        $schema = Schema::connection(self::CONNECTION);
        if ($schema->hasTable($table)) {
            return;
        }

        $schema->create($table, $callback);
    }

    /**
     * @param  list<string>  $required
     */
    private function assertColumns(string $table, array $required): void
    {
        $schema = Schema::connection(self::CONNECTION);
        if (! $schema->hasTable($table)) {
            throw new RuntimeException("Missing inventory table [{$table}] on connection procurement.");
        }

        $present = $schema->getColumnListing($table);
        $missing = array_values(array_diff($required, $present));
        if ($missing !== []) {
            throw new RuntimeException(
                "Inventory table [{$table}] is missing columns: ".implode(', ', $missing)
            );
        }
    }
};
