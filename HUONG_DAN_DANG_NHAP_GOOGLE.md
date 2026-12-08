# Đăng nhập bằng Google – cấu hình

## 1. Google Cloud Console (console.cloud.google.com)
1. Chọn project (có thể dùng project đang chứa Gemini API key).
2. **APIs & Services → OAuth consent screen** (hoặc *Google Auth Platform → Branding*):
   User type **External** → App name `Energy DSS`, support email, developer email → Lưu.
3. **Audience / Test users** → **Add users**: thêm các Gmail sẽ dùng để đăng nhập (chế độ Testing chỉ cho phép các email này).
4. **Credentials → Create credentials → OAuth client ID** → Application type **Web application**:
   - Authorized redirect URIs: `http://localhost/energy-dss/public/auth/google/callback`
   - Create → sao chép **Client ID** và **Client secret**.

> URI phải khớp tuyệt đối với `APP_URL` trong `.env` + `/auth/google/callback` (cùng `localhost`, không thêm `/` cuối).

## 2. `.env`
```
GOOGLE_LOGIN_ENABLED=true
GOOGLE_CLIENT_ID=xxxxxxxx.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxx
```

## 3. Gán email cho tài khoản
Quản trị hệ thống → Người dùng → Sửa → **Email công việc** = Gmail của người đó. Mỗi email chỉ gán cho 1 tài khoản.

## 4. Đăng nhập
Trang đăng nhập → chọn vai trò → **Đăng nhập bằng Google**.

## Quy tắc
- Chỉ đăng nhập vào tài khoản có sẵn có email trùng; không tự tạo tài khoản; vai trò lấy từ CSDL.
- Chọn sai vai trò, tài khoản ngừng/khóa, email chưa xác minh, email gán cho 2 tài khoản → từ chối.
- Bảo vệ: state + nonce + PKCE (S256), kiểm iss/aud/exp; nhật ký không lưu địa chỉ email Google.
- Đăng nhập mật khẩu giữ nguyên.

## Kiểm thử tự động (Google giả lập, DB bản sao tên *_test)
`php tests/google/google_login_test.php <db_test>`
