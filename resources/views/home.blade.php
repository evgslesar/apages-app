<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ config('app.name', 'APages') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: #f6f7f9;
            color: #111827;
            font-family: -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; }
        .page { max-width: 1040px; margin: 0 auto; padding: 44px 20px 64px; }
        .top { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 44px; }
        .brand { display: flex; align-items: center; gap: 12px; text-decoration: none; }
        .brand-mark {
            display: inline-flex; align-items: center; justify-content: center;
            width: 40px; height: 40px; border-radius: 12px;
            background: #111827; color: #fbbf24;
            font-weight: 700; font-size: 18px; letter-spacing: -0.02em;
        }
        .brand-name { font-size: 20px; font-weight: 700; letter-spacing: -0.02em; }
        .brand-tag { margin-left: 4px; padding: 3px 8px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 600; }
        .primary {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 10px 18px; border-radius: 10px;
            background: #f59e0b; color: #111827;
            font-size: 14px; font-weight: 600; text-decoration: none;
            box-shadow: 0 1px 2px rgba(17, 24, 39, 0.12);
        }
        .primary:hover { background: #fbbf24; }
        .hero { margin-bottom: 32px; }
        .hero h1 { margin: 0 0 8px; font-size: 30px; line-height: 1.2; letter-spacing: -0.02em; }
        .hero p { margin: 0; max-width: 560px; color: #6b7280; font-size: 15px; line-height: 1.5; }
        .section-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .section-head h2 { margin: 0; font-size: 16px; font-weight: 600; }
        .section-head a { color: #b45309; font-size: 14px; text-decoration: none; }
        .section-head a:hover { text-decoration: underline; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; }
        .card {
            display: flex; flex-direction: column; gap: 12px;
            padding: 18px; border: 1px solid #e5e7eb; border-radius: 14px;
            background: #ffffff; box-shadow: 0 1px 2px rgba(17, 24, 39, 0.04);
        }
        .card-offer { color: #6b7280; font-size: 13px; }
        .card-slug { margin: 0; font-size: 17px; font-weight: 600; letter-spacing: -0.01em; word-break: break-word; }
        .card-domain { margin: 0; font-size: 13px; color: #4b5563; word-break: break-word; }
        .card-links { display: flex; flex-wrap: wrap; gap: 10px; margin-top: auto; }
        .card-links a { font-size: 14px; font-weight: 600; color: #b45309; text-decoration: none; }
        .card-links a:hover { text-decoration: underline; }
        .empty { padding: 28px 20px; border: 1px dashed #d1d5db; border-radius: 14px; background: #ffffff; color: #6b7280; font-size: 14px; text-align: center; }
        .empty a { color: #b45309; font-weight: 600; text-decoration: none; }
        .empty a:hover { text-decoration: underline; }
        .footer { margin-top: 36px; color: #9ca3af; font-size: 13px; }
    </style>
</head>
<body>
    <div class="page">
        <header class="top">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand-mark">A</span>
                <span class="brand-name">{{ config('app.name', 'APages') }}</span>
                <span class="brand-tag">Landing platform</span>
            </a>
            @auth
                <a class="primary" href="{{ route('filament.admin.pages.dashboard') }}">Open admin panel</a>
            @else
                <a class="primary" href="{{ route('filament.admin.auth.login') }}">Sign in to admin</a>
            @endauth
        </header>

        <section class="hero">
            <h1>Landings &amp; admin in one place</h1>
            <p>Manage offers, stories and parked domains in the admin panel, or open any landing preview straight from here.</p>
        </section>

        <section>
            <div class="section-head">
                <h2>Landings</h2>
                <a href="{{ route('filament.admin.resources.landings.index') }}">Manage in admin</a>
            </div>

            @if ($landings->isEmpty())
                <div class="empty">
                    No landings yet. <a href="{{ route('filament.admin.resources.landings.create') }}">Create the first one</a> in the admin panel.
                </div>
            @else
                <div class="grid">
                    @foreach ($landings as $landing)
                        <article class="card">
                            <div class="card-offer">{{ $landing->offer?->name ?? 'Offer removed' }}</div>
                            <h3 class="card-slug">{{ $landing->slug }}</h3>
                            @if ($landing->domain)
                                <p class="card-domain">{{ $landing->domain }}</p>
                            @endif
                            <div class="card-links">
                                <a href="{{ route('landing.preview', $landing->slug) }}">Preview</a>
                                @if ($landing->domain)
                                    <a href="https://{{ $landing->domain }}" rel="noopener">Open domain</a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <footer class="footer">
            {{ config('app.name', 'APages') }} &middot; affiliate landing platform
        </footer>
    </div>
</body>
</html>
