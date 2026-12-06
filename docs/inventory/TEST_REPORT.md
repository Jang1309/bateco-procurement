# Báo cáo kiểm tra

## Phase 0 — 2026-12-04

Đã đọc biểu mẫu Excel. Không chạy PHPUnit hay migrate ở phase đó.

## Phase 02 — 2026-12-04

Đã chạy:

- `php artisan migrate --force`. Migration `2026_12_04_160000_create_inventory_tables` hoàn thành trên connection `procurement`.
- `php artisan db:seed --class=InventoryLookupSeeder` hai lần. Kết quả: 9 nhóm, 54 giá trị, 0 dòng trùng. Decimal số lượng là `decimal(18,6)`.
- `php artisan db:seed --class=AuthorizationSeeder`. Bốn module kiểm kê có trong bảng `modules`, 30 function đang bật. Grant user và grant chức vụ cho các module này bằng 0.
- `php vendor/bin/phpunit tests/Unit/Inventory`: 9 tests, 38 assertions, OK. Gồm luật mù sổ sách và request catalog không có token trả 401.
- `php vendor/bin/pint --dirty` trên các file PHP vừa sửa.

Chưa chạy:

- `nuxt typecheck` lần đầu thiếu `tsconfig.json` ở frontend. Đã thêm file tham chiếu chuẩn của Nuxt. Lần chạy sau không trả kết quả trong hơn 10 phút, nên không ghi PASS cho typecheck.
- `nuxt build` chưa chạy.
- Chưa bấm thử CRUD danh mục trên trình duyệt. API ghi cần token và quyền `INVENTORY_CATALOG`, hiện chưa có user nào được cấp module này.

## Phase 03 — 2026-12-05

Đã chạy `php vendor/bin/phpunit tests/Unit/Inventory`: 23 tests, 131 assertions, OK. Gồm công thức hóa chất, null khác 0, biên hạn dùng, CRUD đợt, thành viên, số lượng thiết bị, lookup sai nhóm, gán trường bị cấm, ẩn sổ với người đếm, IDOR khác đợt, xung đột version 409, khóa đợt hoàn thành, và request không token trả 401.

Chưa chạy `nuxt typecheck` và `nuxt build`. Chưa bấm thử danh sách đợt, form dòng và form kiểm đếm trên trình duyệt. Các màn này cần token và quyền `INVENTORY_SESSION`, hiện seeder không cấp quyền đó cho user nào.

## Phase 04 — 2026-12-05

Đã chạy migration `2026_12_05_080000_add_inventory_session_id_to_import_batches` trên connection `procurement`.

Đã chạy `php vendor/bin/phpunit tests/Unit/Inventory`: 33 tests, 265 assertions, OK. Phần mới gồm hai sheet, hơn 500 dòng, date serial, mã có số 0 đầu, confirm lặp, retry job, sai kho, sai đợt, mã Bravo ambiguous, sổ bằng 0, ô trống không ghi đè, chặn tải file gốc và lỗi batch khi không đủ quyền sổ, export có và không có số sổ, 30 và 26 cột, công thức đúng vị trí, file giả MIME, path traversal, ảnh khác đợt, và regression `purchase_goods_price`.

`php vendor/bin/pint --dirty` đã chạy sau các file PHP của phase này.

Chưa chạy `nuxt typecheck`, `nuxt build`, và chưa bấm wizard import hay upload ảnh trên trình duyệt. BFF đã chuyển thêm `Content-Disposition` và `Content-Length`; multipart vẫn đọc body dạng binary như trước.

## Phase 05 — 2026-12-05

Đã chạy `php vendor/bin/phpunit tests/Unit/Inventory`: 40 tests, 354 assertions, OK. Phần mới gồm transition hợp lệ và không hợp lệ, tự duyệt, đếm lại, gửi đợt, hoàn thành, hủy, sửa sổ trên dòng đã duyệt, khóa sau hoàn thành với đếm và import, che audit, phạm vi dashboard, phạm vi báo cáo, và xuất báo cáo không lộ số sổ. `php vendor/bin/pint --dirty` đã chạy.

Chưa chạy `nuxt typecheck`, `nuxt build`, và chưa đăng nhập để bấm dashboard, báo cáo hay màn xác nhận. Seeder không cấp quyền kiểm kê cho user nào.

