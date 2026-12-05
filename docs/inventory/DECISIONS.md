# Quyết định kỹ thuật

## D1. Phase 01 không migrate và không viết API

Chỉ cập nhật thiết kế. Schema database import đã được đọc. Các bảng kiểm kê chưa tồn tại trên DB đã đọc.

## D2. Tên field chính thức là tên trong Phase 01

`bravo_item_code`, `batch_no`, `unit_id`, `book_quantity`, và các tên còn lại trong `EXCEL_MAPPING.md` thay cho tên phase 0. Status đợt và dòng là bộ trong `WORKFLOW.md`, gồm `pending_review`.

## D3. Kho chỉ nằm trên đợt

Cột Kho của Excel đối chiếu với `inventory_warehouses` của session. Khớp theo `code` hoặc `name`. Không khớp thì dòng import lỗi. Dòng tay không gửi kho. Câu hỏi Q1 của phase 0 được đóng bằng quy tắc này.

## D4. Công thức hóa chất tính trên server

Không lưu `total_quantity`, `total_net_weight`, `remaining_days`, `expiry_status`. Không tin client và không tin cache Excel. `remaining_days` là `expiry_date` trừ `counting_date`. Không có cột chênh lệch sổ với thực tế.

## D5. Lookup dùng id, nhãn giữ nguyên

ĐVT và bao bì dùng chung một type vì list hai sheet giống hệt. Không alias `Cách ly, chờ đánh giá` với `Cách ly chờ đánh giá`. Không thêm `Đầy đủ` từ ô mẫu U6. Phase 02 đặt cả hai nhãn cách ly vào cùng type `PROPOSED_ACTION`, thành hai value khác `code`.

## D16. Phase 04 dùng cột import sẵn có

`import_batches.inventory_session_id` là bigint nullable, không FK. Không tạo bảng batch mới. Preview và confirm là trạng thái cùng `options.expires_at`, không phải cột mới. Import danh sách không lưu số sổ trong `raw_data`. File gốc của cả hai loại import chỉ tải khi actor xem được sổ.

## D15. Phase 03 chốt đường dẫn dòng hàng

Dòng hóa chất và thiết bị dùng `/api/inventory/chemicals/{id}` và `/api/inventory/equipment/{id}`, không dùng path lồng `chemical-items`. Sổ sách dùng `PATCH .../book-quantity` với `book_quantity` và `version`. Đợt không thêm cột version. Khóa đợt hoàn thành là `lockForUpdate` trên dòng đợt trước khi ghi dòng. Trùng batch hoặc serial chỉ trả cảnh báo.

## D14. Phase 02 chốt schema đã migrate

Cột đợt dùng `inventory_session_id`, không dùng `session_id`. Dòng hàng dùng `version` default 1 và `source_type`, không dùng `lock_version` hay `is_unlisted`. Kho có `address`. Lookup value có `name_vi` và `name_en`. Ảnh là morph `chemical` / `equipment`. Audit log có `old_values`, `new_values`, `user_id`, `ip_address`, chỉ `created_at`. Cột `import_batches.inventory_session_id` được thêm ở Phase 04.

`EXPORT` và `EXPORT_BOOK_QUANTITY` thuộc `INVENTORY_SESSION`. `INVENTORY_REPORT` chỉ có `VIEW` và `EXPORT`.

Xóa kho hoặc giá trị lookup đã được tham chiếu thì tắt `is_active`, không xóa vật lý. Seeder lookup chỉ `firstOrCreate`, không ghi đè tên người dùng đã sửa.

## D6. SUBMIT là nộp dòng cho giám sát

`counted` → `pending_review` bằng `SUBMIT` trên dòng. `APPROVE` chỉ từ `pending_review`. `REJECT` là đếm lại. `COMPLETE` chỉ từ `pending_review`.

## D17. Phase 05 không tự chuyển đợt sang chờ xác nhận

Đợt sang `pending_review` chỉ bằng `POST /sessions/{id}/submit`. Duyệt hết dòng không đổi trạng thái đợt. Hủy chỉ từ `draft` hoặc `in_progress`. Dòng `approved` không đếm lại. `START` cần một người có `COUNT` và một người khác có `APPROVE`. Báo cáo không mở số sổ nếu thiếu quyền sổ của `INVENTORY_SESSION`.

## D7. Một cột mới trên import_batches

`inventory_session_id` bigint nullable, không FK. Preview, confirm, người tạo, hash, path, hạn dùng đều nằm trên cột sẵn có: `status`, `user_id`, `file_hash`, `file_path`, `disk`, `options`. Không tạo bảng import mới.

## D8. Người có COUNT thì mù sổ sách

Kể cả khi được gán thêm function sổ. Hai việc này cần hai user. Runtime từ chối, không chỉ ẩn cột.

## D9. Không có quyền quản trị bỏ qua thành viên

`can()` không có nhánh superuser. `ACCESS_CONTROL` không mở kiểm kê. Seeder không tự cấp bốn module kiểm kê, kể cả `hieudm` và `tuandh`.

## D10. Ảnh private, trần đề xuất

Disk `local`. Ảnh `jpeg`, `png`, `webp`, tối đa 10 MB. Excel kiểm kê tối đa 20 MB. Không dùng `profiles.image` và không dùng `IMAGE_POSITION`. Không sửa trần 2 GB của import bảng kê giá.

