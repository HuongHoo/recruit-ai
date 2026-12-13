# Hệ thống tuyển dụng trực tuyến có ứng dụng AI

Đồ án tốt nghiệp: website kết nối **ứng viên**, **nhà tuyển dụng (NTD)** và **quản trị viên**. Website có quy trình tuyển dụng đầy đủ, từ đăng tin, ứng tuyển, xử lý hồ sơ đến phỏng vấn, và dùng AI (Google Gemini) để hỗ trợ ứng viên.

## Công nghệ

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP 8.3, Laravel 13 |
| Giao diện | Blade, Tailwind CSS 4, Vite |
| Cơ sở dữ liệu | MySQL (phát triển), SQLite in-memory (kiểm thử) |
| AI | Google Gemini API: chấm độ phù hợp CV và JD, phỏng vấn thử có giọng nói, trợ lý chat |
| Đăng nhập mạng xã hội | Laravel Socialite (Google) |
| Hàng đợi, lịch chạy | Laravel Queue (database), Scheduler |
| Kiểm thử | PHPUnit (feature test) |

## Chức năng chính

**Ứng viên**
- Hồ sơ cá nhân, học vấn, kinh nghiệm; tạo CV online theo mẫu hoặc tải CV lên
- Tìm việc, lưu tin, nhận email thông báo việc làm mới (job alert)
- Ứng tuyển, theo dõi trạng thái hồ sơ và lịch phỏng vấn, rút hồ sơ
- AI chấm độ phù hợp giữa CV và tin tuyển dụng; phỏng vấn thử với AI
- Video CV có link chia sẻ; cộng đồng hỏi đáp

**Nhà tuyển dụng**
- Gửi hồ sơ công ty để Quản trị viên xác thực (chỉ công ty đã xác thực mới đăng tin được)
- Đăng, sửa, đóng tin tuyển dụng (tin đã có hồ sơ thì không xóa được)
- Kho ứng viên: tìm kiếm theo từ khóa và bộ lọc, xem điểm AI
- Xử lý hồ sơ theo quy trình: Đã nộp → Đã xem → Mời phỏng vấn → Đạt / Không đạt
- Lịch phỏng vấn dạng danh sách hoặc lịch tháng; dashboard và KPI
- Mua gói quảng bá tin (giỏ hàng, thanh toán chuyển khoản VietQR)

**Quản trị viên**
- Dashboard thống kê: người dùng, tin, hồ sơ, doanh thu, xu hướng 6 tháng
- Xác thực hoặc từ chối công ty (kèm lý do); khóa hoặc mở khóa tài khoản
- Kiểm duyệt tin tuyển dụng: ẩn tin vi phạm (kèm lý do, thông báo cho NTD), hiện lại
- Xác nhận hoặc hủy đơn mua gói; quản lý bài viết; kiểm duyệt cộng đồng

### Vòng đời hồ sơ ứng tuyển

```
Đã nộp ──► Đã xem ──► Mời phỏng vấn ──► Đạt
   │          │             │        └──► Không đạt
   └──────────┴─────────────┴──► Đã rút hồ sơ (do ứng viên)
```

Đạt, Không đạt và Đã rút hồ sơ là trạng thái cuối, không đổi được nữa. Ứng viên nhận email và thông báo trên chuông khi được mời phỏng vấn hoặc có kết quả.

## Cài đặt

Yêu cầu: PHP 8.3+, Composer, Node.js 20+, MySQL.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Sửa `.env`: thông tin kết nối `DB_*`, `GEMINI_API_KEY` (cho chức năng AI), `GOOGLE_CLIENT_ID` và `GOOGLE_CLIENT_SECRET` (cho đăng nhập Google, không bắt buộc). Nên đặt `APP_LOCALE=vi`.

```bash
php artisan migrate --seed
php artisan storage:link
npm run build
```

## Chạy hệ thống

```bash
php artisan dev
```

Lệnh này chạy cùng lúc web server, **queue worker** (gửi email) và Vite. Nếu chạy riêng lẻ thì phải chạy `php artisan queue:work`, nếu không email sẽ không được gửi đi.

Tác vụ định kỳ: `php artisan schedule:work`. Lịch chạy gồm gửi job alert lúc 08:00 và dọn bộ nhớ đệm giọng nói lúc 03:00. Muốn gửi job alert ngay thì chạy `php artisan job-alerts:send`.

Email: mặc định `MAIL_MAILER=log`, nội dung email được ghi vào `storage/logs/laravel.log`. Muốn gửi email thật qua Gmail SMTP, xem ghi chú trong `.env.example`.

### Tài khoản demo (mật khẩu: `password`)

| Vai trò | Email |
|---|---|
| Quản trị viên | admin@example.com |
| Nhà tuyển dụng | employer@example.com |
| Ứng viên | candidate@example.com |
| NTD chờ duyệt | ntd-cho-duyet@example.com |

## Kiểm thử

```bash
php artisan test
```

Các lệnh đánh giá AI dùng cho chương đánh giá trong báo cáo: `php artisan eval:cv-match`, `php artisan eval:interview-stability`, `php artisan eval:ai-usage`. Dữ liệu và hướng dẫn nằm trong `docs/danh-gia/`.

## Tài liệu

- `docs/erd/`: sơ đồ quan hệ thực thể (ERD)
- `docs/danh-gia/`: bộ dữ liệu và kịch bản đánh giá chất lượng AI
