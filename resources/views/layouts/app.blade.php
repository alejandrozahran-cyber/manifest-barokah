<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#F2F7FA">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Barokah Manifest') — Barokah Tour Indonesia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* Barokah Manifest — Premium Apple Glass TERANG.
           Latar putih/abu sangat muda, kartu glass putih, aksen
           Vivid Azure #00AAFF secukupnya (tombol utama, menu aktif,
           link), teks gelap terbaca. Invoice & denah cetak mandiri,
           tidak memakai layout ini. */
        :root{
            --azure:#00AAFF;--azure-soft:#5AC8FA;--azure-deep:#0077CC;--navy:#0B2B40;
            --yellow:#FFBC11;--yellow-soft:#FFD34D;--ink:#12303F;
            --muted:#4E6B7A;--faint:#6B8798;
            --line:rgba(11,60,90,.14);--line-soft:rgba(11,60,90,.09);
            --glass-top:rgba(255,255,255,.92);--glass-mid:rgba(255,255,255,.80);--glass-low:rgba(255,255,255,.68);
            --ok:#0B7A55;--warn:#9A6B00;--bad:#C62F4D;
            --radius:28px;--radius-sm:18px;
            --shadow:0 10px 30px rgba(11,60,90,.08),0 2px 8px rgba(11,60,90,.05);
            --spec:inset 0 1px 0 rgba(255,255,255,.95),inset 1px 0 0 rgba(255,255,255,.55);
            --ease:cubic-bezier(.22,1,.36,1);
        }
        *{box-sizing:border-box}
        html{min-height:100%;scroll-behavior:smooth}
        body{
            margin:0;min-height:100vh;position:relative;overflow-x:hidden;color:var(--ink);
            font-family:'Poppins',-apple-system,'SF Pro Display','Segoe UI',system-ui,sans-serif;
            font-size:15px;line-height:1.55;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility;
            background:
                radial-gradient(820px 460px at 92% -12%,rgba(0,170,255,.10),transparent 60%),
                radial-gradient(640px 420px at -6% 34%,rgba(255,188,17,.07),transparent 62%),
                linear-gradient(165deg,#FFFFFF 0%,#F6FAFC 46%,#EEF4F8 100%);
        }
        @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
        ::selection{background:rgba(255,188,17,.85);color:#3d2c00}
        ::-webkit-scrollbar{width:10px;height:10px}
        ::-webkit-scrollbar-thumb{background:rgba(11,60,90,.24);border-radius:99px;border:2px solid transparent;background-clip:content-box}
        ::-webkit-scrollbar-track{background:transparent}
        header,main{position:relative;z-index:1}
        .glass-surface{
            background:linear-gradient(150deg,var(--glass-top),var(--glass-mid) 46%,var(--glass-low));
            border:1px solid var(--line);border-radius:var(--radius);
            backdrop-filter:blur(14px) saturate(160%);-webkit-backdrop-filter:blur(14px) saturate(160%);
            box-shadow:var(--shadow),var(--spec);
        }
        header{margin:20px auto 0;max-width:1040px;width:calc(100% - 32px);padding:18px 24px;
            display:flex;align-items:center;justify-content:space-between;gap:16px;animation:fadeUp .4s var(--ease) both}
        header .brand{display:flex;align-items:center;gap:14px;min-width:0}
        header .mark{flex:0 0 auto;width:46px;height:46px;border-radius:15px;display:grid;place-items:center;
            background:linear-gradient(145deg,#33BEFF,#00AAFF 55%,#0077CC);
            box-shadow:0 6px 16px rgba(0,119,204,.28),inset 0 1px 0 rgba(255,255,255,.6);color:#fff}
        header .mark svg{width:26px;height:26px}
        header .brand-text{font-weight:800;font-size:22px;line-height:1.12;letter-spacing:-.028em;white-space:nowrap;color:var(--navy)}
        header .brand-text small{display:block;font-weight:500;font-size:11.5px;color:var(--muted);letter-spacing:.14em;text-transform:uppercase;margin-top:3px}
        header .brand .dot{color:var(--azure)}
        header .brand-logo{height:30px;width:auto;max-width:118px;object-fit:contain;flex:0 0 auto;
}
        main{max-width:1040px;margin:0 auto;padding:26px 16px 72px}
        main>*{animation:fadeUp .4s var(--ease) both}
        .eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:11px;font-weight:700;
            letter-spacing:.22em;text-transform:uppercase;color:var(--azure-deep);margin:6px 0 2px}
        .eyebrow::before{content:"";width:22px;height:2px;border-radius:2px;background:linear-gradient(90deg,var(--azure),transparent)}
        h1{font-size:clamp(29px,4.4vw,40px);font-weight:800;letter-spacing:-.035em;line-height:1.08;margin:6px 0 6px;color:var(--navy)}
        h2{font-size:19px;font-weight:700;letter-spacing:-.018em;margin:30px 0 12px;color:var(--navy)}
        h3{letter-spacing:-.014em;color:var(--navy)}
        .muted{color:var(--muted);font-size:13.5px}
        .card,.stat{padding:22px;margin:14px 0;border-radius:var(--radius);
            background:linear-gradient(150deg,var(--glass-top),var(--glass-mid) 46%,var(--glass-low));
            border:1px solid var(--line);
            box-shadow:var(--shadow),var(--spec);
            transition:transform .35s var(--ease),border-color .35s var(--ease),box-shadow .35s var(--ease)}
        .card:hover,.stat:hover{border-color:rgba(0,170,255,.38);
            box-shadow:0 14px 34px rgba(11,60,90,.11),var(--spec)}
        .stat:hover,.trip-card:hover,.content-card:hover{transform:translateY(-3px)}
        .card.highlight{border-color:#F0D48A;
            background:linear-gradient(150deg,rgba(255,243,214,.92),rgba(255,255,255,.82) 52%,rgba(255,255,255,.7));
            box-shadow:0 12px 30px rgba(154,107,0,.12),var(--spec)}
        .card-title{display:flex;align-items:center;gap:10px;font-size:16.5px;font-weight:700;letter-spacing:-.015em;color:var(--navy)}
        .card-title svg{width:20px;height:20px;color:var(--azure-deep);flex:0 0 auto}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px}
        .stat{margin:0;padding:20px}
        .stat .label{font-size:11.5px;color:var(--muted);font-weight:600;letter-spacing:.13em;text-transform:uppercase}
        .stat .value{font-size:27px;font-weight:800;letter-spacing:-.028em;margin-top:5px;font-variant-numeric:tabular-nums;color:var(--navy)}
        .stat .value small{font-size:12px;font-weight:500;color:var(--muted)}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:1px solid rgba(0,119,204,.35);
            cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;letter-spacing:-.01em;
            padding:12px 20px;border-radius:999px;color:#fff;text-decoration:none;text-align:center;
            background:linear-gradient(145deg,#33BEFF,#00AAFF 42%,#0077CC);
            box-shadow:0 8px 20px rgba(0,119,204,.26),inset 0 1px 0 rgba(255,255,255,.55);
            transition:transform .2s var(--ease),box-shadow .2s var(--ease)}
        .btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,119,204,.32),inset 0 1px 0 rgba(255,255,255,.6)}
        .btn:active{transform:translateY(0) scale(.98)}
        .btn:focus-visible,a:focus-visible,button:focus-visible{outline:3px solid rgba(0,170,255,.55);outline-offset:3px}
        .btn.yellow{background:linear-gradient(145deg,#FFE29A,#FFBC11 48%,#F5A400);color:#4a3500;border-color:rgba(190,128,0,.35);
            box-shadow:0 8px 20px rgba(190,128,0,.24),inset 0 1px 0 rgba(255,255,255,.8)}
        .btn.ghost{background:rgba(255,255,255,.86);color:var(--azure-deep);border-color:rgba(0,170,255,.45);
            box-shadow:0 4px 14px rgba(11,60,90,.07),var(--spec)}
        .btn.ghost:hover{background:#EAF7FF}
        .btn.danger{background:#FFF1F4;color:#B4233F;border-color:#F3B8C6;
            box-shadow:0 4px 14px rgba(180,35,63,.08),var(--spec)}
        .btn.wa{background:linear-gradient(145deg,#5CF2BC,#25D366 55%,#12B76A);color:#04351b;border-color:rgba(18,183,106,.4);
            box-shadow:0 8px 20px rgba(18,183,106,.24),inset 0 1px 0 rgba(255,255,255,.65)}
        .btn.small{padding:9px 16px;font-size:13px}
        .btn.block{display:flex;width:100%}
        .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
        .row.between{justify-content:space-between}
        .list-row{padding:12px 0;border-top:1px solid var(--line-soft)}
        label{display:block;font-weight:600;font-size:13px;letter-spacing:.01em;margin:16px 0 6px;color:#23485E}
        input,select,textarea{width:100%;font-family:inherit;font-size:15px;padding:13px 16px;color:var(--ink);
            border:1px solid rgba(11,60,90,.18);border-radius:var(--radius-sm);
            background:rgba(255,255,255,.94);
            box-shadow:inset 0 1px 4px rgba(11,60,90,.05);
            transition:border-color .25s var(--ease),box-shadow .25s var(--ease),background .25s var(--ease)}
        input::placeholder,textarea::placeholder{color:var(--faint)}
        select option{color:#12303f}
        input:focus,select:focus,textarea:focus{outline:none;border-color:var(--azure);
            background:#fff;
            box-shadow:0 0 0 4px rgba(0,170,255,.18),inset 0 1px 4px rgba(11,60,90,.04)}
        input[type="checkbox"],input[type="radio"]{accent-color:var(--azure);width:auto;box-shadow:none}
        .badge{display:inline-flex;align-items:center;gap:7px;padding:4px 12px;border-radius:999px;
            font-size:11.5px;font-weight:700;letter-spacing:.02em;border:1px solid transparent}
        .badge::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
        .badge.belum,.badge.overdue{background:#FDE8ED;color:#A61E3C;border-color:#F3B8C6}
        .badge.dp{background:#FFF3D6;color:#7A5600;border-color:#F0D48A}
        .badge.lunas,.badge.posted{background:#E2F6EC;color:#06663A;border-color:#A9DFC2}
        .badge.refund,.badge.draft{background:#EEF2F5;color:#4E6B7A;border-color:var(--line)}
        .badge.scheduled{background:#E1F3FF;color:#00629E;border-color:#A8DCFA}
        .progress{height:13px;background:#E6EEF3;border:1px solid var(--line-soft);border-radius:99px;overflow:hidden;
            box-shadow:inset 0 1px 4px rgba(11,60,90,.08)}
        .progress>div{height:100%;border-radius:99px;
            background:linear-gradient(90deg,#2EE6A8,#00AAFF);
            box-shadow:inset 0 1px 0 rgba(255,255,255,.65);
            transition:width .8s var(--ease)}
        table.cal{width:100%;border-collapse:separate;border-spacing:5px;table-layout:fixed}
        table.cal th{font-size:11px;color:var(--muted);padding:7px 2px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}
        table.cal td{border:1px solid var(--line);border-radius:16px;vertical-align:top;height:80px;padding:7px;
            font-size:11px;background:rgba(255,255,255,.78);
            box-shadow:inset 0 1px 0 rgba(255,255,255,.9);transition:border-color .2s var(--ease)}
        table.cal td:hover{border-color:rgba(0,170,255,.45)}
        table.cal td.today{background:linear-gradient(160deg,rgba(255,243,214,.95),rgba(255,255,255,.85));
            outline:2px solid var(--yellow);outline-offset:-2px;box-shadow:0 8px 22px rgba(154,107,0,.14)}
        table.cal .daynum{font-weight:800;font-size:13px;color:var(--navy)}
        table.cal .chip{display:block;background:#E1F3FF;
            border:1px solid #A8DCFA;border-radius:10px;padding:3px 8px;margin-top:4px;
            text-decoration:none;color:#00629E;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        table.cal .chip.posted{background:#E2F6EC;border-color:#A9DFC2;color:#06663A}
        table.cal .chip.overdue{background:#FDE8ED;border-color:#F3B8C6;color:#A61E3C}
        nav.mainnav{position:sticky;top:14px;z-index:40;display:flex;gap:6px;flex-wrap:wrap;
            margin:2px 0 22px;padding:7px;width:fit-content;max-width:100%;border-radius:999px;
            background:linear-gradient(150deg,rgba(255,255,255,.88),rgba(255,255,255,.72));
            border:1px solid var(--line);
            backdrop-filter:blur(14px) saturate(160%);-webkit-backdrop-filter:blur(14px) saturate(160%);
            box-shadow:0 10px 26px rgba(11,60,90,.10),var(--spec)}
        nav.mainnav a{display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:13.5px;
            text-decoration:none;color:#33566B;padding:10px 16px;border-radius:999px;
            transition:background .25s var(--ease),color .25s var(--ease),transform .25s var(--ease)}
        nav.mainnav a svg{width:17px;height:17px;opacity:.92}
        nav.mainnav a:hover{background:#EAF7FF;color:var(--azure-deep);transform:translateY(-1px)}
        nav.mainnav a.active{color:#fff;font-weight:700;
            background:linear-gradient(145deg,#33BEFF,#00AAFF 45%,#0077CC);
            box-shadow:0 8px 20px rgba(0,119,204,.30),inset 0 1px 0 rgba(255,255,255,.55)}
        .flash,.errors{border-radius:20px;padding:15px 19px;margin:14px 0;font-weight:600;box-shadow:var(--shadow),var(--spec)}
        .flash{background:#E2F6EC;border:1px solid #A9DFC2;color:#06663A}
        .errors{background:#FDE8ED;border:1px solid #F3B8C6;color:#8C1D34}
        .participant{border-top:1px solid var(--line-soft);padding:18px 0;content-visibility:auto;contain-intrinsic-size:auto 240px}
        .participant:first-of-type{border-top:0}
        .money{display:flex;gap:10px 20px;flex-wrap:wrap;font-size:13px;margin:10px 0 2px;color:var(--muted);font-variant-numeric:tabular-nums}
        .money b{font-size:14.5px;color:var(--navy)}
        details{margin-top:10px}
        summary{cursor:pointer;font-weight:700;color:var(--azure-deep);font-size:13px}
        pre.report{white-space:pre-wrap;font-family:inherit;font-size:13.5px;line-height:1.65;color:var(--ink);
            background:#F7FAFC;
            border:1px solid var(--line);border-radius:20px;padding:18px;
            box-shadow:inset 0 1px 6px rgba(11,60,90,.05)}
        a{color:var(--azure-deep)}
        a:hover{color:#005F99}
        .logout{display:inline-flex;align-items:center;gap:8px;color:#33566B;cursor:pointer;font-family:inherit;
            font-weight:600;font-size:13px;padding:11px 17px;border-radius:999px;
            background:rgba(255,255,255,.86);
            border:1px solid var(--line);
            box-shadow:0 4px 14px rgba(11,60,90,.07),var(--spec);
            transition:background .25s var(--ease),transform .25s var(--ease)}
        .logout:hover{background:#EAF7FF;color:var(--azure-deep);transform:translateY(-1px)}
        .logout svg{width:16px;height:16px}
        .header-actions{display:flex;align-items:center;gap:10px}
        .bell{position:relative;display:inline-grid;place-items:center;width:44px;height:44px;border-radius:999px;
            color:#33566B;text-decoration:none;border:1px solid var(--line);
            background:rgba(255,255,255,.86);
            box-shadow:0 4px 14px rgba(11,60,90,.07),var(--spec);transition:transform .25s var(--ease),background .25s var(--ease)}
        .bell:hover{transform:translateY(-1px);background:#EAF7FF;color:var(--azure-deep)}
        .bell svg{width:20px;height:20px}
        .bell-badge{position:absolute;top:-4px;right:-4px;min-width:20px;height:20px;padding:0 5px;border-radius:999px;
            display:grid;place-items:center;font-size:11px;font-weight:800;color:#4a3500;
            background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400);
            box-shadow:0 6px 14px rgba(190,128,0,.35),inset 0 1px 0 rgba(255,255,255,.85)}
        .nav-badge{display:inline-grid;place-items:center;min-width:19px;height:19px;padding:0 5px;border-radius:999px;
            font-size:11px;font-weight:800;color:#4a3500;background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400)}
        .note{border:1px solid var(--line);border-radius:16px;padding:11px 14px;margin-top:9px;
            background:rgba(255,255,255,.72)}
        .note.important{border-color:#F0D48A;
            background:linear-gradient(150deg,rgba(255,243,214,.92),rgba(255,255,255,.78));
            box-shadow:0 8px 20px rgba(154,107,0,.10),var(--spec)}
        .note .note-meta{font-size:12px;color:var(--muted);margin-top:4px}
        .badge.important{background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400);color:#4a3500;border-color:rgba(190,128,0,.35)}
        .notif{border-top:1px solid var(--line-soft);padding:16px 4px;border-radius:14px}
        .notif.unread{background:linear-gradient(120deg,rgba(0,170,255,.10),rgba(255,188,17,.08) 60%,transparent)}
        .notif .dot{display:inline-block;width:9px;height:9px;border-radius:999px;margin-right:8px;
            background:linear-gradient(145deg,#FFE29A,#FFBC11)}
        .checkline{display:flex;align-items:center;gap:8px;font-weight:600}
        .checkline input{width:auto}
        .empty{text-align:center;padding:44px 28px;border-style:dashed;border-color:rgba(0,170,255,.40)}
        .empty-icon{width:66px;height:66px;margin:0 auto 16px;border-radius:22px;display:grid;place-items:center;color:var(--azure-deep);
            background:#EAF7FF;
            border:1px solid #C9EAFB;box-shadow:var(--shadow),var(--spec)}
        .empty-icon svg{width:30px;height:30px}
        .empty strong{display:block;font-size:18px;letter-spacing:-.02em;margin-bottom:6px;color:var(--navy)}
        .empty .muted{max-width:430px;margin:0 auto}
        .empty .btn{margin-top:18px}
        .login-wrap{max-width:440px;margin:52px auto}
        .login-wrap .card{padding:34px 32px}
        @media (max-width:700px){
            header{padding:15px 17px;border-radius:24px}
            header .brand-text{font-size:18px;white-space:normal}
            header .mark{width:40px;height:40px;border-radius:13px}
            header .brand-logo{height:24px;max-width:96px}
            main{padding:20px 12px 60px}
            .card,.stat{padding:19px;border-radius:24px}
            nav.mainnav{border-radius:26px;width:100%}
            nav.mainnav a{padding:9px 13px;font-size:13px}
            .login-wrap{margin:26px auto}
        }
        @media (prefers-reduced-motion:reduce){
            *,*::before,*::after{animation:none!important;transition:none!important;scroll-behavior:auto!important}
        }
        /* Aksen halus: garis atas stat azure -> kuning, tidak ramai. */
        .stat{position:relative;overflow:hidden}
        .stat::before{content:"";position:absolute;inset:0 0 auto;height:3px;
            background:linear-gradient(90deg,var(--azure),var(--yellow))}
        .trip-card{position:relative;overflow:hidden}
        .trip-photo{display:block;width:calc(100% + 44px);height:190px;object-fit:cover;margin:-22px -22px 18px;
            border-bottom:1px solid var(--line)}
        .trip-hero{position:relative;border-radius:var(--radius);overflow:hidden;margin:14px 0;border:1px solid var(--line);
            box-shadow:var(--shadow),var(--spec)}
        .trip-hero img{display:block;width:100%;height:280px;object-fit:cover}
        .trip-hero::after{content:"";position:absolute;inset:auto 0 0;height:46%;
            background:linear-gradient(180deg,transparent,rgba(4,30,48,.72))}
        .trip-hero .hero-caption{position:absolute;left:22px;bottom:16px;z-index:1;font-weight:800;font-size:21px;letter-spacing:-.02em;color:#fff;
            text-shadow:0 2px 18px rgba(0,16,34,.75)}
        .photo-preview{display:block;max-width:340px;width:100%;height:190px;object-fit:cover;border-radius:18px;
            border:1px solid var(--line);box-shadow:var(--shadow)}
        input[type="file"]{padding:11px 14px}
        input[type="file"]::file-selector-button{font-family:inherit;font-weight:700;font-size:13px;color:#4a3500;cursor:pointer;
            border:1px solid rgba(190,128,0,.35);border-radius:999px;padding:8px 16px;margin-right:12px;
            background:linear-gradient(145deg,#FFE29A,#FFBC11 52%,#F5A400)}
        /* Modal pratinjau invoice */
        dialog.invoice-preview{border:1px solid var(--line);border-radius:28px;padding:0;width:min(920px,94vw);
            max-height:92vh;background:rgba(255,255,255,.97);color:var(--ink);
            box-shadow:0 24px 60px rgba(11,60,90,.20),var(--spec)}
        dialog.invoice-preview::backdrop{background:rgba(11,43,64,.45)}
        .invoice-preview-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 22px 12px}
        .invoice-preview-head strong{font-size:18px;letter-spacing:-.02em;color:var(--navy)}
        .invoice-preview-frame{display:block;width:calc(100% - 28px);height:min(68vh,760px);margin:0 14px;border:0;
            border-radius:18px;background:#fff}
        .invoice-preview-actions{display:flex;gap:10px;flex-wrap:wrap;padding:14px 22px 20px}
        @media print{
            header,nav.mainnav,.no-print{display:none!important}
            body{background:#fff;color:#12303f}
            main{max-width:100%;padding:0}
            main>*{animation:none}
            .card,.stat{background:#fff;border:1px solid #d9edf7;box-shadow:none;color:#12303f}
            .participant{content-visibility:visible}
            .muted,.money{color:#5b7a8a}
            .money b,h1{color:#12303f;text-shadow:none}
            pre.report{background:#f7fcff;color:#12303f;box-shadow:none}
            .eyebrow{color:#0077CC}
        }
    </style>
</head>
<body>
<header class="glass-surface">
    <div class="brand">
        <img class="brand-logo" src="{{ asset('images/logo-barokah.png') }}" alt="Barokah tour and travel" decoding="async">
        <span class="brand-text">Barokah Manifest<span class="dot">.</span><small>Barokah Tour Indonesia</small></span>
    </div>
    @auth
        @php
            // syncReminders tidak lagi jalan tiap page load: cukup lewat
            // polling badge / halaman notifikasi (di-throttle 15 menit).
            $unreadNotifications = \App\Models\AdminNotification::unreadCount();
        @endphp
        <div class="header-actions">
        <a class="bell" href="{{ route('notifications.index') }}" aria-label="Notifikasi admin{{ $unreadNotifications ? ', '.$unreadNotifications.' belum dibaca' : '' }}" title="Notifikasi admin">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/></svg>
            @if ($unreadNotifications > 0)
                <span class="bell-badge" id="bell-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
            @endif
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="logout" type="submit">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="m10 16 4-4-4-4M14 12H4"/></svg>
                Keluar ({{ auth()->user()->name }})
            </button>
        </form>
        </div>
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
    @auth
    <nav class="mainnav" aria-label="Navigasi utama">
        <a href="{{ route('trips.index') }}" class="{{ request()->routeIs('trips.*', 'participants.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 16.5 5.6 7.8A2 2 0 0 1 7.6 6.2h8.8a2 2 0 0 1 2 1.6L20 16.5"/><path d="M3.5 16.5h17v2.2a1.3 1.3 0 0 1-1.3 1.3H4.8a1.3 1.3 0 0 1-1.3-1.3Z"/><circle cx="7.4" cy="13.2" r="1.1" fill="currentColor" stroke="none"/><circle cx="16.6" cy="13.2" r="1.1" fill="currentColor" stroke="none"/></svg>
            Daftar Trip
        </a>
        <a href="{{ route('reminders.index') }}" class="{{ request()->routeIs('reminders.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/></svg>
            Reminder H-5
        </a>
        <a href="{{ route('notifications.index') }}" class="{{ request()->routeIs('notifications.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/></svg>
            Notifikasi
            @if (($unreadNotifications ?? 0) > 0)<span class="nav-badge" id="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
        </a>
        <a href="{{ route('backups.index') }}" class="{{ request()->routeIs('backups.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5.5" rx="7.5" ry="2.8"/><path d="M4.5 5.5v13c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8v-13"/><path d="M4.5 12c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8"/></svg>
            Backup
        </a>
        <a href="{{ route('audit-log.index') }}" class="{{ request()->routeIs('audit-log.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="M9 8h6M9 12h6"/></svg>
            Audit Log
        </a>
        <a href="{{ route('password.edit') }}" class="{{ request()->routeIs('password.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="4.5" y="10.5" width="15" height="9.5" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/></svg>
            Ganti Password
        </a>
        <a href="{{ route('invoices.dashboard') }}" class="{{ request()->routeIs('invoices.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="m9 12.5 2 2 4-4.5"/></svg>
            Dashboard Invoice
        </a>
        <a href="{{ route('invoice-settings.edit') }}" class="{{ request()->routeIs('invoice-settings.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="M9 8h6M9 12h6"/></svg>
            Pengaturan Invoice
        </a>
        <a href="{{ route('marketing.index') }}" class="{{ request()->routeIs('marketing.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m3.5 11 14-5.5v13L3.5 13Z"/><path d="M7 13.2V18a2 2 0 0 0 4 0v-3.4"/><path d="M20.5 9.5a4.4 4.4 0 0 1 0 5"/></svg>
            Digital Marketing
        </a>
        <a href="{{ route('trash.index') }}" class="{{ request()->routeIs('trash.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m3 0-1 13a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1L6 7"/></svg>
            Sampah
        </a>
        <a href="{{ route('api-tokens.index') }}" class="{{ request()->routeIs('api-tokens.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4.5"/><path d="m11.2 11.8 8.3-8.3M17 5l2.5 2.5M14 8l2 2"/></svg>
            Token API
        </a>
    </nav>
    @endauth
    @yield('content')
</main>
@auth
<script>
// Badge lonceng diperbarui berkala; notifikasi browser muncul bila admin
// sudah memberi izin dan tab aplikasi sedang terbuka. Push HP saat
// aplikasi tertutup butuh server + FCM (belum termasuk).
(function () {
    var lastCount = {{ $unreadNotifications ?? 0 }};
    window.enableBrowserNotifications = function () {
        if (!('Notification' in window)) { alert('Browser ini tidak mendukung notifikasi.'); return; }
        Notification.requestPermission().then(function (izin) {
            alert(izin === 'granted'
                ? 'Notifikasi browser aktif. Pemberitahuan baru akan muncul selama tab Barokah Manifest terbuka.'
                : 'Izin notifikasi browser belum diberikan.');
        });
    };
    function setBadge(count) {
        [['bell-badge', '.bell'], ['nav-badge', null]].forEach(function (pair) {
            var el = document.getElementById(pair[0]);
            if (count > 0 && !el && pair[1]) {
                el = document.createElement('span');
                el.id = pair[0]; el.className = 'bell-badge';
                document.querySelector(pair[1]).appendChild(el);
            }
            if (el) { el.textContent = count > 99 ? '99+' : count; el.style.display = count > 0 ? '' : 'none'; }
        });
    }
    function poll() {
        fetch('{{ route('notifications.unread') }}', {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data) return;
                setBadge(data.unread_count);
                if (data.unread_count > lastCount && data.latest
                    && 'Notification' in window && Notification.permission === 'granted') {
                    var n = new Notification(data.latest.title, {body: data.latest.body || ''});
                    n.onclick = function () { window.focus(); window.location.href = '{{ route('notifications.index') }}'; };
                }
                lastCount = data.unread_count;
            })
            .catch(function () {});
    }
    setInterval(poll, 60000);
})();
</script>
@endauth
</body>
</html>
