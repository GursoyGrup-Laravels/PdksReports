<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <meta name="robots" content="noindex">
    <title>{{ __('ui.maintenance_badge') }} · PDKS Rapor · Gürsoy Grup</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600&display=swap">
    <style>
        :root {
            --navy-900: #0c1322;
            --navy-800: #121b2d;
            --navy-700: #1b2639;
            --line: rgba(255, 255, 255, .09);
            --text: #f4f1ea;
            --muted: #a9b1c1;
            --gold: #c79d5b;
            --gold-light: #dcb878;
            --gold-dark: #a97d42;
            --serif: "Playfair Display", "Cormorant Garamond", Georgia, serif;
            --sans: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background:
                radial-gradient(900px 520px at 85% -10%, rgba(199, 157, 91, .16), transparent 60%),
                radial-gradient(700px 480px at -10% 110%, rgba(199, 157, 91, .08), transparent 60%),
                linear-gradient(135deg, var(--navy-900) 0%, var(--navy-700) 100%);
            color: var(--text);
            font-family: var(--sans);
            -webkit-font-smoothing: antialiased;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            pointer-events: none;
            background-image: linear-gradient(var(--line) 1px, transparent 1px), linear-gradient(90deg, var(--line) 1px, transparent 1px);
            background-size: 72px 72px;
            mask-image: radial-gradient(ellipse at center, #000 20%, transparent 75%);
            opacity: .35;
        }
        header, main, footer { position: relative; width: 100%; max-width: 1080px; margin: 0 auto; padding: 0 24px; }
        header { padding-top: 36px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        header img { height: 76px; width: auto; display: block; }
        .product {
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .18em;
            text-transform: uppercase;
            color: var(--muted);
            border: 1px solid var(--line);
            border-radius: 999px;
            padding: 7px 14px;
        }
        main { flex: 1; display: flex; flex-direction: column; justify-content: center; padding-top: 48px; padding-bottom: 48px; }
        .content { width: 100%; max-width: 640px; min-width: 0; }
        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 22px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .22em;
            text-transform: uppercase;
            color: var(--gold-light);
        }
        .eyebrow::before { content: ""; width: 36px; height: 1px; background: linear-gradient(90deg, var(--gold-light), var(--gold-dark)); }
        .pulse { width: 8px; height: 8px; border-radius: 50%; background: var(--gold); box-shadow: 0 0 0 0 rgba(199, 157, 91, .6); animation: pulse 2s infinite; }
        @keyframes pulse { 70% { box-shadow: 0 0 0 10px rgba(199, 157, 91, 0); } 100% { box-shadow: 0 0 0 0 rgba(199, 157, 91, 0); } }
        h1 {
            margin: 0 0 20px;
            font-family: var(--serif);
            font-weight: 700;
            font-size: clamp(32px, 5vw, 50px);
            line-height: 1.15;
            letter-spacing: -.01em;
        }
        .lead { margin: 0; max-width: 560px; color: var(--muted); font-size: 17px; line-height: 1.7; }
        .status {
            margin-top: 40px;
            padding: 20px 22px;
            max-width: 520px;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: rgba(255, 255, 255, .03);
            backdrop-filter: blur(6px);
        }
        .status-row { display: flex; align-items: center; gap: 10px; font-size: 14px; font-weight: 500; color: var(--text); }
        .bar { position: relative; height: 3px; margin: 16px 0 14px; overflow: hidden; border-radius: 999px; background: rgba(255, 255, 255, .08); }
        .bar::after {
            content: "";
            position: absolute;
            inset: 0;
            width: 35%;
            border-radius: inherit;
            background: linear-gradient(90deg, var(--gold-dark), var(--gold-light));
            animation: slide 2.2s ease-in-out infinite;
        }
        @keyframes slide { 0% { transform: translateX(-100%); } 100% { transform: translateX(300%); } }
        .hint { margin: 0; font-size: 13px; line-height: 1.6; color: var(--muted); }
        footer {
            padding-top: 22px;
            padding-bottom: 28px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 24px;
            border-top: 1px solid var(--line);
            font-size: 13px;
            color: var(--muted);
        }
        footer .brand { font-family: var(--serif); font-size: 15px; color: var(--text); }
        footer .brand span { color: var(--gold-light); font-style: italic; }
        @media (max-width: 600px) {
            header { padding-top: 24px; }
            header img { height: 56px; }
            .product { display: none; }
            .lead { font-size: 16px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .pulse, .bar::after { animation: none; }
            .bar::after { width: 100%; opacity: .5; }
        }
    </style>
</head>
<body>
    <header>
        <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('gursoy-logo-white.png'))) }}" alt="{{ __('ui.gursoy_group') }}">
        <span class="product">PDKS Rapor</span>
    </header>

    <main>
        <div class="content">
            <div class="eyebrow">{{ __('ui.maintenance_badge') }}</div>
            <h1>{{ __('ui.maintenance_title') }}</h1>
            <p class="lead">{{ __('ui.maintenance_body') }}</p>

            <div class="status" role="status">
                <div class="status-row"><span class="pulse" aria-hidden="true"></span>{{ __('ui.maintenance_badge') }}</div>
                <div class="bar" aria-hidden="true"></div>
                <p class="hint">{{ __('ui.maintenance_hint') }}</p>
            </div>
        </div>
    </main>

    <footer>
        <div class="brand">Gürsoy Grup Holding · <span>{{ __('ui.maintenance_tagline') }}</span></div>
        <div>{{ __('ui.maintenance_support') }}</div>
    </footer>
</body>
</html>
