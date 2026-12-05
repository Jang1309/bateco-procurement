# Hướng dẫn sử dụng kiểm kê

Các tên Cung ứng, kế toán, người kiểm đếm, người giám sát và quản trị phân quyền trong tài liệu này là cách gọi nghiệp vụ. Hệ thống không có role cứng với các tên đó. Một người làm được việc gì là do module và function đã được gán, cộng với việc có tên trong danh sách thành viên của đợt.

Đăng nhập bằng Bateco Auth như các phân hệ khác. Menu Quản lý kiểm kê chỉ hiện khi tài khoản có quyền xem module tương ứng.

## Cung ứng

Người được giao việc chuẩn bị đợt dùng các function của `INVENTORY_SESSION` và danh mục của `INVENTORY_CATALOG`.

1. Vào Danh mục, tạo kho và giữ kho ở trạng thái đang dùng. Kho ngừng dùng thì không bắt đầu được đợt mới.
2. Tạo đợt: tên, kho, ngày bắt đầu, ngày kết thúc. Mã đợt do hệ thống cấp.
3. Thêm thành viên. Muốn bắt đầu đợt phải có ít nhất một người có function `COUNT` và một người khác có function `APPROVE`. Một người vừa là người đếm duy nhất vừa là người duyệt duy nhất thì không bắt đầu được.
4. Import danh sách hóa chất và thiết bị từ biểu mẫu. Xem preview, sửa file với các dòng lỗi, import lại, rồi mới xác nhận. Xác nhận ghi dòng ở trạng thái chờ đếm. Import danh sách không ghi số sổ sách.
5. Có thể thêm dòng thủ công, kể cả hàng phát sinh không có trong file.
6. Khi danh sách và thành viên đã đúng, bắt đầu đợt. Đợt không có dòng vẫn bắt đầu được.
7. Khi mọi dòng đã được gửi hoặc đã duyệt, người có `SUBMIT` gửi cả đợt sang chờ xác nhận.
8. Khi mọi dòng đã duyệt và không còn import đang ghi, người có `COMPLETE` hoàn thành đợt. Nếu còn dòng chưa có số sổ, người được xem sổ nhận cảnh báo. Ô trống không bị đổi thành 0.
9. Hủy chỉ khi đợt còn nháp hoặc đang kiểm kê, và phải nhập lý do. Đợt đã hoàn thành không hủy trên màn hình.
10. Xuất Excel đầy đủ từ đợt. Hóa chất có 30 cột A–AD, thiết bị có 26 cột A–Z. Cột số sổ chỉ có số khi người xuất có cả quyền xem sổ và quyền xuất sổ, đồng thời không có `COUNT`. Cột ảnh là một liên kết "Xem ảnh (n)" tới trang ảnh trên Nuxt. Dòng không có ảnh thì ô để trống.
11. Báo cáo nằm ở màn Báo cáo, chỉ gồm các đợt mà người dùng là thành viên.

## Kế toán

Nhập sổ không gắn với một role kế toán. Người nhập cần `VIEW_BOOK_QUANTITY` và `UPDATE_BOOK_QUANTITY` hoặc `IMPORT_BOOK_QUANTITY`, và không được có `COUNT`. Người có `COUNT` không xem, không nhập và không xuất số sổ, kể cả khi cùng được gán quyền sổ.

- Nhập trực tiếp từng dòng trên tab sổ. Số 0 là số 0. Ô để trống nghĩa là chưa nhập, không phải 0.
- Import sổ chỉ cập nhật dòng đã có trong đợt. Ô trống trong file được bỏ qua. Mã Bravo trùng nhiều dòng thì dòng đó không được ghi.
- Sửa số sổ vẫn được khi dòng đã duyệt, miễn đợt chưa hoàn thành hoặc hủy. Sau khi đợt khóa thì không sửa.
- File gốc của import sổ chỉ tải được khi người dùng không có `COUNT` và có quyền sổ.

## Người kiểm đếm

Người đếm cần là thành viên của đợt và có `COUNT`.

- Màn đếm mở được trên điện thoại. Nhập số thực tế, tình trạng và ngày đếm.
- Với hóa chất, gửi dòng cần tên hàng, ngày đếm, số lượng nguyên, số lượng lẻ, khối lượng lẻ và định mức một đơn vị. Số 0 hợp lệ. Bỏ trống một trong các ô này thì chưa gửi được.
- Công thức tính tổng số lượng và tổng khối lượng nằm trên màn đếm và trong file xuất. Người đếm không cần cộng tay.
- Cảnh báo hạn dùng dựa trên ngày đếm và hạn sử dụng. Không có đủ ngày thì tình trạng là chưa xác định, không tự coi là còn hạn.
- Thiết bị cần tên hàng, ngày đếm và số lượng thực tế khi gửi. Số seri trùng được cảnh báo, không chặn ghi.
- Hàng phát sinh được thêm khi đợt đang kiểm kê.
- Ảnh chụp bằng điện thoại được tải lên dòng đang chờ, đã đếm hoặc đang phải đếm lại. Dòng đã gửi hoặc đã duyệt không thêm ảnh.
- Màn hình, file export, preview, lỗi import, file gốc, lịch sử, báo cáo và tìm kiếm không trả số sổ cho người có `COUNT`.
- Sau khi đếm, gửi từng dòng. Người đếm không duyệt dòng của chính mình.

## Người giám sát

Người xác nhận cần là thành viên và có `APPROVE` hoặc `REJECT`. Đây không phải role riêng.

- Màn xác nhận liệt kê dòng hóa chất và thiết bị đang chờ duyệt, kết quả đếm, tình trạng, ảnh và người đã đếm.
- Duyệt từng dòng. Không duyệt dòng do chính mình đếm.
- Yêu cầu đếm lại phải có lý do. Đợt đang chờ xác nhận sẽ quay về đang kiểm kê. Dòng đã duyệt không bị yêu cầu đếm lại.
- Nếu người này cũng có `COUNT`, người đó không thấy số sổ. Quyền duyệt không mở thêm số sổ.

## Quản trị phân quyền

Dùng màn phân quyền hiện có. Không tạo role nghiệp vụ mới cho kiểm kê.

- Gán module cho chức vụ: `INVENTORY_CATALOG`, `INVENTORY_SESSION`, `INVENTORY_DASHBOARD`, `INVENTORY_REPORT`.
- Gán từng function cho user. `AuthorizationSeeder` chỉ đăng ký module và function. Seeder không cấp các quyền này cho user hay chức vụ, kể cả tài khoản full access.
- Dashboard chỉ hiện đợt mà user là thành viên. Báo cáo cũng vậy. Quyền xem báo cáo không làm hiện số sổ.
- Muốn một người chỉ xuất file có số sổ, gán `EXPORT` và `EXPORT_BOOK_QUANTITY`, không gán `COUNT`.
