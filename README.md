# bateco-procurement

Hệ thống mua hàng của Bateco. Gồm hai giao diện trên cùng một frontend:

- **PMSX (nội bộ):** yêu cầu về hàng hóa, yêu cầu báo giá (RFQ), báo giá NCC, review báo giá có chấm điểm AI, danh mục, import bảng kê giá mua hàng hóa, phân quyền theo module.
- **Portal nhà cung cấp:** NCC xem RFQ, gửi báo giá, cập nhật thông tin công ty.

| Thư mục                | Stack                                             | Port |
| ---------------------- | ------------------------------------------------- | ---- |
| [backend/](backend/)   | Laravel 12, PHP 8.5, SQL Server                    | 8001 |
| [frontend/](frontend/) | Nuxt 4, Vue 3.5.47, Nuxt UI 4, AG Grid 35, i18next | 3000 |

> **Không chạy độc lập.** Đăng nhập SSO và introspect token đi qua repo **Auth** riêng (Auth BE `:8000`, Login Gateway `:3001`). Phải có Auth chạy trước.

## Chức năng

| Khu vực                    | Route frontend                             | Nội dung                                                         |
| -------------------------- | ------------------------------------------ | ---------------------------------------------------------------- |
| Yêu cầu về hàng hóa        | `/pmsx/goods-requests/*`                   | Yêu cầu hỏi hàng, yêu cầu mua hàng, yêu cầu mua hàng ngoại lệ    |
| Báo giá và lựa chọn NCC    | `/pmsx/quote-management/*`                 | Yêu cầu báo giá (RFQ), báo giá, review báo giá (chấm điểm AI)    |
| Danh mục                   | `/pmsx/catalog/*`                          | Nhà cung cấp, loại tiền                                          |
| Dữ liệu                    | `/database/*`                              | Import bảng kê giá mua hàng hóa                                  |
| Cấu hình hệ thống          | `/system-setup/*`                          | Phân quyền theo module / chức năng                               |
| Portal NCC                 | `/supplier/*`                              | Báo giá, đơn hàng, phiếu giao hàng, thông tin công ty            |
| Cài đặt tài khoản          | `/account-settings`                        | Thông tin cá nhân, đổi mật khẩu, 2FA, phiên đăng nhập            |

## Kiến trúc

```
Browser ─▶ Procurement FE :3000 ─▶ Nitro BFF /api/**
                                    ├─▶ Auth BE :8000/api          (đăng nhập, /me, profile, 2FA, sessions, system users)
                                    └─▶ Procurement BE :8001/api   (RFQ, báo giá, review, import, phân quyền)
                                          ├─▶ Auth /api/auth/introspect, /api/internal/identity
                                          └─▶ Procurement DB + Bravo ERP DB (SQL Server)
```

- Browser luôn gọi `/api` cùng origin. Nitro chọn backend nào trong [frontend/server/utils/backendApi.ts](frontend/server/utils/backendApi.ts). Không gọi thẳng backend từ browser.
- Token nằm trong cookie HttpOnly do BFF quản lý (`NUXT_PUBLIC_AUTH_REFRESH_HTTPONLY=true`), JS phía client không đọc được.
- Luồng đăng nhập: Login Gateway (`:3001`) xác thực, rồi redirect về `http://localhost:3000/sso/callback?code=...` để đổi code lấy token. URL callback cấu hình trong bảng `sso_applications` bên Auth, client `procurement-web`.
- `/login`, `/forgot-password`, `/reset-password` được chuyển sang Login Gateway. `/account-settings` chạy ngay trong app này.

## Yêu cầu

- PHP 8.5.13 hoặc bản vá mới hơn trong nhánh 8.5, với các extension `sqlsrv`, `pdo_sqlsrv`, `intl` và `bcmath`
- Composer, Node.js 24.15.0 trở lên trong nhánh 24.x, pnpm 10.33.0
- SQL Server truy cập được: Auth DB, Procurement DB, Bravo DB
- Repo Auth đã setup và đang chạy

## Setup lần đầu

### Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# Điền DB_*, SUPPLIER_DB_*, BRAVO_DB_*, SSO_PROCUREMENT_CLIENT_SECRET trong .env
php artisan migrate
php artisan db:seed
php artisan serve   # http://localhost:8001 (SERVER_HOST / SERVER_PORT trong .env)
```

Kiểm tra: `curl -i http://localhost:8001/up` trả về 200.

| Biến                              | Ghi chú                                                                   |
| --------------------------------- | ------------------------------------------------------------------------- |
| `DB_*`                            | Procurement DB (connection mặc định, `sqlsrv`)                            |
| `SUPPLIER_DB_*`                   | Connection `procurement`. Local thường giống `DB_*`                       |
| `BRAVO_DB_*`                      | Bravo ERP DB: đọc hàng hóa / NCC / chứng từ, và **ghi** chứng từ (`B30BizDoc`, `B30BizDocDetail`). Local không trỏ vào Bravo production |
| `AUTH_INTERNAL_URL`               | Base của Auth, **không có** `/api`. Local: `http://localhost:8000`        |
| `SSO_PROCUREMENT_CLIENT_ID/SECRET`| Khớp bản ghi `procurement-web` trong `sso_applications` bên Auth          |
| `QUEUE_CONNECTION=database`       | Cần chạy worker (xem bên dưới)                                            |
| `MAIL_MAILER=log`                 | Dùng khi dev để không gửi mail thật cho NCC                               |
| `AI_MODEL`, `AI_API_KEY`, `AI_BASE_URL` | Chỉ cần khi test chấm điểm AI review báo giá                        |