## Phase 06 — 2026-12-05

`composer validate --no-check-publish` hợp lệ. `php artisan about`: Laravel 12.54.1, PHP 8.5.12, môi trường local, queue database, database sqlsrv. `php artisan route:list --path=inventory`: 130 route, mỗi API có bản `/api` và `/mobile/api`. `php artisan migrate:status --database=procurement`: mọi migration đã Ran, gồm hai migration kiểm kê. Không chạy migrate mới.

`php artisan test`: 173 passed, 1171 assertions, 59,26 giây. Lần này chạy trước khi sửa trần dòng Excel. Sau sửa trần, `php vendor/bin/phpunit tests/Unit/Inventory`: 40 tests, 354 assertions, OK, 36,87 giây. Trong 40 test có `test_purchase_goods_price_import_contract_stays_intact`.

`npm run lint` toàn frontend: 1146 vấn đề, phần lớn có sẵn ở module khác. `npx eslint app/pages/pmsx/inventory app/utils/inventoryLines.ts`: exit 0 sau khi sửa các lỗi trong thư mục kiểm kê.

`npm run typecheck`: exit 2. Không còn lỗi trong `app/pages/pmsx/inventory` hay `app/utils/inventoryLines.ts`. Lỗi còn lại nằm ở goods request, quotation, supplier, CommonModal, BFF và SSO callback. Không tắt typecheck và không thêm `any` để giấu.

`npm run build`: exit 0, khoảng 183 giây. Nitro báo build complete, tổng 19,5 MB. Có cảnh báo chunk client lớn hơn 500 kB. Chunk lớn nhất khoảng 2,4 MB.

`composer audit` lúc đầu của phase: 88 advisory, 13 package. Sau Phase 06A, `composer audit` exit 0. `npm audit --omit=dev` chưa chạy lại: lần trước critical 7, high 13, moderate 12, low 2.

## Phase 06A — 2026-12-05

`php vendor/bin/phpunit tests/Unit/Inventory`: 46 tests, 412 assertions, OK, 34,6 giây. `php vendor/bin/phpunit`: 179 tests, 1229 assertions, OK, 71,3 giây. Trong đó có `test_purchase_goods_price_import_contract_stays_intact`.

Phần mới gồm lease còn hạn trả `busy` và không tạo dòng, lease hết hạn nhận lại đúng một lần, confirm lặp không nhân dòng, hoàn thành bị chặn khi batch còn `processing`, 100 dòng trống rồi có dữ liệu, dòng chỉ có công thức không được nhập, sheet vượt dòng 10.005 thành `failed`, sửa một phần hóa chất và thiết bị, phân trang sổ bằng SQL, báo cáo hạn dùng với 10.001 dòng trả đúng dòng cuối, export báo cáo chứa tên đó, user ngoài đợt nhận 404, user không có function nhận 403.

`npm run typecheck`: exit 2. Không có lỗi trong `app/pages/pmsx/inventory` hay `app/utils/inventoryLines.ts`. Lỗi còn lại nằm ở module khác. `npm run build` không chạy lại trong phase này vì `npm run dev` đang dùng thư mục build. `composer validate` hợp lệ. `composer check-platform-reqs` đạt. Không có migration mới. Chưa đăng nhập để bấm UAT. Chưa mở hai connection SQL Server.

Đo trên PHP CLI, SQL Server local, một process, transaction được rollback. Sau đo, không còn kho tên `Bench`.

| Dòng | List 50 dòng | Query list | Thống kê | Export | Query export | Preview | Confirm |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 500 | 183 ms | 7 | 102 ms | 11,5 s | 530 | 2,4 s, 500 dòng | 2,7 s |
| 2.000 | 107 ms | 7 | 59 ms | 18,8 s | 2.030 | 9,0 s, 2.000 dòng | 8,7 s |
| 10.000 | 343 ms | 7 | 237 ms | 77,3 s | 10.030 | 36,5 s, 9.995 dòng | 30,1 s |

Bộ 10.000 dòng được đo trước khi nâng trần đọc. Preview khi đó nhận 9.995 dòng vì dữ liệu bắt đầu ở dòng 6 mà trần cũ là dòng 10.000. Sau khi nâng trần lên dòng 10.005, đọc riêng workbook 10.000 dòng trả đủ 10.000 dòng trong 1,9 giây. Chưa đo lại confirm sau sửa. Bộ nhớ đỉnh của process ở mốc 10.000 dòng là 340 MB. Export 10.000 dòng làm đỉnh tăng thêm khoảng 214 MB.

