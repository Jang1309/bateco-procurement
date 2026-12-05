# UAT kiểm kê

Ngày ghi: 2026-12-05.

Không có tài khoản dev nào đang được gán function kiểm kê. `AuthorizationSeeder` không tự cấp các function này. Phase này không tạo role nghiệp vụ và không gán quyền cho user thật chỉ để bấm UAT.

Phase 06B kiểm lại trên database dev: 4 module `INVENTORY_*`, 30 function, 0 dòng `user_function_access`, 0 dòng `job_position_module_access`. Không cấp quyền và không giả lập SSO. UAT đăng nhập: BLOCKED.

Persona chỉ là cách gọi tài khoản test, không phải role trong code:

| Persona | Function cần trên `INVENTORY_SESSION`, cộng thành viên đợt | Không cấp |
| --- | --- | --- |
| Cung ứng | `VIEW`, `CREATE`, `UPDATE`, `MANAGE_MEMBERS`, `IMPORT`, `START`, `SUBMIT`, `COMPLETE`, `VIEW_BOOK_QUANTITY`, `EXPORT`, `EXPORT_BOOK_QUANTITY`. Tạo kho cần `INVENTORY_CATALOG` `CREATE` | `COUNT` nếu người này cũng xem sổ |
| Kế toán | `VIEW`, `VIEW_BOOK_QUANTITY`, `UPDATE_BOOK_QUANTITY`, `IMPORT_BOOK_QUANTITY` | `COUNT` |
| Người kiểm đếm | `VIEW`, `COUNT`, `SUBMIT`, và `ADD_LINE` nếu kịch bản thêm dòng | `VIEW_BOOK_QUANTITY` |
| Người giám sát | `VIEW`, `APPROVE`, `REJECT` | `VIEW_BOOK_QUANTITY` |
| Người ngoài đợt | Có function của module, không có dòng trong `inventory_session_members` | Thành viên đợt |

36 tình huống dưới đây vẫn chưa thực hiện trên trình duyệt đã đăng nhập. Cột kiểm thử tự động chỉ nêu test đã chạy cho quy tắc phía sau, không phải kết quả UAT. Dropdown cách ly trên trình duyệt chưa bấm. Kiểm kê mù trên Network của trình duyệt chưa chạy.

Gallery ảnh đã có route `/pmsx/inventory/sessions/{id}/images/{type}/{itemId}` và hyperlink Excel. UAT mở link khi đã đăng nhập, khi chưa đăng nhập, SSO quay lại đúng trang, refresh, tab mới, desktop, điện thoại, phóng to, tải ảnh và người ngoài đợt: chưa thực hiện. Không đánh dấu PASS. Smoke Nitro trên Node 24 chỉ chứng minh request chưa đăng nhập nhận 302 và cookie `procurement_return`. Đó không phải UAT đã đăng nhập.

