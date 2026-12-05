# Trạng thái triển khai

Cập nhật: 2026-12-05. Phase 06B đóng cổng phát hành. Kết luận: NO_GO / UAT_BLOCKED. Chưa READY_FOR_PHASE_06C. Chưa commit, chưa push, chưa deploy.

## Phase 05 — quy trình, xác nhận và báo cáo

Đợt sang chờ xác nhận bằng `POST /sessions/{id}/submit`. Hoàn thành kiểm tra mọi dòng đã duyệt và không còn import đang ghi. Hủy chỉ từ nháp hoặc đang kiểm kê, bắt buộc lý do, không xóa lịch sử. Bắt đầu đợt cần người kiểm đếm và người xác nhận khác nhau.

Dòng gửi xác nhận kiểm tra dữ liệu bắt buộc. Số 0 hợp lệ, ô trống không thành 0. Không tự duyệt dòng của chính người đếm. Yêu cầu đếm lại dùng `request-recount` và đưa đợt từ chờ xác nhận về đang kiểm kê. Dòng đã duyệt không sửa số thực tế; số sổ vẫn sửa được trước khi đợt khóa.

Dashboard và báo cáo chỉ tính đợt user là thành viên. Không cộng số khác đơn vị, không tính chênh lệch sổ. Cột sổ của báo cáo chỉ có khi đủ quyền sổ của đợt và người đó không có `COUNT`. Màn xác nhận nằm ở `/pmsx/inventory/sessions/{id}/review`.

## Phase 04 — Excel, sổ sách và ảnh

Import danh sách và import sổ dùng lại `import_batches`, `import_batch_rows`, `import_batch_errors`. Cột mới `inventory_session_id` nullable, không FK. `purchase_goods_price` giữ nguyên và để cột này null.

Import danh sách không ghi `book_quantity`, không gộp mã Bravo, không tự duyệt. Import sổ chỉ cập nhật dòng đã có: ô trống bỏ qua, số 0 được ghi, mã Bravo nhiều dòng thì báo ambiguous. File gốc và batch sổ chỉ đọc khi không có `COUNT` và có quyền sổ.

Export dùng bản sao biểu mẫu 2026. Thiếu quyền sổ thì ô sổ để trống và file không chứa số thật. Ảnh nằm trên disk `local`, tên UUID, không ghi binary vào SQL.

## Phase 03 — đợt kiểm kê và nhập liệu

Đã mở API đợt, thành viên, dòng hóa chất, dòng thiết bị, số lượng sổ sách, và các bước bắt đầu, đếm, gửi, duyệt, từ chối, hoàn thành, hủy. Mã đợt `KK-{mã kho}-{YYYYMM}-{số}` được cấp trong transaction có `sp_getapplock`.

`InventoryChemicalCalculationService` tính tổng số lượng, tổng khối lượng, số ngày còn hạn và tình trạng hạn dùng. Ô trống vẫn là null. Số 0 vẫn là số.

Người có `COUNT` không nhận `book_quantity`, `book_quantity_updated_by_user_id`, `book_quantity_updated_at`. Sửa sổ chỉ nhận `book_quantity` và `version`, không đổi số thực tế hay trạng thái dòng, và không ghi số sổ vào audit.

Frontend có danh sách đợt, chi tiết với các tab, lưới đúng nhóm cột Excel, màn nhập sổ theo dòng, và form kiểm đếm một dòng cho màn hẹp. Dashboard, báo cáo và màn xác nhận đã mở ở Phase 05.

## Phase 02 — database, danh mục, phân quyền

Đã migrate 9 bảng trên connection `procurement`. Seeder lookup chạy hai lần vẫn còn 9 nhóm và 54 giá trị, không trùng. Hai nhãn cách ly là hai value.

Đã đăng ký 4 module và 30 function trong `config/auth.php` và `AuthorizationSeeder`. Sau khi seed, không có grant user hay chức vụ nào cho module kiểm kê.

`InventoryAccessService` kiểm tra thành viên, đợt khóa, quyền dòng, và chặn người có `COUNT` khỏi xem hoặc xuất sổ sách.

API danh mục kho và lookup đã mở. Danh mục đã dùng thì ngừng sử dụng, không xóa vật lý.

