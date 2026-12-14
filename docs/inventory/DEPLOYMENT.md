# Triển khai kiểm kê

Ngày khảo sát: 2026-12-05. Chưa triển khai production. Chưa chạy migrate trên production. Chưa chạy seeder trên production.

## Những gì giữ nguyên

- IIS và `backend/public/web.config` hiện có, khi server đã cài IIS.
- Laravel trong `backend`.
- Nuxt đang được reverse proxy tới `http://127.0.0.1:3000` theo `web.config`.
- Database connection `procurement`.
- Queue `mail`, `imports`, `qrv`.
- Bateco Auth và Login Gateway.
- Không tạo Windows service mới trong phase này.

## Kiểm tra header bảo mật trên IIS

Dùng hostname công khai của Procurement để kiểm tra phản hồi từ frontend và API sau khi triển khai.

```powershell
$BaseUrl = 'https://<hostname-procurement>'
curl.exe -sS -o NUL -D - "$BaseUrl/"
curl.exe -sS -o NUL -D - "$BaseUrl/api/__header_check__"
```

Mỗi phản hồi HTTPS phải có đủ `Strict-Transport-Security`, `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` và `Permissions-Policy`. Quy tắc trong `web.config` thêm HSTS với `max-age=31536000` khi IIS nhận HTTPS trực tiếp. Nếu TLS kết thúc ở proxy phía trước IIS, cấu hình HSTS tại proxy đó.

Nuxt production gửi cùng bộ header trên phản hồi frontend và API do Nitro chuyển tiếp, kể cả khi IIS kết nối tới Nitro qua HTTP. Khi kiểm tra URL Procurement, tắt **Follow redirects** để xem phản hồi của chính Procurement. Domain Login Gateway cần cấu hình header riêng ở site phục vụ domain đó.

