# Báo cáo bảo mật kiểm kê

Ngày: 2026-12-05. Môi trường: máy dev local, database `bateco_procurement`, Laravel 12.75.0, PHP 8.5.12. Không triển khai production.

## Kết luận

Chưa đủ điều kiện go-live. SECURITY_BLOCKED.

Cập nhật bởi Claude Code, 2026-12-05 chiều: `npm audit` đã chạy lại trên lockfile hiện tại sau rollback `tar` (Node 24.23.0, `F:\tmp\tar7-audit.json`, `F:\tmp\tar7-audit-prod.json`). Full: critical 0, high 1, moderate 18, low 1. Production: critical 0, high 1, moderate 12, low 1. High duy nhất là `tar@7.5.24`, exit 1, vẫn FAIL. Đánh giá ở `SECURITY_RISK_ASSESSMENT_TAR.md`: NO_COMPATIBLE_PATCH_AVAILABLE, SECURITY_EXCEPTION_PENDING_APPROVAL. Chưa ai phê duyệt. `composer audit` không advisory (`F:\tmp\composer-audit-now.json`). `retry_after` của queue database trên máy dev là 330 do `.env` (`DB_QUEUE_RETRY_AFTER=330`); mặc định trong `config/queue.php` vẫn 90 và không bị sửa.

Các kiểm soát trong source và PHPUnit chặn lộ số sổ, truy cập trái đợt và ghi sau khi khóa. UAT đã đăng nhập chưa chạy.

## Xác thực

| Việc | Kết quả | Mức |
| --- | --- | --- |
| API không có token | PHPUnit nhận 401 ở catalog, session, workflow và transfer | Đã kiểm bằng test |
| Token hết hạn, refresh, logout | Nằm ở Bateco Auth và BFF. Phase này không gọi lại các luồng đó | Chưa kiểm lại |
| Không có superuser runtime | `InventoryPhase02ContractTest` xác nhận user full access cũng không được tự cấp module kiểm kê | Đã kiểm bằng test |

## Phân quyền

Function được kiểm tra trước khi đọc id. User có function nhưng không thuộc đợt nhận 404, cùng kết quả với id không tồn tại. User thiếu function nhận 403 cho cả id có thật và id không tồn tại. `test_cross_session_access_is_rejected` kiểm tra dòng, đợt và sổ. Ảnh và batch import có test tương ứng. Không có đường admin bypass trong `InventoryAccessService`.

## Kiểm kê mù

Người có `COUNT` không nhận `book_quantity` dù đồng thời có quyền xem sổ. Test che trên chi tiết, danh sách, cập nhật, export, batch sổ, file gốc và audit. Tìm kiếm lịch sử không đọc `old_values` hay `new_values`. Export báo cáo bỏ hẳn cột khi không đủ quyền. Ô Excel được ghi kiểu chuỗi. Không có cột chênh lệch.

Chưa có test riêng cho từng kênh search/filter/sort của lưới và cho metadata phản hồi ngoài các payload đã assert. Quy tắc `rejectBookQuery` từ chối sort theo cột sổ. Đây là đã triển khai, chưa được bấm trên UI.

## Đầu vào

| Việc | Kết quả | Mức |
| --- | --- | --- |
| Lookup sai, ngày sai, mass assignment | `test_lookup_dates_and_mass_assignment_are_rejected` | Đã kiểm bằng test |
| Công thức Excel | Ô công thức bị bỏ qua khi đọc. Ô xuất dùng `TYPE_STRING` và `setPreCalculateFormulas(false)` | Đã triển khai |
| File giả, MIME | Ảnh chỉ JPEG, PNG, WebP. Test từ chối file không hợp lệ | Đã kiểm bằng test |
| SQL injection | Tìm kiếm escape `%`, `_`, `[` trước `LIKE`. Không nối chuỗi SQL thô cho từ khóa | Đã đọc source, chưa có payload tấn công riêng |
| XSS | Giá trị đưa vào Excel là chuỗi. UI Vue escape mặc định. Chưa có bài XSS trên trình duyệt | Chưa kiểm trên UI |

## Lưu trữ

Ảnh và file import dùng disk `local`, tên UUID, không ghi binary vào SQL. Audit ảnh không lưu `file_path`. Download đòi quyền và membership. Gallery và file của gallery cũng đòi `VIEW` rồi membership, trả `Cache-Control: private, no-store`, và không trả số sổ. Hyperlink Excel trỏ origin Nuxt, không chứa token hay path đĩa. `web.config` có rule phục vụ file vật lý dưới site nếu file tồn tại. File kiểm kê không nằm trong `public`. Trên máy này không có IIS để xác nhận rule đó ngoài source.

Chưa đo file mồ côi sau preview bị bỏ. Preview lưu file trên disk. Hết hạn preview có test không ghi dữ liệu. Dọn file hết hạn chưa được chạy trong phase này.

## Đồng thời

Version lệch trả 409 trong một transaction. Hoàn thành rồi đếm hoặc xác nhận import trả 423. Import đang `queued`, `processing` hoặc `confirming` chặn hoàn thành. Phase 06B đã mở hai process trên SQL Server cho claim, lease hết hạn và process bị giết. Chưa có test hoàn thành đua với upload ảnh.

## Phụ thuộc backend

`composer validate --no-check-publish` hợp lệ. `composer check-platform-reqs` đạt trên PHP 8.5.12. `composer audit` sau khi nâng: không còn advisory, exit 0.

Phiên bản đang cài: `laravel/framework` v12.75.0, `phpoffice/phpspreadsheet` 5.12.0, `guzzlehttp/guzzle` 7.17.2, `symfony/yaml` v8.1.13. Ràng buộc `composer.json` vẫn là `^12.0` và `^5.7`. Không nâng major Laravel và không đổi phiên bản PHP.

