<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Barokah Manifest') — Barokah Tour Indonesia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--azure:#00AAFF;--azure-dark:#0088CC;--yellow:#FFBC11;--ink:#12303f;--muted:#5b7a8a;--line:#d9edf7;--bg:#f2faff;--ok:#0a9d58;--warn:#e8890c;--bad:#d64545}
        *{box-sizing:border-box}
        body{margin:0;font-family:'Poppins',system-ui,sans-serif;background:var(--bg);color:var(--ink);font-size:15px}
        header{background:linear-gradient(135deg,var(--azure),var(--azure-dark));color:#fff;padding:14px 16px;display:flex;align-items:center;justify-content:space-between;gap:12px}
        header .brand{font-weight:800;font-size:18px;line-height:1.2}
        header .brand small{display:block;font-weight:500;font-size:12px;opacity:.9}
        header .brand .dot{color:var(--yellow)}
        main{max-width:880px;margin:0 auto;padding:16px 14px 48px}
        h1{font-size:21px;margin:6px 0 4px}
        h2{font-size:16px;margin:20px 0 10px}
        .muted{color:var(--muted);font-size:13px}
        .card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px;margin:12px 0;box-shadow:0 2px 10px rgba(0,120,180,.06)}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
        .stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px}
        .stat .label{font-size:12px;color:var(--muted);font-weight:500}
        .stat .value{font-size:19px;font-weight:700}
        .stat .value small{font-size:12px;font-weight:500;color:var(--muted)}
        .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:600;font-size:14px;padding:10px 16px;border-radius:10px;background:var(--azure);color:#fff;text-decoration:none;text-align:center}
        .btn:hover{background:var(--azure-dark)}
        .btn.yellow{background:var(--yellow);color:#4a3500}
        .btn.ghost{background:#fff;color:var(--azure-dark);border:1.5px solid var(--azure)}
        .btn.danger{background:#fff;color:var(--bad);border:1.5px solid #f0c4c4}
        .btn.wa{background:#25D366;color:#06351a}
        .btn.small{padding:7px 12px;font-size:13px;border-radius:8px}
        .btn.block{display:block;width:100%}
        .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
        .row.between{justify-content:space-between}
        label{display:block;font-weight:600;font-size:13px;margin:12px 0 4px}
        input,select,textarea{width:100%;font-family:inherit;font-size:15px;padding:10px 12px;border:1.5px solid var(--line);border-radius:10px;background:#fff;color:var(--ink)}
        input:focus,textarea:focus{outline:2px solid var(--azure);border-color:var(--azure)}
        .badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700}
        .badge.belum{background:#fde8e8;color:var(--bad)}
        .badge.dp{background:#fff3d6;color:var(--warn)}
        .badge.lunas{background:#e2f6ec;color:var(--ok)}
        .badge.refund{background:#eee;color:#666}
        nav.mainnav{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px}
        nav.mainnav a{font-weight:600;font-size:13px;text-decoration:none;background:#fff;border:1.5px solid var(--line);padding:7px 12px;border-radius:999px}
        .flash{background:#e2f6ec;border:1px solid #b6e6cc;color:#06663a;border-radius:10px;padding:10px 14px;margin:12px 0;font-weight:500}
        .errors{background:#fde8e8;border:1px solid #f0c4c4;color:#8c2626;border-radius:10px;padding:10px 14px;margin:12px 0}
        .participant{border-top:1px solid var(--line);padding:14px 0}
        .participant:first-of-type{border-top:0}
        .money{display:flex;gap:14px;flex-wrap:wrap;font-size:13px;margin:6px 0}
        .money b{font-size:14px}
        details{margin-top:8px}
        summary{cursor:pointer;font-weight:600;color:var(--azure-dark);font-size:13px}
        pre.report{white-space:pre-wrap;font-family:inherit;background:#f7fcff;border:1px solid var(--line);border-radius:12px;padding:14px;font-size:13.5px;line-height:1.55}
        a{color:var(--azure-dark)}
        .logout{background:rgba(255,255,255,.18);color:#fff;border:0;border-radius:8px;padding:8px 12px;font-family:inherit;font-weight:600;cursor:pointer;font-size:13px}
    </style>
</head>
<body>
<header>
    <div class="brand">Barokah Manifest<span class="dot">.</span><small>Barokah Tour Indonesia</small></div>
    @auth
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="logout" type="submit">Keluar ({{ auth()->user()->name }})</button>
        </form>
    @endauth
</header>
<main>
    @if (session('success'))
        <div class="flash">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="errors">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif
    @auth<nav class="mainnav"><a href="{{ route('trips.index') }}">Daftar Trip</a><a href="{{ route('reminders.index') }}">Reminder H-7/H-3</a><a href="{{ route('backups.index') }}">Backup</a><a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a></nav>@endauth
    @yield('content')
</main>
</body>
</html>
