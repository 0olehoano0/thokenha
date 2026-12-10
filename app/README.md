# Thợ Kề Nhà trên Android và iOS

Ứng dụng dùng React Native, Expo và TypeScript. Bản đầu có đăng ký, đăng nhập sau khi kích hoạt email, trang chủ đọc tin tức và chỉnh sửa tài khoản. Có thể chọn ảnh đại diện từ thư viện khi đăng ký hoặc thêm ảnh trong **Tài khoản → Chỉnh sửa thông tin**.

## Chạy thử

1. Chạy `php artisan migrate` và khởi động Laravel theo hướng dẫn của backend.
2. Từ thư mục `app`, chạy `npm ci` và `npm start`. Mở app bằng Expo Go tương thích với Expo SDK của dự án hoặc bằng bản development build.
3. Đăng ký một tài khoản thử nghiệm. Mở liên kết kích hoạt từ email rồi đăng nhập vào app. Khi Laravel dùng `MAIL_MAILER=log`, tìm liên kết trong nhật ký Laravel ở `backend/storage/logs`.
4. Vào **Tài khoản → Chỉnh sửa thông tin**, chọn ảnh và nhấn **Lưu thay đổi**. Khởi động lại app để kiểm tra phiên đăng nhập và ảnh đã lưu.

Android Emulator dùng `http://10.0.2.2:8000/api/v1` khi Laravel chạy trên cùng máy Windows ở cổng 8000. iOS Simulator cần máy Mac và mặc định truy cập `http://127.0.0.1:8000/api/v1` của máy Mac. Khi dùng điện thoại thật hoặc backend trên máy khác, sao chép `.env.example` thành `.env.local` và đặt `EXPO_PUBLIC_API_URL` thành địa chỉ HTTPS mà thiết bị truy cập được. Liên kết kích hoạt được tạo từ cấu hình `APP_URL` của Laravel, nên máy mở email cũng cần truy cập được địa chỉ đó.