Chưa đo thời gian vẽ lưới trên trình duyệt đã đăng nhập. UAT 36 tình huống chưa thực hiện. Chi tiết ở `UAT_CHECKLIST.md` và `SECURITY_REPORT.md`.

## Phase 06B — 2026-12-05

`php vendor/bin/phpunit tests/Unit/Inventory`: 48 tests, 434 assertions, OK, 110,7 giây, bộ nhớ 108 MB. Thêm `test_queue_give_up_does_not_leave_a_stale_batch_open` và `test_two_sql_server_connections_fence_the_same_batch`. `php vendor/bin/phpunit`: 181 tests, 1251 assertions, OK, 32,8 giây, bộ nhớ 134 MB. Trong đó có contract import giá mua.

Đua SQL Server dùng một batch được commit rồi xóa trong `tearDown`, cộng một process PHP thứ hai. Claim thứ hai đợi khóa dòng hơn 1,5 giây rồi nhận `skip`. Lease còn hạn trả `busy`. Lease hết hạn nhận token mới. `owned()` với token cũ không chạy callback. Process giữ khóa bị `proc_terminate` thì connection còn lại lấy được dòng trong hạn `LOCK_TIMEOUT` 8 giây.

Đo trong transaction và rollback, không để lại kho đo. Export chỉ sheet hóa chất. Query `inventory_attachments` đếm bằng `DB::listen`. Không có user đếm trên dòng nên identity không bị gọi.

| Dòng | List | Sổ, trang 1 | Báo cáo | Export | Byte export | Query ảnh | Đọc workbook | Preview | Confirm | Bộ nhớ đỉnh |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 500 | 128 ms | 56 ms | 183 ms | 6,2 s | 293.849 | 1 | 243 ms | 2,2 s | 3,9 s | 104 MB |
| 2.000 | 163 ms | 18 ms | 227 ms | 9,7 s | 515.442 | 1 | 1,1 s | 9,6 s | 10,7 s | 150 MB |
| 10.000 | 426 ms | 51 ms | 1,0 s | 24,0 s | 1.697.591 | 1 | 3,2 s | 35,4 s | 62,3 s | 372 MB |

Preview và confirm 10.000 dòng đều trả `valid_rows` 10.000. Không cắt báo cáo. Không tải binary ảnh. Đọc workbook 3,2 giây, thấp hơn lease 180 giây. Chưa tạo file cố ý mở lâu hơn 180 giây.

`npm run typecheck` exit 2, khoảng 21 giây sau lần sửa. `npm run build` ở bản copy `F:\tmp\bateco-fe-build`, exit 0, 256.581 ms, Nuxt 4.4.5, tổng output 23,7 MB. Cảnh báo sourcemap của Tailwind và polyfill, không có lỗi build. `npm run lint` exit 1. Không có đường dẫn kiểm kê trong kết quả lint. UAT đăng nhập không chạy.

## Ảnh gallery — 2026-12-05

Quyết định D19 đã được triển khai. `test_gallery_and_workbook_link_one_frontend_page_per_line` và `test_export_hides_book_numbers_unless_both_book_permissions_are_present` PASS. Hyperlink là native của PhpSpreadsheet, chữ "Xem ảnh (n)", một URL cho mỗi dòng, origin `http://frontend.test` trong test. Không có URL Laravel, token, hay path đĩa. Gallery của người có quyền sổ không chứa `book_quantity`. Người ngoài đợt nhận 404, người không có function nhận 403, attachment không thuộc dòng nhận 404. Đợt `completed` vẫn xem được và không xóa được ảnh. Query attachment của export hai ảnh vẫn là 1. UAT trình duyệt chưa chạy.

Inventory trước đợt ổn định hóa: 49 tests, 474 assertions, OK, 50,5 giây, 118 MB. Full suite: 182 tests, 1291 assertions, OK, 63 giây, 152 MB.

## Ổn định hóa Node 24 — 2026-12-05

