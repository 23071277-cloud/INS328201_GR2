# Energy & Utility DSS — Hybrid v2 (NEW SOURCE) · Handover & Static QA

## Nguồn đầu vào và nguyên tắc

- **Source duy nhất**: `energy-dss5 (5).zip` (SHA-256 `9ac46d305fbd251d00442ab1b1cc9b3663073011f1af2cc9503af9d1a76d1f79`). Không sao chép file nghiệp vụ hoặc layout từ bản code cũ.
- **Database tham chiếu**: `energy_dss (26).sql` (SHA-256 `e9092b3f3ac6e4bf09aae02e8d5ea720cde353d270bc86ddae1d581c431d3deb`). File này KHÔNG được chỉnh hoặc thực thi; được bàn giao riêng, không đặt trong ZIP để tránh phát tán dữ liệu đang dùng.
- **Design chuẩn**: bản `Energy_DSS_Hybrid_V2_Mockup.html` có sẵn trong cuộc trò chuyện. Deep Navy `#0D2340`, Corporate Blue `#205B96`, canvas `#F4F7FB`, icon SVG outline, sidebar/topbar nhất quán, dashboard theo vai trò.
- **Phạm vi**: UI/UX trên 103 file view gốc; CSS dùng chung bao phủ các trang giữ nguyên markup; 21 view thay đổi trực tiếp. Không tuyên bố đã kiểm thử thủ công từng màn hình đăng nhập.

## Công nghệ từ source mới

PHP 8.2-compatible native PHP MVC, app/Controllers, app/Services, app/Repositories, routes/web.php, public/index.php; CSS/JS nội bộ, SVG charts, MariaDB. Không bổ sung PHP framework hay JS framework, không dùng CDN. 3 roles `bql`, `ky_thuat`, `ke_toan`.

## Mapping theo module: màn hình source → Hybrid v2 → file

Mọi view nghiệp vụ đi qua `resources/views/layouts/main.php` với `hybrid-v2.css`. Dashboard BQL/Kỹ thuật/Kế toán còn nạp `hybrid-v2-dashboard.css` để có layout riêng. Form/email/error áp dụng styles ở đúng entry-point; menu chỉ hiển thị những route `can(...)` cho phép.

| Nhóm | Số view gốc | File dự kiến áp dụng thiết kế |
|---|---:|---|
| alert_rules | 3 | `alert_rules/form.php`, `alert_rules/index.php`, `alert_rules/show.php` |
| alerts | 4 | `alerts/_j16.php`, `alerts/create.php`, `alerts/index.php`, `alerts/show.php` |
| apartments | 3 | `apartments/form.php`, `apartments/index.php`, `apartments/show.php` |
| approvals | 2 | `approvals/index.php`, `approvals/select_period.php` |
| audit_logs | 2 | `audit_logs/index.php`, `audit_logs/show.php` |
| auth | 1 | `auth/login.php` |
| baselines | 3 | `baselines/form.php`, `baselines/index.php`, `baselines/show.php` |
| bill_emails | 1 | `bill_emails/index.php` |
| billing | 4 | `billing/allocation.php`, `billing/index.php`, `billing/review.php`, `billing/show.php` |
| billing_adjustments | 6 | `billing_adjustments/balances.php`, `billing_adjustments/charge.php`, `billing_adjustments/debit.php`, `billing_adjustments/history.php`, `billing_adjustments/index.php`, `billing_adjustments/show.php` |
| bills | 1 | `bills/notice.php` |
| buildings | 3 | `buildings/form.php`, `buildings/index.php`, `buildings/show.php` |
| comparisons | 1 | `comparisons/index.php` |
| dashboard | 5 | `dashboard/accounting.php`, `dashboard/decision.php`, `dashboard/index.php`, `dashboard/technical.php`, `dashboard/technical_page.php` |
| email_notifications | 2 | `email_notifications/index.php`, `email_notifications/show.php` |
| emails | 3 | `emails/bill_notice.php`, `emails/consumption_verification.php`, `emails/payment_confirmation.php` |
| errors | 4 | `errors/403.php`, `errors/404.php`, `errors/419.php`, `errors/500.php` |
| fees | 2 | `fees/form.php`, `fees/index.php` |
| help | 1 | `help/index.php` |
| imports | 2 | `imports/create.php`, `imports/show.php` |
| layouts | 2 | `layouts/auth.php`, `layouts/main.php` |
| meters | 3 | `meters/form.php`, `meters/index.php`, `meters/show.php` |
| partials | 8 | `partials/breadcrumb.php`, `partials/deactivate_form.php`, `partials/flash.php`, `partials/form_alert.php`, `partials/header.php`, `partials/pagination.php`, `partials/sidebar.php`, `partials/tier_editor.php` |
| payments | 2 | `payments/index.php`, `payments/review.php` |
| periods | 3 | `periods/create.php`, `periods/index.php`, `periods/show.php` |
| readings | 5 | `readings/create.php`, `readings/edit.php`, `readings/index.php`, `readings/select_period.php`, `readings/show.php` |
| recommendation_rules | 3 | `recommendation_rules/form.php`, `recommendation_rules/index.php`, `recommendation_rules/show.php` |
| reports | 1 | `reports/utility.php` |
| residents | 1 | `residents/form.php` |
| system_parameters | 2 | `system_parameters/form.php`, `system_parameters/index.php` |
| targets | 3 | `targets/form.php`, `targets/index.php`, `targets/tracking.php` |
| tariff_proposals | 3 | `tariff_proposals/form.php`, `tariff_proposals/index.php`, `tariff_proposals/show.php` |
| tariffs | 3 | `tariffs/form.php`, `tariffs/index.php`, `tariffs/show.php` |
| technical_tasks | 1 | `technical_tasks/index.php` |
| users | 4 | `users/form.php`, `users/index.php`, `users/password.php`, `users/show.php` |
| vehicles | 1 | `vehicles/form.php` |
| zalo_notifications | 2 | `zalo_notifications/index.php`, `zalo_notifications/show.php` |
| zones | 3 | `zones/form.php`, `zones/index.php`, `zones/show.php` |