| # | Tình huống | Kết quả mong đợi | Kiểm thử tự động | UAT |
| --- | --- | --- | --- | --- |
| 01 | Đăng nhập bằng Bateco Auth | Vào được PMSX bằng SSO hiện tại | Chưa chạy lại SSO | Chưa thực hiện |
| 02 | Menu đúng quyền | Không có quyền thì không thấy menu kiểm kê | Guard route đã có trong source | Chưa thực hiện |
| 03 | Tạo kho | Kho mới hiện trong danh mục | Chưa có test trình duyệt | Chưa thực hiện |
| 04 | Tạo đợt | Đợt nháp, mã do hệ thống cấp | `InventorySessionFlowTest` | Chưa thực hiện |
| 05 | Phân công thành viên | Không nhận user trùng hoặc không tồn tại | `test_membership_rejects_duplicates_and_unknown_users` | Chưa thực hiện |
| 06 | Import hóa chất | Preview không ghi sổ | `test_item_import_reads_both_sheets_and_keeps_text_dates_and_secrets_out` | Chưa thực hiện |
| 07 | Import thiết bị | Cùng file, sheet thiết bị | Cùng test trên | Chưa thực hiện |
| 08 | Xem preview | Thấy dòng hợp lệ và dòng lỗi | Import test đọc preview | Chưa thực hiện |
| 09 | Dòng import lỗi | Dòng lỗi không được ghi khi xác nhận | `test_locked_and_expired_previews_do_not_write` và lỗi từng dòng trong import test | Chưa thực hiện |
| 10 | Xác nhận import | Dòng hợp lệ thành chờ đếm | Import test xác nhận trong transaction | Chưa thực hiện |
| 11 | Nhập sổ trực tiếp | Số 0 giữ nguyên, không đổi số đếm | `test_book_fields_are_hidden_from_counters_and_updates_do_not_touch_the_count` | Chưa thực hiện |
| 12 | Import sổ | Chỉ cập nhật đúng một dòng, ô trống bỏ qua | `test_book_import_updates_only_one_matching_line_and_keeps_zero` | Chưa thực hiện |
| 13 | Số lượng bằng 0 | 0 không thành null | `test_missing_partial_quantity_stays_null_and_zero_is_a_number` | Chưa thực hiện |
| 14 | Số lượng chưa nhập | Ô trống vẫn null | Cùng test trên | Chưa thực hiện |
| 15 | Bắt đầu đợt | Cần người đếm và người duyệt khác nhau | `test_valid_and_invalid_session_and_line_transitions` | Chưa thực hiện |
| 16 | Đếm hóa chất | Lưu số thực tế, tăng version | `InventorySessionFlowTest` | Chưa thực hiện |
| 17 | Công thức hóa chất | 10 / 2 / 24 / 15 ra số lượng 12 và khối lượng 255 | `test_example_quantities_sum_packages_and_weight` | Chưa thực hiện |
| 18 | Cảnh báo hạn dùng | Mốc tính từ ngày đếm | `test_expiry_boundaries_use_counting_date` | Chưa thực hiện |
| 19 | Đếm thiết bị | Số thực tế không mặc định 0 | `test_equipment_quantity_is_not_defaulted_and_duplicate_serial_warns` | Chưa thực hiện |
| 20 | Thêm hàng phát sinh | Dòng thêm tay có source manual | Chưa bấm trên UI | Chưa thực hiện |
| 21 | Ảnh từ điện thoại | JPEG/PNG/WebP, file giả bị từ chối | `test_attachments_reject_fake_files_and_other_sessions` | Chưa thực hiện |
| 22 | Người đếm không thấy sổ | Mọi kênh đều không có số sổ | `test_count_permission_hides_book_quantity_even_when_view_is_granted` | Chưa thực hiện |
| 23 | Gửi dòng | Thiếu ô bắt buộc thì không gửi | Workflow test | Chưa thực hiện |
| 24 | Giám sát xác nhận | Dòng sang đã duyệt, đợt không tự chuyển | Workflow test | Chưa thực hiện |
| 25 | Yêu cầu đếm lại | Có lý do, đợt chờ duyệt quay về đang đếm | Workflow test | Chưa thực hiện |
| 26 | Đếm lại và xác nhận | Dòng đi lại được tới đã duyệt | Workflow test | Chưa thực hiện |
| 27 | Không tự xác nhận | Người đếm không duyệt dòng của mình | `test_approver_cannot_be_the_counter_of_the_same_line` | Chưa thực hiện |
| 28 | Hoàn thành đợt | Mọi dòng đã duyệt, ghi người và thời điểm | Workflow test | Chưa thực hiện |
| 29 | Khóa dữ liệu | Đếm và import sau hoàn thành bị từ chối | `test_completed_session_rejects_a_later_count_and_import` | Chưa thực hiện |
| 30 | Xuất Excel đầy đủ | Đủ hai nhóm, công thức được kéo | `test_import_accepts_more_than_five_hundred_rows_and_export_extends_formulas` | Chưa thực hiện |
| 31 | Đúng 30 và 26 cột | Hóa chất A–AD, thiết bị A–Z | Export test đối chiếu biểu mẫu | Chưa thực hiện |
| 32 | Không quyền xuất sổ | File không chứa số sổ | `test_export_hides_book_numbers_unless_both_book_permissions_are_present` | Chưa thực hiện |
| 33 | Báo cáo | Chỉ đợt mình là thành viên, không có cột chênh lệch | `test_dashboard_and_report_stay_inside_session_membership` | Chưa thực hiện |
| 34 | Lịch sử | Không tìm được số sổ trong audit | `test_activity_logs_mask_book_quantities_and_do_not_search_them` | Chưa thực hiện |
| 35 | Cập nhật đồng thời | Version lệch trả 409 | `test_version_conflict_and_completed_session_lock` | Chưa thực hiện |
| 36 | Import bảng kê giá mua | Hợp đồng `purchase_goods_price` còn nguyên | `test_purchase_goods_price_import_contract_stays_intact` | Chưa thực hiện |