Node 24.23.0, npm 11.21.3, thư mục `F:\tmp\bateco-fe-n24`. `npm ci` exit 0, không `EBADENGINE`. `npm audit` exit 1 vì còn moderate và low: full critical 0, high 0, moderate 18, low 1. Production critical 0, high 0, moderate 12, low 1. `npm run typecheck` exit 2, 48 lỗi, không file kiểm kê. `npm run lint` exit 1, 1129 errors, 7 warnings, không đường dẫn kiểm kê. `npm run build` exit 0, 49,7 giây. Nitro `127.0.0.1:3456` trả 302, cookie `procurement_return` HttpOnly, không có token trên URL.

Export sau gallery, rollback trong PHPUnit, cả hai sheet, hai hyperlink vì chỉ dòng đầu mỗi sheet có metadata ảnh. Không tạo file ảnh binary.

| Dòng | Hóa chất | Thiết bị | Hyperlink | Export | Byte | Query ảnh | Tra user | Đỉnh process |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 500 | 250 | 250 | 2 | 2,8 s | 295.045 | 1 | 1 | 102 MB |
| 2.000 | 1.000 | 1.000 | 2 | 3,9 s | 408.373 | 1 | 1 | 142 MB |
| 10.000 | 5.000 | 5.000 | 2 | 15,3 s | 1.285.608 | 1 | 1 | 322 MB |

Ô Q6 và L6 của người có quyền sổ là 987654,321. Cùng ô của user chỉ có `EXPORT` là null. XML workbook không chứa path `SECRET-PROBE-PATH`. Đỉnh bộ nhớ là đỉnh process sau từng mốc trong cùng một lần chạy, nên mốc sau gồm cả mốc trước.

Worker `queue:work database --queue=inventory-recovery-test --once` trên một batch test đã xóa sau khi chạy. Preview 2 giây thành `preview_ready`. Worker thứ hai khi lease còn hạn không đổi token. Sau 180 giây worker mới đưa batch về `preview_ready` và token cũ không ghi được. Confirm tạo 1 dòng, confirm lần hai vẫn 1 dòng, status `completed`. Giết PID worker trước khi status sang `processing` thì job còn trên queue test. Không giết được đúng lúc đang đọc file. Không dispatch job giá mua.

`php vendor/bin/phpunit tests/Unit/Inventory` trong lúc file đo tạm còn được nạp: 50 tests, 501 assertions, OK, 1 phút 47 giây. File đo đã xóa sau đó. `php vendor/bin/phpunit` sau khi xóa file đo: 182 tests, 1291 assertions, OK, 8 phút 55 giây, 152 MB. `composer audit` không advisory.

## Đóng cổng — 2026-12-05

Đoạn audit high 0 ở trên là trước khi gỡ override `tar`. Trên Node 24.23.0, `tar.create` của 8.1.3 trả Promise và không gọi callback mà `@mapbox/node-pre-gyp` truyền vào. `tar.extract` trả Promise, không còn là stream. Lệnh `package` của parent treo sau khi in `packing`. Override đã gỡ bằng `npm install` của Node 24. `npm ls` còn `tar@7.5.24` dưới `@mapbox/node-pre-gyp@2.0.3` và `@modelcontextprotocol/server@2.4.0`. Audit sau khi gỡ: full critical 0, high 1, moderate 18, low 1. Production critical 0, high 1, moderate 12, low 1. Không chạy suite PHPUnit lại vì source nghiệp vụ không đổi.

Worker, queue `inventory-recovery-test`, file test đã xóa sau khi chạy.

| Case | Kết quả |
| --- | --- |
| W01 | PID 24948 và PID 16768 bị dừng khi status còn `processing`. Job đã tồn tại. |
| W02 | PID 26368 bị dừng khi status còn `confirming`. Dòng `imported` vẫn 0. |
| W03 | NOT_RUN. Không thấy trạng thái đã commit trong lúc job còn trên queue. |
| W04 | Sau 335 giây, worker mới đưa batch `2de3473e-99b4-471a-b1af-f0847829fb04` về `preview_ready`. |
| W05 | Lúc dừng confirm: 1 dòng seed, book 12,500000, audit import 0. Preview phục hồi ghi 4000 dòng preview và 0 dòng hàng. |
| W06 | Chờ 182 giây thì batch còn `processing` vì job vẫn bị reserve. Sau 335 giây batch preview không còn kẹt. |
| W07 | Trong lúc `processing`, complete trả 422, đợt vẫn `pending_review`. |
| W08 | PID 26500 bị dừng khi preview sổ còn `processing`. Chưa chờ 335 giây cho riêng job sổ. |
| W09 | `DB_QUEUE_RETRY_AFTER` là 330. Chờ 335 giây, dài hơn lease 180, worker chạy tiếp 9 giây và DONE. |
| W10 | Không có job `ProcessPurchaseGoodsPriceImportJob`. Queue `imports` không bị thêm job. |