Frontend có menu Quản lý kiểm kê, guard route và màn danh mục. Danh sách đợt và chi tiết đợt đã mở ở Phase 03. Dashboard và báo cáo đã có số liệu ở Phase 05.

Import Excel, ảnh và cột `import_batches.inventory_session_id` đã làm ở Phase 04.

## Phase 06 — QA

Đối chiếu yêu cầu với source và test:

| Hạng mục | Tình trạng |
| --- | --- |
| Danh mục, đợt, dòng, công thức, quyền, import, export, ảnh, quy trình, dashboard, báo cáo | Đã triển khai. Sau gallery, PHPUnit kiểm kê 49 test, 473 assertion. Toàn bộ `phpunit.xml` 182 test, 1290 assertion |
| UAT 36 tình huống trên trình duyệt | Chưa thực hiện. Không có grant kiểm kê và không tạo role mới |
| Typecheck riêng file kiểm kê | Hết lỗi sau khi sửa các lỗi phát hiện trong phase này |
| Typecheck toàn frontend | Còn lỗi ở module khác, có sẵn trước kiểm kê |
| Production build | Đã build xong |
| Hiệu năng 500, 2.000, 10.000 dòng | Đã đo API. Chưa đo vẽ lưới |
| Deploy production | Chưa làm. Source kiểm kê chưa commit |

Sửa trong phase này: trần đọc Excel từ dòng 10.000 lên 10.005 để đủ 10.000 dòng dữ liệu, và các lỗi type/lint của trang kiểm kê.

Phase 06A thay khóa `sp_getapplock` của import kiểm kê bằng lease trong `import_batches.options`. Job kiểm kê `tries = 0`, `retryUntil` 8 giờ, `timeout` 7200, vẫn queue `imports`. Worker thứ hai thấy lease còn hạn thì `release(45)`, không đợi hết job. `retry_after` mặc định 90 không đổi. Job giá mua không đổi. Đọc Excel nằm ngoài transaction. Ghi preview và confirm chỉ chạy khi token lease còn khớp.

Resource ngoài đợt của user có function trả 404, cùng với id không tồn tại. Thiếu function vẫn 403 trước khi đọc id. Export ảnh dùng subquery theo đợt, không nhét danh sách id vào `whereIn`. Form dòng lọc nhãn cách ly theo nhóm hàng. Không tách type `PROPOSED_ACTION`.

`composer audit` sau khi nâng có chủ đích: không còn advisory. `laravel/framework` v12.75.0, `phpoffice/phpspreadsheet` 5.12.0, `guzzlehttp/guzzle` 7.17.2, `symfony/yaml` v8.1.13. Không nâng major Laravel và không đổi PHP. Không có migration mới.

## Phase 06B — kiểm chứng

Lease vẫn 180 giây, đồng hồ là `now()` của ứng dụng. `owned()` kiểm tra token và ghi trong cùng transaction có `lockForUpdate`. Đọc Excel nằm ngoài transaction. `IOFactory::load` không heartbeat được; đo workbook 10.000 dòng mở trong 3,2 giây trên máy này. Job hết hạn queue gọi `failed()` và `releaseExpiredLease`: preview còn dở thành `failed`, confirm chưa ghi dòng nào trở về `preview_ready`, confirm đã có dòng `imported` thì đóng `completed` và không ghi lại. Lease còn hạn thì không đụng batch.

Hai process PHP trên SQL Server đã chứng minh: claim thứ hai bị chặn bởi khóa dòng, lease còn hạn trả `busy`, lease hết hạn được nhận bằng token mới, token cũ không chạy callback, process bị `proc_terminate` thì khóa SQL được nhả. Chưa chạy đủ 15 tình huống đua trên hai connection, và chưa có worker Windows đang chạy để giết giữa chừng một import thật.

`npm run typecheck` exit 2. Lỗi do phần thêm `content-length` đã sửa. Không còn lỗi trong thư mục kiểm kê. Các lỗi còn lại nằm ở file không đổi so với `c791b34`, trừ dòng `fetch` sẵn có của BFF. `npm run build` chạy ở `F:\tmp\bateco-fe-build`, exit 0, 256 giây. Không xóa `.nuxt` của `npm run dev`. Thư mục build tạm vẫn còn và `node_modules` của nó là junction tới frontend. Gỡ junction trước khi xóa thư mục: `rmdir F:\tmp\bateco-fe-build\node_modules`. `npm run lint` exit 1, không có file kiểm kê trong danh sách lỗi.

