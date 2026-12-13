{{-- Standalone on purpose: no layout, database or session access, so it still renders when those are what failed. --}}
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đã xảy ra lỗi | {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f8fafc; color: #1e293b; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 32rem; padding: 2rem; text-align: center; }
        .code { color: #dc2626; font-weight: 600; font-size: .875rem; }
        h1 { margin: .5rem 0 0; font-size: 1.875rem; }
        p { color: #475569; line-height: 1.6; }
        a { display: inline-block; margin-top: 1.5rem; padding: .625rem 1.25rem; border-radius: .5rem; background: #2563eb; color: #fff; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <p class="code">Lỗi 500</p>
        <h1>Hệ thống đang gặp sự cố</h1>
        <p>Đã có lỗi xảy ra phía máy chủ. Chúng tôi đã ghi nhận sự cố, vui lòng thử lại sau ít phút.</p>
        <a href="/">Về trang chủ</a>
    </main>
</body>
</html>