Export synthetic, không phải dữ liệu vận hành: 1.000 hóa chất và 1.000 thiết bị. 500 dòng đầu mỗi sheet có 2 dòng metadata ảnh, tổng 2.000 attachment, không tạo file ảnh. Có quyền sổ: 6,544 giây, 421.315 byte, đỉnh 128 MB, 1 query ảnh, 1 lần tra user, 500 hyperlink hóa chất cột W và 500 hyperlink thiết bị cột S, chữ `Xem ảnh (2)`, ô Q6 và L6 là 987654,321. Không quyền sổ: 7,274 giây, ô sổ trống, XML không có `987654` và không có `SECRET-PROBE-PATH`. Không có `token=`. Transaction đã rollback.

## Resume bởi Claude Code — 2026-12-05 chiều

### Lỗi trang `Cannot destructure property 'items' of 'res.data' as it is undefined`

Người dùng báo lỗi trên các trang danh sách (AG Grid, `frontend/app/composables/useAgGrid.ts:506`). Nguyên nhân nằm ở BFF `frontend/server/routes/api/[...path].ts`, đoạn thêm ở Phase 06B để chuyển tiếp header tải file: `Number(upstream.headers.get('content-length'))` với header vắng mặt là `Number(null) === 0`, là số hữu hạn, nên BFF đặt `content-length: 0`. `php artisan serve` không gửi `Content-Length` cho JSON (`curl -D - http://localhost:8000/api/` không có header này), nên trình duyệt nhận body rỗng. Nhánh JSON còn serialize lại body, nên độ dài upstream không bao giờ đúng cho JSON.

Sửa: chỉ chuyển `content-length` khi header có thật, là số nguyên, response không phải JSON và upstream không có `content-encoding`. Không đổi code nghiệp vụ.

| Kiểm | Kết quả | Evidence |
| --- | --- | --- |
| BFF dev sau sửa, `GET /api/inventory/sessions` chưa đăng nhập | 401 JSON đủ body, `content-length: 340` do h3 tự tính | `curl -6 -D -` |
| ESLint file đã sửa, Node 24 | exit 0 | `npx eslint "server/routes/api/[...path].ts"` |
| Build cô lập sau sửa, Node 24.23.0 | exit 0, 153 s | `F:\tmp\claude-06b\build-after-bff-fix.log` |
| Nitro production, cổng 3477 | `/` 302; gallery 302, `procurement_return` HttpOnly SameSite=Lax, không token trong URL; `/api/...` 401 JSON đủ body, `Content-Length: 279`. PID 11872 đã dừng, cổng đóng | VERIFIED_BY_CLAUDE |
| Trang có đăng nhập trên trình duyệt | NOT_RUN. Cần người dùng tải lại trang để xác nhận | — |

Build trước đó của Cursor (`tar7`) không còn khớp source vì file BFF đã đổi; build ở dòng trên thay thế nó.

### Lỗi `A <SelectItem /> must have a value prop that is not an empty string`

Người dùng báo trên `/pmsx/inventory/reports`. Reka UI (dưới `USelect` của Nuxt UI) không cho `SelectItem` có `value: ''`. Cùng mẫu này có ở 4 trang kiểm kê: 6 bộ lọc của `reports.vue`, bộ lọc trạng thái của `sessions/index.vue`, lựa chọn "—" của ô danh mục trong form dòng ở `sessions/[id].vue` và `sessions/[id]/count.vue`.

Sửa: thêm `frontend/app/utils/selectEmpty.ts` (`SELECT_EMPTY = '__empty__'`, `toSelectValue`, `fromSelectValue`). Option "Tất cả"/"—" dùng giá trị đại diện; state của trang vẫn giữ `''`, nên tham số gửi API và payload lưu dòng không đổi (ô trống vẫn là trống, không thành 0).