`npm audit` sau nâng: 21 package, critical 0, high 2. Production còn high ở `tar` 7 vì parent mới nhất vẫn khóa `tar` 7. Dev còn high ở `@modelcontextprotocol/server`. Không override và không chạy `npm audit fix --force`. `nuxt` 4.7.1 vì 4.6.4 không build được, `zod` 4.6.6, đã gỡ `@unovis`. Build tách exit 0. `composer audit` vẫn không advisory. Node 25.8.1 không nằm trong engine của Nuxt 4.7.1.

UAT đăng nhập: BLOCKED. Bốn module kiểm kê có 30 function, 0 grant user và 0 grant chức vụ. Không tạo quyền và không giả lập đăng nhập. Dropdown trên trình duyệt chưa bấm được.

Ảnh Excel đã được chốt và triển khai: một hyperlink "Xem ảnh (n)" tới `/pmsx/inventory/sessions/{id}/images/{type}/{itemId}`. Origin là `PROCUREMENT_URL`. Gallery và file ảnh đi qua BFF. Thiếu cấu hình thì export có ảnh trả lỗi, không trỏ về Laravel. UAT trình duyệt của gallery chưa chạy. Inventory 49/473 và full suite 182/1290 PASS sau thay đổi này. Typecheck toàn frontend vẫn exit 2 vì lỗi baseline ngoài kiểm kê. Build tách exit 0.

## Ổn định hóa — 2026-12-05

Node kiểm thử là 24.23.0 tại `F:\tmp\node24\node-v24.23.0-win-x64`, npm 11.21.3. Engine Nuxt `^22.22.3 || ^24.15.0 || >=26`. `npm ci` trên bản copy không báo `EBADENGINE`. Build exit 0, 49,7 giây. Nitro khởi động và gallery chưa đăng nhập đặt cookie `procurement_return` rồi 302 về cổng Bateco. Node 25 của máy không bị gỡ.

Override `tar` 8.1.3 đã thử và đã gỡ vì không tương thích với `@mapbox/node-pre-gyp`. Lockfile trở lại `tar@7.5.24`. `@modelcontextprotocol/server` giữ 2.4.0 trong dải parent. Audit sau khi gỡ, Node 24.23.0: full critical 0, high 1, moderate 18, low 1. Production critical 0, high 1, moderate 12, low 1. High còn lại là `tar`. Typecheck exit 2, 48 lỗi, 10 file ngoài kiểm kê, ghi ở `FRONTEND_BASELINE_DEBT.md` với trạng thái `BASELINE_DEBT_ACCEPTED`. Lint exit 1, 1129 errors, 7 warnings.

Worker Windows thật trên queue `inventory-recovery-test`: preview thành `preview_ready`, lease còn hạn không bị worker khác ghi, sau 180 giây worker mới nhận lại, token cũ không ghi, confirm lần hai không thêm dòng. Giết process trước khi job nhận batch thì job vẫn nằm trên queue test. Chưa giết được process đúng lúc đang đọc Excel vì job kết thúc trước `taskkill`. Không đụng queue `imports` và không đụng job giá mua.

Export sau gallery, cả hai sheet: 500 dòng 2,8 giây, 295.045 byte; 2.000 dòng 3,9 giây, 408.373 byte; 10.000 dòng 15,3 giây, 1.285.608 byte, đỉnh process 322 MB. Mỗi lần một query ảnh và một lần tra user. Ô sổ của người không có quyền sổ là trống. Path ảnh private không có trong XML workbook.

Grant kiểm kê vẫn 0 user và 0 chức vụ. UAT đăng nhập chưa chạy.

## Đóng cổng — 2026-12-05

`tar@8.1.3` không tương thích với `@mapbox/node-pre-gyp` trên Node 24.23.0. Override đã gỡ. `tar` về 7.5.24. High production trở lại 1. Không có bản vá vừa tương thích vừa hết advisory.

