# Đánh giá rủi ro `tar` 7.5.24

Ngày: 2026-12-05. Phạm vi: frontend Nuxt 4.7.1, Nitro 2.14.0, lockfile sau khi gỡ override `tar@8.1.3`. Không phải chấp thuận ngoại lệ. `npm audit` vẫn FAIL.

## 1. Advisory

Nguồn: `npm audit` Node 24.23.0 trên lockfile sau rollback (`F:\tmp\npm-audit-rollback.json`) và GitHub Advisory API `https://api.github.com/advisories/{GHSA}` tải ngày 2026-12-05. npm ghi severity gói `tar` là high, range `<=8.0.1`, `fixAvailable` trỏ sang dòng 8. Trường CVSS trong object `via` của npm là score 0 và vector null, nên điểm dưới đây lấy từ `cvss_severities.cvss_v4` của GitHub. Không có CVSS v3 trên các bản ghi này.

Gói đang cài: `tar@7.5.24` tại `node_modules/@mapbox/node-pre-gyp/node_modules/tar`. Bản vá thấp nhất theo GitHub là `8.0.0`, riêng GHSA-7c32-79xj-j3jp là `8.0.2`. Mọi advisory dưới đây đều phủ `7.5.24`.

| npm | GHSA | CVE | GitHub | Range | Vá | CVSS v4 |
| --- | --- | --- | --- | --- | --- | --- |
| 1251052 | GHSA-25mm-r35j-6hgm | CVE-2026-140252 | high | `>=7.5.22 <8.0.0` | 8.0.0 | 7.1 |
| 1251100 | GHSA-mhqm-9wj8-w7r4 | CVE-2026-140244 | high | `<8.0.0` | 8.0.0 | 7.2 |
| 1251101 | GHSA-jmj2-9c5q-vw73 | CVE-2026-140245 | high | `>=7.5.5 <8.0.0` | 8.0.0 | 7.2 |
| 1251102 | GHSA-hqgx-p3r3-2cfg | CVE-2026-140246 | high | `<8.0.0` | 8.0.0 | 7.2 |
| 1251103 | GHSA-gvrf-jx37-rjv5 | CVE-2026-140247 | high | `<8.0.0` | 8.0.0 | 7.2 |
| 1251104 | GHSA-6wwr-g865-f46r | CVE-2026-140248 | high | `>=7.5.22 <8.0.0` | 8.0.0 | 7.2 |
| 1251105 | GHSA-4pf9-5fpx-xmr6 | CVE-2026-140249 | high | `>=7.5.5 <8.0.0` | 8.0.0 | 7.2 |
| 1251106 | GHSA-3wwj-8j6r-q339 | CVE-2026-140250 | high | `>=7.5.5 <8.0.0` | 8.0.0 | 7.2 |
| 1251107 | GHSA-98v3-7xjr-fg83 | CVE-2026-140251 | high | `>=7.5.22 <8.0.0` | 8.0.0 | 7.1 |
| 1251110 | GHSA-wpwg-r92p-fjjh | CVE-2026-140234 | high | `<8.0.0` | 8.0.0 | 7.1 |
| 1251111 | GHSA-rgjp-p5j7-w36x | CVE-2026-140235 | high | `>=7.5.0 <8.0.0` | 8.0.0 | 7.2 |
| 1251112 | GHSA-qv2w-fc3h-pm27 | CVE-2026-140236 | high | `<8.0.0` | 8.0.0 | 7.2 |
| 1251113 | GHSA-p96f-8xj2-g85p | CVE-2026-140237 | medium | `>=7.0.0 <8.0.0` | 8.0.0 | 6.9 |
| 1251114 | GHSA-mpg7-vg3p-wc3m | CVE-2026-140238 | high | `<8.0.0` | 8.0.0 | 7.2 |
| 1251115 | GHSA-ffhw-4r4q-5cwv | CVE-2026-140239 | high | `<8.0.0` | 8.0.0 | 7.2 |
| 1251116 | GHSA-7c32-79xj-j3jp | CVE-2026-140240 | high | `<8.0.2` | 8.0.2 | 7.1 |
| 1251117 | GHSA-72fp-85cc-g945 | CVE-2026-140241 | high | `>=7.5.22 <8.0.0` | 8.0.0 | 7.1 |
| 1251319 | GHSA-xm6h-2993-3ch9 | CVE-2026-140230 | high | `<8.0.0` | 8.0.0 | 7.1 |
| 1251320 | GHSA-9hmx-4f52-v64x | CVE-2026-140231 | high | `<8.0.0` | 8.0.0 | 7.1 |
| 1251643 | GHSA-9239-v992-p74f | CVE-2026-140229 | high | `<8.0.0` | 8.0.0 | 7.1 |

