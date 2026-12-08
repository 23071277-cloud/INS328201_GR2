# Kết quả kiểm thử thanh bên

**Ngày chạy:** 22/10/2026  
**Bộ kiểm thử:** `tests/sidebar_ui_test.php`  
**Môi trường:** PHP 8.2, MySQL XAMPP, Chrome headless; dữ liệu trên database tạm dựng từ `database/energy_dss_v2.sql`.

| Nhóm test case | PASS | FAIL | Trạng thái |
|---|---:|---:|---|
| Fixture kiểm tra badge công tơ chưa ghi | 1 | 0 | PASS |
| Sidebar BQL: cấu trúc, quyền, badge, trang con, tiền tố đường dẫn XAMPP | 10 | 0 | PASS |
| Sidebar Kế toán và Kỹ thuật: cấu trúc, quyền, badge, trang con | 10 | 0 | PASS |
| Chrome UI: 6 kịch bản Việt/Anh, mở/đóng nhóm, badge, tải lại, trang con | 51 | 0 | PASS |
| **Tổng** | **72** | **0** | **PASS** |

**Kiểm tra cú pháp:** `DashboardService.php`, `sidebar.php`, `sidebar_ui_test.php` đều hợp lệ (`php -l`).  
**Dữ liệu:** chỉ dùng database kiểm thử tạm; database được dọn sau khi chạy.