## D11. Xóa dòng chỉ khi còn pending

`DELETE_LINE` không xóa dòng đã đếm. Muốn bỏ dòng đã đếm thì hủy đợt hoặc để dòng ở trạng thái đếm lại rồi không dùng. Chưa có yêu cầu xóa sau khi đã đếm.

## D12. BFF cần chuyển Content-Disposition trước khi có download

Upload multipart đã đi được qua proxy. Download stream chưa copy `Content-Disposition`. Ghi nhận để phase code, không sửa proxy trong phase này.

## D18. Import kiểm kê dùng lease trên batch hiện có

Không thêm cột và không thêm queue connection. `options.lease_token` và `options.lease_until` là quyền xử lý trong 180 giây. Worker khác thấy lease còn hạn thì trả job về queue sau 45 giây. Lease hết hạn thì worker sau nhận lại batch `processing` hoặc `confirming` nếu chưa có dòng `imported`. Ghi dữ liệu chỉ thành công khi token vẫn khớp, trong cùng transaction với phép kiểm tra. `retry_after` của queue database giữ 90 giây vì job giá mua dùng chung. Ô ảnh xuất Excel chưa đổi cho đến khi người dùng chốt câu hỏi còn mở.

Khi job bị Laravel đánh failed vì hết `retryUntil`, `releaseExpiredLease` đóng batch nếu lease không còn hiệu lực. Preview dở thành `failed`. Confirm chưa có dòng `imported` trở về `preview_ready` để xác nhận lại. Confirm đã ghi hết dòng hợp lệ thì thành `completed` và không ghi lại. Nếu còn dòng `valid` cạnh dòng `imported`, batch trở về `preview_ready`, không đóng `completed`. Lease của worker khác còn hạn thì method không đổi batch.

## D19. Ảnh kiểm kê xuất bằng một hyperlink tới gallery Nuxt

Xuất hình ảnh kiểm kê bằng một Excel Hyperlink trên mỗi dòng hàng hóa, dẫn tới gallery trên Nuxt. Gallery sử dụng Bateco Auth SSO, Nitro BFF, Module + Function và Session Membership. Không nhúng ảnh vào Excel, không public storage, không đưa token hoặc private path vào hyperlink. URL lấy từ `PROCUREMENT_URL`. Không fallback sang `APP_URL`.

## D20. Frontend chạy Node 24 LTS

Đã chốt dùng Node.js 24 LTS, không dùng Node 25 và không hạ Nuxt để giữ Node 25. Engine thực tế của `nuxt@4.7.1` là `^22.22.3 || ^24.15.0 || >=26`. Bản đã chọn và đã chạy kiểm thử là 24.23.0, bản 24 mới nhất lúc kiểm tra ngày 2026-12-05, cao hơn sàn 24.15.0. `package.json` khai báo `engines.node` là `^24.15.0`. Không thêm `.nvmrc` trùng. Không gỡ Node 25 của máy và không đổi PATH hệ thống.

## D21. Override phụ thuộc có điều kiện

Chỉ override khi advisory có thật, bản đang cài nằm trong vùng ảnh hưởng, bản vá tồn tại và đúng advisory, parent chịu được, không ép major mà parent không tương thích, không phá peer, SSR, Nitro, SSO hoặc BFF. `tar` 7.5.24 bị advisory của node-tar. Dòng 7 dừng ở 7.5.24 và vẫn nằm trong vùng ảnh hưởng. Parent `@mapbox/node-pre-gyp@2.0.3` chỉ cho `tar@^7.4.0` và gọi `tar.create` với callback cùng `tar.extract` theo kiểu stream. Đã thử override có phạm vi lên `tar@8.1.3` rồi chạy đúng path đó trên Node 24.23.0: `create` trả Promise và không gọi callback, `extract` trả Promise và không còn là stream. Override bị gỡ. Không còn bản `tar` vừa vá advisory vừa tương thích với parent. `@modelcontextprotocol/server` không cần override: parent `devframe@0.9.16` cho `^2.0.0`, lockfile giữ 2.4.0.

## D22. Hoãn nợ typecheck và lint đã có sẵn

Hoãn các lỗi typecheck và lint có bằng chứng tồn tại trước phần kiểm kê, không phát sinh từ nâng dependency của đợt này, và không ảnh hưởng runtime, bảo mật, kiểm kê hay module đang chạy. Danh sách và bằng chứng nằm ở `FRONTEND_BASELINE_DEBT.md`. Không tắt typecheck, không tắt lint, không dùng `any` hay `@ts-ignore` để che.

## D13. Rules kiểm kê không alwaysApply

Nằm ở `.cursor/rules/`. Không sửa rule UI trong `frontend/.cursor/rules/`.

## D23. BFF chỉ chuyển `content-length` cho stream nhị phân

Chỉ chuyển khi upstream có header là số nguyên, response không phải JSON, và không có `content-encoding`. Nhánh JSON serialize lại body nên để h3 tự tính độ dài. Lý do: header vắng mặt bị chuyển thành `0`, làm hỏng mọi trang AG Grid.

## D24. `USelect` không dùng `value: ''`

Option "Tất cả" và "—" dùng `SELECT_EMPTY` trong `frontend/app/utils/selectEmpty.ts`. State của trang vẫn là `''`, nên request và payload không đổi.
