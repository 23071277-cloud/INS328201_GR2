<?php

declare(strict_types=1);

/**
 * FN-04: nhãn ENUM (khoá = giá trị DB) + cấu hình import. Không có dữ liệu nghiệp vụ.
 */
return [
    // billing_periods.status - G4 [TL]: Mở / Đã khóa / Mở lại (khoá/mở lại thuộc FN-05.07/05.08)
    'period_status' => [
        'mo' => 'Mở',
        'da_khoa' => 'Đã khóa',
        'mo_lai' => 'Mở lại',
    ],

    // Nhãn trạng thái ghi số trên worklist màn Nhập chỉ số (UX, suy ra từ dữ liệu, không phải trạng thái mới).
    'worklist_status' => [
        'chua_ghi' => 'Chưa ghi',
        'draft' => 'Nháp',
        'nhap' => 'Chờ BQL duyệt',
        'returned' => 'Đã trả lại',
        'da_xac_nhan' => 'Đã duyệt',
    ],

    // meter_readings.status - G5 [SL 2.4]: Nháp / Đã xác nhận
    'reading_status' => [
        'nhap' => 'Nháp',
        'da_xac_nhan' => 'Đã xác nhận',
    ],

    'reading_source' => [
        'thu_cong' => 'Nhập tay',
        'import' => 'Nhập từ Excel',
        'dieu_chinh' => 'Điều chỉnh',
    ],

    // import_batches.status - [ĐX] FN-04.03 mục 11
    'import_status' => [
        'da_tai_len' => 'Đã tải lên',
        'da_kiem_tra' => 'Đã kiểm tra — chờ xác nhận',
        'da_luu' => 'Đã lưu',
        'da_huy' => 'Đã hủy',
    ],

    // H-05 / BA #2 (07/12): cảnh báo chỉ số bất thường khi nhập tay / sửa / import.
    // MỌI NGƯỠNG ĐANG TẮT (null) cho đến khi BA duyệt giá trị. Khi bật: vượt ngưỡng → bắt buộc nhập lý do
    // (lưu vào ghi chú chỉ số + audit); không chặn cứng, không kiểm tra lại chỉ số đã lưu, không thêm cột CSDL.
    'anomaly' => [
        // Tiêu thụ tối đa mỗi kỳ theo tiện ích (kWh / m³), ví dụ 'dien' => '2000'. null = không kiểm tra.
        'max_consumption' => ['dien' => null, 'nuoc' => null],
        // Tiêu thụ > N lần tiêu thụ kỳ liền trước của cùng công tơ, ví dụ '3'. null = không kiểm tra.
        'max_ratio_to_previous' => null,
        // Cột tùy chọn trong file import để ghi lý do vượt ngưỡng cho từng tiện ích của dòng.
        'import_reason_headers' => ['dien' => 'Lý do vượt ngưỡng điện', 'nuoc' => 'Lý do vượt ngưỡng nước'],
    ],

    'import' => [
        // Mẫu file hệ thống: 9 cột đầu cố định theo thứ tự (lấy từ nhóm cột
        // chỉ số của cấu trúc chuẩn 2.4). Cột sau đó được bỏ qua, trừ cột tuỳ chọn bên dưới (nhận theo TÊN, vị trí bất kỳ).
        // "Mã công tơ điện" / "Mã công tơ nước": nhận diện công tơ bằng meter_code (ưu tiên); thiếu cột / ô trống -> cách cũ
        // (mã căn + hậu tố nhãn, hoặc công tơ duy nhất của loại tiện ích) - file cũ vẫn import được.
        'headers' => ['STT', 'CH', 'Họ tên', 'Điện CSĐ', 'Điện CSC', 'Điện CL', 'Nước CSĐ', 'Nước CSC', 'Nước CL'],
        'optional_headers' => ['Tổng cộng', 'Mã công tơ điện', 'Mã công tơ nước'],
        'meter_code_headers' => ['dien' => 'Mã công tơ điện', 'nuoc' => 'Mã công tơ nước'],
        'total_row_labels' => ['tổng', 'tổng cộng'],
        'max_bytes' => 5 * 1024 * 1024,
        'max_rows' => 2000,
        'allowed_extensions' => ['xlsx'],
        'allowed_mimes' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
        ],
        // Chỉ tiêu control total (FN-04.05) - mở rộng bằng cách thêm phần tử, không cần ALTER.
        // actual: 'consumption:<utility>' = Σ(CSC − CSĐ) các dòng chi tiết; 'column' = Σ cột cùng tên.
        'control_metrics' => [
            'electricity_consumption' => ['label' => 'Tổng CL điện', 'column' => 'Điện CL', 'actual' => 'consumption:dien'],
            'water_consumption' => ['label' => 'Tổng CL nước', 'column' => 'Nước CL', 'actual' => 'consumption:nuoc'],
            'grand_total' => ['label' => 'Tổng cộng (tiền)', 'column' => 'Tổng cộng', 'actual' => 'column'],
        ],
    ],
];
