# Chuẩn bị UAT kiểm kê

Ngày: 2026-12-05. Trạng thái: `AUTHENTICATED_UAT_BLOCKED`.

Database dev được đối chiếu lại cuối phase: 4 module kiểm kê, 30 function, 0 grant user, 0 grant chức vụ. Tài liệu này không tạo role, không ghi mật khẩu, không ghi token và không seed quyền.

### Đo lại bởi Claude Code, 2026-12-05 chiều

| Thành phần | Trạng thái | Evidence |
| --- | --- | --- |
| Backend | `php artisan serve` đang chạy (PID 25236, con 20508, tạo 14:17), nghe `::1:8000`. `GET http://localhost:8000/` 200 | `Win32_Process`, `curl` |
| BFF → backend | `PROCUREMENT_BACKEND_INTERNAL_URL=http://localhost:8000/api` | `frontend/.env` |
| Frontend procurement | Dev server Node 25 (`C:\Program Files\nodejs\node.exe`), PID 18752, nghe `::1:3000`. `/pmsx/inventory/sessions` 302 về SSO | `Win32_Process`, `curl` |
| Xung đột cổng 3000 | `127.0.0.1:3000` là dev server của **dự án khác** `f:\bateco-inventory` (PID 12584, Node 25). Trình duyệt mở `localhost` có thể vào `::1` hoặc `127.0.0.1` | `Get-NetTCPConnection` |
| Identity | `http://192.168.10.209:8386/login` 200 | `curl` |
| `PROCUREMENT_URL` | Backend và frontend đều `http://localhost:3000` | `.env` |
| Queue | `database`, `DB_QUEUE_RETRY_AFTER=330`, bảng `jobs` rỗng | `state.php` |
| Grant | Lúc đầu 0/0. Lúc 14:5x: user id 9 có 30 function kiểm kê, 4 grant module theo chức vụ (người dùng tự cấp qua màn phân quyền). Mới đủ 1 tài khoản, cần 5 persona tách quyền | truy vấn read-only |

Kho test `CAA981000D` (id 963) do harness của Claude tạo còn sót, đang có đợt `KK-CAA981000D-202612-001` của user 9. Không dùng kho này cho UAT; người dùng quyết định xóa hoặc giữ.

Trước UAT, người dùng cần: dừng dev server của `f:\bateco-inventory` (hoặc chuyển nó sang cổng khác) và dừng đúng terminal `npm run dev` của procurement, rồi chạy lại procurement bằng Node 24 theo lệnh bên dưới. Claude không terminate process của người dùng.

ID dưới đây là ID đang có trên database dev lúc khảo sát. Giao diện phân quyền hiện tại mới là nơi cấp quyền. Không chép các số này vào seeder hoặc source.

| Module | ID dev | Function | ID dev |
| --- | --- | --- | --- |
| `INVENTORY_DASHBOARD` | 14 | `VIEW` | 62 |
| `INVENTORY_SESSION` | 15 | `VIEW` | 63 |
|  |  | `CREATE` | 64 |
|  |  | `UPDATE` | 65 |
|  |  | `DELETE` | 66 |
|  |  | `IMPORT` | 67 |
|  |  | `EXPORT` | 68 |
|  |  | `MANAGE_MEMBERS` | 69 |
|  |  | `START` | 70 |
|  |  | `ADD_LINE` | 71 |
|  |  | `DELETE_LINE` | 72 |
|  |  | `COUNT` | 73 |
|  |  | `SUBMIT` | 74 |
|  |  | `APPROVE` | 75 |
|  |  | `REJECT` | 76 |
|  |  | `COMPLETE` | 77 |
|  |  | `CANCEL` | 78 |
|  |  | `VIEW_IMPORT_STATUS` | 79 |
|  |  | `VIEW_IMPORT_ERRORS` | 80 |
|  |  | `DOWNLOAD_ORIGINAL` | 81 |
|  |  | `VIEW_BOOK_QUANTITY` | 82 |
|  |  | `UPDATE_BOOK_QUANTITY` | 83 |
|  |  | `IMPORT_BOOK_QUANTITY` | 84 |
|  |  | `EXPORT_BOOK_QUANTITY` | 85 |
| `INVENTORY_REPORT` | 16 | `VIEW` | 86 |
|  |  | `EXPORT` | 87 |
| `INVENTORY_CATALOG` | 17 | `VIEW` | 88 |
|  |  | `CREATE` | 89 |
|  |  | `UPDATE` | 90 |
|  |  | `DELETE` | 91 |

## Tài khoản test

Chuẩn bị năm tài khoản nội bộ đã đăng nhập được bằng Bateco Auth. Đây là persona kiểm thử, không phải role trong code.

