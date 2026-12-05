# Phân tích source — Phase 01

Khảo sát code và, riêng ba bảng import, đã đọc schema trên connection `procurement` ngày 2026-12-04. Không có bảng `inventory*`. Không suy diễn các bảng khác ngoài những gì lệnh đọc trả về.

## Database đã đọc

Ba bảng import đang chạy khớp migration trong repo. Kiểu SQL Server:

| Cột đáng chú ý | Kiểu thực tế |
| --- | --- |
| `id`, `user_id`, các FK và counter dòng | `bigint` |
| `import_batches.uuid` | `uniqueidentifier` |
| `import_type` | `nvarchar(80)` |
| `status` của batch và row | `nvarchar(32)` |
| `file_hash`, `row_hash` | `nchar(64)`, nullable |
| `file_path` | `nvarchar(500)` |
| `options`, `error_message`, `raw_data`, `message`, `value` | `nvarchar(max)` |
| `disk` | `nvarchar(30)`, default `local` |

Khảo sát lúc thiết kế: `import_batches` chưa có `inventory_session_id`, không có cột preview, confirm, hay expires. Phase 04 đã thêm `inventory_session_id` nullable. Preview và hạn dùng vẫn nằm trong `status` và `options`. `user_id` là người tạo batch.

Giá trị `status` mà code bảng kê giá đang ghi:

- Batch: `queued` lúc tạo, `processing`, `completed`, `completed_with_errors`, `failed`. Default cột là `pending`.
- Row: `pending`, `invalid`, `imported`, `skipped`.

Không có bước preview rồi confirm. Job `ProcessPurchaseGoodsPriceImportJob` ghi thẳng kết quả, queue `imports`, `$tries = 1`, timeout 7200 giây.

Queue: `QUEUE_CONNECTION=database` trong `.env.example`. Connection queue lấy `DB_QUEUE_CONNECTION`, batch và failed job mặc định connection `procurement`, bảng `jobs` / `job_batches` / `failed_jobs`. Test PHPUnit ép `QUEUE_CONNECTION=sync`. Worker README: `php artisan queue:work database --queue=mail,imports,qrv --tries=1`.

## Import không được tách bảng mới

Dùng lại `import_batches`, `import_batch_rows`, `import_batch_errors`. Không ghi `goods_purchase_value_statements`.

Cột đã đủ cho: `import_type`, người tạo (`user_id`), `disk`, `file_path`, `file_size`, `file_hash`, `status`, `options`, đếm dòng, `raw_data`, lỗi theo cột. Thiếu duy nhất liên kết đợt để truy vấn an toàn. Phase migration sẽ thêm một cột nullable `inventory_session_id` `bigint`. Mọi batch `purchase_goods_price` để null.

Preview và confirm là giá trị `status` mới, không thêm cột:

| status | Ý nghĩa |
| --- | --- |
| `queued` | Đã lưu file, chờ job |
| `processing` | Job đang đọc |
| `preview_ready` | Đã đổ `import_batch_rows`, chưa ghi dòng kiểm kê |
| `completed` | Đã confirm và áp dụng |
| `completed_with_errors` | Confirm xong nhưng một phần dòng lỗi, dòng hợp lệ đã áp dụng |
| `failed` | Job hoặc confirm lỗi cả batch |
| `expired` | Quá `options.expires_at` khi còn `preview_ready` |

`options` JSON của kiểm kê: `expires_at`, `target` (`chemical`, `equipment`, hoặc `book`). Hết hạn đề xuất 24 giờ sau `preview_ready`. Không có cột expiration.

Idempotency không cần cột mới. Trước khi tạo batch, tìm bản ghi cùng `inventory_session_id`, `import_type`, `file_hash` còn `queued`, `processing`, hoặc `preview_ready`. Trả lại `uuid` đó. Hash là SHA-256 hex, vừa `nchar(64)`. Batch `completed`, `failed`, `expired` không chặn import lại.

`raw_data` và `import_batch_errors.value` là kênh lộ `book_quantity` nếu lưu nguyên cột Q hoặc L. Job `inventory_items` xóa hai cột đó khỏi `raw_data` trước khi ghi. Job sổ sách chỉ user có `IMPORT_BOOK_QUANTITY` mới đọc được preview, lỗi, và file gốc.

File gốc Excel của cả hai `import_type` kiểm kê có thể chứa cột sổ. Download file gốc đòi quyền sổ và là thành viên đợt. Không dùng rule download hiện tại của bảng kê giá, vì rule đó chỉ so `user_id` của người upload.

