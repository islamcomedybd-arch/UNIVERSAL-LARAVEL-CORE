<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Newsroom') · Universal Newspaper</title>
    <style>
        :root { color-scheme: light; --ink:#17212b; --muted:#64748b; --line:#dce3ea; --paper:#f4f7fa; --navy:#102c46; --accent:#c0392b; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--paper); color:var(--ink); font:15px/1.55 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; }
        a { color:#164e80; }
        .topbar { background:var(--navy); color:#fff; padding:16px 24px; display:flex; justify-content:space-between; align-items:center; gap:16px; }
        .brand { font-weight:750; letter-spacing:.02em; }
        .topbar a { color:#fff; text-decoration:none; }
        main { max-width:1180px; margin:28px auto; padding:0 18px 56px; }
        .panel { background:#fff; border:1px solid var(--line); border-radius:14px; padding:22px; margin:18px 0; box-shadow:0 5px 18px rgba(16,44,70,.04); }
        h1 { margin:0 0 6px; font-size:28px; } h2 { margin:0 0 14px; font-size:19px; }
        .muted { color:var(--muted); } .toolbar { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
        .button, button { display:inline-flex; align-items:center; justify-content:center; gap:6px; border:0; border-radius:8px; background:var(--navy); color:#fff; padding:9px 13px; font:inherit; font-weight:650; text-decoration:none; cursor:pointer; }
        .button.secondary, button.secondary { background:#e8eef4; color:var(--navy); } .button.danger, button.danger { background:#a72f2a; color:#fff; }
        input, select, textarea { width:100%; border:1px solid #cbd5df; border-radius:8px; padding:10px 11px; font:inherit; background:#fff; color:var(--ink); }
        label { display:block; font-weight:650; margin:14px 0 6px; } textarea { min-height:170px; resize:vertical; }
        .grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
        .table-wrap { overflow-x:auto; } table { width:100%; border-collapse:collapse; min-width:720px; } th,td { padding:12px 10px; border-bottom:1px solid var(--line); text-align:left; vertical-align:top; }
        th { color:var(--muted); font-size:12px; text-transform:uppercase; letter-spacing:.06em; }
        .status { display:inline-block; border-radius:99px; padding:3px 9px; background:#edf2f7; color:#34495e; font-size:12px; font-weight:700; text-transform:capitalize; }
        .notice { padding:12px 14px; background:#e9f7ef; border:1px solid #b7e0c6; border-radius:9px; color:#14532d; }
        .errors { padding:12px 14px; background:#fff1f0; border:1px solid #f3c1bc; border-radius:9px; color:#8a1c13; }
        .actions { display:flex; flex-wrap:wrap; gap:7px; margin-top:8px; } .actions form { display:inline; }
        .actions button { padding:6px 9px; font-size:12px; }
        .filter { display:flex; gap:10px; align-items:end; max-width:430px; } .filter label { flex:1; margin:0; }
        @media(max-width:700px){ .topbar{padding:14px 16px;} main{margin:18px auto;padding:0 12px 40px;} .panel{padding:16px;} .grid{grid-template-columns:1fr;} h1{font-size:23px;} }
    </style>
</head>
<body>
<header class="topbar">
    <a class="brand" href="{{ route('newspaper.newsroom') }}">UNIVERSAL NEWSPAPER · NEWSROOM</a>
    <span>{{ auth()->user()->name ?? 'Editorial desk' }}</span>
</header>
<main>
    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <strong>Please correct the following:</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
</body>
</html>