## Các thay đổi thực tế

**File gốc thay đổi (22):**
- `resources/views/apartments/index.php`
- `resources/views/auth/login.php`
- `resources/views/buildings/index.php`
- `resources/views/dashboard/accounting.php`
- `resources/views/dashboard/decision.php`
- `resources/views/dashboard/index.php`
- `resources/views/dashboard/technical_page.php`
- `resources/views/emails/bill_notice.php`
- `resources/views/emails/consumption_verification.php`
- `resources/views/emails/payment_confirmation.php`
- `resources/views/errors/403.php`
- `resources/views/errors/404.php`
- `resources/views/errors/419.php`
- `resources/views/layouts/auth.php`
- `resources/views/layouts/main.php`
- `resources/views/meters/index.php`
- `resources/views/partials/header.php`
- `resources/views/partials/sidebar.php`
- `resources/views/tariffs/index.php`
- `resources/views/tariff_proposals/index.php`
- `resources/views/zones/index.php`
- `.env.example` (chỉnh `DB_DATABASE=energy_dss` trùng tên database trong SQL **mới**, chỉ cấu hình mẫu, không có secret)

**Thêm mới (6):**
- `README_HYBRID_V2.md`
- `public/assets/css/hybrid-v2-dashboard.css`
- `public/assets/css/hybrid-v2.css`
- `public/assets/img/hybrid-v2-icons.svg`
- `resources/views/partials/ui_icon.php`
- `tools/mock-bank/config.local.example.php`

**Giải thích:** SVG icon local giảm lệ thuộc emoji theo nền tảng, sidebar giữ nguyên cấu trúc nhóm/đường dẫn/permission; topbar không còn bị dời DOM vào Dashboard. Tất cả form GET/POST, input names, filter names, session, CSRF và dữ liệu Dashboard vẫn từ chính backend hiện có. Email giữ nguyên dữ liệu đầu vào và cơ chế CID image, chỉ đổi palette. Trang login bỏ phần hiển thị công khai danh sách tài khoản và mật khẩu demo (không ảnh hưởng POST /login). Sáu trang danh sách thay icon emoji ở trạng thái rỗng bằng SVG local. CSS có các trạng thái focus, hover, empty, disabled và responsive.

**Không có thay đổi nội dung** ở 203 file được bảo vệ (app/, routes/, config/, JS và migration). Toàn bộ 103 view từ ZIP mới còn tồn tại; có thêm 1 view-partial thuần presentation.

**Đóng gói có chủ đích:** không kèm `.env` gốc, secret trong `tools/mock-bank/config.local.php`, 444 file trong `storage/` có cache, browser session, log, backup SQL, evidence. Giữ `.gitkeep` để các thư mục storage cần thiết tồn tại. File `database/energy_dss_v2.sql` legacy đã có trong source mới và được giữ vì script test/installer tham chiếu, nhưng chứa demo seed gồm các password hash (không phải SQL mới đang chạy). Không công khai ZIP trước khi rà soát mọi dữ liệu seed theo chính sách của tổ chức.

## Ma trận kiểm thử (không giả định PASS khi chưa chạy website)

