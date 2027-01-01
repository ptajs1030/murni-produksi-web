<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Dev Panel') — {{ config('backup.app_name', config('app.name', 'Laravel')) }}</title>
    <style>
        :root {
            --bg: #0f172a;
            --surface: #1e293b;
            --surface-2: #263349;
            --border: #334155;
            --text: #e2e8f0;
            --muted: #94a3b8;
            --primary: #38bdf8;
            --primary-dark: #0284c7;
            --success: #22c55e;
            --warning: #f59e0b;
            --danger: #ef4444;
            --radius: 10px;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
            font-size: 14px;
        }
        a { color: var(--primary); text-decoration: none; }
        a:hover { text-decoration: underline; }
        .shell { display: flex; min-height: 100vh; }
        .sidebar {
            width: 250px;
            background: #0b1120;
            border-right: 1px solid var(--border);
            padding: 20px 14px;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }
        .brand {
            padding: 0 10px 18px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 16px;
        }
        .brand h1 { margin: 0; font-size: 16px; font-weight: 700; color: #f8fafc; }
        .brand small { color: var(--muted); font-size: 12px; }
        .nav { display: flex; flex-direction: column; gap: 4px; flex: 1; }
        .nav-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: var(--muted);
            padding: 12px 10px 4px;
        }
        .nav a {
            display: block;
            padding: 9px 12px;
            border-radius: 8px;
            color: var(--text);
            font-weight: 500;
            text-decoration: none;
        }
        .nav a:hover { background: var(--surface); }
        .nav a.active { background: var(--primary-dark); color: #fff; }
        .sidebar-footer {
            border-top: 1px solid var(--border);
            padding-top: 14px;
            margin-top: 14px;
        }
        .main { flex: 1; min-width: 0; padding: 28px 32px; }
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 22px;
            flex-wrap: wrap;
        }
        .page-header h2 { margin: 0; font-size: 22px; }
        .page-header p { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
        .grid { display: grid; gap: 16px; }
        .grid-2 { grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); }
        .grid-4 { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 18px 20px;
            margin-bottom: 18px;
        }
        .card h3 { margin: 0 0 14px; font-size: 15px; color: #f8fafc; }
        .stat-label { color: var(--muted); font-size: 12px; }
        .stat-value { font-size: 24px; font-weight: 700; margin-top: 4px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 10px 12px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: top; }
        th { color: var(--muted); font-weight: 600; background: var(--surface-2); }
        tr:last-child td { border-bottom: none; }
        .badge {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }
        .badge-success { background: rgba(34,197,94,.18); color: #86efac; border: 1px solid rgba(34,197,94,.35); }
        .badge-warning { background: rgba(245,158,11,.18); color: #fcd34d; border: 1px solid rgba(245,158,11,.35); }
        .badge-danger { background: rgba(239,68,68,.18); color: #fca5a5; border: 1px solid rgba(239,68,68,.35); }
        .badge-info { background: rgba(56,189,248,.18); color: #7dd3fc; border: 1px solid rgba(56,189,248,.35); }
        .badge-muted { background: rgba(148,163,184,.18); color: #cbd5e1; border: 1px solid rgba(148,163,184,.35); }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            border: 1px solid transparent;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            color: #fff;
            background: var(--primary-dark);
        }
        .btn:hover { filter: brightness(1.1); text-decoration: none; }
        .btn-secondary { background: var(--surface-2); border-color: var(--border); color: var(--text); }
        .btn-success { background: #15803d; }
        .btn-danger { background: #b91c1c; }
        .btn-warning { background: #b45309; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            border: 1px solid;
        }
        .alert-success { background: rgba(34,197,94,.12); border-color: rgba(34,197,94,.4); color: #86efac; }
        .alert-danger { background: rgba(239,68,68,.12); border-color: rgba(239,68,68,.4); color: #fca5a5; }
        .alert-warning { background: rgba(245,158,11,.12); border-color: rgba(245,158,11,.4); color: #fcd34d; }
        code, pre {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 12px;
        }
        code { background: #0b1120; padding: 2px 6px; border-radius: 4px; color: #7dd3fc; }
        pre {
            background: #0b1120;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 14px;
            overflow-x: auto;
            color: #e2e8f0;
            margin: 0;
            white-space: pre-wrap;
        }
        .input {
            width: 100%;
            background: #0b1120;
            border: 1px solid var(--border);
            color: var(--text);
            border-radius: 8px;
            padding: 9px 12px;
            font-size: 13px;
        }
        .input:focus { outline: none; border-color: var(--primary); }
        .muted { color: var(--muted); }
        .kv-table td:first-child { color: var(--muted); width: 220px; }
        .pagination { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 14px; }
        .pagination a, .pagination span {
            padding: 5px 10px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: var(--surface-2);
            color: var(--text);
            font-size: 12px;
        }
        .pagination .active { background: var(--primary-dark); border-color: var(--primary-dark); }
        @media (max-width: 820px) {
            .shell { flex-direction: column; }
            .sidebar { width: 100%; border-right: none; border-bottom: 1px solid var(--border); }
            .main { padding: 18px; }
        }
    </style>
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <div class="brand">
            <h1>Dev Panel</h1>
            <small>{{ config('backup.app_name', config('app.name', 'Laravel')) }} · {{ config('backup.env_label', app()->environment()) }}</small>
        </div>

        <nav class="nav">
            <div class="nav-label">Menu Inti</div>
            <a href="{{ route('dev-panel.backups') }}" class="{{ request()->routeIs('dev-panel.backups*') ? 'active' : '' }}">
                Riwayat Backup DB
            </a>
            <a href="{{ route('dev-panel.logs') }}" target="_blank" rel="noopener noreferrer">
                Laravel Logs ↗
            </a>

            <div class="nav-label">Tools Tim Dev</div>
            <a href="{{ route('dev-panel.dashboard') }}" class="{{ request()->routeIs('dev-panel.dashboard') ? 'active' : '' }}">
                Info Server & Env
            </a>
            <a href="{{ route('dev-panel.drive-test') }}" class="{{ request()->routeIs('dev-panel.drive-test*') ? 'active' : '' }}">
                Test Google Drive
            </a>
            <a href="{{ route('dev-panel.telegram-test') }}" class="{{ request()->routeIs('dev-panel.telegram-test*') ? 'active' : '' }}">
                Test Telegram
            </a>
            <a href="{{ route('dev-panel.db-health') }}" class="{{ request()->routeIs('dev-panel.db-health') ? 'active' : '' }}">
                DB Health & Audit FK
            </a>
            <a href="{{ route('dev-panel.migrations') }}" class="{{ request()->routeIs('dev-panel.migrations') ? 'active' : '' }}">
                Migration Status
            </a>
            <a href="{{ route('dev-panel.optimize') }}" class="{{ request()->routeIs('dev-panel.optimize*') ? 'active' : '' }}">
                Clear Cache / Optimize
            </a>

            <div class="nav-label">Tools Produksi</div>
            <a href="{{ route('dev-panel.production-logs') }}" class="{{ request()->routeIs('dev-panel.production-logs*') ? 'active' : '' }}">
                Log Produksi Viewer
            </a>
            <a href="{{ route('dev-panel.storage-status') }}" class="{{ request()->routeIs('dev-panel.storage-status*') ? 'active' : '' }}">
                Status Storage & Symlink
            </a>
            <a href="{{ route('dev-panel.api-tokens') }}" class="{{ request()->routeIs('dev-panel.api-tokens*') ? 'active' : '' }}">
                API & Token Overview
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="muted" style="font-size:12px; margin-bottom:10px;">
                Login sebagai: <strong>{{ session(\App\Http\Middleware\DevPanelAuth::SESSION_USERNAME_KEY) }}</strong><br>
                <span>{{ session(\App\Http\Middleware\DevPanelAuth::SESSION_LOGIN_AT_KEY) }}</span>
            </div>
            <form method="POST" action="{{ route('dev-panel.logout') }}">
                @csrf
                <button type="submit" class="btn btn-secondary btn-sm" style="width:100%; justify-content:center;">
                    Logout Dev Panel
                </button>
            </form>
        </div>
    </aside>

    <main class="main">
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>
</div>
</body>
</html>
