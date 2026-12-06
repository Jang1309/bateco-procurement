# Nợ kỹ thuật frontend được hoãn

Ngày: 2026-12-05. Trạng thái: `BASELINE_DEBT_ACCEPTED`.

Các lỗi dưới đây được hoãn theo quyết định đã chốt: chỉ hoãn lỗi có bằng chứng tồn tại trước phần kiểm kê, không phải regression của Inventory, không chặn build, và không nằm trên luồng xác thực, phân quyền, bảo mật hoặc dữ liệu nghiệp vụ.

## Cách đo

Typecheck và lint chạy bằng Node 24.23.0, npm 11.21.3, trong bản copy `F:\tmp\bateco-fe-n24`, sau `npm ci` của lockfile hiện tại. Nuxt 4.7.1. Không checkout đè working tree.

`npm run typecheck` exit 2. 48 lỗi, 10 file. `npm run lint` exit 1. 1129 errors, 7 warnings. Không có đường dẫn `inventory` trong cả hai kết quả.

Mười file typecheck không có diff so với `HEAD` `c791b34`. Chúng cũng không thuộc các file frontend mà phần kiểm kê sửa (`plugins/api.ts`, BFF, callback SSO, middleware auth, trang gallery). Các lỗi cùng file và cùng mã đã có trong lần typecheck trước khi nâng Nuxt.

## Typecheck còn lại

| File | Mã | Số lỗi | Module | Trạng thái |
| --- | --- | --- | --- | --- |
| `app/components/common/modal/index.vue` | TS2559 | 1 | Modal dùng chung | `DEFERRED_APPROVED` |
| `app/pages/pmsx/goods-requests/purchase-request/index.vue` | TS2322, TS2345 | 9 | Đề nghị mua | `DEFERRED_APPROVED` |
| `app/pages/pmsx/goods-requests/purchase-request-exception/index.vue` | TS2322, TS2345 | 9 | Đề nghị mua ngoại lệ | `DEFERRED_APPROVED` |
| `app/pages/pmsx/goods-requests/request-inquiry/index.vue` | TS2322, TS2345 | 9 | Tra cứu đề nghị | `DEFERRED_APPROVED` |
| `app/pages/pmsx/quote-management/quotation-request/useQuotationRequestPage.ts` | TS2352, TS2532, TS2345 | 4 | Yêu cầu báo giá | `DEFERRED_APPROVED` |
| `app/pages/pmsx/quote-management/quotation-review/index.vue` | TS2339 | 4 | Duyệt báo giá | `DEFERRED_APPROVED` |
| `app/pages/pmsx/quote-management/quotation-review/useQuotationReviewPage.ts` | TS2322, TS2339 | 6 | Duyệt báo giá | `DEFERRED_APPROVED` |
| `app/pages/pmsx/quote-management/quotation/useQuotationPage.ts` | TS2345 | 1 | Báo giá | `DEFERRED_APPROVED` |
| `app/pages/supplier/profile/useSupplierProfilePage.ts` | TS18046, TS2345 | 3 | Hồ sơ nhà cung cấp | `DEFERRED_APPROVED` |
| `app/utils/quotationManagement.ts` | TS7031 | 2 | Tiện ích báo giá | `DEFERRED_APPROVED` |

Các lỗi là lệch kiểu giữa Vue và component Nuxt UI (lịch, số `null`, prop dialog). Production build Node 24 exit 0 và Nitro trả trang. Không có bằng chứng các lỗi này làm crash runtime, lộ số sổ, hay đổi dữ liệu kiểm kê.

Lint 1129 errors là style và `any` ở module ngoài kiểm kê. Không tắt rule và không sửa hàng loạt trong đợt này.

## Không hoãn

Lỗi type của BFF, callback SSO và plugin `$api` xuất hiện khi nâng Nuxt đã được sửa trước đợt này. Chúng không nằm trong bảng trên.

## Việc sau đợt kiểm kê

Sửa 10 file typecheck theo từng module nghiệp vụ đang sở hữu file đó. Lint xử lý theo module, không dùng `any` hay tắt strict để lấy exit 0.
