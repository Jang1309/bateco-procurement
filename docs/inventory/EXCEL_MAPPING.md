# Mapping biểu mẫu kiểm kê 2026

File đọc lại: `docs/inventory/references/Biểu mẫu kiểm kê 2026(2).xlsx`.

Hai sheet. Dòng 4 là nhóm. Dòng 5 là tiêu đề. Dòng 6 trở đi là dữ liệu. Vùng validation kéo tới dòng 505, không có nghĩa là có 500 dòng hàng. Dòng 6 và 7 chỉ là mẫu, không seed.

Tên field dưới đây là tên chính thức cho database và API. Tên ở tài liệu phase 0 không còn dùng.

## Nhóm Hóa chất

Nhóm trên file: `A. NHẬN DIỆN` A:I, `B. KIỂM ĐẾM` J:Q, `C. HIỆN TRẠNG` R:W, `D. QUẢN LÝ VÀ XỬ LÝ` X:AD.

| Cột | Tiêu đề | Field | Lưu |
| --- | --- | --- | --- |
| A | STT | `row_number` | Tính khi đọc và khi xuất. Không lưu |
| B | Mã Bravo | `bravo_item_code` | string, nullable, không unique |
| C | Tên hàng | `item_name` | string. Dòng trống khi C rỗng |
| D | Hãng SX | `manufacturer` | string, nullable |
| E | Batch/Lot | `batch_no` | string, nullable. Không gộp batch khác nhau |
| F | NSX | `manufacturing_date` | date, nullable |
| G | HSD | `expiry_date` | date, nullable |
| H | KL tịnh/ĐVT | `net_weight_per_unit` | decimal(18,6), nullable |
| I | ĐVT | `unit_id` | FK `inventory_lookup_values` |
| J | Kho | kho của đợt | Không có cột kho trên dòng. Import đối chiếu nhãn với kho của session |
| K | Ngày kiểm đếm | `counting_date` | date, nullable |
| L | Số lượng nguyên quy cách | `full_package_quantity` | decimal(18,6), nullable |
| M | Số lượng bao gói lẻ | `partial_package_quantity` | decimal(18,6), nullable |
| N | Khối lượng tịnh hàng lẻ | `partial_net_weight` | decimal(18,6), nullable |
| O | Tổng số lượng thực tế | `total_quantity` | Tính ở backend. Không lưu |
| P | Tổng khối lượng thực tế | `total_net_weight` | Tính ở backend. Không lưu |
| Q | Số lượng theo sổ sách | `book_quantity` | decimal(18,6), nullable, không default |
| R | Ngày còn hạn | `remaining_days` | Tính ở backend. Không lưu |
| S | Tình trạng HSD | `expiry_status` | Tính ở backend. Không lưu |
| T | Bao bì | `packaging_status_id` | FK lookup |
| U | Tem nhãn | `label_status_id` | FK lookup |
| V | Ngoại quan hàng hóa | `appearance_status_id` | FK lookup hóa chất |
| W | Hình ảnh / link | attachments | Bảng `inventory_attachments`. Không lưu URL |
| X | Chi nhánh | `branch` | string, nullable |
| Y | NVKD | `sales_person` | string, nullable |
| Z | Khách hàng / dự án | `customer_project` | string, nullable |
| AA | Đề xuất xử lý | `proposed_action_id` | FK lookup hóa chất |
| AB | Ghi chú | `remark` | text, nullable |
| AC | Người kiểm đếm | `counted_by_user_id` | Server ghi từ auth. Client không gửi |
| AD | Người giám sát | `supervised_by_user_id` | Server ghi từ auth. Client không gửi |

Tiêu đề L có ký tự xuống dòng giữa "Số lượng" và "nguyên quy cách". Tiêu đề M có xuống dòng sau "Số lượng ".

## Nhóm thiết bị

