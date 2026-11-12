# Phân quyền (Access Control) — tài liệu tích hợp

Tài liệu dành cho bên tích hợp (app Admin / bên khác) cần đọc hoặc ghi phân quyền của PMSX (backend `bateco-procurement`).

## 1. Mô hình

Phân quyền gồm 2 tầng. User có quyền `MODULE.FUNCTION` khi **cả hai** tầng đều đúng:

| Tầng | Gán cho | Bảng (DB `procurement`) | Ý nghĩa |
|---|---|---|---|
| Module | Phòng ban + Chức vụ (`department_id` + `job_position_id`) | `job_position_module_access` | Chức vụ này ở phòng ban này được vào module nào |
| Function | Từng user (`user_id`) | `user_function_access` | User được làm thao tác gì trong các module đó |

Danh mục quyền:

- `modules` — `id`, `code` (unique, VD `QUOTATION`), `name_vi`, `name_en`, `route`, `is_active`
- `module_functions` — `id`, `module_id`, `code` (VD `VIEW`, unique trong module), `name_vi`, `name_en`, `is_active`

Quy tắc kiểm tra (`InternalAuthorizationService::can`):

1. User phải có `type` là `internal` hoặc `other`. Supplier luôn bị từ chối.
2. Phòng ban + chức vụ của user đọc từ **Bravo** (profile theo `username`: `dept_id`, `row_id_job_position`). Nếu Bravo không có thì gọi Auth app (`organization`). Không có org → không có quyền gì.
3. Module phải được gán cho cặp (phòng ban, chức vụ) đó và `modules.is_active = true`.
4. Function phải được gán cho user và `module_functions.is_active = true`.

Lưu ý:

- Function được gán cho user nhưng module không gán cho org của user → **không có hiệu lực** (bị lọc khi đọc).
- User chuyển phòng ban / chức vụ trên Bravo → quyền đổi theo ngay, không cần sửa gì bên PMSX.
- Mã `code` không phân biệt hoa/thường khi check (được `strtoupper`), nhưng nên lưu dạng HOA.

## 2. Xác thực

Mọi endpoint dùng Bearer token của Auth app:

```
Authorization: Bearer <token>
Accept: application/json
```

Backend gọi `GET {IDENTITY_URL}/api/auth/introspect` để xác định user. Các endpoint `/api/system/access-control/*` yêu cầu thêm: user nội bộ (`internal`/`other`) và có quyền `ACCESS_CONTROL.VIEW` (đọc) hoặc `ACCESS_CONTROL.UPDATE` (ghi).

Lỗi chung:

```json
{ "success": false, "error": { "code": "FORBIDDEN", "message": "..." } }
```

| HTTP | Khi nào |
|---|---|
| 401 | Thiếu/sai token |
| 403 | Không phải user nội bộ, hoặc thiếu quyền |
| 422 | Dữ liệu không hợp lệ (lỗi validation Laravel, theo field) |
| 503 | Không gọi được Auth app |

## 3. Endpoint

Base: `{PMSX_API}/api`

### 3.1 Quyền của user đang đăng nhập

`GET /session/access` — chỉ cần token, không cần quyền gì.

```json
{
  "success": true,
  "data": {
    "modules": ["REQUEST_INQUIRY", "QUOTATION", "ACCESS_CONTROL"],
    "functions": {
      "QUOTATION": ["VIEW", "UPDATE"],
      "ACCESS_CONTROL": ["VIEW", "UPDATE"]
    }
  }
}
```

Dùng để ẩn/hiện menu và nút ở FE. API vẫn tự kiểm tra lại, FE chỉ là lớp hiển thị.

### 3.2 Danh mục module + function

`GET /system/access-control/catalog` — cần `ACCESS_CONTROL.VIEW`

```json
{
  "success": true,
  "data": {
    "modules": [
      {
        "id": 5,
        "code": "QUOTATION",
        "name": "Quản lý báo giá",
        "name_vi": "Quản lý báo giá",
        "name_en": "Quotations",
        "route": "/quote-management/quotation",
        "is_active": true,
        "functions": [
          { "id": 21, "module_id": 5, "code": "VIEW", "name": "Xem", "name_vi": "Xem", "name_en": "View", "is_active": true }
        ]
      }
    ]
  }
}
```

`name` theo ngôn ngữ của user. **Khi ghi luôn dùng `id`**, không dùng `code`. `id` khác nhau giữa các môi trường, không được hardcode.

### 3.3 Module theo phòng ban + chức vụ

`GET /system/access-control/job-position-modules` — cần `ACCESS_CONTROL.VIEW`

```json
{
  "success": true,
  "data": [
    {
      "department_id": 12,
      "department_name": "Phòng Mua hàng",
      "job_position_id": "A1B2C3",
      "job_position_name": "Nhân viên",
      "module_ids": [1, 4, 5],
      "module_codes": ["REQUEST_INQUIRY", "QUOTATION_REQUEST", "QUOTATION"]
    }
  ]
}
```

Chỉ trả về các cặp đã có ít nhất 1 module.

`PUT /system/access-control/job-position-modules` — cần `ACCESS_CONTROL.UPDATE`

```json
{ "department_id": 12, "job_position_id": "A1B2C3", "module_ids": [1, 4, 5] }
```

- **Ghi đè toàn bộ**: danh sách gửi lên thay hết module cũ của cặp này. Gửi `[]` để xoá hết (field `module_ids` bắt buộc phải có).
- `department_id` phải tồn tại trong `GET /lookup/departments` (`id`).
- `job_position_id` phải tồn tại trong `GET /lookup/positions` (`row_id`). Đây là chuỗi, không phải số.
- Module bị bỏ ra → function của các module đó cũng **bị xoá** khỏi những user thuộc đúng cặp (phòng ban, chức vụ) này.

