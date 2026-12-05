# Schema kiểm kê — đã migrate Phase 02

Đã chạy migration `2026_12_04_160000_create_inventory_tables` trên connection `procurement` ngày 2026-12-04. Database mặc định và `procurement` cùng tên `bateco_procurement`. Migration vẫn gọi `Schema::connection('procurement')`.

PK `$table->id()`. FK nội bộ `unsignedBigInteger`. User Auth là `unsignedBigInteger`, không FK tới `users`. Số lượng và khối lượng là `decimal(18,6)`, nullable, không default 0. Nếu bảng đã tồn tại mà thiếu cột, migration ném lỗi thay vì bỏ qua.

Phase 04 thêm `import_batches.inventory_session_id` bigint nullable, có index, không FK. Batch `purchase_goods_price` để null.

## ERD

```mermaid
erDiagram
  inventory_warehouses ||--o{ inventory_sessions : warehouse_id
  inventory_sessions ||--o{ inventory_session_members : inventory_session_id
  inventory_sessions ||--o{ inventory_chemical_items : inventory_session_id
  inventory_sessions ||--o{ inventory_equipment_items : inventory_session_id
  inventory_sessions ||--o{ inventory_activity_logs : inventory_session_id
  inventory_lookup_types ||--o{ inventory_lookup_values : lookup_type_id
  inventory_lookup_values ||--o{ inventory_chemical_items : lookup_ids
  inventory_lookup_values ||--o{ inventory_equipment_items : lookup_ids
  inventory_chemical_items ||--o{ inventory_attachments : chemical
  inventory_equipment_items ||--o{ inventory_attachments : equipment
```

FK lookup trên dòng hàng dùng `NO ACTION`. Không cascade từ warehouse. Cascade chỉ từ session sang member, dòng hóa chất, dòng thiết bị và audit log. Không có hai đường cascade tới cùng một bảng.

## Bảng tạo mới

1. `inventory_warehouses`
2. `inventory_lookup_types`
3. `inventory_lookup_values`
4. `inventory_sessions`
5. `inventory_session_members`
6. `inventory_chemical_items`
7. `inventory_equipment_items`
8. `inventory_attachments`
9. `inventory_activity_logs`

Không tạo `users`, `roles`, `permissions`, hay bảng import riêng.

## Bảng tái sử dụng, chưa đổi

`modules`, `module_functions`, `job_position_module_access`, `user_function_access`.

`import_batches`, `import_batch_rows`, `import_batch_errors`.

## inventory_warehouses

`code` nvarchar(50) unique, `name` nvarchar(255), `address` nvarchar(500) nullable, `is_active` default true, timestamps. Không có cột Bravo.

## inventory_sessions

`code` nvarchar(50) unique, `name`, `warehouse_id`, `start_date`, `end_date`, `status` nvarchar(30) default `draft`, `description`, `created_by_user_id`, `completed_by_user_id`, `completed_at`, `cancelled_by_user_id`, `cancelled_at`, `cancel_reason`, timestamps.

Index `(warehouse_id, status)`.

`completed` và `cancelled` khóa ghi.

## inventory_session_members

`inventory_session_id` FK cascade, `user_id`, unique `(inventory_session_id, user_id)`. Không có `member_role`.

## inventory_chemical_items

Cột lưu: `inventory_session_id`, `bravo_item_code`, `item_name`, `manufacturer`, `batch_no`, `manufacturing_date`, `expiry_date`, `net_weight_per_unit`, `unit_id`, `counting_date`, `full_package_quantity`, `partial_package_quantity`, `partial_net_weight`, `book_quantity`, `book_quantity_updated_by_user_id`, `book_quantity_updated_at`, `packaging_status_id`, `label_status_id`, `appearance_status_id`, `branch`, `sales_person`, `customer_project`, `proposed_action_id`, `remark`, `counted_by_user_id`, `supervised_by_user_id`, `counted_at`, `supervised_at`, `status` default `pending`, `source_type` default `manual`, `reject_reason`, `version` default 1, `created_by_user_id`, `updated_by_user_id`, timestamps.

Index `(inventory_session_id, status)`, `(inventory_session_id, bravo_item_code)`, `(inventory_session_id, batch_no)`. Không unique toàn cục mã Bravo hoặc số lô.

Không lưu `total_quantity`, `total_net_weight`, `remaining_days`, `expiry_status`, `row_number`.

## inventory_equipment_items

Cùng khung sổ sách, người đếm, trạng thái, `source_type`, `version`.

Cột riêng: `category_id`, `model_no`, `serial_no`, `country_of_origin`, `manufacturing_year`, `actual_quantity`, `usage_status_id`, `completeness_status_id`, `department_branch`.

Index `(inventory_session_id, status)`, `(inventory_session_id, bravo_item_code)`, `(inventory_session_id, serial_no)`. Không unique toàn cục serial.

## inventory_lookup_types

`code` nvarchar(100) unique, `name` nvarchar(255), timestamps.

Code đã seed: `UNIT`, `EQUIPMENT_CATEGORY`, `PACKAGING_STATUS`, `LABEL_STATUS`, `CHEMICAL_APPEARANCE`, `EQUIPMENT_APPEARANCE`, `USAGE_STATUS`, `COMPLETENESS_STATUS`, `PROPOSED_ACTION`.

## inventory_lookup_values

`lookup_type_id`, `code`, `name_vi`, `name_en` nullable, `sort_order`, `is_active`, unique `(lookup_type_id, code)`.

`PROPOSED_ACTION` chứa cả `Cách ly, chờ đánh giá` và `Cách ly chờ đánh giá` thành hai dòng. Không gộp.

## inventory_attachments

Morph giới hạn `chemical` và `equipment`. Cột: `attachable_type`, `attachable_id`, `original_name`, `file_name`, `file_path`, `mime_type`, `file_size`, `description`, `uploaded_by_user_id`, timestamps. Index `(attachable_type, attachable_id)`.

Client không được gửi tên class PHP. `Relation::enforceMorphMap` chỉ nhận hai alias trên.

## inventory_activity_logs

`inventory_session_id`, `subject_type`, `subject_id`, `action`, `old_values`, `new_values`, `user_id`, `ip_address`, `created_at`. Không có `updated_at`. Model chặn update và delete. Không có API sửa hoặc xóa.

`old_values` và `new_values` không được chứa số sổ sách.

## Optimistic lock

Cột dòng hàng là `version`, default 1. Phase đếm sẽ so sánh và tăng cột này. Lệch thì 409.
