<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <meta name="robots" content="noindex">
    <title>{{ __('ui.maintenance_badge') }} · PDKS Rapor</title>
    <style>
        :root {
            --bg: #f4f6fb;
            --card: #ffffff;
            --text: #0f172a;
            --muted: #475569;
            --line: #e2e8f0;
            --accent: #2563eb;
            --accent-soft: #dbeafe;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0b1120;
                --card: #111827;
                --text: #f1f5f9;
                --muted: #94a3b8;
                --line: #1f2937;
                --accent: #60a5fa;
                --accent-soft: #1e3a8a;
            }
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; }
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background: radial-gradient(1200px 600px at 50% -10%, var(--accent-soft), transparent 60%), var(--bg);
            color: var(--text);
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        main {
            width: 100%;
            max-width: 520px;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 40px 32px 32px;
            text-align: center;
            box-shadow: 0 20px 50px -24px rgba(15, 23, 42, .35);
        }
        .mark {
            width: 64px;
            height: 64px;
            margin: 0 auto 24px;
            border-radius: 18px;
            display: grid;
            place-items: center;
            background: var(--accent-soft);
            color: var(--accent);
        }
        .mark svg { width: 32px; height: 32px; animation: spin 6s linear infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .mark svg { animation: none; } }
        .badge {
            display: inline-block;
            margin-bottom: 14px;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: var(--accent);
            background: var(--accent-soft);
        }
        h1 { margin: 0 0 12px; font-size: 24px; line-height: 1.3; font-weight: 700; }
        p { margin: 0; color: var(--muted); font-size: 15px; line-height: 1.65; }
        .progress {
            position: relative;
            height: 4px;
            margin: 28px 0 16px;
            overflow: hidden;
            border-radius: 999px;
            background: var(--line);
        }
        .progress::after {
            content: "";
            position: absolute;
            inset: 0;
            width: 40%;
            border-radius: inherit;
            background: var(--accent);
            animation: slide 1.8s ease-in-out infinite;
        }
        @keyframes slide { 0% { transform: translateX(-100%); } 100% { transform: translateX(250%); } }
        @media (prefers-reduced-motion: reduce) { .progress::after { animation: none; width: 100%; opacity: .4; } }
        .hint { font-size: 13px; }
        footer {
            margin-top: 28px;
            padding-top: 20px;
            border-top: 1px solid var(--line);
            font-size: 13px;
            color: var(--muted);
        }
        footer strong { color: var(--text); font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <div class="mark" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.33 4.32c.43-1.76 2.91-1.76 3.34 0a1.72 1.72 0 0 0 2.57 1.06c1.54-.94 3.3.82 2.37 2.37a1.72 1.72 0 0 0 1.06 2.57c1.76.43 1.76 2.91 0 3.34a1.72 1.72 0 0 0-1.06 2.57c.94 1.54-.83 3.3-2.37 2.37a1.72 1.72 0 0 0-2.57 1.06c-.43 1.76-2.91 1.76-3.34 0a1.72 1.72 0 0 0-2.57-1.06c-1.54.94-3.3-.83-2.37-2.37a1.72 1.72 0 0 0-1.06-2.57c-1.76-.43-1.76-2.91 0-3.34a1.72 1.72 0 0 0 1.06-2.57c-.94-1.54.83-3.3 2.37-2.37 1 .61 2.3.07 2.57-1.06Z"/>
                <circle cx="12" cy="12" r="3"/>
            </svg>
        </div>
        <span class="badge">{{ __('ui.maintenance_badge') }}</span>
        <h1>{{ __('ui.maintenance_title') }}</h1>
        <p>{{ __('ui.maintenance_body') }}</p>
        <div class="progress" role="progressbar" aria-label="{{ __('ui.maintenance_badge') }}"></div>
        <p class="hint">{{ __('ui.maintenance_hint') }}</p>
        <footer><strong>{{ __('ui.gursoy_group') }}</strong> · PDKS Rapor</footer>
    </main>
</body>
</html>