Vector chung của nhóm high là `AV:N/AC:L/AT:N/PR:N/UI:P`. GHSA-p96f-8xj2-g85p là `AV:L/AC:L/AT:N/PR:N/UI:N`, CVSS 6.9. npm xếp advisory này moderate. Tóm tắt chính thức, không rút gọn thành cách khai thác:

- GHSA-25mm-r35j-6hgm: `UnpackSync` không hoàn tất extraction sync-stream sau một entry lỗi.
- GHSA-mhqm-9wj8-w7r4, GHSA-jmj2-9c5q-vw73, GHSA-gvrf-jx37-rjv5, GHSA-6wwr-g865-f46r, GHSA-4pf9-5fpx-xmr6, GHSA-3wwj-8j6r-q339: symlink thoát thư mục giải nén.
- GHSA-hqgx-p3r3-2cfg: SymbolicLink thoát trên host không phải Windows qua dấu phân cách `\`.
- GHSA-98v3-7xjr-fg83: extraction async deadlock khi `linkpath` là relative phân cấp của chính path đó.
- GHSA-wpwg-r92p-fjjh: cắt NUL chưa đủ trong tên ustar, GNU và PAX.
- GHSA-rgjp-p5j7-w36x: PAX extended header bị tách theo newline thay vì theo độ dài.
- GHSA-qv2w-fc3h-pm27: PAX size vẫn áp vào meta entry GNU/PAX.
- GHSA-p96f-8xj2-g85p: ReadEntry áp lại PAX size đang chờ, cho phép smuggling metadata-body.
- GHSA-mpg7-vg3p-wc3m: newline trong record PAX giả thuộc tính entry. Tiêu đề GitHub nói path overwrite dẫn tới npm postinstall RCE trên Windows.
- GHSA-ffhw-4r4q-5cwv: global PAX header chèn `linkpath` vào `tar.Parser`, qua mặt strict mode.
- GHSA-7c32-79xj-j3jp: archive nhỏ làm cạn bộ nhớ hoặc CPU qua path-reservation. CVE-2026-140240. Vá 8.0.2.
- GHSA-72fp-85cc-g945: exception không bắt khi gặp magic zstd 4 byte nếu Node không có zstd native.
- GHSA-xm6h-2993-3ch9: `PathReservations.getDirs()` tốn bộ nhớ bậc hai theo độ sâu `linkpath`.
- GHSA-9hmx-4f52-v64x: giải nén trong hạn mức ratio vẫn buffer không backpressure; entry size 0 xếp hàng không giới hạn.
- GHSA-9239-v992-p74f: cấp phát bộ nhớ không giới hạn, đi vòng `maxDecompressionRatio`.

API bị ảnh hưởng là đường giải nén và đọc header: `tar.x`, `tar.extract`, `Unpack`, `UnpackSync`, `ReadEntry`, `tar.Parser`, PAX/ustar/GNU, kiểm tra symlink. Không có advisory nào trong danh sách này mô tả `tar.create` là API bị lỗi.

## 2. Chuỗi phụ thuộc

```text
nuxt@4.7.1
  -> @nuxt/nitro-server@4.7.1
    -> nitropack@2.14.0
      -> @vercel/nft@1.11.20
        -> @mapbox/node-pre-gyp@2.0.3
          -> tar@7.5.24
