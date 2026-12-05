<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ t('التحقق الثنائي (MFA) |') }} {{ $tenant->system_name ?? t('وثيق') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Cairo', sans-serif; background: #0f172a; color: #f8fafc; min-height: 100vh; display: flex; align-items: center; justify-content: center; margin: 0; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 36px; width: 100%; max-width: 420px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); }
        h1 { margin: 0 0 8px; font-size: 1.4rem; text-align: center; }
        p { color: #94a3b8; font-size: 0.9rem; text-align: center; margin-bottom: 24px; }
        input { width: 100%; padding: 14px; border-radius: 10px; border: 1px solid #475569; background: #0f172a; color: #fff; font-size: 1.4rem; text-align: center; letter-spacing: 0.5rem; box-sizing: border-box; margin-bottom: 16px; }
        button { width: 100%; padding: 12px; border-radius: 10px; border: none; background: #2563eb; color: #fff; font-family: inherit; font-weight: 700; font-size: 1rem; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .alert { background: rgba(239,68,68,0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 10px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 0.88rem; }
        .back { display: block; text-align: center; margin-top: 16px; color: #94a3b8; text-decoration: none; font-size: 0.85rem; }
    </style>
</head>
<body>
    <div class="card">
        <h1>{{ t('🔐 التحقق الثنائي (MFA)') }}</h1>
        <p>{{ t('أدخل رمز التحقق المكون من 6 أرقام للمتابعة إلى منظومة') }} {{ $tenant->system_name ?? t('وثيق') }}</p>

        @if(session('error'))
            <div class="alert">{{ session('error') }}</div>
        @endif

        <form method="POST" action="{{ route('login.mfa.verify') }}">
            @csrf
            <input type="text" name="otp" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" placeholder="000000" required autofocus>
            <button type="submit">{{ t('تأكيد الدخول') }}</button>
        </form>
        <a href="{{ route('login') }}" class="back">{{ t('← العودة لتسجيل الدخول') }}</a>
    </div>
</body>
</html>