### 3.4 Function theo user

`GET /system/access-control/user-functions` — cần `ACCESS_CONTROL.VIEW`

```json
{
  "success": true,
  "data": [
    {
      "user_id": 42,
      "username": "giangnt",
      "function_ids": [21, 22],
      "functions": [
        { "id": 21, "code": "VIEW", "module_id": 5, "module_code": "QUOTATION" }
      ]
    }
  ]
}
```

Chỉ trả về user đã có ít nhất 1 function và còn tồn tại bên Auth app.

`PUT /system/access-control/user-functions` — cần `ACCESS_CONTROL.UPDATE`

```json
{ "user_id": 42, "function_ids": [21, 22] }
```

- **Ghi đè toàn bộ**, gửi `[]` để xoá hết.
- `user_id` là id bên Auth app, phải là user `internal`/`other`.
- User phải có phòng ban + chức vụ (422 `user_id` nếu thiếu).
- Mọi function phải thuộc module đã gán cho org của user, nếu không 422 `function_ids` kèm danh sách module bị thiếu. → **Gán module cho chức vụ trước, rồi mới gán function cho user.**

### 3.5 Lookup phục vụ màn phân quyền

| Endpoint | Trả về |
|---|---|
| `GET /lookup/departments` | `[{ id, name }]` — phòng ban Bravo |
| `GET /lookup/positions` | `[{ row_id, name, ... }]` — chức vụ Bravo |

## 4. Luồng gợi ý cho màn Admin

1. `GET /catalog` → dựng cây module/function.
2. Tab "Theo chức vụ": chọn phòng ban + chức vụ → tick module từ `GET /job-position-modules` → `PUT /job-position-modules`.
3. Tab "Theo user": chọn user → lấy org của user → chỉ cho tick function thuộc module của org đó → `PUT /user-functions`.
4. Sau khi lưu, các user bị ảnh hưởng chỉ cần gọi lại `GET /session/access` (backend không cache giữa các request).

## 5. Danh sách quyền hiện có

Nguồn: `backend/database/seeders/AuthorizationSeeder.php`, mã nằm ở `backend/config/auth.php` (`authz`).

| Module | Function |
|---|---|
| `REQUEST_INQUIRY` | VIEW, CREATE |
| `REQUEST_PURCHASE` | VIEW, CREATE |
| `REQUEST_PURCHASE_EXCEPTION` | VIEW, CREATE |
| `QUOTATION_REQUEST` | VIEW, CREATE, UPDATE, SEND, COMPLETE, FORCE_COMPLETE, CANCEL, EXTEND, ADD_LINE, DELETE_LINE, CANCEL_LINE, CANCEL_QUOTATION |
| `QUOTATION` | VIEW, UPDATE, RETURN, CANCEL, CANCEL_LINE, EXTEND |
| `QUOTATION_REVIEW` | VIEW, CREATE, UPDATE, RUN_EVALUATION, SUBMIT, APPROVE, REJECT, CANCEL, MANAGE_SKILL |
| `SUPPLIER` | VIEW, UPDATE, USER_VIEW, USER_CREATE, USER_UPDATE, USER_DELETE |
| `CURRENCY` | VIEW, CREATE, UPDATE, DELETE |
| `PURCHASE_GOODS_PRICE` | VIEW, IMPORT, VIEW_IMPORT_STATUS, VIEW_IMPORT_ERRORS, DOWNLOAD_ORIGINAL |
| `INTERNAL_USER` | VIEW, CREATE, UPDATE, DELETE |
| `OTHER_USER` | VIEW, CREATE, UPDATE, DELETE, PROMOTE |
| `ACCESS_CONTROL` | VIEW, UPDATE |
| `IMAGE_POSITION` | VIEW, UPDATE |

`QUOTATION_REVIEW.APPROVE_L2` và `QC_SYNC_RESOLVE` đã ngừng dùng (`is_active = false`).

## 6. Thêm module / function mới

Không có API tạo module/function — danh mục do code quản lý.

1. Thêm mã vào `backend/config/auth.php` → `authz` (`MODULE_X` / `FN_X`).
2. Thêm vào `modules()` / `functionsByModule()` trong `AuthorizationSeeder`.
3. Chặn route bằng middleware: `Route::middleware('internal.fn:MODULE_X,FN_X')->...`, hoặc trong code: `app(InternalAuthorizationService::class)->authorize($user, 'MODULE_X', 'FN_X')`.
4. Nếu có trang FE riêng: thêm prefix vào `MODULE_ROUTE_GUARDS` trong `frontend/app/utils/routeAccess.ts`.
5. Chạy `php artisan db:seed --class=AuthorizationSeeder`. Seeder chạy lại an toàn (upsert theo `code`).
6. Vào màn phân quyền gán module cho chức vụ, rồi gán function cho user.

> Lưu ý: seeder cũng **cấp quyền mặc định** cho mọi user nội bộ (trừ các module quản trị `INTERNAL_USER`, `OTHER_USER`, `ACCESS_CONTROL`, `IMAGE_POSITION` và `FORCE_COMPLETE`; `hieudm`, `tuandh` được full). Quyền chỉ được thêm, không bị xoá, nhưng nếu đã chỉnh tay mà không muốn bị cấp lại thì cân nhắc trước khi chạy seeder trên production.