| Kiểm | Kết quả |
| --- | --- |
| `grep "value: ''"` trong `pages/pmsx/inventory`, `components/inventory` | Không còn |
| ESLint 5 file | exit 0, 0 cảnh báo |
| `nuxt typecheck` | exit 2, 48 lỗi, đúng baseline; 0 lỗi ở file kiểm kê |
| Mở trang đã đăng nhập trên trình duyệt | NOT_RUN, cần người dùng tải lại trang |

### Worker recovery — Claude Code

Harness test-only, không nằm trong source ứng dụng: `F:\tmp\claude-06b\recovery.php`, `recovery-a.php`, `barrier-a-worker.php`. Mỗi run có queue riêng `inventory-recovery-test-<run>`, fixture riêng, tự dọn trong `finally`. Precheck: 0 job giá mua, 0 session SQL có open transaction. `DB_QUEUE_RETRY_AFTER` 330, lease 180; chờ thật bằng đồng hồ, không sửa `reserved_at`. Không dispatch job giá mua; queue `imports` 0 job trước và sau.

| Case | Cursor evidence | Claude evidence | Status |
| --- | --- | --- | --- |
| A. Kill trước commit confirm | Kill khi `confirming`, sau đó recovery bị chặn bởi worker E suspend giữ transaction; không kết luận | Run `caf68fdd36`, batch `36fdc7d5-9d9f-445c-8e45-937888f189d3`, worker PID 18144. Barrier `QueryExecuted` sau INSERT thứ 1000, Laravel `transactionLevel=1`, 1000 dòng chỉ thấy qua NOLOCK. Kill 14:39:34. Sau kill: `confirming`, 0 dòng `imported` đã commit, 0 item, 0 audit, session SQL của PID đã mất, job 51 còn reserve. Chờ 329 s. Worker PID 3228 recover 11,8 s: `completed`, 3000 item, 3000 tên khác nhau, audit `items_imported` 1. Dispatch confirm lần nữa: vẫn 3000 item, audit 1. Verdict tự động FAIL chỉ vì phép DMV đọc nhầm session queue (`sqlsrv`, open_tran 0). Run `caa981000d` (PID 12820) lặp lại barrier với DMV đã sửa: PID có 2 session, session `procurement` `open_transaction_count=1`, 1000 dòng chưa commit, sau kill 0 dòng commit. Phần recovery của run này chạy xong (log worker: DONE 13 s, redispatch DONE 1 s) nhưng JSON không ghi được vì lỗi dọn dẹp, xem dưới | PASS (VERIFIED_BY_CLAUDE, ghép hai run) |
| B. Commit xong, chưa ACK | Barrier trong `DatabaseJob::delete`, kill, redelivery: `completed`, 5 item, audit 1 | Không chạy lại | PASS (VERIFIED_BY_CURSOR) |
| C. Import sổ | Kill khi `processing`, preview phục hồi; chưa confirm | Run `cc669579f2`, PID 16900 kill 14:30:35 khi `processing`, 0 dòng preview. Sau recovery: `preview_ready`, 2 valid, 1 skipped (ô trống), 6000 invalid. Confirm: `completed_with_errors`; sổ 12,5→9,5; null→0 (không còn null); 7 giữ 7 vì ô trống; `full_package_quantity` 3/4/null không đổi; trạng thái dòng vẫn `pending`; audit dòng 2, audit batch 1. Confirm lần nữa: audit vẫn 2/1, sổ không đổi | PASS (VERIFIED_BY_CLAUDE) |
| D. Hoàn thành đợt | 422 khi import chạy; sau đó `completed` | Run `cc669579f2`: trong lúc batch E `processing`, `complete` trả 422 "An import is still writing data", đợt vẫn `pending_review`. Sau recovery: `completed` | PASS (VERIFIED_BY_CLAUDE) |
| E. Vượt lease 180 s | Worker suspend khi đang trong transaction, gây chặn khóa; exit code mơ hồ | Run `cc669579f2`, PID 28580 `NtSuspendProcess` lúc 14:30:42 khi `processing`, 0 dòng, `open_transaction_count=0`, lease tới 14:33:42. Sau 331 s worker mới nhận job, batch `preview_ready` 10.000 dòng (id 134440–144439), token đã xóa. Resume worker cũ: tự thoát, exit 0, không ghi; id dòng không đổi; job `release(45)` sau đó chạy lại vẫn không đổi dòng | PASS (VERIFIED_BY_CLAUDE) |