Giới hạn upload bảng kê giá đang là rule Laravel `max:2097152` (kilobyte, tức rất lớn). Repo không khai báo `upload_max_filesize`. Phase code đặt trần riêng: Excel kiểm kê 20 MB, ảnh 10 MB. Không sửa trần của bảng kê giá.

## User id

`AuthenticateViaAuth` gọi `GET {IDENTITY_URL}/api/auth/introspect` với Bearer token. `AuthIdentityClient::userFromIntrospect` lấy `payload.user.id`, cast int, rồi `Auth::setUser`. Model user trong request có `exists = false`. Không đọc bảng `users` của procurement để xác định người đang đăng nhập. Mọi cột người thao tác lưu số này, không có FK.

`isInternalLike()` đúng khi `type` là `internal` hoặc `other`. Supplier bị từ chối ở `InternalAuthorizationService::can`.

## Danh sách user nội bộ

Frontend đã gọi `GET /lookup/internal-users` trong `useLookup().getInternalUsers`. BFF (`backendApi.ts`) gửi path này sang Auth, không sang Procurement. Procurement không có route tương ứng. `LookupService::internalUsers` gọi identity `lookup_internal_users` nhưng chưa được gắn route. Màn thành viên dùng API Auth sẵn có. Response mà composable đang đọc: `data[]` với `id`, `username`, `name`. Không tạo bảng user.

## Module + function

`EnsureInternalFunction` gọi `authorize($user, $module, $function)`. `can()` trả false nếu không internal/other. `evaluate` cần đồng thời:

- Module active được gán cho cặp phòng ban + chức vụ (`job_position_module_access`).
- Function active được gán cho `user_id` (`user_function_access`).

Org lấy từ Bravo theo username, fallback Auth `organization`. Không có nhánh superuser trong `can()`. User `hieudm` và `tuandh` chỉ đầy đủ quyền vì seeder đã ghi dòng, không phải vì runtime bỏ qua kiểm tra.

`ACCESS_CONTROL` chỉ cho sửa phân quyền. Nó không mở dữ liệu kiểm kê và không bỏ qua thành viên đợt.

Seeder vẫn cấp hầu hết module cho mọi user nội bộ, trừ bốn module quản trị, và cấp hết cho hai username trên. Bốn module kiểm kê phải vào danh sách loại trừ của cả hai nhánh. Nếu không, quyền sổ sách bị gán hàng loạt.

## Lưới

`CommonAgGrid` nhận `columnDefs` và đưa vào AG Grid. Không có prop column group riêng. Group là node có `children`. `applyEmptyValueColumnDefs` chỉ map tầng trên cùng, rồi spread nên `children` còn nguyên. Cột lá bên trong group không được bọc formatter rỗng trừ khi page tự bọc trước khi truyền.

Ô sửa được là `editable` trên cột lá. Phím Ctrl+V trong grid coi `editable` là truthy. Nếu `editable` là function, paste vẫn chạy dù function sẽ trả false. Trang kiểm kê đặt `editable` kiểu boolean lúc dựng cột, không truyền function.

Cột `book_quantity` không có trong `columnDefs` khi user không có quyền sổ. Không dùng `hide: true`.

## BFF, upload, download

`frontend/server/routes/api/[...path].ts` đọc body bằng `readRawBody(event, false)` và chuyển nguyên `Content-Type`, kể cả boundary multipart. Upload Excel và ảnh đi được qua BFF hiện tại.

Response không phải JSON được `sendStream`. Proxy chỉ copy `Content-Type`. Không copy `Content-Disposition`. Tên file download sẽ mất cho đến khi proxy được bổ sung header này. Đó là việc hạ tầng nhỏ của phase có download, không làm trong phase thiết kế. Ảnh và Excel vẫn không public. Disk `local` root là `storage/app/private`.

## API response và test

Envelope chuẩn là `success`, `message`, `data`. List kiểm kê dùng `items` và `pagination`, `per_page` tối đa 200, giống currency. Endpoint lỗi import bảng kê giá đang trả một JSON khác envelope. Kiểm kê không copy dạng đó.

Lỗi hệ thống dùng `ApiJson::error`: `success false`, `error.code`, `error.message`. 403 từ `authorize` là `abort_unless`, không phải `ApiJson`.

PHPUnit chỉ có suite `tests/Unit`. Không có suite Feature trong `phpunit.xml`. Test contract hiện tại thường đọc file route. Phase code kiểm kê thêm unit test cho công thức, che `book_quantity`, và transition. Chưa chạy test trong phase này.

## Xung đột đã đóng ở phase này

Cột Kho trên từng dòng Excel không thành kho riêng của dòng. Kho lấy từ đợt. Chi tiết ở `EXCEL_MAPPING.md` và `DECISIONS.md`.