Kiểm tra cả hai phản hồi trên không có header `Server` hoặc `X-Powered-By`. Tuỳ chọn `removeServerHeader` yêu cầu IIS 10 trên Windows Server phiên bản 1709 trở lên. Nếu phản hồi do HTTP.sys tạo trước khi vào site vẫn có `Server: Microsoft-HTTPAPI/2.0`, đặt DWORD `DisableServerHeader=2` dưới `HKLM\SYSTEM\CurrentControlSet\Services\HTTP\Parameters` theo quy trình bảo trì máy chủ. Kiểm tra lại các phản hồi lỗi sau khi cấu hình có hiệu lực. [IIS Request Filtering](https://learn.microsoft.com/en-us/iis/configuration/system.webserver/security/requestfiltering/) · [HTTP.sys](https://learn.microsoft.com/en-us/troubleshoot/developer/webapps/iis/health-diagnostic-performance/httpsys-registry-windows)

Trong `php.ini` mà PHP FastCGI của IIS đang dùng, đặt `expose_php = Off` và `display_errors = Off`. Nạp lại các tiến trình PHP FastCGI sau khi đổi cấu hình. Trên môi trường triển khai, đặt `APP_DEBUG=false` trong `backend/.env` và làm mới cache cấu hình Laravel. [Tài liệu PHP](https://www.php.net/manual/en/ini.core.php)

## Phiên bản PHP và Vue

Backend yêu cầu PHP 8.5.13 hoặc bản vá mới hơn trong nhánh 8.5. Trên IIS, trỏ FastCGI đến `php-cgi.exe` của PHP 8.5 và dùng cùng phiên bản cho queue worker và scheduler. Bật `intl`, `bcmath`, `sqlsrv` và `pdo_sqlsrv`. Dùng driver Microsoft 5.14 cho PHP 8.5, chọn DLL khớp kiến trúc và chế độ thread safety của tiến trình PHP. Kiểm tra kết nối SQL Server trên staging trước khi chuyển site sang runtime mới. [Hướng dẫn driver SQL Server](https://learn.microsoft.com/en-us/sql/connect/php/loading-the-php-sql-driver)

Chạy `composer install` ở backend và `pnpm install --frozen-lockfile` rồi `pnpm run build` ở frontend để triển khai đúng phiên bản trong lockfile, gồm Laravel 12.77.0 và Vue 3.5.47.

## Quét tệp tải lên

Cài ClamAV trên máy chạy PHP và cập nhật cơ sở mẫu nhận diện bằng FreshClam. Trên Windows, cài `clamscan.exe` ngoài thư mục web và thư mục lưu tệp người dùng. Trong `backend/.env`, đặt `UPLOAD_SCANNER_PATH="C:/Program Files/ClamAV/clamscan.exe"` theo đường dẫn thực tế, sau đó làm mới cache cấu hình Laravel. Tài khoản chạy PHP cần quyền chạy ClamAV và đọc tệp upload tạm thời. [Tài liệu ClamAV](https://docs.clamav.net/manual/Usage/Scanning.html)

Procurement chỉ nhận tệp trên các tuyến có khai báo quy tắc upload. API quét từng tệp tạm bằng ClamAV trước khi kiểm tra định dạng thật và chuyển cho chức năng nhập Excel hoặc lưu ảnh. Tên tệp phải có đúng một dấu chấm và phần mở rộng thuộc danh sách của tuyến. Tải thư mục áp dụng cùng quy tắc cho từng tệp. API trả `422` nếu tên, định dạng hoặc nội dung không hợp lệ, và trả `503` nếu không xác nhận được tệp sạch. Để kiểm tra trên staging, thử một tệp hợp lệ, một tên như `app.exe.jpg` và một bản sao của [mẫu EICAR](https://www.eicar.org/download-anti-malware-testfile/) đặt tên `scan-test.xlsx` để kiểm tra riêng bước quét nội dung.

Ảnh đại diện nhân sự nhà cung cấp được lưu ở Bateco Auth. Dịch vụ đó cần quét nội dung ảnh ở phía máy chủ trước khi lưu.

## Sự thật đã đo trên máy đang chứa source

Máy này không phải bằng chứng của server production.

| Hạng mục | Kết quả trên máy này |
| --- | --- |
| Ổ đĩa | C còn 85,4 GB / 310,1 GB. F còn 159,1 GB / 166,0 GB. Source đang ở `F:\bateco-procurement` |
| IIS | Service `W3SVC` không được cài. `appcmd.exe` không có. `Get-Website` không có |
| PHP CLI | `upload_max_filesize=2048M`, `post_max_size=2100M`, `memory_limit=3072M`, `max_execution_time=0` |
| `web.config` | `maxAllowedContentLength` = 2147483648. Proxy sang `127.0.0.1:3000`. Không thấy thuộc tính timeout của proxy |
| Nitro | BFF đọc multipart bằng `readRawBody(event, false)`. Không thấy giới hạn body riêng |
| Queue | `retry_after` mặc định 90 giây. Job import `timeout` 7200, `tries` 1 |
| Git | `HEAD` là `c791b34`. Phần kiểm kê đang nằm ở working tree, chưa commit |

Không điền tên site, tên service hay ổ đĩa production vào các lệnh dưới. Người vận hành gán biến sau khi tự kiểm tra trên server.

```powershell
$Repo = '<đường dẫn checkout trên server>'
$Php = '<đường dẫn php.exe mà site đang dùng>'
$BackupDir = '<thư mục backup nằm ngoài repo>'
$SqlInstance = '<tên instance SQL Server>'
```

PHP của site IIS có thể khác PHP CLI vừa đo. Trước khi deploy, chạy `"$Php" -i` và đọc `upload_max_filesize`, `post_max_size`, `memory_limit`. Đối chiếu request filtering của site với file 20 MB của import và 10 MB của ảnh.

## Chưa được chạy cho đến khi có phê duyệt

```powershell
& $Php artisan migrate --database=procurement --force
& $Php artisan db:seed --class=AuthorizationSeeder
& $Php artisan db:seed --class=InventoryLookupSeeder
```

`migrate --force` chỉ dùng sau khi đã xem `migrate:status`, đúng connection `procurement`, và người vận hành đồng ý. Cấm `migrate:fresh`, `migrate:reset`, `db:wipe`.

`AuthorizationSeeder` không cấp function kiểm kê, kể cả cho user full access. Seeder vẫn gán các module khác theo logic sẵn có. Không mô tả lệnh này là "chỉ seed kiểm kê". `InventoryLookupSeeder` thêm nhóm lookup nếu chưa có và không xóa giá trị đã dùng.

## Thứ tự khi đã được duyệt

Chạy trong `$Repo`.

1. Backup database `procurement` bằng công cụ SQL Server đang dùng trên server, ghi vào `$BackupDir`. Giữ file backup trước khi migrate.
2. Backup disk private. Ảnh và file import nằm ở `backend\storage\app`, không nằm ở `storage\app\public`. Copy phần inventory và import đang dùng.
3. `git status`. Ghi lại commit hiện tại.
4. `git pull --ff-only`. Lệnh này không đưa module kiểm kê lên server chừng nào phần đó chưa được commit và push. `HEAD` máy dev tại thời điểm khảo sát là `c791b34`, chưa chứa module.
5. Cài backend theo lockfile: `composer install --no-dev --no-interaction --prefer-dist`.
6. `& $Php artisan migrate:status --database=procurement`.
7. Chỉ sau khi duyệt: `& $Php artisan migrate --database=procurement --force`.
8. Chỉ sau khi duyệt seeder: hai lệnh `db:seed` ở trên.
9. Xóa cache theo cách repo đang dùng khi đổi config: `& $Php artisan config:clear`. Không commit `.env`.
10. Frontend dùng pnpm 10.33.0 và `frontend/pnpm-lock.yaml`. Dùng Node 24.15.0 trở lên trong nhánh 24.x. Chạy `pnpm install --frozen-lockfile` rồi `pnpm run build`. Lockfile vẫn khóa `tar@7.5.24` qua `@mapbox/node-pre-gyp`. Xem [đánh giá rủi ro của tar](SECURITY_RISK_ASSESSMENT_TAR.md) trước khi đổi phiên bản phụ thuộc này.
11. Khởi động lại đúng process Nuxt mà site đang proxy. Trên máy khảo sát không có service Nuxt để ghi tên.
12. Khởi động lại worker bằng lệnh README, sau khi dừng process worker cũ:

```powershell
& $Php artisan queue:work database --queue=mail,imports,qrv --tries=1
```

Worker này không có `--timeout`. `retry_after` 90 giây là rủi ro với job 7200 giây. Không đổi mặc định toàn cục nếu chưa có quyết định riêng, vì giá mua dùng cùng hàng đợi. Job kiểm kê đặt `tries = 0`, `retryUntil` 8 giờ và `timeout` 7200. PHP CLI máy dev không có `pcntl_alarm`. Không tạo NSSM trong phase này.

`PROCUREMENT_URL` là origin Nuxt dùng cho hyperlink ảnh. Ví dụ dev: `http://localhost:3000`. Không fallback sang `APP_URL`. Frontend public tương ứng là `NUXT_PUBLIC_PROCUREMENT_URL`.

PHP CLI máy dev đo `memory_limit=3072M`. Export sau gallery, 10.000 dòng chia hai sheet, có hyperlink, đạt đỉnh process 322 MB và file 1.285.608 byte. Giữ 3072M. Không đổi `php.ini` production từ tài liệu này.

Khi worker chết giữa import: lease 180 giây còn hạn thì worker khác nhận `busy` và nhả job sau 45 giây. Lease hết hạn thì worker mới claim lại. Confirm ghi trong một transaction. Nếu transaction chưa commit, không có dòng imported và batch xác nhận trở về `preview_ready` khi lease hết hạn. Nếu đã commit hết dòng hợp lệ, batch là `completed` và lần chạy lại không ghi trùng. Nếu còn dòng `valid` cạnh dòng `imported`, batch trở về `preview_ready`, không đóng `completed`. Process treo trong `IOFactory::load` không tự chết. Bảng `jobs` trống thì không có worker nào đang giữ job. Log: `backend/storage/logs/laravel.log`. Batch kẹt ở `processing` hoặc `confirming` sau khi lease hết hạn được job `failed()` hoặc lần claim kế tiếp xử lý. Không sửa status bằng SQL khi lease đã hết.

13. Smoke test: mở login SSO, một API kiểm kê không token phải 401, một trang danh mục phải về login khi chưa đăng nhập.
14. Đọc `backend\storage\logs\laravel.log` và log của worker.

## Rollback

Giữ commit trước `git pull`, file backup database và bản copy `storage\app`.

- Code: checkout lại commit đã ghi ở bước 3, cài lại dependency theo lockfile, build lại Nuxt, khởi động lại process Nuxt và worker.
- Database: hai migration kiểm kê chỉ thêm bảng và một cột nullable. Nếu đã phát sinh dữ liệu kiểm kê, không drop các bảng đó. Sửa tiếp bằng migration cộng thêm.
- Nếu migrate chưa ghi dữ liệu và người vận hành chấp nhận mất phần schema vừa thêm, restore từ backup. Không dùng `migrate:fresh`.

## Việc phase này không làm

Không backup production, không pull trên server, không migrate production, không seed production, không restart service.

## Cập nhật — Claude Code, 2026-12-05 chiều

Artifact đã kiểm: `F:	mpateco-fe-tar7\.output`. Build bằng Node 24.23.0 sau hai bản sửa frontend (D23, D24): exit 0, 59 s (`F:	mp\claude-06build-final.log`). Smoke trên cổng 3478 PASS; process đã dừng. Build này chỉ để kiểm tra, không phải artifact phát hành. Khi được duyệt deploy, build lại từ source đã commit. Vẫn chưa deploy, vì còn SECURITY_BLOCKED và UAT_BLOCKED.
