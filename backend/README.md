<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## MySQL cục bộ cho Thợ Kề Nhà

Trong thư mục `backend`, sao chép `.env.example` thành `.env` và đặt
`DB_PASSWORD` nếu đây là lần thiết lập đầu tiên. Sau khi mở Docker Desktop, chạy
`docker compose up -d --wait mysql` để khởi động MySQL 8.4. Cấu hình mặc định
dùng cơ sở dữ liệu `thokenha` tại `127.0.0.1:3306`.

Chạy `composer run setup` để cài phụ thuộc và khởi tạo Laravel, hoặc chạy
`php artisan migrate` nếu môi trường Laravel đã sẵn sàng. Có thể dùng máy chủ
MySQL có sẵn bằng cách tạo cơ sở dữ liệu và tài khoản tương ứng, rồi cập nhật
các biến `DB_*` trong `.env`.

Trên Windows, khởi động máy chủ phát triển bằng
`php artisan serve --host=127.0.0.1 --port=8000 --no-reload`. Tùy chọn
`--no-reload` giữ các biến thư mục tạm của Windows cho tiến trình PHP để
đọc được yêu cầu tải ảnh. Khởi động lại tiến trình sau khi sửa `.env`.

Chạy `php artisan schedule:work` trong môi trường phát triển để hệ thống
chuyển các tin tìm thợ quá hạn sang **Hết hạn** mỗi phút. Có thể chạy
`php artisan requests:expire` để kiểm tra và cập nhật ngay.

## Giao diện quản trị

