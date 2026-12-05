# Dashboard design spec — `/pmsx/inventory/dashboard`

Phiên bản: Phase 06B+, 2026-12-05. Quyền: `INVENTORY_DASHBOARD.VIEW`. Dữ liệu: một lời gọi `GET /api/inventory/dashboard/summary`.

## Mục tiêu

Người quản lý mở màn và biết trong 10 giây: có bao nhiêu đợt đang chạy, đợt nào quá hạn, còn bao nhiêu dòng chưa đếm hoặc chưa duyệt, hóa chất nào hết hạn, cần xử lý gì tiếp.

## Phạm vi dữ liệu

- Chỉ gồm đợt mà người dùng là thành viên. Không có số liệu toàn công ty.
- Lọc tùy chọn `warehouse_id`, `session_id`. Giá trị ngoài phạm vi thành viên trả về số liệu rỗng, không báo lỗi, không lộ dữ liệu.
- Danh sách lọc lấy từ `filter_options` của chính response, nên chỉ có kho và đợt người dùng được thấy.
- Không có dữ liệu cứng hay mock. Mọi con số tính từ DB lúc gọi. `generated_at` hiển thị cạnh tiêu đề.

## Bố cục (desktop ≥ 1280px)

1. Header: tiêu đề "Tổng quan kiểm kê", mô tả, giờ cập nhật. Bên phải: Làm mới, Báo cáo (nếu có `INVENTORY_REPORT.VIEW`), Tạo đợt kiểm kê (nếu có `INVENTORY_SESSION.CREATE`).
2. Thanh lọc: Kho, Đợt kiểm kê, Xóa bộ lọc, ghi chú phạm vi.
3. Bốn KPI: Đợt kiểm kê (tổng), Đang thực hiện, Chờ xác nhận, Hoàn thành. Mỗi thẻ là liên kết tới danh sách đợt đã lọc theo trạng thái (`?status=`). Dưới hàng KPI ghi số đợt nháp và đã hủy.
4. Cần chú ý: chip cho đợt quá hạn, đợt chờ xác nhận, dòng yêu cầu đếm lại, hóa chất hết hạn, hóa chất cảnh báo khẩn. Chỉ hiện chip có số > 0. Không có chip nào thì ẩn khối.
5. Hàng hai cột: Tiến độ thực hiện (kiểm đếm, xác nhận; sổ sách chỉ khi response có `book_progress`) và Trạng thái dòng kiểm kê (thanh xếp chồng + chú giải có số và %).
6. Hàng hai cột: Hạn sử dụng hóa chất (thanh ngang theo 7 mức) và Đề xuất xử lý (thanh ngang, "Chưa chọn" luôn cuối).
7. Bảng đợt đang thực hiện: mã, tên, kho, thời gian, số dòng, tiến độ kiểm đếm và xác nhận, nhãn Quá hạn, số dòng đếm lại, nút mở chi tiết. Sắp theo ngày kết thúc.

Tablet: KPI 2 cột, các hàng hai cột xếp thành một cột. Điện thoại: mọi khối một cột, bảng cuộn ngang.

## Màu và trạng thái

Theo `frontend/app/utils/inventoryStatus.ts`. Màu không bao giờ là tín hiệu duy nhất: mỗi thanh và badge có nhãn chữ và con số.

| Ý nghĩa | Màu Nuxt UI | Dùng cho |
| --- | --- | --- |
| Chưa bắt đầu | neutral | Nháp, chưa đếm, HSD chưa xác định |
| Đang làm | info | Đang kiểm kê, đã đếm |
| Cần chú ý | warning | Chờ xác nhận, sắp hết hạn, cần theo dõi |
| Xong | success | Hoàn thành, đã xác nhận, còn hạn |
| Vấn đề | error | Đã hủy, đếm lại, hết hạn, khẩn |

## Trạng thái màn

- Đang tải lần đầu: skeleton đúng hình khối.
- Đang tải lại: giữ dữ liệu cũ, nút Làm mới quay. Response cũ về sau response mới bị bỏ qua (`requestSeq`).
- Lỗi: thông báo lỗi có nút Thử lại.
- Không có đợt: từng khối có thông báo trống riêng. Bảng đợt đang chạy báo "Không có đợt đang thực hiện".
- Không có quyền: thông báo khóa, không gọi API.

## Hợp đồng response (bổ sung Phase 06B+)

```text
data.sessions: total, draft, in_progress, pending_review, completed, cancelled, overdue
data.lines: total, chemicals, equipment, pending, counted, pending_review, approved, recount_required
data.progress: count_percent, approval_percent, no_data
data.book_progress: entered, total, percent (chỉ khi có quyền xem sổ)
data.expiry[]: code, count
data.proposed_actions[]: id|null, name, count
data.active_sessions[]: id, code, name, status, warehouse_name, start_date, end_date,
  line_total, recount_required, count_percent, approval_percent, overdue
data.alerts[]: code (overdue_sessions | pending_review_sessions | recount_lines | expired_chemicals | urgent_chemicals), count
data.filter_options: warehouses[], sessions[]
data.generated_at
```

## Hiệu năng

Một request cho cả màn. Đợt được nạp kèm kho trong một truy vấn. Không có thư viện biểu đồ mới: thanh và vòng tiến độ dựng bằng Tailwind và `UProgress`.
