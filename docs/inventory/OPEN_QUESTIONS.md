# Câu hỏi còn mở

Phase 01 đã đóng những điểm trước đó bằng quyết định trong `DECISIONS.md`. Còn một điểm không chặn migration cấu trúc bảng.

## Đã đóng

| Câu cũ | Kết luận |
| --- | --- |
| Cột Kho trên từng dòng | Kho của đợt. Dòng import phải khớp tên hoặc mã kho đó |
| Ai được hoàn thành đợt | Function `COMPLETE`, là thành viên, đợt đang `pending_review`. Không kiểm tra tên phòng |
| Xóa dòng đã đếm | Không cho. Chỉ xóa dòng `pending` |
| Cỡ file | Ảnh 10 MB, ba định dạng. Excel kiểm kê 20 MB. Có thể đổi số khi code nếu nghiệp vụ yêu cầu |
| Ngày kiểm đếm dạng chữ | Importer nhận datetime Excel và `dd/MM/yyyy` |

## Còn mở

Không còn câu hỏi mở về cách xuất ảnh. Quyết định nằm ở D19. Runtime Node 24, override có điều kiện và hoãn nợ typecheck nằm ở D20, D21, D22. Chúng không phải câu hỏi nghiệp vụ còn mở.

Override `tar` 8.1.3 đã thử trên Node 24.23.0 và đã gỡ vì `@mapbox/node-pre-gyp` gọi callback và stream mà tar 8 không còn. Không còn bản tar vừa vá advisory vừa tương thích. High này còn lại, không tự chấp nhận ngoại lệ.

UAT đăng nhập vẫn bị chặn: 4 module, 30 function, 0 grant user, 0 grant chức vụ. Chưa có tài khoản test được cấp quyền. Frontend dev đang chạy bằng Node 25. Backend `artisan serve` không lắng nghe cổng 8000.

## Cần người dùng quyết định — 2026-12-05 chiều

1. Phê duyệt hoặc từ chối ngoại lệ bảo mật `tar@7.5.24` (`SECURITY_RISK_ASSESSMENT_TAR.md`, mục 10–12). Chưa có người chịu rủi ro.
2. Kho test `CAA981000D` (id 963) và đợt 1005 `KK-CAA981000D-202612-001` của user 9: xóa hay giữ. Claude không xóa vì đợt không phải fixture của Claude.
3. Tài khoản cho 5 persona UAT. Hiện chỉ user 9 có grant, và grant đó gồm cả `COUNT` lẫn function sổ. Người có `COUNT` sẽ bị chặn xem sổ, nên một tài khoản không đóng được vai Kế toán và Người kiểm đếm cùng lúc.
