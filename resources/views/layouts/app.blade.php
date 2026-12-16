<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Barokah Manifest') — Barokah Tour Indonesia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--azure:#00AAFF;--azure-deep:#0077CC;--navy:#06283D;--yellow:#FFBC11;--ink:#fff;--muted:rgba(255,255,255,.72);--line:rgba(255,255,255,.28);--glass:rgba(255,255,255,.14);--glass-strong:rgba(255,255,255,.22);--ok:#2EE6A8;--warn:#FFBC11;--bad:#FF7A90}
        *{box-sizing:border-box}
        html{min-height:100%}
        body{margin:0;font-family:'Poppins',-apple-system,'SF Pro Display',system-ui,sans-serif;color:#fff;font-size:15px;min-height:100vh;background:linear-gradient(135deg,#00AAFF 0%,#005F99 55%,#041E30 100%);background-attachment:fixed;position:relative;overflow-x:hidden}
        body::before,body::after{content:"";position:fixed;border-radius:50%;filter:blur(70px);pointer-events:none;z-index:0}
        body::before{width:340px;height:340px;background:rgba(255,188,17,.45);top:-120px;right:-80px}
        body::after{width:400px;height:400px;background:rgba(0,229,255,.35);bottom:-60px;left:-120px}
        header,main{position:relative;z-index:1}
        header{margin:16px auto 0;max-width:920px;width:calc(100% - 28px);padding:16px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--glass);border:1px solid var(--line);border-radius:24px;backdrop-filter:blur(18px) saturate(160%);-webkit-backdrop-filter:blur(18px) saturate(160%);box-shadow:0 18px 40px rgba(0,20,40,.28),inset 0 1px 0 rgba(255,255,255,.35)}
        header .brand{font-weight:800;font-size:22px;line-height:1.15;letter-spacing:-.02em}
        header .brand small{display:block;font-weight:500;font-size:12px;color:var(--muted);letter-spacing:.02em}
        header .brand .dot{color:var(--yellow)}
        main{max-width:920px;margin:0 auto;padding:18px 14px 56px}
        h1{font-size:30px;font-weight:800;letter-spacing:-.03em;margin:10px 0 4px;text-shadow:0 2px 18px rgba(0,30,60,.35)}
        h2{font-size:18px;font-weight:700;letter-spacing:-.01em;margin:22px 0 10px}
        h3{letter-spacing:-.01em}
        .muted{color:var(--muted);font-size:13px}
        .card,.stat{background:var(--glass);border:1px solid var(--line);border-radius:24px;padding:18px;margin:12px 0;backdrop-filter:blur(18px) saturate(160%);-webkit-backdrop-filter:blur(18px) saturate(160%);box-shadow:0 18px 40px rgba(0,20,40,.22),inset 0 1px 0 rgba(255,255,255,.32)}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}
        .stat{margin:0;padding:16px}
        .stat .label{font-size:12px;color:var(--muted);font-weight:500}
        .stat .value{font-size:24px;font-weight:800;letter-spacing:-.02em}
        .stat .value small{font-size:12px;font-weight:500;color:var(--muted)}
        .btn{display:inline-block;border:1px solid rgba(255,255,255,.35);cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:11px 18px;border-radius:999px;background:linear-gradient(135deg,#00AAFF,#0077CC);color:#fff;text-decoration:none;text-align:center;box-shadow:0 10px 24px rgba(0,90,160,.35),inset 0 1px 0 rgba(255,255,255,.4);transition:transform .15s,filter .15s}
        .btn:hover{filter:brightness(1.12);transform:translateY(-1px)}
        .btn.yellow{background:linear-gradient(135deg,#FFD34D,#FFBC11);color:#4a3500}
        .btn.ghost{background:rgba(255,255,255,.16);color:#fff;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px)}
        .btn.danger{background:rgba(255,122,144,.18);color:#FFD3DB;border-color:rgba(255,122,144,.55)}
        .btn.wa{background:linear-gradient(135deg,#2EE6A8,#25D366);color:#06351a}
        .btn.small{padding:8px 14px;font-size:13px}
        .btn.block{display:block;width:100%}
        .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
        .row.between{justify-content:space-between}
        label{display:block;font-weight:600;font-size:13px;margin:12px 0 4px}
        input,select,textarea{width:100%;font-family:inherit;font-size:15px;padding:11px 14px;border:1px solid var(--line);border-radius:14px;background:rgba(255,255,255,.16);color:#fff;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px)}
        input::placeholder,textarea::placeholder{color:rgba(255,255,255,.55)}
        select option{color:#12303f}
        input:focus,select:focus,textarea:focus{outline:2px solid rgba(255,188,17,.85);border-color:transparent;background:rgba(255,255,255,.24)}
        .badge{display:inline-block;padding:3px 11px;border-radius:999px;font-size:12px;font-weight:700;border:1px solid transparent;backdrop-filter:blur(8px)}
        .badge.belum,.badge.overdue{background:rgba(255,122,144,.25);color:#FFD3DB;border-color:rgba(255,122,144,.5)}
        .badge.dp{background:rgba(255,188,17,.28);color:#FFE9B0;border-color:rgba(255,188,17,.55)}
        .badge.lunas,.badge.posted{background:rgba(46,230,168,.25);color:#C8FFE9;border-color:rgba(46,230,168,.5)}
        .badge.refund,.badge.draft{background:rgba(255,255,255,.18);color:rgba(255,255,255,.85);border-color:var(--line)}
        .badge.scheduled{background:rgba(0,170,255,.32);color:#D6F2FF;border-color:rgba(0,170,255,.6)}
        .progress{height:12px;background:rgba(255,255,255,.2);border-radius:99px;overflow:hidden;box-shadow:inset 0 1px 3px rgba(0,20,40,.3)}
        .progress>div{height:100%;background:linear-gradient(90deg,#2EE6A8,#00AAFF,#FFBC11);border-radius:99px}
        table.cal{width:100%;border-collapse:separate;border-spacing:4px;table-layout:fixed}
        table.cal th{font-size:11px;color:var(--muted);padding:6px 2px;font-weight:600}
        table.cal td{border:1px solid rgba(255,255,255,.22);border-radius:12px;vertical-align:top;height:74px;padding:5px;font-size:11px;background:rgba(255,255,255,.1)}
        table.cal td.today{background:rgba(255,188,17,.22);outline:2px solid var(--yellow);outline-offset:-2px}
        table.cal .daynum{font-weight:700;font-size:12px}
        table.cal .chip{display:block;background:rgba(0,170,255,.35);border:1px solid rgba(255,255,255,.25);border-radius:8px;padding:2px 6px;margin-top:3px;text-decoration:none;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        table.cal .chip.posted{background:rgba(46,230,168,.32)}
        table.cal .chip.overdue{background:rgba(255,122,144,.35)}
        nav.mainnav{display:flex;gap:8px;flex-wrap:wrap;margin:4px 0 16px;padding:8px;background:rgba(255,255,255,.12);border:1px solid var(--line);border-radius:999px;backdrop-filter:blur(18px) saturate(160%);-webkit-backdrop-filter:blur(18px) saturate(160%);box-shadow:0 14px 32px rgba(0,20,40,.22),inset 0 1px 0 rgba(255,255,255,.3);width:fit-content;max-width:100%}
        nav.mainnav a{font-weight:600;font-size:13px;text-decoration:none;color:#fff;padding:8px 14px;border-radius:999px;transition:background .15s}
        nav.mainnav a:hover{background:rgba(255,255,255,.22)}
        .flash{background:rgba(46,230,168,.22);border:1px solid rgba(46,230,168,.5);color:#E4FFF3;border-radius:16px;padding:12px 16px;margin:12px 0;font-weight:500;backdrop-filter:blur(12px)}
        .errors{background:rgba(255,122,144,.22);border:1px solid rgba(255,122,144,.55);color:#FFE3E9;border-radius:16px;padding:12px 16px;margin:12px 0;backdrop-filter:blur(12px)}
        .participant{border-top:1px solid rgba(255,255,255,.2);padding:14px 0}
        .participant:first-of-type{border-top:0}
        .money{display:flex;gap:14px;flex-wrap:wrap;font-size:13px;margin:6px 0;color:var(--muted)}
        .money b{font-size:14px;color:#fff}
        details{margin-top:8px}
        summary{cursor:pointer;font-weight:600;color:#FFE9B0;font-size:13px}
        pre.report{white-space:pre-wrap;font-family:inherit;background:rgba(4,30,48,.35);border:1px solid var(--line);border-radius:16px;padding:14px;font-size:13.5px;line-height:1.55;color:#fff}
        a{color:#BDE9FF}
        .logout{background:rgba(255,255,255,.18);color:#fff;border:1px solid var(--line);border-radius:999px;padding:9px 15px;font-family:inherit;font-weight:600;cursor:pointer;font-size:13px;backdrop-filter:blur(12px)}
        .logout:hover{background:rgba(255,255,255,.3)}
        @media (max-width:640px){h1{font-size:25px}nav.mainnav{border-radius:24px}}
        @media print{header,nav.mainnav,.no-print{display:none!important}body{background:#fff;color:#12303f}body::before,body::after{display:none}main{max-width:100%}.card,.stat{background:#fff;border:1px solid #d9edf7;box-shadow:none;color:#12303f;backdrop-filter:none}.muted,.money{color:#5b7a8a}.money b,h1{color:#12303f;text-shadow:none}pre.report{background:#f7fcff;color:#12303f}}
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
    @auth<nav class="mainnav"><a href="{{ route('trips.index') }}">Daftar Trip</a><a href="{{ route('reminders.index') }}">Reminder H-7/H-3</a><a href="{{ route('backups.index') }}">Backup</a><a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a><a href="{{ route('marketing.index') }}">📣 Digital Marketing</a></nav>@endauth
    @yield('content')
</main>
</body>
</html>
