# Bug log

| ID | Mức độ | Vấn đề | Nguyên nhân | Cách xử lý | Trạng thái |
|---|---|---|---|---|---|
| BUG-001 | Trung bình | Bấm “Kỳ thu phí” trong XAMPP cài dưới thư mục con thì trang mở nhưng nhóm “Làm việc hàng tháng” bị thu gọn, mục không được tô sáng. | Sidebar so khớp `REQUEST_URI` có tiền tố `APP_URL` với regex route không có tiền tố. | Chuẩn hóa đường dẫn theo `APP_URL` trước khi xác định nhóm/mục đang mở; thêm regression test với tiền tố `/energy-dss/public`. | Đã sửa, 72/72 test PASS. |
| TEST-001 | Thấp (test harness) | Kiểm thử Chrome headless không xử lý đúng query chứa tiếng Việt trên Windows. | `escapeshellarg()` làm biến đổi ký tự `%`/Unicode khi dựng lệnh shell. | Gọi Chrome qua `proc_open()` dạng mảng đối số để giữ nguyên URL và tham số Unicode. | Đã sửa; 6 kịch bản Chrome PASS. |

**Bug ứng dụng còn mở:** Không.