Nhóm trên file: `A. NHẬN DIỆN` A:J, `B. KIỂM ĐẾM` K:N, `C. HIỆN TRẠNG` O:S, `D. QUẢN LÝ VÀ XỬ LÝ` T:Z.

| Cột | Tiêu đề | Field | Lưu |
| --- | --- | --- | --- |
| A | STT | `row_number` | Tính, không lưu |
| B | Phân loại | `category_id` | FK lookup |
| C | Mã Bravo | `bravo_item_code` | string, nullable, không unique |
| D | Tên hàng hóa | `item_name` | string |
| E | Model/Part No. | `model_no` | string, nullable |
| F | Serial No. | `serial_no` | string, nullable. Không gộp serial khác nhau |
| G | Hãng SX | `manufacturer` | string, nullable |
| H | Xuất xứ | `country_of_origin` | string, nullable |
| I | Năm SX | `manufacturing_year` | unsigned smallint, nullable |
| J | ĐVT | `unit_id` | FK cùng type đơn vị với hóa chất |
| K | Kho | kho của đợt | Cùng quy tắc cột J hóa chất |
| L | Số lượng theo sổ sách | `book_quantity` | decimal(18,6), nullable, không default |
| M | Ngày kiểm đếm | `counting_date` | date, nullable |
| N | SL thực tế | `actual_quantity` | decimal(18,6), nullable |
| O | Tình trạng sử dụng | `usage_status_id` | FK lookup |
| P | Bao bì | `packaging_status_id` | FK cùng type bao bì với hóa chất |
| Q | Ngoại quan | `appearance_status_id` | FK lookup thiết bị, khác list hóa chất |
| R | Mức độ đầy đủ | `completeness_status_id` | FK lookup |
| S | Hình ảnh / link | attachments | Không lưu URL |
| T | Bộ phận / CN | `department_branch` | string, nullable |
| U | NVKD | `sales_person` | string, nullable |
| V | Khách hàng / dự án | `customer_project` | string, nullable |
| W | Đề xuất xử lý | `proposed_action_id` | FK lookup thiết bị |
| X | Ghi chú | `remark` | text, nullable |
| Y | Người kiểm đếm | `counted_by_user_id` | Server ghi |
| Z | Người giám sát | `supervised_by_user_id` | Server ghi |

Thiết bị không có công thức tổng. Chỉ STT là công thức trên dòng dữ liệu.

## Công thức hóa chất

Backend tính lại. Không nhận các field này từ client và không đọc cached value của Excel.

```
total_quantity = null khi full_package_quantity hoặc partial_package_quantity là null
               = full_package_quantity + partial_package_quantity khi cả hai đều là số, kể cả 0

total_net_weight = null khi một trong net_weight_per_unit, full_package_quantity,
                   partial_package_quantity, partial_net_weight là null
                 = full_package_quantity * net_weight_per_unit + partial_net_weight

remaining_days = null khi expiry_date hoặc counting_date null
               = số ngày expiry_date trừ counting_date
```

Ngày còn hạn theo `counting_date`, không theo ngày hiện tại.

`expiry_status`:

| Điều kiện | Giá trị |
| --- | --- |
| Không có tên hàng | null, ô xuất để trống |
| Có tên, không có HSD | `CHƯA XÁC ĐỊNH` |
| Có HSD, chưa có ngày kiểm đếm | null |
| `remaining_days < 0` | `HẾT HẠN` |
| `remaining_days <= 30` | `CẢNH BÁO KHẨN` |
| `remaining_days <= 90` | `SẮP HẾT HẠN` |
| `remaining_days <= 180` | `CẦN THEO DÕI` |
| `remaining_days > 180` | `CÒN HẠN` |

Không có field chênh lệch giữa `book_quantity` và số thực tế. Export không thêm cột đó.

Số 0 là số liệu. Null là chưa nhập. Công thức dùng null đúng chỗ Excel dùng ô trống với `COUNT`.

## Ngày trong file mẫu