Chưa có tình huống nào được đánh dấu đạt.

## Sổ case — 2026-12-05

Đối chiếu lại database dev trong phase này: 4 module `INVENTORY_*`, 30 function, `user_function_access` 0, `job_position_module_access` 0. Hai migration kiểm kê đã có trong bảng `migrations`. Disk ảnh local ghi được. `PROCUREMENT_URL` là origin http. Cổng identity trả 307. `http://localhost:3000` trả 302 nhưng process dev của frontend procurement đang là `C:\Program Files\nodejs\node.exe` (Node 25), không phải Node 24.23.0. Không có process `artisan serve` ở cổng 8000. Không cấp quyền, không xin mật khẩu, không giả lập SSO.

Mọi case dưới đây là UAT đã đăng nhập. Kết quả thực tế chung: chưa chạy vì chưa có tài khoản được cấp function kiểm kê và frontend dev chưa được khởi động lại bằng Node 24. Không đánh dấu PASS. Evidence tự động ở cột kiểm thử phía trên không thay cho nghiệm thu.

| Test ID | Persona | Preconditions | Steps | Expected | Actual | Status | Evidence | Issue |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| UAT-01 | Nội bộ | Có tài khoản Bateco Auth và grant module | Đăng nhập SSO vào PMSX | Vào được ứng dụng, không lộ token trên URL | Chưa đăng nhập | BLOCKED | Grant 0. Frontend Node 25 | |
| UAT-02 | Nhà cung cấp | Tài khoản supplier | Mở PMSX | Bị chuyển về khu supplier | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-03 | Cung ứng | Có `INVENTORY_SESSION.VIEW` | Mở sidebar | Thấy menu kiểm kê đúng quyền | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-04 | Cung ứng | Grant đúng function, không có function khác | Mở từng module | Thiếu function thì không vào màn | Chưa đăng nhập | BLOCKED | 0 user grant, 0 grant chức vụ | |
| UAT-05 | Người kiểm đếm | Là thành viên đợt | Mở đợt được giao | Thấy đợt của mình | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-06 | Người ngoài đợt | Có VIEW, không có dòng thành viên | Mở đợt của người khác | 404 trong phạm vi đợt | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-07 | Cung ứng | `INVENTORY_CATALOG.CREATE` | Tạo kho | Kho hiện trong danh mục | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-08 | Cung ứng | Catalog VIEW | Mở danh mục kiểm kê | Thấy danh mục đang dùng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-09 | Cung ứng | CREATE | Tạo đợt | Đợt nháp, có mã | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-10 | Cung ứng | MANAGE_MEMBERS | Gán người đếm và người duyệt khác nhau | Không nhận user trùng hoặc không tồn tại | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-11 | Cung ứng | START, đủ hai vai | Bắt đầu đợt | Sang đang kiểm kê | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-12 | Cung ứng | Đợt không đủ điều kiện | Bắt đầu hoặc hủy sai trạng thái | Từ chối đúng quy tắc trạng thái | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-13 | Cung ứng | File workbook chính thức, IMPORT | Import file | Nhận đúng biểu mẫu | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-14 | Cung ứng | Cùng file | Xem hai sheet | Hóa chất và thiết bị đều được đọc | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-15 | Cung ứng | Batch preview | Mở preview | Thấy dòng hợp lệ và dòng lỗi, chưa ghi sổ hàng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-16 | Cung ứng | Có dòng lỗi | Xác nhận | Dòng lỗi không thành hàng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-17 | Cung ứng | Preview sẵn | Xác nhận | Dòng hợp lệ thành chờ đếm | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-18 | Cung ứng | Queue database | Theo dõi job | Trạng thái batch đổi theo worker | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-19 | Cung ứng | Confirm đã xong | Chạy lại | Không thêm dòng trùng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-20 | Cung ứng | File có dòng trống | Import | Dòng trống không làm mất dòng có dữ liệu | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-21 | Kế toán | UPDATE_BOOK_QUANTITY, không COUNT | Nhập số sổ | 0 được giữ, không đổi số đếm | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-22 | Kế toán | IMPORT_BOOK_QUANTITY | Import sổ | Chỉ cập nhật đúng một dòng khớp | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-23 | Kế toán | Ô trống và ô 0 | Ghi sổ | Null khác 0 | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-24 | Kế toán | Hai dòng cùng mã Bravo | Import sổ không có line id | Báo không xác định, không ghi nhầm | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-25 | Kế toán | Dòng đã đếm | Sửa sổ | Số kiểm đếm không đổi | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-26 | Kế toán | Dòng đã duyệt | Sửa sổ | Trạng thái duyệt không đổi | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-27 | Người kiểm đếm | Có COUNT, không có quyền sổ | Mở màn đếm | Không thấy book_quantity | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-28 | Người kiểm đếm | Cùng quyền | Gọi API dòng | Response không có book_quantity | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-29 | Người kiểm đếm | Cùng quyền | Xem network | Không có số sổ | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-30 | Người kiểm đếm | Chỉ EXPORT | Xuất Excel | Ô sổ trống | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-31 | Người kiểm đếm | Có COUNT | Xem preview và lỗi import | Không lộ số sổ | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-32 | Người kiểm đếm | Có COUNT | Xem audit | Không tìm được số sổ | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-33 | Người kiểm đếm | Có COUNT | Mở dashboard và báo cáo | Không có số sổ | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-34 | Người kiểm đếm | COUNT | Nhập 10, 2, 24, 15 | Số lượng 12, khối lượng 255 | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-35 | Người kiểm đếm | COUNT | Nhập null, 0, hạn dùng, bao bì, tem, ngoại quan, đề xuất | 0 khác null, các trạng thái lưu đúng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-36 | Người kiểm đếm | COUNT | Nhập phân loại, model, serial, số lượng, tình trạng dùng, bao bì, ngoại quan, đầy đủ, đề xuất | Lưu đúng, số lượng không tự thành 0 | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-37 | Người kiểm đếm | ADD ảnh, desktop | Tải ảnh từ máy | Ảnh gắn đúng dòng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-38 | Người kiểm đếm | Điện thoại | Tải ảnh hoặc mở camera | Ảnh gắn đúng dòng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01. Chưa có máy thật | |
| UAT-39 | Thành viên đợt | VIEW | Xem và tải ảnh | File trả về, không lộ path | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-40 | Chưa đăng nhập | Hyperlink Excel | Mở link khi chưa đăng nhập | SSO rồi quay lại đúng gallery | Chưa chạy trên trình duyệt đã cấp quyền | BLOCKED | Smoke 302 không phải UAT | |
| UAT-41 | Thành viên đợt | Gallery đã có ảnh | Refresh, phóng to, chuyển ảnh | Ảnh còn, điều hướng đúng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-42 | Người ngoài đợt | Không là thành viên | Mở gallery | Bị từ chối. Không lộ token, path, book_quantity | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-43 | Kiểm đếm và giám sát | Hai người khác nhau | Đếm, gửi, duyệt, yêu cầu đếm lại, đếm lại, duyệt lại | Đúng chuỗi trạng thái, đợt không tự duyệt | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-44 | Người kiểm đếm | Chính người đã đếm | Tự duyệt | Bị từ chối. Dòng đã duyệt không sửa số thực tế | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-45 | Kế toán | Đợt chưa khóa, có quyền sổ | Sửa sổ trên dòng đã duyệt | Sổ vẫn sửa được | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-46 | Cung ứng | Còn dòng chưa duyệt hoặc import đang chạy | Hoàn thành | Bị chặn. Đủ điều kiện thì hoàn thành | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-47 | Thành viên đợt | Đợt completed | Sửa đợt, sửa hoặc xóa ảnh, mở gallery | Sửa và xóa bị chặn. Gallery vẫn xem | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-48 | Cung ứng | EXPORT | Xuất hai sheet | Đúng header, công thức, hóa chất 30 cột, thiết bị 26 cột | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-49 | Cung ứng có quyền sổ | EXPORT và quyền sổ | Xuất | Ô sổ đúng quyền. Hyperlink cột W và S. Có tên người đếm và giám sát | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-50 | Thành viên đợt | VIEW dashboard hoặc report | Lọc báo cáo | Đúng phạm vi thành viên, không cắt im lặng | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-51 | Nội bộ | Phiên đang sống | Đăng nhập, đăng xuất, làm mới token | Phiên đúng, không kẹt | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-52 | Nội bộ | Các màn đang dùng | Supplier, đề nghị hàng, báo giá, import giá mua | Không hồi quy sau nâng Nuxt | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |
| UAT-53 | Nội bộ | Màn có lưới và upload | CommonAgGrid, CommonModal, upload multipart, tải file nhị phân | Các lối dùng chung còn chạy | Chưa đăng nhập | BLOCKED | Cùng điều kiện UAT-01 | |

