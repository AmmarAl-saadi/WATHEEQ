<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ t('معاينة شكل الطباعة') }}</title>
    <script src="/js/tailwind.js"></script>
    <link rel="stylesheet" href="/css/fonts.css">
    <style>
        html, body, *, *::before, *::after {
            font-family: 'Plus Jakarta Sans', 'Cairo', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            background: #e5e7eb;
            color: #111827;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .font-mono, .tabular-nums {
            font-family: 'Plus Jakarta Sans', 'Cairo', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
            font-variant-numeric: tabular-nums;
        }
        .a4-desk {
            padding: 20px 14px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            min-height: 100vh;
            box-sizing: border-box;
        }
        .a4-sheet {
            width: 210mm;
            max-width: 100%;
            min-height: 250mm;
            background: #ffffff;
            border-radius: 6px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16);
            padding: 12mm;
            box-sizing: border-box;
        }
        .bidi-ltr {
            direction: ltr;
            unicode-bidi: isolate;
            display: inline-block;
        }
        td.bidi-ltr, th.bidi-ltr {
            display: table-cell !important;
        }
        .print-avoid-break {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .preview-badge {
            text-align: center;
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            margin-bottom: 10px;
        }
        @media (max-width: 640px) {
            .a4-desk { padding: 10px 6px; }
            .a4-sheet { padding: 14px; min-height: auto; }
        }
        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            html, body { background: #ffffff !important; }
            .a4-desk { padding: 0 !important; display: block !important; min-height: auto !important; }
            .a4-sheet { width: 100% !important; min-height: auto !important; box-shadow: none !important; border-radius: 0 !important; padding: 0 !important; }
            .preview-badge { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="a4-desk">
        <div style="width: 210mm; max-width: 100%;">
            <div class="preview-badge">
                {{ t('معاينة حيّة مطابقة للطباعة الفعلية — بيانات تجريبية') }} ({{ $layoutLabel }})
            </div>
            <div class="a4-sheet">
                @include($partial, $viewData)
            </div>
        </div>
    </div>
</body>
</html>
