<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | اموال‌یار</title>
    <style>
        body{margin:0;background:#f8fafc;color:#172033;font-family:Tahoma,Arial,sans-serif;display:grid;min-height:100vh;place-items:center;padding:24px}
        main{max-width:560px;width:100%;background:#fff;border:1px solid #dbe3ee;border-radius:18px;padding:36px;text-align:right;box-shadow:0 12px 32px rgba(15,23,42,.08)}
        .code{color:#2563eb;font-size:18px;font-weight:700}.action{background:#eff6ff;border-right:4px solid #2563eb;padding:14px 16px;border-radius:8px;line-height:1.9}.buttons{margin-top:24px;display:flex;gap:10px;flex-wrap:wrap}.button{display:inline-block;padding:10px 15px;border-radius:8px;text-decoration:none;background:#2563eb;color:#fff}.secondary{background:#e2e8f0;color:#172033}
    </style>
</head>
<body>
<main>
    <div class="code">خطای {{ $code }}</div>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    <div class="action"><strong>راهنما:</strong> {{ $action }}</div>
    <div class="buttons"><a class="button" href="{{ url('/') }}">بازگشت به سامانه</a><a class="button secondary" href="javascript:history.back()">بازگشت به صفحه قبل</a></div>
</main>
</body>
</html>