Ghi chú rủi ro từ log của Cursor: nếu một worker bị treo ngay trong transaction ghi (không phải lúc đọc Excel), khóa dòng của nó chặn worker khác (`LCK_M_U`) cho tới khi process chết. Lease không gỡ được trường hợp này; SQL Server gỡ khi connection đóng. Process bị kill thì khóa được nhả (đã thấy ở A).

Sự cố trong lúc test: run `caa981000d` tạo kho test `CAA981000D` (id 963, active). Trong lúc harness chạy, user id 9 tạo đợt `KK-CAA981000D-202612-001` (id 1005, "đợt 1", `draft`) trên kho đó qua giao diện và xuất Excel 2 lần. Phần dọn dẹp xóa xong batch, đợt test, dòng và job của run, nhưng không xóa được kho vì FK `fk_inv_sessions_warehouse`. Claude không xóa đợt 1005 vì không phải fixture của mình. Kho 963 và đợt 1005 còn lại chờ người dùng quyết định. Sau sự cố này Claude không chạy thêm harness ghi DB trong lúc người dùng đang thao tác trên cùng DB dev.

## Phase 06B+ — audit chức năng và nâng cấp giao diện — 2026-12-05 tối

| Kiểm tra | Lệnh / evidence | Kết quả |
| --- | --- | --- |
| PHPUnit kiểm kê | `php artisan test tests/Unit/Inventory` | 50 passed, 502 assertions (trước: 49 / 473). Test mới: lọc dashboard trong phạm vi thành viên |
| ESLint | `eslint --fix` trên trang, component, util kiểm kê | 0 lỗi, 0 cảnh báo |
| Typecheck | `nuxt typecheck` | 48 lỗi, bằng baseline. 0 lỗi trong file kiểm kê |
| i18n | Script đối chiếu khóa `inventory.*`/`nav.*` trong code với `vi.json`, `en.json` | 0 khóa thiếu. 78 khóa mới mỗi ngôn ngữ, không sửa dòng cũ |
| Build | Node 24.23.0, `F:\tmp\bateco-fe-tar7`, source đồng bộ bằng `diff -rq` | exit 0, 37 s. Log `F:\tmp\claude-06b\build-06bplus.log` |
| Nitro smoke | `.output/server/index.mjs` cổng 3917, process đã dừng | `/pmsx/inventory/dashboard`, `/reports`, `/sessions?create=1`: 302 sang SSO, giữ `redirect`. `/api/inventory/dashboard/summary` không phiên: JSON `UNAUTHENTICATED` |
| Giao diện | Không có trình duyệt | VISUAL_VERIFICATION_PENDING |

Chi tiết: `FUNCTIONAL_AUDIT_REPORT.md`, `BUG_FIX_REPORT.md`, `FUNCTIONAL_TEST_MATRIX.md`.

### Bộ lọc cột danh sách đợt — 2026-12-05 tối

Thanh lọc riêng được thay bằng bộ lọc cột AG Grid. Test mới `test_session_list_applies_grid_column_filters_inside_membership`. PHPUnit kiểm kê 51 passed, 516 assertions. Lint sạch, typecheck 48 baseline, build Node 24 exit 0 (`F:\tmp\claude-06b\build-sessions-filter.log`). Lọc theo người tạo gọi dịch vụ Auth nên chưa có test tự động. Giao diện: VISUAL_VERIFICATION_PENDING.

### Bộ lọc cột danh mục kiểm kê — 2026-12-05 tối

Ô tìm kiếm và ô Trạng thái được thay bằng bộ lọc cột AG Grid cho tab Kho và tab Danh mục. Test mới `test_catalog_lists_apply_grid_column_filters`, gồm trường hợp tìm chuỗi có `%`. PHPUnit kiểm kê 52 passed, 525 assertions. Lint sạch, typecheck 48 baseline, build Node 24 exit 0 (`F:\tmp\claude-06b\build-catalog-filter.log`). Giao diện: VISUAL_VERIFICATION_PENDING.
