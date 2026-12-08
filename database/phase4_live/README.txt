Phase 4 - script CSDL cho CSDL THẬT `energy_dss` (MariaDB 10.4.32). KHÔNG tự chạy; không tạo CSDL mới.
Thứ tự (phpMyAdmin > energy_dss > tab SQL), SAO LƯU trước (Export toàn bộ, kèm trigger):
  1. phase4_01_prevalidation_readonly.sql   chỉ SELECT - xem P03 (dòng vi phạm), P04 (khóa ngoại), P05 (điều kiện bảng)
  2. phase4_02_add_check_constraints.sql    23 CHECK; tự bỏ qua ràng buộc đã có hoặc còn dòng vi phạm
     hoàn tác: phase4_02_rollback_check_constraints.sql
  3. phase4_03_user_notifications.sql       tạo bảng lịch sử thông báo (N-01); từ lúc này ứng dụng bắt đầu lưu thông báo
     hoàn tác: phase4_03_rollback_user_notifications.sql (chỉ xóa khi bảng rỗng)
Không thêm (giữ ở tầng service, H-04): chk_pricing_origin, chk_alert_scope_target.
Cài mới / CSDL test: KHÔNG cần các file này - database/energy_dss_v2.sql đã có sẵn 23 CHECK và bảng user_notifications.