Trước khi nâng, audit ghi Laravel 12.54.1 còn CVE-2026-142610 và CVE-2026-142612 ở mức high, PhpSpreadsheet 5.7.0 còn CVE-2026-108357, CVE-2026-108358, CVE-2026-108359, CVE-2026-59931, CVE-2026-59932, CVE-2026-59933 ở mức high. Các mã đó không còn trong audit sau nâng. `symfony/yaml` v8.0.6 còn CVE-2026-109413 mức high và đã lên v8.1.13.

## Phụ thuộc frontend

`npm audit` trước khi sửa, Node 25.8.1, npm 11.11.0: 41 package bị ảnh hưởng, critical 7, high 14, moderate 18, low 2. Đếm riêng advisory gốc là 133, không cộng trùng theo chuỗi phụ thuộc. Production audit: 34 package, critical 7, high 13.

Đã gỡ `@unovis/ts` và `@unovis/vue` 1.6.7 vì không có import, không có module Nuxt và không có component chart dùng chúng. `maplibre-gl` đi theo hai gói đó nên cũng ra khỏi cây. `zod` lên 4.6.6 trong ràng buộc cũ. `nuxt` thử 4.6.4 trước. Bản đó không build được: Vite 8 báo `INVALID_EXTERNAL_ID` vì `unctx` vừa external vừa bundled. Nuxt 4.7.0 có bản sửa externalize SSR, 4.7.1 nới peer `rolldown` cho `unctx`, nên bản đang cài là 4.7.1. Bản này kéo Vite 8, Nitro 2.14 và `undici` đã vá. `cross-spawn` lên 7.1.2 trong dải `^7` của `execa` và `eslint`.

Sau nâng trên Node 25: 21 package, critical 0, high 2, moderate 18, low 1. Production còn high ở `tar` 7.5.24. Dev còn high ở `@modelcontextprotocol/server` 2.0.0.

Đã kiểm trên Node 24.23.0. `@modelcontextprotocol/server` 2.0.0 chịu các advisory `>=2.0.0 <2.3.0` và một advisory `<2.1.0`. Parent `devframe@0.9.16` cho `^2.0.0`, nên bản 2.4.0 được giữ trong dải đó, không thêm override. `tar` 7.5.24 vẫn nằm trong advisory node-tar. Đã thử override có phạm vi `@mapbox/node-pre-gyp` lên 8.1.3. Parent gọi `tar.create({ portable:false, gzip:true, filter, file, cwd }, files, callback)` và `tar.extract({ cwd, strip:1, onentry })` rồi `stream.pipe`. Trên Node 24.23.0, `create` trả Promise, ghi file gzip 113 byte và không gọi callback, nên lệnh `package` của parent treo. `extract` trả Promise, không có `pipe`/`on`, và không có `file` hoặc `input` thì ném `extract needs input or file`. Override này bị gỡ. Dòng 7 không có bản vá. Audit sau khi gỡ, vẫn trên Node 24.23.0: full critical 0, high 1, moderate 18, low 1. Production critical 0, high 1, moderate 12, low 1. High còn lại là `tar`. Không chạy `npm audit fix --force`. Không tự chấp nhận ngoại lệ cho high.

Nuxt 4.7.1 khai báo Node `^22.22.3 || ^24.15.0 || >=26`. Node 25.8.1 của máy vẫn gây `EBADENGINE` nếu dùng nhầm. Bản copy `F:\tmp\bateco-fe-n24` chạy bằng Node 24.23.0 không còn cảnh báo đó. `npm ci` exit 0, build exit 0 trong 49,7 giây. Nitro lắng nghe `127.0.0.1:3456` và trả 302 về cổng đăng nhập, cookie `procurement_return` HttpOnly. `tar` và `@modelcontextprotocol/server` không có trong `.output`.

## Queue

`config/queue.php` giữ `DB_QUEUE_RETRY_AFTER` mặc định 90. Job giá mua vẫn `timeout` 7200, `tries` 1, queue `imports`. Job kiểm kê cũng ở queue `imports`, `timeout` 7200, `tries` 0 và `retryUntil` 8 giờ. Lease 180 giây nằm trong `options`. Đồng hồ lease là `now()` của ứng dụng. Worker thứ hai không đợi khóa. Ghi chỉ xảy ra khi token còn khớp, và phép kiểm tra nằm trong cùng transaction với ghi. PHP CLI trên máy này không có `pcntl_alarm`. Không có process `queue:work` và không có service NSSM. README vẫn là `php artisan queue:work database --queue=mail,imports,qrv --tries=1`, không có `--timeout`. Khi queue bỏ job, `failed()` đóng batch nếu lease đã hết: preview thành `failed`, confirm chưa ghi thành `preview_ready`. Confirm còn cả dòng `imported` và dòng `valid` cũng trở về `preview_ready`, không đóng `completed`. Không cần sửa status bằng SQL cho hai trạng thái đó. Process treo trong `IOFactory::load` không tự chết. Trên máy này, mở workbook 10.000 dòng mất 3,2 giây.

## Việc đã sửa trong phase

`InventoryWorkbookReader` trước đó dừng ở dòng sheet 10000. Dữ liệu bắt đầu ở dòng 6 nên file 10.000 dòng hóa chất chỉ được đọc 9.995 dòng, không báo lỗi. Trần đã đổi thành dòng 10005. Đo lại riêng phần đọc: 10.000 dòng, 1.899 ms. Lần confirm 10.000 dòng đo trước khi sửa vẫn là 9.995 dòng được ghi.