NSX và HSD mẫu là datetime. Ngày kiểm đếm mẫu hóa chất là chuỗi `09/12/2026`. Importer chấp nhận datetime Excel và chuỗi `dd/MM/yyyy`, rồi lưu date. Không tin kết quả công thức đã cache trên file.

## Data validation

Parser list của Excel không được tách tại dấu phẩy nằm trong nhãn. Hai nhãn nguyên vẹn:

- `Đầy đủ, rõ ràng`
- `Cách ly, chờ đánh giá`

Mẫu hóa chất ô U6 ghi `Đầy đủ`. Chuỗi này không có trong list. Import từ chối giá trị ngoài list. Không thêm `Đầy đủ` như một alias.

### unit — dùng chung hai sheet

`CAN`, `PHUY`, `BAO`, `IBC`, `KG`, `LÍT`, `Cái`, `Chiếc`, `Bộ`, `Mét`, `Hộp`, `Khác`

### packaging_status — dùng chung hai sheet

`Nguyên vẹn`, `Đã mở`, `Hư hỏng`, `Rò rỉ`, `Không có bao bì`, `Không áp dụng`

### chemical_label_status

`Đầy đủ, rõ ràng`, `Không đầy đủ/khó đọc`, `Mất tem nhãn`

### chemical_appearance_status

`Không ghi nhận bất thường`, `Có dấu hiệu bất thường`, `Chưa đủ cơ sở đánh giá`

### equipment_category

`Thiết bị`, `Vật tư`, `Phụ tùng thay thế`, `Vật tư dự án`, `Vật tư tiêu hao`, `Khác`

### equipment_usage_status

`Chưa qua sử dụng`, `Đã qua sử dụng`, `Không xác định được`

### equipment_appearance_status

`Không ghi nhận bất thường`, `Gỉ sét/Ôxy hóa`, `Trầy xước/Biến dạng`, `Hư hỏng`, `Chưa đủ cơ sở đánh giá`

### equipment_completeness_status

`Đầy đủ`, `Thiếu chi tiết/phụ kiện`, `Chưa xác minh được`, `Không áp dụng`

### chemical_proposed_action

`Tiếp tục lưu kho`, `Ưu tiên tiêu thụ`, `Cách ly, chờ đánh giá`, `Kiểm định chất lượng`, `Đề nghị gia hạn HSD`, `Đề nghị đổi trả`, `Kiểm tra kỹ thuật`, `Sửa chữa/Phục hồi`, `Điều chuyển`, `Đề nghị thanh lý`, `Đề nghị tiêu hủy`

### equipment_proposed_action

Cùng các nhãn trên, trừ cách ly. Nhãn thiết bị là `Cách ly chờ đánh giá`, không có dấu phẩy. Không gộp với nhãn hóa chất.

## Alias được phép

Chỉ khi hai sheet dùng cùng một chuỗi, cùng nghĩa:

| Nhãn | Type dùng chung |
| --- | --- |
| Toàn bộ list ĐVT | `unit` |
| Toàn bộ list bao bì | `packaging_status` |
| Các nhãn đề xuất xử lý giống hệt nhau, trừ hai câu cách ly | không gộp type. Mỗi sheet một type để id không bị dùng chéo. Trùng chữ không có nghĩa là sửa một nhãn sẽ sửa cả hai sheet |

Không alias `Cách ly, chờ đánh giá` với `Cách ly chờ đánh giá`. Không alias `Đầy đủ` của mẫu ô U6 với `Đầy đủ, rõ ràng`. Không alias ngoại quan hóa chất với ngoại quan thiết bị.

## Kho và ảnh khi xuất

Cột Kho xuất bằng tên kho của đợt. Cột ảnh không ghi path đĩa và không ghi URL public. Nội dung ô đó khi xuất còn mở, xem `OPEN_QUESTIONS.md`.

Cột sổ sách bị bỏ khỏi file xuất khi người gọi không có `EXPORT_BOOK_QUANTITY`. Không để header trống.