Mở [trang đăng nhập](http://thokenha.test:8000/login) rồi vào
[tổng quan quản trị](http://thokenha.test:8000/admin) để xem yêu cầu dịch vụ,
hồ sơ thợ chờ duyệt, phiếu hỗ trợ và số tài khoản hoạt động.

- [Tài khoản](http://thokenha.test:8000/admin/users) hỗ trợ tìm và lọc,
  thêm, sửa, kích hoạt, khóa, mở khóa và xóa tài khoản khách hoặc thợ. Xóa
  tài khoản thu hồi quyền truy cập và lưu lịch sử nghiệp vụ. Mục **Xem hoạt động**
  hiển thị lần đăng nhập gần nhất, phiên còn hiệu lực, lịch sử thao tác, số
  yêu cầu, đề nghị và tin nhắn.
- [Tin tức](http://thokenha.test:8000/admin/news) hỗ trợ tạo, chỉnh sửa, xóa,
  lưu nháp và xuất bản. Bài đã xuất bản xuất hiện trên API công khai.
- [Tin đăng của khách](http://thokenha.test:8000/admin/requests) hiển thị
  các yêu cầu dịch vụ từ ứng dụng. Quản trị viên có thể tìm và lọc tin, xem
  ảnh, đề nghị, báo giá, lịch hẹn và lịch sử xử lý. Từ trang chi tiết, có thể
  xem tên người đăng, số điện thoại, địa chỉ, khu vực và tình trạng cần xử lý.
  Tin mới cần duyệt trước khi hiển thị cho thợ. Quản trị viên có thể phân loại,
  duyệt, điều phối, hủy hoặc xóa tin. Tin đã xóa rời khỏi ứng dụng, đồng thời
  giữ lịch sử trong bộ lọc **Đã xóa**.
- [Hồ sơ thợ](http://thokenha.test:8000/admin/workers) có danh sách hồ sơ chờ
  duyệt, đã duyệt hoặc đã từ chối, kèm khu vực, chuyên môn, thông tin liên hệ
  và ghi chú duyệt.

[Đăng ký làm thợ](http://thokenha.test:8000/dang-ky-tho) tạo tài khoản và hồ sơ
chờ duyệt cho thợ cá nhân hoặc đội thợ. Tài khoản cần xác nhận email hoặc được
quản trị viên kích hoạt trước khi duyệt hồ sơ. Người đã có tài khoản chọn
**Đã có tài khoản** trên trang đăng ký hoặc gửi hồ sơ qua API ứng dụng bằng
`PUT /api/v1/me/worker-profile`.

Khu vực nhận việc trên web chọn theo **Tỉnh/Thành phố → Xã/phường**, mặc định
Thanh Hóa. Danh mục gồm xã và phường theo mã chính thức. Xem
[danh mục Cục Thống kê](https://danhmuchanhchinh.nso.gov.vn/Lich_Su_Moi.aspx)
và [bản dữ liệu v5.2.0](https://github.com/thanglequoc/vietnamese-provinces-database/releases/tag/v5.2.0)
được nạp bởi `OfficialAreaSeeder`. Chạy `php artisan migrate --seed` để nạp
danh mục. API `GET /api/v1/catalog` trả danh sách `provinces`, còn
`?province_code=38` lọc `areas` theo tỉnh. Có thể thêm `unit_type=commune`
hoặc `unit_type=ward`. Dùng `areas[].id` để lưu liên kết nghiệp vụ.
Trường `ward_code` chứa mã hành chính chính thức của cả xã và phường.

Hồ sơ thợ có số điện thoại liên hệ, địa chỉ thường trú và hai ảnh CCCD. Chấp
nhận JPG, PNG hoặc WebP tối đa 8 MB và 16 megapixel mỗi ảnh. Có thể bổ sung thông tin cho hồ sơ
đã tạo. Khi cập nhật, để trống trường nào để giữ dữ liệu đã lưu của trường đó.

Địa chỉ thường trú và ảnh được mã hóa trong MySQL. Quản trị viên xem ảnh từ
trang duyệt hồ sơ và chủ hồ sơ xem qua API xác thực. Khi xóa tài khoản, hệ
thống xóa ảnh và địa chỉ xác minh, đồng thời giữ lịch sử nghiệp vụ.

Tạo tài khoản quản trị đầu tiên từ thư mục `backend`. Lệnh hỏi tên và mật
khẩu trong terminal, với mật khẩu được nhập ẩn.

```powershell
& "$env:TEMP\appTKN-php\php.exe" artisan account:create-admin email@example.com
```

Với tài khoản đã kích hoạt, dùng `account:admin email@example.com` để cấp
quyền quản trị.

## API Thợ Kề Nhà

Với Laravel chạy ở cổng 8000, URL gốc cục bộ là
`http://thokenha.test:8000/api/v1`. Đặt `APP_URL` theo địa chỉ backend thực tế
để email kích hoạt mở đúng máy chủ.
`GET /catalog` và `GET /posts` dùng được ngay. Các API cần đăng nhập nhận
`Authorization: Bearer <token>`. Gửi `Accept: application/json` khi gọi API.
Các API danh sách phân trang và trả dữ liệu trong trường `data`.

### Khởi tạo dữ liệu và tài khoản quản trị

Trong thư mục `backend`, chạy lần lượt các lệnh sau. Giữ queue worker chạy để
xử lý email kích hoạt, đặt lại mật khẩu và thông báo.

```powershell
php artisan migrate --seed
php artisan queue:work --tries=4
```

Với PHP portable đã dùng ở dự án, thay `php` bằng
`& "$env:TEMP\appTKN-php\php.exe"`. Backend cần các extension PHP
`pdo_mysql` và `gd`. Nếu dùng PHP khác, đặt `upload_max_filesize` tối thiểu
`8M` và `post_max_size` tối thiểu `70M` để nhận tối đa 8 ảnh mỗi yêu cầu.

1. Gọi `POST /auth/register` với `name`, `email`, `password`,
   `password_confirmation` và `phone` nếu có.
2. Mở liên kết kích hoạt trong email. Với cấu hình cục bộ `MAIL_MAILER=log`,
   đọc email trong `storage/logs/laravel.log` sau khi worker xử lý.
3. Để cấp quyền quản trị, chạy `php artisan account:admin email@example.com`
   với email của tài khoản đã kích hoạt.
4. Gọi `POST /auth/login` với `email`, `password` và `device_name`.
   Token có hiệu lực 30 ngày. `POST /auth/logout` thu hồi token hiện tại.
5. Lấy mã khu vực từ danh mục xã, phường đã nạp. Dữ liệu mẫu mở sửa điện và sửa
   nước. Dùng `PATCH /admin/catalog/categories/{id}` với `{"active":true}`
   để mở thêm hạng mục khi đã có thợ phù hợp.

Gọi `POST /auth/activation/resend` hoặc `POST /auth/password/forgot` với
`email`. Đặt lại mật khẩu bằng `POST /auth/password/reset` với `email`,
`token`, `password` và `password_confirmation`. Đổi hoặc đặt lại mật khẩu
thu hồi token của các thiết bị đang đăng nhập.

### Luồng tích hợp mobile

| Nhóm | API chính |
| --- | --- |
| Hồ sơ | `GET/PATCH /me` cập nhật thông tin và chuyển `active_role` giữa `customer` và `worker`. `POST /me/password` đổi mật khẩu với `current_password`. |
| Thợ | `PUT /me/worker-profile` nhận `display_name`, `is_team`, `area_ids`, `category_ids` và `bio` tùy chọn. Quản trị duyệt tại `PATCH /admin/worker-profiles/{worker}/review` với `status`. `PATCH /me/worker-profile/availability` bật hoặc tắt nhận việc. |
| Đăng việc | `POST /requests` nhận `title`, `description`, `address`, `contact_phone`, `area_id`, `category_id` và thời gian mong muốn nếu có. Có thể dùng số điện thoại đã lưu trong tài khoản. Gửi ảnh qua multipart `photos[]`. Yêu cầu cải tạo hoặc cần phân loại phải có ít nhất một ảnh. |
| Tìm và theo dõi việc | `GET /requests?scope=customer\|worker\|available`. `GET /requests/{id}` trả URL ảnh cần token và chỉ hiện địa chỉ cho các bên có quyền. Khách chỉnh yêu cầu trước khi có đề nghị. |
| Sửa và lắp | Thợ gửi `POST /requests/{id}/proposals` với `kind=repair`, `scheduled_at` và `estimated_price` hoặc `survey_fee`. Khách chọn bằng `POST /requests/{id}/proposals/{proposal}/select`. Hai bên gọi `POST /requests/{id}/appointments/{appointment}/confirm`. |
| Cải tạo | Đội gửi đề nghị `kind=survey` kèm `scheduled_at`, khách chọn, rồi đội báo khảo sát xong ở `POST /requests/{id}/appointments/{appointment}/complete`. Đội gửi `kind=quote` với `items` gồm `type` là `labor` hoặc `material`, `description`, `amount`, cùng `duration_days` và `warranty` tùy chọn. Khách có thể so sánh nhiều báo giá và chỉ chọn một đội. |
| Thực hiện và hoàn tất | Thợ gọi `POST /requests/{id}/start` và `/finish`. Khách gọi `POST /requests/{id}/complete` và có thể `PUT /requests/{id}/review` với `rating`, `comment`. Hai bên báo hủy qua `POST /requests/{id}/cancel` với `reason`. Khách đăng lại qua `POST /requests/{id}/reopen`. |
| Trao đổi | `GET/POST /requests/{id}/threads/{worker}/messages`. Thợ gửi phát sinh bằng `POST /requests/{id}/cost-changes` với `amount`, `reason`. Khách duyệt hoặc từ chối bằng `PATCH /requests/{id}/cost-changes/{change}` với `status`. |
| Hỗ trợ và thông báo | `GET/POST /requests/{id}/tickets`, `GET /notifications`, `PATCH /notifications/{id}/read`. Đăng ký hoặc gỡ thiết bị tại `PUT/DELETE /me/push-device` với `token`. |

Giá là số nguyên VND. Các mốc thời gian trong API được lưu theo UTC.
Gửi giờ hẹn dạng ISO 8601 có múi giờ, ví dụ
`2026-12-09T14:00:00+07:00`. Các thao tác chọn và xác nhận lịch có thể gửi
lại mà không tạo thêm lịch hoặc lượt tính phí. API trả `409` khi yêu cầu đã
chuyển sang trạng thái xung đột.

Các trường xác minh của hồ sơ thợ là `phone`, `permanent_address`,
`id_card_front` và `id_card_back`. Khi tải ảnh, gửi
`POST /me/worker-profile` dạng multipart với trường `_method=PUT`. API hồ
sơ riêng trả các cờ `has_id_card_front` và `has_id_card_back`. Chủ hồ sơ dùng
`GET /me/worker-profile/identity/front` hoặc `/back` với token để xem ảnh.

### Điều phối và nội dung

- `GET /admin/users` lọc tài khoản theo `email` hoặc `status`.
  `PATCH /admin/users/{id}/status` khóa hoặc mở với trường `suspended`.
- `GET /admin/requests?unanswered=1` xem yêu cầu chưa có người phản hồi.
  Quản trị dùng `PATCH /admin/requests/{id}/classify` với `category_id`
  hoặc `PATCH /admin/requests/{id}/coordinator` với `coordinator_id`.
  `PATCH /admin/requests/{id}/approve` duyệt tin đã phân loại, còn
  `DELETE /admin/requests/{id}` xóa tin khỏi ứng dụng. Danh sách nhận bộ lọc
  `moderation=pending`, `approved` hoặc `deleted`. Tin đăng mới, đã chỉnh sửa,
  hoặc đăng lại có `moderation_status=pending` cho đến khi được duyệt.
- `GET/PATCH /admin/tickets` và `/admin/fees` theo dõi hỗ trợ và thu, miễn
  hoặc hoàn phí kết nối. Cập nhật dùng ID bản ghi. Lượt đủ điều kiện tạo khi
  lịch được xác nhận. Phí chỉ được ghi thu khi quản trị xác nhận số tiền.
  `GET /admin/metrics?from=2026-12-01&to=2026-12-08` trả số ca, phản hồi,
  lịch, hoàn thành và phí theo khoảng ngày UTC.
- CRUD bài viết tại `/admin/posts` với `title`, `slug`, `body`,
  `summary` tùy chọn và cờ `published`. Bài công khai hiển thị tại
  `GET /posts` và `GET /posts/{slug}`.

Đặt `MAIL_MAILER=smtp` với cấu hình gửi thật khi triển khai. Để bật push từ
backend, cấu hình thông tin dự án Expo trên app, đặt `EXPO_PUSH_ENABLED=true`
và thêm `EXPO_PUSH_ACCESS_TOKEN` nếu dự án Expo yêu cầu. Thông báo trong app
được lưu qua queue dù push đang tắt.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
