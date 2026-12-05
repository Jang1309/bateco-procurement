# Hướng dẫn UAT thủ công — Quản lý kiểm kê

Dành cho người kiểm thử nghiệp vụ. Cập nhật Phase 06B+, 2026-12-05.

## Chuẩn bị

1. Năm tài khoản persona theo `UAT_SETUP.md`: Cung ứng, Kế toán, Người kiểm đếm, Người giám sát, Người ngoài đợt. Mỗi người đăng nhập bằng SSO của chính mình. Không dùng chung tài khoản.
2. File Excel theo `docs/inventory/references/Biểu mẫu kiểm kê 2026(2).xlsx`, có ít nhất 3 dòng hóa chất (1 dòng hết hạn, 1 dòng còn hạn) và 2 dòng thiết bị. Một bản sao có lỗi cố ý (ô số lượng ghi chữ) để thử bảng lỗi.
3. Trình duyệt Chrome hoặc Edge bản mới. Mở DevTools tab Network để ghi nhận lỗi nếu có.
4. Mỗi bước ghi PASS/FAIL vào `UAT_CHECKLIST.md`, kèm ảnh chụp. Ảnh không được có token, cookie hay đường dẫn máy.

Menu: thanh bên trái → **Quản lý kiểm kê** → Tổng quan / Đợt kiểm kê / Báo cáo / Danh mục kiểm kê.

## Kịch bản 24 bước

| # | Persona | Thao tác | Kết quả mong đợi |
| --- | --- | --- | --- |
| 1 | Cung ứng | Mở **Tổng quan** | Trang rộng hết vùng nội dung. Header có Làm mới, Báo cáo, Tạo đợt kiểm kê. Không có cảnh báo đỏ trong console |
| 2 | Cung ứng | Bấm **Tạo đợt kiểm kê** | Chuyển sang Đợt kiểm kê và mở sẵn form tạo đợt. URL không còn `?create=1` |
| 3 | Cung ứng | Chọn kho, nhập tên, ngày bắt đầu và kết thúc, lưu | Đợt mới ở trạng thái **Nháp**, có mã `KK-...` |
| 4 | Cung ứng | Mở đợt vừa tạo | Header có mã, badge Nháp, tên, kho, thời gian, số dòng 0, nút **Nhập Excel** |
| 5 | Cung ứng | Tab **Thành viên**: thêm Kế toán, Người kiểm đếm, Người giám sát. **Lưu thành viên** | Lưu thành công. Tab Lịch sử có "Cập nhật thành viên" (không phải `members_updated`) |
| 6 | Cung ứng | Bấm **Nhập Excel** → chọn file đúng → **Tải lên và xem trước** | Wizard qua bước Xem trước. Có tổng dòng, dòng hợp lệ, lỗi, cảnh báo |
| 7 | Cung ứng | **Ghi dữ liệu** | Bước Kết quả "Hoàn tất". Lưới hóa chất và thiết bị có dòng mới. Số dòng trên header tăng |
| 8 | Cung ứng | **Nhập file khác** → chọn file có lỗi | Bảng lỗi hiện sheet, dòng, cột, nội dung. Nếu 0 dòng hợp lệ thì nút Ghi dữ liệu bị khóa |
| 9 | Cung ứng | **Bắt đầu** đợt | Badge **Đang kiểm kê** |
| 10 | Kế toán | Mở đợt → tab **Số liệu sổ sách** | Thấy danh sách dòng và cột số sổ |
| 11 | Kế toán | Nhập số sổ cho 1 dòng, **Lưu sổ sách**. Thử nhập số sổ bằng Excel | Lưu được. Lịch sử có "Cập nhật số liệu sổ sách" |
| 12 | Người kiểm đếm | Mở đợt | Không thấy tab Số liệu sổ sách. Network của API dòng không có `book_quantity` |
| 13 | Người kiểm đếm | **Mở form kiểm đếm** trên điện thoại hoặc cửa sổ hẹp | Form gọn một cột, tìm được dòng theo mã/tên/batch/serial |
| 14 | Người kiểm đếm | Nhập số lượng, hiện trạng, chụp 1 ảnh, **Lưu và dòng tiếp theo** | Dòng chuyển sang **Đã đếm**, ảnh hiện trong gallery |
| 15 | Người kiểm đếm | **Gửi xác nhận** các dòng đã đếm | Dòng chuyển **Chờ xác nhận** |
| 16 | Người giám sát | Mở **Màn xác nhận** | Trang rộng hết vùng nội dung. Có dòng chờ xác nhận |
| 17 | Người giám sát | **Xác nhận** 1 dòng, **Yêu cầu đếm lại** 1 dòng có lý do | Dòng 1 **Đã xác nhận**, dòng 2 **Đếm lại** |
| 18 | Cung ứng | Mở **Tổng quan** | KPI Đang thực hiện tăng. Khối Cần chú ý có "Dòng yêu cầu đếm lại" và "Hóa chất hết hạn" nếu file có. Bảng đợt đang thực hiện có đợt này với tiến độ đúng |
| 19 | Cung ứng | Lọc Tổng quan theo kho rồi theo đợt. Bấm KPI **Chờ xác nhận** | Số liệu đổi theo lọc. Bấm KPI chuyển sang danh sách đợt đã lọc trạng thái |
| 20 | Cung ứng | Mở **Báo cáo**, lọc theo đợt, **Xem báo cáo** | Có tổng số dòng, badge trạng thái và HSD, liên kết mở đợt. Xóa bộ lọc đưa về tất cả |
| 21 | Cung ứng | **Xuất báo cáo** | File `.xlsx` có cùng số dòng với bảng. Cột trạng thái và HSD là chữ tiếng Việt, không phải mã |
| 22 | Cung ứng | Thu cửa sổ về 768px và 390px ở Tổng quan, Báo cáo, Chi tiết đợt | Không tràn ngang ngoài bảng. Bảng cuộn ngang được |
| 23 | Người ngoài đợt | Mở URL chi tiết đợt (lấy từ bước 4) | Thông báo không tải được, có nút Về danh sách đợt. Tổng quan không chứa đợt này |
| 24 | Cung ứng | Đợt đủ điều kiện → **Hoàn thành**. Thử **Nhập Excel** | Badge **Hoàn thành**. Không còn nút Nhập Excel, wizard báo đợt đã khóa |

## Khi gặp lỗi

Ghi: bước, persona, URL, thời gian, nội dung thông báo, `request_id` trong response lỗi (nếu có). Không gửi cookie hay token. Báo cho đội dự án kèm ảnh.