### Frontend

```bash
cd frontend
pnpm install --frozen-lockfile
cp .env.example .env
pnpm run dev   # http://localhost:3000
```

`.env.example` đã trỏ đúng các port local. Lưu ý:

- Chạy HTTP thì giữ `NUXT_AUTH_COOKIE_SECURE=false`.
- Dùng thống nhất `localhost` (hoặc `127.0.0.1`) ở mọi URL, không trộn hai cái, nếu không cookie sẽ không đi theo request.
- `NUXT_PUBLIC_LOGIN_URL` trỏ tới Login Gateway, `NUXT_PUBLIC_PROCUREMENT_URL` là URL công khai của chính app này.

## Chạy hằng ngày

Mở 4 terminal: Auth BE `:8000`, Login Gateway `:3001`, Procurement BE `:8001`, Procurement FE `:3000`. Vào http://localhost:3000 và đăng nhập.

Mail, import, chấm điểm AI và các tác vụ định kỳ cần thêm worker và scheduler:

```bash
cd backend
php artisan queue:work database --queue=mail,imports,qrv --tries=1
php artisan schedule:work
```

| Queue     | Job                                                    |
| --------- | ------------------------------------------------------ |
| `mail`    | `SendMailNotificationJob`: gửi email / notification    |
| `imports` | `ProcessPurchaseGoodsPriceImportJob`: import bảng kê   |
| `qrv`     | `EvaluateQuotationReviewJob`: chấm điểm AI review      |

| Lệnh định kỳ ([routes/console.php](backend/routes/console.php))  | Tần suất     |
| ----------------------------------------------------------------- | ------------ |
| `quote-management:process-expired`                                | 00:05 hằng ngày |
| `quote-management:send-deadline-mails`                            | 00:15 hằng ngày |
| `quote-management:reconcile-qc-sync --limit=100`                  | 5 phút       |
| `pr-document:dispatch-mail`                                       | 5 giây       |
| `pr-document:create-quotation-requests`                           | Mỗi giờ      |

Xem lịch: `php artisan schedule:list`.

Sửa `.env` Laravel: chạy `php artisan config:clear` rồi restart process (cả worker). Sửa `.env` Nuxt: restart `pnpm run dev`.

## Cấu trúc frontend

```
frontend/
├─ app/
│  ├─ pages/<khu-vực>/<trang>/
│  │   ├─ index.vue              # template
│  │   ├─ use<Trang>Page.ts      # state, API, logic của trang
│  │   └─ <trang>.page.css       # style riêng (Tailwind @apply)
│  ├─ components/common/         # CommonAgGrid, CommonModal, CommonDrawer, ...
│  ├─ composables/               # useAuth, useAgGrid, useFormat, ...
│  ├─ assets/css/shell/          # token, sidebar, navbar, control dùng chung
│  ├─ locales/{vi,en}.json       # chuỗi giao diện, luôn thêm đủ cả hai file
│  └─ middleware/                # auth.ts (theo trang), 00.redirect-auth.global.ts
└─ server/                       # Nitro BFF: routes/api, routes/sso, middleware
```

Quy ước:

- Bảng dữ liệu dùng `CommonAgGrid`, modal dùng `CommonModal`. Không tự dựng lại.
- Màu theme lấy từ Nuxt UI (`primary` = green, `neutral` = stone, cấu hình ở [app.config.ts](frontend/app/app.config.ts)). Không gán màu riêng cho từng field, màu chỉ dùng cho trạng thái và số liệu quan trọng.
- Mọi chuỗi hiển thị đi qua i18next (`t('...')`), không hardcode tiếng Việt trong template.

## Lệnh hữu ích

```bash
# backend
php artisan test
./vendor/bin/pint

# frontend
pnpm run lint
pnpm run typecheck
pnpm run build
```

## Xử lý sự cố

| Hiện tượng                                           | Nguyên nhân thường gặp                                                                  |
| ---------------------------------------------------- | --------------------------------------------------------------------------------------- |
| Đăng nhập xong bị quay vòng về Login Gateway         | Trộn `localhost` và `127.0.0.1`, hoặc `NUXT_AUTH_COOKIE_SECURE=true` khi chạy HTTP       |
| SSO callback báo lỗi / thiếu code                    | URL callback hoặc secret `procurement-web` trong `sso_applications` không khớp `.env`   |
| Procurement BE trả 401 dù đã đăng nhập               | Sai `AUTH_INTERNAL_URL` (có thừa `/api`) hoặc Auth BE không chạy                         |
| Không có mail / import đứng ở trạng thái chờ / AI không chấm | Chưa chạy `queue:work` với đủ queue `mail,imports,qrv`                           |
| Sửa `.env` mà không có tác dụng                      | Chưa `config:clear` và restart worker / dev server                                      |

## Lưu ý

- Không chạy `migrate:fresh` trên DB dùng chung.
- Không tạo lại `APP_KEY` trên môi trường đã có dữ liệu.
- Không commit `.env`.