```

`package.json` không còn khóa `overrides`. `@mapbox/node-pre-gyp@2.0.3` khai báo `tar: ^7.4.0`. Đây là dependency duy nhất kéo `tar` trong `package-lock.json`.

## 3. Điều kiện khai thác

Cần một tiến trình Node gọi API giải nén hoặc parser của `tar` trên một archive. Archive phải mang cấu trúc mà advisory mô tả: symlink lồng, header PAX, magic zstd, hoặc entry làm đầy path-reservation. Người dùng phải đưa được archive đó tới lời gọi đó. CVSS của nhóm high có `UI:P`. Advisory không mô tả lỗi khi chỉ `require('tar')` mà không giải nén.

## 4. Bằng chứng reachability

Đã đọc source đã cài, không suy từ tên gói.

- `tar` chỉ được `require` trong `@mapbox/node-pre-gyp/lib/install.js`, `lib/package.js` và `lib/testpackage.js`.
- `install.js` gọi `tar.extract({ cwd, strip: 1, onentry })` rồi pipe stream của file local hoặc của bản tải về. `package.js` gọi `tar.create({ portable:false, gzip:true, filter, file, cwd }, files, callback)`.
- File chính `lib/node-pre-gyp.js` không `require('tar')`. `tar` chỉ được nạp khi lệnh `install` hoặc `package` chạy.
- `@vercel/nft/out/analyze.js` `require('@mapbox/node-pre-gyp')` và đăng ký locator. `utils/binary-locators.js` chỉ gọi `versioning.js` và `napi.js` để trả path module. Không gọi `install`, `package`, `tar.extract` hay `tar.create`.
- Script của `@vercel/nft` và `@mapbox/node-pre-gyp` là test, lint, coverage, build, prettier. Không có script cài đặt gọi `node-pre-gyp`.
- `frontend/package.json` chỉ có `postinstall: nuxt prepare`.
- Excel kiểm kê đi qua PhpSpreadsheet. Ảnh đi qua disk Laravel `local`. Không có đường nào trong backend hay trang gallery đưa file người dùng vào `tar`.

## 5. Runtime

| Môi trường | `tar` có được chạy | Archive từ đâu | Người dùng điều khiển archive |
| --- | --- | --- | --- |
| A. Dev server Nuxt | Không thấy lời gọi. Dev server không chạy `node-pre-gyp install` | Không có | Không |
| D. Nitro production | Module không nằm trên request path ứng dụng. Build mới sau rollback (`F:\tmp\bateco-fe-tar7\.output`, 2026-12-05 13:47): `server/node_modules` có 29 gói, không có `tar`, `@mapbox/node-pre-gyp` hay `@vercel/nft`; không file nào trong `.output/server` chứa chuỗi `node-pre-gyp` (VERIFIED_BY_CLAUDE) | Không có từ upload Excel hoặc ảnh | Không, với các đường đã đọc |

Vắng mặt trong `.output` không được dùng làm kết luận an toàn. Nếu process production được khởi động từ checkout còn `node_modules`, gói vẫn nằm trên đĩa của host.

## 6. Build và cài đặt

| Môi trường | Kết luận |
| --- | --- |
| B. `npm ci` và lifecycle | `npm ci` xác thực integrity rồi chạy `nuxt prepare`. Hai parent của `tar` không có install script gọi `tar`. `tar.extract` không nằm trên đường cài mặc định |
| C. `npm run build` | Nitro gọi nft để lần file. nft định vị binary, không giải archive. `tar` vẫn được cài vào `node_modules` của máy build |
| E. CI/CD và deploy | Repo không có GitHub Actions, GitLab CI, Azure Pipelines, Jenkinsfile hay Dockerfile. `docs/inventory/DEPLOYMENT.md` ghi bước 10: trên checkout của server chạy `npm ci` rồi `npm run build`, sau đó restart process mà site proxy tới. Tài liệu không nói process đang chạy có dùng `node_modules` của checkout hay chỉ dùng `.output`. Máy đang viết báo cáo không phải server production. IIS không được cài trên máy này |

Upload Excel và ảnh không đi vào `tar` ở cả build lẫn runtime ứng dụng.

## 7. Bản vá tương thích

Đã kiểm một lần trên registry, 2026-12-05:

- `tar` mới nhất là 8.1.3. Dòng này vá advisory, kể cả mốc 8.0.2.
- `@mapbox/node-pre-gyp` mới nhất vẫn 2.0.3 và vẫn khai báo `tar: ^7.4.0`.
- `@vercel/nft` mới nhất vẫn 1.11.20 và vẫn khai báo `@mapbox/node-pre-gyp: ^2.0.0`.
- `nitropack` mới nhất vẫn 2.14.0 và vẫn khai báo `@vercel/nft: ^1.11.12`.

Override `tar@8.1.3` đã thử và đã gỡ. `tar.create` của 8.1.3 trả Promise và không gọi callback mà parent truyền. `tar.extract` trả Promise, không còn đích stream cho `pipe`. Parent treo hoặc ném lỗi. Không áp dụng lại.

NO_COMPATIBLE_PATCH_AVAILABLE.

Không fork, không vá tay, không hạ Nuxt, không `npm audit fix --force`.

## 8. Kiểm soát bù

| Biện pháp | Khả thi với hạ tầng hiện tại |
| --- | --- |
| `npm ci` theo lockfile đã review | Có. Deploy doc đã yêu cầu `npm ci`. Không xóa advisory |
| Registry tin cậy | Có. Lockfile trỏ `registry.npmjs.org` và có integrity |
| Kiểm tra integrity gói | Có. `npm ci` từ chối lockfile lệch integrity |
| Tài khoản build ít quyền | Chưa có trên máy này. Là quy trình lúc triển khai, không đổi kiến trúc trong phase này |
| Build trong môi trường tách | Làm được cho lần kiểm: cây `F:\tmp\bateco-fe-tar7`. Production chưa có môi trường build tách được ghi nhận |
| Không giải archive không tin cậy bằng `tar` | Đúng với code ứng dụng. Giữ thêm quy tắc vận hành: không chạy `node-pre-gyp install` hoặc `package` trên archive ngoài lockfile |
| Không đưa dependency chỉ dùng lúc build lên runtime | `.output` là artifact Nitro. Chưa chứng minh server production chỉ chạy artifact đó. Đề xuất vận hành, chưa áp dụng, không đổi kiến trúc |
| Theo dõi bản vá upstream | Có. Theo `nitropack`, `@vercel/nft`, `@mapbox/node-pre-gyp`, `tar` |

## 9. Rủi ro còn lại

Request kiểm kê, gallery, Excel và SSR không gọi API bị lỗi. Rủi ro còn lại nằm ở máy đã cài `node_modules`: nếu một tiến trình trên máy đó chạy `node-pre-gyp install` hoặc `package` với archive không tin cậy, các advisory high áp dụng được. Deploy doc hiện yêu cầu `npm ci` và `npm run build` trên checkout của server, nên host triển khai có thể chứa `tar@7.5.24` dù `.output` không bundle nó. Mức này chưa được chấp nhận.

## 10. Quyết định đề xuất

SECURITY_EXCEPTION_PENDING_APPROVAL.

Không đánh dấu ACCEPTED. Không đổi `npm audit` FAIL thành PASS. Không tuyên bố READY_FOR_PHASE_06C.

## 11. Chủ rủi ro đề xuất

Người phụ trách triển khai frontend và Security Team. Chưa chỉ định tên người. Chưa có phê duyệt.

## 12. Hạn ngoại lệ đề xuất

Đến bản parent tương thích chấp nhận `tar` `>=8.0.2`, hoặc ngày rà soát 2027-03-05, điều kiện nào tới trước. Đây là đề xuất, chưa có hiệu lực.

## 13. Theo dõi khắc phục

| Việc | Trạng thái |
| --- | --- |
| Gỡ override không tương thích | Đã làm |
| Ghi assessment | Đã làm, tài liệu này |
| Phê duyệt ngoại lệ | Chưa |
| Bản parent nhận `tar>=8.0.2` | Chưa có trên registry ngày 2026-12-05 |
| Build lại sau rollback | Xong. `npm ci` exit 0, `npm run build` exit 0 (39,9 s), Node 24.23.0, `F:\tmp\bateco-fe-tar7` (VERIFIED_BY_CURSOR). Claude đối chiếu sha256 `package.json`, `package-lock.json`, `nuxt.config.ts` và `diff -rq` `app`, `server`, `public` với `frontend/` hiện tại: trùng khớp. Không build lại |
| `npm audit` sau rollback | Exit 1 cả full và `--omit=dev` (`F:\tmp\tar7-audit-exit.txt`). Vẫn FAIL |