Tổng UAT đăng nhập: 53. PASS 0. FAIL 0. BLOCKED 53. NOT_RUN 0. Gallery UAT-37 đến UAT-42: BLOCKED, chưa PASS.

## Trạng thái — Claude Code, 2026-12-05 chiều

Tổng 53 case: 0 PASS, 0 FAIL, 53 BLOCKED, 0 NOT_RUN. Claude không chạy case nào vì không đăng nhập thay người dùng và không bypass SSO. Hai lỗi trình duyệt người dùng báo đã sửa (xem `TEST_REPORT.md`), cần xác nhận lại khi chạy case trên trình duyệt. Gallery: chỉ có evidence redirect 302 chưa đăng nhập, chưa có round-trip SSO, nên chưa PASS.

## Phase 06B+ — 2026-12-05 tối

Không đổi số case. Vẫn 53 BLOCKED vì chưa đủ 5 tài khoản persona. Kịch bản 24 bước theo màn mới ở `MANUAL_UAT_GUIDE.md`, dùng kèm danh sách này. Các case cần xem lại theo giao diện mới:

| Case | Thay đổi cần chú ý khi chạy |
| --- | --- |
| UAT-31 | Wizard có 3 bước. Thiếu `VIEW_IMPORT_ERRORS` thì chỉ báo có dòng lỗi, không hiện bảng |
| UAT-33, UAT-50 | Dashboard và Báo cáo đã viết lại. Dashboard có lọc kho/đợt, vẫn trong phạm vi thành viên |
| UAT-46, UAT-47 | Đợt hoàn thành hoặc hủy: không còn nút Nhập Excel, wizard báo đợt đã khóa |
| Mới, ghi ngoài 53 case | Nút "Nhập Excel" ở header chi tiết đợt; nút "Tạo đợt kiểm kê" trên Dashboard; lịch sử hiện nhãn tiếng Việt; file báo cáo xuất có nhãn tiếng Việt; trang rộng hết vùng nội dung |
