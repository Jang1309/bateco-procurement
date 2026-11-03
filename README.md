# bateco-procurement

Hệ thống mua hàng Bateco: quản lý yêu cầu báo giá (RFQ), báo giá NCC, review báo giá (có chấm điểm AI), import bảng kê giá mua hàng hóa, phân quyền theo module. Gồm giao diện nội bộ (PMSX) và Portal nhà cung cấp.

| Thư mục                | Stack                             | Port |
| ---------------------- | --------------------------------- | ---- |
| [backend/](backend/)   | Laravel 12, PHP 8.2+, SQL Server  | 8001 |
| [frontend/](frontend/) | Nuxt 4, Nuxt UI, AG Grid, i18next | 3000 |

> **Không chạy độc lập.** Procurement phụ thuộc vào repo **Auth** riêng (Auth BE `:8000`, Auth FE `:3001`) để đăng nhập SSO và introspect token.

## Kiến trúc

```
Browser -> Procurement FE :3000 -> Nitro BFF /api/**
                                    |-> Auth BE :8000/api         (auth, identity, system users)
                                    +-> Procurement BE :8001/api  (RFQ, QC, import, RBAC)
                                          |-> Auth /api/auth/introspect, /api/internal/identity
                                          +-> Procurement DB + Bravo ERP DB (SQL Server)
```

- Browser luôn gọi `/api` cùng origin; Nitro chọn backend trong [frontend/server/utils/backendApi.ts](frontend/server/utils/backendApi.ts). Không gọi thẳng backend từ browser.
- Sau khi đăng nhập ở Login Gateway (`:3001`), Auth redirect về `http://localhost:3000/sso/callback` (cấu hình trong bảng `sso_applications` bên Auth, client `procurement-web`).

## Yêu cầu

- PHP >= 8.2 với extension `sqlsrv` và `pdo_sqlsrv`
- Composer, Node.js (theo Nuxt 4), npm
- SQL Server truy cập được: Auth DB, Procurement DB, Bravo DB
- Repo Auth đã setup và đang chạy

## Setup lần đầu

### Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# Điền DB_*, SUPPLIER_DB_*, BRAVO_DB_* trong .env
php artisan migrate
php artisan db:seed
php artisan serve   # http://localhost:8001 (SERVER_HOST/SERVER_PORT trong .env)
```

Kiểm tra: `curl -i http://localhost:8001/up` trả về 200.

Biến `.env` cần lưu ý:

- `AUTH_INTERNAL_URL=http://localhost:8000`: **không có** `/api`
- `SUPPLIER_DB_*`: alias connection `procurement`, local thường giống `DB_*`
- `MAIL_MAILER=log`: dùng khi dev để không gửi mail thật cho NCC
- `AI_MODEL`, `AI_API_KEY`, `AI_BASE_URL`: chỉ cần khi test chấm điểm AI

### Frontend

```bash
cd frontend
npm install
cp .env.example .env
npm run dev   # http://localhost:3000
```

Mặc định trong `.env.example` đã trỏ đúng các port local. Chạy HTTP thì giữ `NUXT_AUTH_COOKIE_SECURE=false`, và dùng thống nhất `127.0.0.1` hoặc `localhost`, không trộn hai cái.

## Chạy hằng ngày

Mở 4 terminal: Auth BE `:8000`, Auth FE `:3001`, Procurement BE `:8001`, Procurement FE `:3000`. Sau đó vào http://localhost:3000 và đăng nhập.

Nếu test mail, import hoặc AI thì chạy thêm worker và scheduler:

```bash
cd backend
php artisan queue:work database --queue=mail,imports,qrv --tries=1
php artisan schedule:work
```

| Queue     | Job                              |
| --------- | -------------------------------- |
| `mail`    | Gửi email/notification           |
| `imports` | Import bảng kê giá mua hàng hóa  |
| `qrv`     | Đánh giá AI phiếu review báo giá |

Xem lịch chạy nền: `php artisan schedule:list`.

Sửa `.env` Laravel thì chạy `php artisan config:clear` rồi restart process. Sửa `.env` Nuxt thì restart `npm run dev`.

## Lệnh hữu ích

```bash
# backend
php artisan test
./vendor/bin/pint

# frontend
npm run lint
npm run typecheck
npm run build
```

## Lưu ý

- Không chạy `migrate:fresh` trên DB dùng chung.
- Không tạo lại `APP_KEY` trên môi trường đã có dữ liệu.
- Không commit `.env`.