Worker test trên queue `inventory-recovery-test` đã bị dừng sau khi claim. Preview PID 24948 và 16768 còn `processing`. Confirm PID 26368 còn `confirming`, 0 dòng `imported`, số sổ seed 12,5 và audit không tăng. Book preview PID 26500 còn `processing`. `DB_QUEUE_RETRY_AFTER` đang là 330, nên chờ 182 giây qua lease 180 vẫn chưa giao lại job. Chờ đúng 335 giây thì worker mới đưa batch preview `2de3473e-99b4-471a-b1af-f0847829fb04` về `preview_ready`, 4000 dòng preview, 0 dòng hàng, job hết. Cửa sổ sau commit và trước ACK không bắt được. Job giá mua không bị dispatch. Batch và job test đã xóa.

Export synthetic 2.000 dòng, 1.000 dòng có metadata ảnh, mỗi dòng đó hai ảnh, không có file binary: 6,5 giây khi có quyền sổ, 1 query ảnh, 1 lần tra user, 1.000 hyperlink, không có path private. Bản không quyền sổ không chứa số sổ.

UAT đăng nhập 53 case, tất cả BLOCKED. Gallery chưa PASS. Kết luận NO_GO / UAT_BLOCKED.

## Chưa xong trước go-live

UAT đã đăng nhập chưa chạy, gồm gallery trên trình duyệt. Hướng dẫn cấp quyền và lệnh Node 24 nằm ở `UAT_SETUP.md`. Typecheck exit 2 và lint exit 1 là nợ đã hoãn, không phải PASS. Source kiểm kê và lockfile chưa commit. Dev server đang chạy vẫn là Node 25 và `.nuxt` lệch. Tắt đúng terminal đó rồi chạy lại bằng Node 24. Không bắt đầu Phase 06C từ tài liệu này.

## Resume bởi Claude Code — 2026-12-05 chiều

Cursor hết token giữa Phase 06B. Claude Code tiếp quản, không làm lại Phase 01–06A. Chi tiết và evidence: `AGENT_HANDOVER.md`, `TEST_REPORT.md` mục "Resume bởi Claude Code".

- Trạng thái process và SQL đã khôi phục: không còn blocking, không còn open transaction, bảng `jobs` rỗng.
- Worker recovery A, C, D, E: PASS (VERIFIED_BY_CLAUDE). B: PASS (VERIFIED_BY_CURSOR).
- Sửa hai lỗi frontend do người dùng báo:
  - BFF đặt `content-length: 0` cho JSON, làm `res.data` undefined trên mọi trang AG Grid. File sửa: `frontend/server/routes/api/[...path].ts`.
  - `USelect` có option `value: ''` ở 4 trang kiểm kê. Thêm `frontend/app/utils/selectEmpty.ts`.
- Build cô lập Node 24.23.0 sau các sửa: exit 0. Nitro smoke PASS.
- `npm audit` vẫn high 1 (`tar`). Ngoại lệ chưa được duyệt.
- Không có migration mới. Backend không đổi source, nên không chạy lại PHPUnit.

Release gate: NO_GO. SECURITY_BLOCKED và UAT_BLOCKED. WORKER_RECOVERY đã gỡ.

## Phase 06B+ — audit chức năng và nâng cấp giao diện — 2026-12-05 tối

- Audit toàn bộ màn → API → bảng: `FUNCTIONAL_AUDIT_REPORT.md`. Không có lời gọi tới route không tồn tại.
- Import Excel đã có từ trước ở tab "Nhập Excel". Thêm nút ở header chi tiết đợt và sửa wizard chạy được khi thiếu quyền theo dõi/xem lỗi (BUG-06BP-01, 02).
- Dashboard viết lại: lọc kho/đợt, KPI có liên kết, cảnh báo, tiến độ, trạng thái dòng, HSD, đề xuất, bảng đợt đang chạy. Backend thêm tham số lọc tùy chọn và trường mới, không đổi schema. Spec: `DASHBOARD_DESIGN_SPEC.md`.
- Báo cáo, chi tiết đợt, danh sách đợt, xác nhận: nâng cấp theo `UI_UX_ENHANCEMENT_REPORT.md`.
- File báo cáo xuất và lịch sử đợt hiện nhãn thay cho mã.
- Kiểm tra: PHPUnit 50/502 PASS, lint sạch, typecheck không lỗi mới, build Node 24 PASS, smoke PASS. Giao diện: VISUAL_VERIFICATION_PENDING.
- Không commit, không migration, không đổi permission seed hay shared component.

Release: MANUAL_UAT_BLOCKED. Ngoại lệ `tar` vẫn chờ duyệt. Không mở Phase 06C.
