# Energy AI Assistant – cài đặt & cấu hình

## 1. Cài đặt (PowerShell, trong C:\xampp\htdocs)
```powershell
cd C:\xampp\htdocs
Compress-Archive -Path energy-dss -DestinationPath "energy-dss_backup_$(Get-Date -f yyyyMMdd_HHmm).zip"
Expand-Archive -Path "$env:USERPROFILE\Downloads\energy-dss_ai_assistant.zip" -DestinationPath energy-dss -Force
```
Không có migration / không đổi CSDL. Lịch sử chat lưu file trong `storage/agent/`.

## 2. Thêm vào `.env` (giữ nguyên AI_API_KEY, AI_MODEL, AI_ENDPOINT Gemini đang chạy)
```
AI_AGENT_ENABLED=true
AI_AGENT_MODEL=                          # trống = dùng AI_MODEL
AI_FALLBACK_MODEL=models/gemini-flash-lite-latest
AI_AGENT_MAX_STEPS=6                     # số vòng gọi Gemini tối đa / câu hỏi
AI_AGENT_MAX_TOOL_CALLS=12               # số lần truy vấn công cụ tối đa / câu hỏi
AI_AGENT_MAX_OUTPUT_TOKENS=2048
AI_AGENT_HISTORY_TURNS=8                 # số lượt hỏi-đáp gửi kèm làm ngữ cảnh
AI_AGENT_TOOL_RESULT_CHARS=14000         # trần kích thước dữ liệu mỗi công cụ
AI_AGENT_RATE_LIMIT=20                   # số câu hỏi / người / cửa sổ
AI_AGENT_RATE_WINDOW=600                 # giây
AI_AGENT_RETRIES=2
AI_AGENT_TIMEOUT=90
```
Nếu `AI_DRIVER` không phải `gemini`, đặt thêm `AI_AGENT_ENDPOINT=https://generativelanguage.googleapis.com/v1beta`.
Tắt nhanh: `AI_AGENT_ENABLED=false` (nút AI biến mất, API trả "đang tắt").

## 3. Dùng
Nút **AI** góc phải dưới (hoặc Alt+A) → sidebar phải. Màn hình ≥1500px sidebar đẩy nội dung, không che.

## 4. Kiểm thử thật với Gemini (trên máy của bạn)
```powershell
cd C:\xampp\htdocs\energy-dss
C:\xampp\php\php.exe tests\agent\agent_live_smoke.php            # 3 vai trò, hội thoại nhiều lượt
C:\xampp\php\php.exe tests\agent\agent_live_smoke.php bql "câu hỏi bất kỳ"
```
Chỉ đọc CSDL. In ra: công cụ AI đã chọn, khối trực quan, số lệch dữ liệu, token, model.

## 5. Kiến trúc (tóm tắt)
| Thành phần | Vai trò |
|---|---|
| `AgentToolbox` | 10 công cụ CHỈ ĐỌC bọc service sẵn có; kiểm quyền mỗi lần gọi; bỏ tên/email/SĐT; kèm link nguồn |
| `AgentRuntime` | Vòng lặp function calling, giới hạn bước/công cụ, chặn số bịa trong biểu đồ, cảnh báo số lệch trong văn bản |
| `GeminiAgentClient` | Streaming SSE, giữ thoughtSignature, retry 429/5xx → model dự phòng |
| `AssistantController` | `POST /assistant/chat` (SSE, CSRF), `GET /assistant/history`, `POST /assistant/reset` |
| `assistant.js/.css` | Sidebar: stream chữ, KPI, bảng, biểu đồ cột/đường SVG, chip nguồn, nút dừng / thử lại |

Công cụ theo vai trò (lọc theo `config/permissions.php`):
- BQL: tất cả.
- Kỹ thuật: tổng quan, tiêu thụ căn (không chi phí), xu hướng, mục tiêu, cảnh báo liên quan, chi tiết cảnh báo (AlertService::canView), lịch công việc.
- Kế toán: tổng quan + chi phí, tiêu thụ căn + hóa đơn, xu hướng, mục tiêu, cảnh báo.