| Persona | Cấp trên `INVENTORY_SESSION` | Không cấp | Thành viên đợt |
| --- | --- | --- | --- |
| Cung ứng | `VIEW`, `CREATE`, `UPDATE`, `MANAGE_MEMBERS`, `IMPORT`, `VIEW_IMPORT_STATUS`, `VIEW_IMPORT_ERRORS`, `START`, `SUBMIT`, `COMPLETE`, `VIEW_BOOK_QUANTITY`, `EXPORT`, `EXPORT_BOOK_QUANTITY` | `COUNT` | Có |
| Kế toán | `VIEW`, `VIEW_BOOK_QUANTITY`, `UPDATE_BOOK_QUANTITY`, `IMPORT_BOOK_QUANTITY`, `VIEW_IMPORT_STATUS`, `VIEW_IMPORT_ERRORS` | `COUNT` | Có |
| Người kiểm đếm | `VIEW`, `COUNT`, `SUBMIT`, `ADD_LINE` | `VIEW_BOOK_QUANTITY` và mọi function sổ | Có, khác người duyệt |
| Người giám sát | `VIEW`, `APPROVE`, `REJECT` | `VIEW_BOOK_QUANTITY` | Có, khác người đếm |
| Người ngoài đợt | `VIEW` |  | Không thêm vào đợt |

Cung ứng cần thêm `INVENTORY_CATALOG.CREATE` nếu kịch bản có tạo kho. Dashboard và báo cáo cần `INVENTORY_DASHBOARD.VIEW` hoặc `INVENTORY_REPORT.VIEW` đúng màn sẽ mở.

Từ Phase 06B+, wizard nhập Excel vẫn chạy khi thiếu `VIEW_IMPORT_STATUS` hoặc `VIEW_IMPORT_ERRORS`. Thiếu `VIEW_IMPORT_STATUS` thì wizard chỉ dùng kết quả trả về ngay của lần tải lên và lần ghi, không tự theo dõi tiến độ. Thiếu `VIEW_IMPORT_ERRORS` thì wizard chỉ báo số dòng lỗi, không hiện bảng lỗi. Vì vậy hai persona nhập file nên có đủ hai function này.

Người có `COUNT` không thấy tab "Số liệu sổ sách" và không thấy mục nhập số liệu sổ sách, kể cả khi được cấp các function sổ (D8). Đây là thiết kế, không phải lỗi. Dùng tài khoản Kế toán, không có `COUNT`, để kiểm tra phần sổ sách.

Cách cấp: dùng màn phân quyền hiện có của PMSX, chọn module theo mã, chọn function theo mã. Cấp cả quyền module theo chức vụ nếu màn đó yêu cầu `job_position_module_access`, và cấp function cho user. Module kiểm kê không được seeder tự cấp.

## Khởi động máy dev

Node hệ thống đang là 25 và không nằm trong engine của Nuxt 4.7.1. Bản đã kiểm là Node 24.23.0 tại `F:\tmp\node24\node-v24.23.0-win-x64`. Không gỡ Node 25.

```powershell
$env:Path = "F:\tmp\node24\node-v24.23.0-win-x64;" + $env:Path
Set-Location F:\bateco-procurement\frontend
node --version
npm run dev
```

Backend test: `php artisan serve` trong `backend`, nếu process đó chưa chạy. Worker test, chỉ khi bảng `jobs` không có job nghiệp vụ:

```powershell
Set-Location F:\bateco-procurement\backend
php artisan queue:work database --queue=mail,imports,qrv --tries=1
```

Không tạo Windows service. `PROCUREMENT_URL` của backend dev là origin frontend, hiện `http://localhost:3000`.

## Dữ liệu

1. Tạo một kho kiểm kê test, mã riêng, đang dùng.
2. Tạo một đợt nháp trên kho đó.
3. Thêm người đếm và người giám sát là hai user khác nhau.
4. File mẫu: `docs/inventory/references/Biểu mẫu kiểm kê 2026(2).xlsx`. Giữ 30 cột hóa chất và 26 cột thiết bị. Không điền số sổ vào file của người đếm.
5. Hyperlink ảnh chỉ xuất hiện khi dòng có ảnh và backend có `PROCUREMENT_URL` là origin Nuxt, ví dụ `http://localhost:3000`.

## Kiểm kê mù

Đăng nhập người đếm. Mở chi tiết đợt, Network của API dòng, file Excel và gallery. Payload không được có `book_quantity`. Người kế toán, không có `COUNT`, mở cùng đợt thì thấy số sổ trên màn sổ và trên Excel nếu có đủ quyền xuất sổ.

Người ngoài đợt, dù có `VIEW`, mở đợt hoặc gallery phải nhận 404, không nhận dữ liệu của đợt.

## Thu hồi

Sau UAT, gỡ function kiểm kê của các tài khoản test trên cùng màn phân quyền. Gỡ thành viên khỏi đợt test. Không xóa user. Không chạy `migrate:fresh`.