| Hạng mục | Trạng thái | Bằng chứng | Lưu ý |
|---|---|---|---|
| Kiểm tra ZIP nguồn mới | PASS | Zip CRC / đọc 934 entry | Không lỗi ZIP |
| Bảo toàn 103 view gốc | PASS | So danh sách theo relative path | Chưa phải visual QA 103 trang |
| Backend, routes, API, RBAC, service, query | PASS (bất biến tĩnh) | So byte 203 file | Chưa chứng minh nghiệp vụ chạy thật |
| Field HTML form sửa trực tiếp | PASS (literal field) | Đối chiếu tên field form trong view sửa | Field tạo động không thể xác minh runtime |
| PHP syntax | PASS | `php -l` 403 file, 0 lỗi | PHP CLI 8.4 của sandbox |
| JavaScript syntax | PASS | `node --check` app.js | app.js giữ nguyên |
| CSS syntax | PASS | tinycss2, 5 stylesheets | Không có parse error |
| Link đến local assets | PASS (tĩnh) | Quét các `asset('...')` trong views, không thiếu file | HTTP runtime NOT TESTED |
| SQL mới không thay đổi | PASS | SHA-256 `e9092b3f3ac6e4bf09aae02e8d5ea720cde353d270bc86ddae1d581c431d3deb` | Không thực thi SQL |
| Đăng nhập/đăng xuất/session/RBAC | NOT TESTED | Cần PHP `mbstring`, `pdo_mysql`, MySQL dữ liệu thật | Không có DB ở sandbox |
| CRUD/validation/upload/import/email/Zalo/payment | NOT TESTED | Cần tài khoản, server và cấu hình tích hợp | Không gửi email hoặc giao dịch thật |
| Dashboard và DSS dữ liệu SQL | NOT TESTED | Cần server + SQL đang chạy | Không dùng mock data thay backend |
| Desktop/mobile visual QA | NOT TESTED | Chromium có nhưng môi trường chặn HTTP localhost và `file://` (ERR_BLOCKED_BY_ADMINISTRATOR) | Cần kiểm tra trên XAMPP user |
| Regression E2E | NOT TESTED | Không chạy suite có nguy cơ ghi/xóa DB chính | Cần môi trường test được phê duyệt |
| Packaging & CRC | PASS | Giải nén và ZIP.testzip() sau đóng gói | ZIP gồm source thật |

## Rủi ro cần theo dõi

1. **Source mới khác database import mới**: `.env.example` đã được sửa đúng `energy_dss`, nhưng database thực tế cần cấu hình đúng tên DB, port và credential local. README source cũ vẫn nhắc database demo legacy; không được nhập nhầm SQL cũ vào DB chính.
2. **CSS cũ có nhiều quy tắc:** `app.css`, `dashboard.css` được giữ để bảo toàn trình bày hiện hữu. `hybrid-v2.css` / `hybrid-v2-dashboard.css` sẽ ghi đè phần trình bày. Phải kiểm thử từng trang trình duyệt, đặc biệt các bảng rộng, modal và màn hình kỹ thuật.
3. **BQL header**: trước đây `decision.php` chuyển user DOM về dashboard. Đã bỏ phép di chuyển giao diện, giữ tài khoản tại topbar, không thay session hay logout.
4. **Icon sprite:** các icon `<svg><use href="...svg#symbol"></use></svg>` lấy qua `asset()` nội bộ. Kiểm tra tải HTTP trên Windows để xác nhận server phục vụ `image/svg+xml`.
5. **Dữ liệu nhạy cảm:** không bao giờ đăng công khai `energy_dss (26).sql`, `.env` gốc, backup, Mock Bank secret; báo cáo audit không sao chép các giá trị đó.

## Chạy trong XAMPP Windows

1. Giải nén ZIP, tìm thư mục thực có `bootstrap.php`, `app/`, `resources/`, `public/` (gốc ZIP giữ cấu trúc `energy-dss5/energy-dss/energy-dss/`).
2. Mở XAMPP, chạy MySQL/MariaDB. Database mới đã cung cấp là `energy_dss`. **Không cần import nếu DB của máy đã có dữ liệu này; tuyệt đối không tự reset DB.**
3. Tạo `.env` trên máy bằng cách sao chép `.env.example`. Chỉnh `APP_URL=http://127.0.0.1:8010`, `DB_DATABASE=energy_dss`, `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` phù hợp máy cá nhân. Giữ secrets chỉ trong `.env` local, không chia sẻ lại.
4. PowerShell tại thư mục có `bootstrap.php`:
   `& "C:\xampp\php\php.exe" -S 127.0.0.1:8010 -t public public/index.php`
5. Vào `http://127.0.0.1:8010/login`, lần lượt đăng nhập đủ 3 vai trò và kiểm tra Dashboard, form, bảng, lọc, gửi thông báo (test không gửi thật), upload và responsive (390/768/1440px).
6. Nếu muốn dùng Apache, đảm bảo `mod_rewrite` hoạt động và dùng URL tương ứng `public/` trong `APP_URL`.

**Dependency mới:** Không thêm package; SVG sprite + CSS/PHP helper nội bộ. `php -l` là kiểm thử cú pháp, không thay thế chạy ứng dụng trên PHP 8.2 XAMPP.
