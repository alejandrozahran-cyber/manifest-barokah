<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" id="theme-color" content="#DDF2FF">
    <script>try{localStorage.removeItem("manifest-theme");if(localStorage.getItem("manifest-theme-v2")==="dark"){document.documentElement.dataset.theme="dark";document.getElementById("theme-color").content="#173A57"}}catch(e){}</script>
    @if (isset($publicPage))
    <meta name="robots" content="index, follow">
    <meta name="description" content="{{ $publicPage['description'] }}">
    <link rel="canonical" href="{{ \App\Support\PublicSite::URL.$publicPath }}">
    <title>{{ $publicPage['title'] }} — Barokah Tour Indonesia</title>
    <script type="application/ld+json">{!! json_encode(\App\Support\PublicSite::graph($publicPath), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @else
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Barokah Manifest') — Barokah Tour Indonesia</title>
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/tailwind-utilities.css') }}?v=2">
    <style>
        /* Barokah Manifest shell — satu blok CSS bersih.
           Riwayat v1-v12 dideduplikasi cascade-aman (lihat blok
           AUDIT v13 di bawah untuk pola migrasi Tailwind bertahap);
           jangan tambah lapisan versi baru, ubah aturan finalnya. */
        :root{--azure:#00AAFF;--azure-soft:#5AC8FA;--azure-deep:#0077CC;--yellow:#FFBC11;--yellow-soft:#FFD34D;--ok:#0B7A55;--warn:#9A6B00;--bad:#C62F4D;--radius:28px;--radius-sm:18px;--spec:inset 0 1px 0 rgba(255,255,255,.95),inset 1px 0 0 rgba(255,255,255,.55);--ease:cubic-bezier(.22,1,.36,1);--line-soft:rgba(0,105,170,.10);--glass-top:rgba(255,255,255,.88);--glass-mid:rgba(255,255,255,.74);--glass-low:rgba(240,249,255,.62);--field:rgba(255,255,255,.96);--field-line:rgba(0,105,170,.22);--nav-ink:#24506B;--hover-bg:#E3F4FF;--pink:#F6B8D0;--pink-deep:#D96C9B;--line:rgba(255,255,255,.85);--glass:rgba(255,255,255,.62);--glass-strong:rgba(255,255,255,.82);--shadow:0 18px 44px rgba(0,92,155,.13),0 3px 10px rgba(0,92,155,.06);--navy:#06283F;--ink:#0C3049;--muted:#33566B;--faint:#527488}
        *{box-sizing:border-box}
        html{min-height:100%;scroll-behavior:smooth}
        body{margin:0;min-height:100vh;position:relative;overflow-x:hidden;color:var(--ink);font-family:'Poppins',-apple-system,'SF Pro Display','Segoe UI',system-ui,sans-serif;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}
        @keyframes fadeUp{
            from{opacity:0;transform:translateY(10px)}
            to{opacity:1;transform:translateY(0)}
        }
        ::selection{background:rgba(255,188,17,.85);color:#3d2c00}
        ::-webkit-scrollbar{width:10px;height:10px}
        ::-webkit-scrollbar-thumb{background:rgba(11,60,90,.24);border-radius:99px;border:2px solid transparent;background-clip:content-box}
        ::-webkit-scrollbar-track{background:transparent}
        header,main{position:relative;z-index:1}
        .glass-surface{background:linear-gradient(150deg,var(--glass-top),var(--glass-mid) 46%,var(--glass-low));border:1px solid var(--line);border-radius:var(--radius);backdrop-filter:blur(14px) saturate(160%);-webkit-backdrop-filter:blur(14px) saturate(160%);box-shadow:var(--shadow),var(--spec)}
        header{margin:20px auto 0;max-width:1040px;width:calc(100% - 32px);display:flex;align-items:center;justify-content:space-between;gap:16px;animation:fadeUp .4s var(--ease) both}
        header .brand{gap:14px}
        header .brand-text{font-weight:800;font-size:22px;line-height:1.12;letter-spacing:-.028em;white-space:nowrap;color:var(--navy)}
        header .brand-text small{display:block;font-weight:500;font-size:11.5px;color:var(--muted);letter-spacing:.14em;text-transform:uppercase;margin-top:3px}
        header .brand .dot{color:var(--azure)}
        header .brand-logo{height:30px;width:auto;max-width:118px;object-fit:contain;flex:0 0 auto}
        main{max-width:1040px;margin:0 auto}
        main>*{animation:none}
        .eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:11px;font-weight:700;letter-spacing:.22em;text-transform:uppercase;margin:6px 0 2px}
        .eyebrow::before{content:"";width:22px;height:2px;border-radius:2px}
        h1{line-height:1.08;margin:6px 0 6px}
        h2{letter-spacing:-.018em;color:var(--navy)}
        h3{letter-spacing:-.014em;color:var(--navy)}
        .card,.stat{margin:14px 0;transition:transform .35s var(--ease),border-color .35s var(--ease),box-shadow .35s var(--ease)}
        .card:hover,.stat:hover{box-shadow:0 14px 34px rgba(11,60,90,.11),var(--spec)}
        .card.highlight{border-color:#F0D48A;background:linear-gradient(150deg,rgba(255,243,214,.92),rgba(255,255,255,.82) 52%,rgba(255,255,255,.7));box-shadow:0 12px 30px rgba(154,107,0,.12),var(--spec)}
        .card-title{display:flex;align-items:center;gap:10px;font-size:16.5px;font-weight:700;letter-spacing:-.015em;color:var(--navy)}
        .card-title svg{width:20px;height:20px;color:var(--azure-deep);flex:0 0 auto}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(170px,100%),1fr));margin:14px 0}
        .grid>*{min-width:0}
        form .grid{margin:0}
        img{max-width:100%}
        .stat{margin:0;padding:20px}
        .stat .label{color:var(--muted);font-weight:600;text-transform:uppercase}
        .stat .value{font-size:27px;letter-spacing:-.028em;font-variant-numeric:tabular-nums;color:var(--navy)}
        .stat .value small{font-size:12px;font-weight:500;color:var(--muted);letter-spacing:0;margin-left:.18em}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:1px solid rgba(0,119,204,.35);cursor:pointer;font-family:inherit;font-size:14px;letter-spacing:-.01em;color:#fff;text-decoration:none;text-align:center}
        .btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,119,204,.32),inset 0 1px 0 rgba(255,255,255,.6)}
        .btn:active{transform:translateY(0) scale(.98)}
        .btn:focus-visible,a:focus-visible,button:focus-visible{outline:3px solid rgba(0,170,255,.55);outline-offset:3px}
        .btn.yellow{background:linear-gradient(145deg,#FFE29A,#FFBC11 48%,#F5A400);color:#4a3500;border-color:rgba(190,128,0,.35);box-shadow:0 8px 20px rgba(190,128,0,.24),inset 0 1px 0 rgba(255,255,255,.8)}
        .btn.ghost{border-color:rgba(0,170,255,.45)}
        .btn.danger{background:#FFF1F4;color:#B4233F;border-color:#F3B8C6;box-shadow:0 4px 14px rgba(180,35,63,.08),var(--spec)}
        .btn.wa{background:linear-gradient(145deg,#5CF2BC,#25D366 55%,#12B76A);color:#04351b;border-color:rgba(18,183,106,.4);box-shadow:0 8px 20px rgba(18,183,106,.24),inset 0 1px 0 rgba(255,255,255,.65)}
        .btn.small{padding:9px 16px;font-size:13px}
        .btn.block{display:flex;width:100%}
        .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
        .row.between{justify-content:space-between}
        .list-row{padding:12px 0;border-top:1px solid var(--line-soft)}
        label{display:block;font-size:13px;letter-spacing:.01em;color:#23485E}
        input,select,textarea{width:100%;min-width:0;font-family:inherit;font-size:15px;color:var(--ink);box-shadow:inset 0 1px 4px rgba(11,60,90,.05);transition:border-color .25s var(--ease),box-shadow .25s var(--ease),background .25s var(--ease)}
        select option{color:#12303f}
        input:focus,select:focus,textarea:focus{outline:none;background:#fff}
        input[type="checkbox"],input[type="radio"]{accent-color:var(--azure);width:auto;box-shadow:none}
        .badge{display:inline-flex;align-items:center;gap:7px;padding:4px 12px;border-radius:999px;font-size:11.5px;font-weight:700;letter-spacing:.02em;border:1px solid transparent}
        .badge::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
        .badge.belum,.badge.overdue{background:#FDE8ED;color:#A61E3C;border-color:#F3B8C6}
        .badge.dp{background:#FFF3D6;color:#7A5600;border-color:#F0D48A}
        .badge.lunas,.badge.posted{background:#E2F6EC;color:#06663A;border-color:#A9DFC2}
        .badge.refund,.badge.draft{background:#EEF2F5;color:#4E6B7A;border-color:var(--line)}
        .badge.scheduled{background:#E1F3FF;color:#00629E;border-color:#A8DCFA}
        .progress{height:13px;background:#E6EEF3;border:1px solid var(--line-soft);border-radius:99px;overflow:hidden;box-shadow:inset 0 1px 4px rgba(11,60,90,.08)}
        .progress>div{height:100%;border-radius:99px;background:linear-gradient(90deg,#2EE6A8,#00AAFF);box-shadow:inset 0 1px 0 rgba(255,255,255,.65);transition:width .8s var(--ease)}
        table.cal{width:100%;border-collapse:separate;border-spacing:5px;table-layout:fixed}
        table.cal th{font-size:11px;color:var(--muted);padding:7px 2px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}
        table.cal td{border:1px solid var(--line);border-radius:16px;vertical-align:top;height:80px;padding:7px;font-size:11px;background:rgba(255,255,255,.78);box-shadow:inset 0 1px 0 rgba(255,255,255,.9);transition:border-color .2s var(--ease)}
        table.cal td:hover{border-color:rgba(0,170,255,.45)}
        table.cal td.today{background:linear-gradient(160deg,rgba(255,243,214,.95),rgba(255,255,255,.85));outline:2px solid var(--yellow);outline-offset:-2px;box-shadow:0 8px 22px rgba(154,107,0,.14)}
        table.cal .daynum{font-weight:800;font-size:13px;color:var(--navy)}
        table.cal .chip{display:block;background:#E1F3FF;border:1px solid #A8DCFA;border-radius:10px;padding:3px 8px;margin-top:4px;text-decoration:none;color:#00629E;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        table.cal .chip.posted{background:#E2F6EC;border-color:#A9DFC2;color:#06663A}
        table.cal .chip.overdue{background:#FDE8ED;border-color:#F3B8C6;color:#A61E3C}
        nav.mainnav{position:sticky;top:10px;z-index:40;margin:2px 0 22px;width:100%;max-width:100%;background:linear-gradient(150deg,rgba(255,255,255,.92),rgba(255,255,255,.78));border:1px solid var(--line);backdrop-filter:blur(14px) saturate(160%);-webkit-backdrop-filter:blur(14px) saturate(160%);box-shadow:0 10px 26px rgba(11,60,90,.10),var(--spec)}
        .nav-scroll{display:flex;gap:6px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;scrollbar-width:thin;-webkit-overflow-scrolling:touch;padding-bottom:2px}
        nav.mainnav a,nav.mainnav .nav-toggle{display:inline-flex;align-items:center;gap:8px;flex:0 0 auto;font-family:inherit;font-size:13.5px;white-space:nowrap;cursor:pointer;text-decoration:none;border:0;border-radius:999px;background:transparent;transition:background .25s var(--ease),color .25s var(--ease)}
        nav.mainnav a svg,nav.mainnav .nav-toggle svg{width:17px;height:17px;opacity:.92;flex:0 0 auto}
        nav.mainnav a:hover,nav.mainnav .nav-toggle:hover{color:var(--azure-deep)}
        nav.mainnav a.active,nav.mainnav .nav-toggle.active{color:#fff;font-weight:700;background:linear-gradient(145deg,#33BEFF,#00AAFF 45%,#0077CC);box-shadow:0 8px 20px rgba(0,119,204,.30),inset 0 1px 0 rgba(255,255,255,.55)}
        nav.mainnav .nav-toggle .chev{transition:transform .25s var(--ease);font-size:11px}
        nav.mainnav .nav-toggle[aria-expanded="true"] .chev{transform:rotate(180deg)}
        .nav-sub{display:none;gap:6px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;scrollbar-width:thin;-webkit-overflow-scrolling:touch;margin-top:6px;padding:8px 4px 4px;border-top:1px solid var(--line-soft)}
        .nav-sub.open{display:flex}
        .nav-sub a{border:1px solid var(--line-soft);padding:8px 14px;font-size:13px}
        .flash,.errors{border-radius:20px;padding:15px 19px;margin:14px 0;font-weight:600;box-shadow:var(--shadow),var(--spec)}
        .flash{background:#E2F6EC;border:1px solid #A9DFC2;color:#06663A}
        .errors{background:#FDE8ED;border:1px solid #F3B8C6;color:#8C1D34}
        .participant{border-top:1px solid var(--line-soft);padding:18px 0;content-visibility:auto;contain-intrinsic-size:auto 240px}
        .participant:first-of-type{border-top:0}
        .money{display:flex;flex-wrap:wrap;margin:10px 0 2px;color:var(--muted);font-variant-numeric:tabular-nums}
        .money b{color:var(--navy)}
        details{margin-top:10px}
        summary{cursor:pointer;font-weight:700;font-size:13px}
        pre.report{white-space:pre-wrap;font-family:inherit;font-size:13.5px;line-height:1.65;color:var(--ink);background:#F7FAFC;border:1px solid var(--line);border-radius:20px;padding:18px;box-shadow:inset 0 1px 6px rgba(11,60,90,.05)}
        a:hover{color:#005F99}
        .logout{display:inline-flex;align-items:center;gap:8px;white-space:nowrap;color:#33566B;cursor:pointer;font-family:inherit;font-weight:600;font-size:13px;padding:11px 17px;border-radius:999px;background:rgba(255,255,255,.86);border:1px solid var(--line);box-shadow:0 4px 14px rgba(11,60,90,.07),var(--spec);transition:background .25s var(--ease),transform .25s var(--ease)}
        .logout:hover{background:#EAF7FF;color:var(--azure-deep);transform:translateY(-1px)}
        .logout svg{width:16px;height:16px}
        .header-actions{gap:10px}
        header{flex-wrap:nowrap}
        header .brand{flex:1 1 auto;overflow:hidden}
        .bell{position:relative;display:inline-grid;place-items:center;width:44px;height:44px;border-radius:999px;color:#33566B;text-decoration:none;border:1px solid var(--line);background:rgba(255,255,255,.86);box-shadow:0 4px 14px rgba(11,60,90,.07),var(--spec);transition:transform .25s var(--ease),background .25s var(--ease)}
        .bell:hover{transform:translateY(-1px);background:#EAF7FF;color:var(--azure-deep)}
        .bell svg{width:20px;height:20px}
        .bell-badge{position:absolute;top:-4px;right:-4px;min-width:20px;height:20px;padding:0 5px;border-radius:999px;display:grid;place-items:center;font-size:11px;font-weight:800;color:#4a3500;background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400);box-shadow:0 6px 14px rgba(190,128,0,.35),inset 0 1px 0 rgba(255,255,255,.85)}
        .nav-badge{display:inline-grid;place-items:center;min-width:19px;height:19px;padding:0 5px;border-radius:999px;font-size:11px;font-weight:800;color:#4a3500;background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400)}
        .note{border:1px solid var(--line);border-radius:16px;padding:11px 14px;margin-top:9px;background:rgba(255,255,255,.72)}
        .note.important{border-color:#F0D48A;background:linear-gradient(150deg,rgba(255,243,214,.92),rgba(255,255,255,.78));box-shadow:0 8px 20px rgba(154,107,0,.10),var(--spec)}
        .note .note-meta{font-size:12px;color:var(--muted);margin-top:4px}
        .badge.important{background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400);color:#4a3500;border-color:rgba(190,128,0,.35)}
        .notif{border-top:1px solid var(--line-soft);padding:16px 4px;border-radius:14px}
        .notif.unread{background:linear-gradient(120deg,rgba(0,170,255,.10),rgba(255,188,17,.08) 60%,transparent)}
        .notif .dot{display:inline-block;width:9px;height:9px;border-radius:999px;margin-right:8px;background:linear-gradient(145deg,#FFE29A,#FFBC11)}
        .checkline{display:flex;align-items:center;gap:8px;font-weight:600}
        .checkline input{width:auto}
        .empty{text-align:center;padding:44px 28px;border-style:dashed;border-color:rgba(0,170,255,.40)}
        .empty-icon{width:66px;height:66px;margin:0 auto 16px;border-radius:22px;display:grid;place-items:center;color:var(--azure-deep);background:#EAF7FF;border:1px solid #C9EAFB;box-shadow:var(--shadow),var(--spec)}
        .empty-icon svg{width:30px;height:30px}
        .empty strong{display:block;font-size:18px;letter-spacing:-.02em;margin-bottom:6px;color:var(--navy)}
        .empty .muted{max-width:430px;margin:0 auto}
        .empty .btn{margin-top:18px}
        @media (max-width:700px){
            header{padding:13px 15px;border-radius:24px;gap:10px}
            header .brand-text{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
            header .brand-text small{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
            .bell{width:40px;height:40px}
            .card,.stat{padding:19px;border-radius:24px}
            nav.mainnav{top:8px}
            nav.mainnav a,nav.mainnav .nav-toggle{padding:9px 13px;font-size:13px}
            .stat .value{overflow-wrap:anywhere}
            .stat .money-value{font-size:clamp(16px,4.7vw,22px);white-space:nowrap;overflow-wrap:normal;letter-spacing:-.035em}
        }
        @media (max-width:400px){
            header{width:calc(100% - 16px);padding:11px 12px;gap:8px}
            main{padding-left:10px;padding-right:10px}
            .card,.stat{padding:16px 14px}
            h1{font-size:26px}
        }
        @media (max-width:560px){
            .logout .logout-name{display:none}
            header .brand-logo{display:none}
        }
        @media (prefers-reduced-motion:reduce){
            *,*::before,*::after{animation:none!important;transition:none!important}
        }
        .stat{position:relative;overflow:hidden}
        .stat::before{content:"";position:absolute;inset:0 0 auto;height:3px}
        .trip-card{position:relative;overflow:hidden}
        .trip-photo{display:block;object-fit:cover}
        .trip-hero{position:relative;border-radius:var(--radius);overflow:hidden;margin:14px 0;border:1px solid var(--line);box-shadow:var(--shadow),var(--spec)}
        .trip-hero img{display:block;width:100%;height:280px;object-fit:cover}
        .trip-hero::after{content:"";position:absolute;inset:auto 0 0;height:46%;background:linear-gradient(180deg,transparent,rgba(4,30,48,.72))}
        .trip-hero .hero-caption{position:absolute;left:22px;bottom:16px;z-index:1;font-weight:800;font-size:21px;letter-spacing:-.02em;color:#fff;text-shadow:0 2px 18px rgba(0,16,34,.75)}
        .photo-preview{display:block;max-width:340px;width:100%;height:190px;object-fit:cover;border-radius:18px;border:1px solid var(--line);box-shadow:var(--shadow)}
        input[type="file"]{padding:11px 14px}
        input[type="file"]::file-selector-button{font-family:inherit;font-weight:700;font-size:13px;color:#4a3500;cursor:pointer;border:1px solid rgba(190,128,0,.35);border-radius:999px;padding:8px 16px;margin-right:12px;background:linear-gradient(145deg,#FFE29A,#FFBC11 52%,#F5A400)}
        dialog.invoice-preview{border:1px solid var(--line);border-radius:28px;padding:0;width:min(920px,calc(100vw - 24px));height:min(92dvh,920px);max-height:92dvh;background:rgba(255,255,255,.97);color:var(--ink);overflow:hidden;box-shadow:0 24px 60px rgba(11,60,90,.20),var(--spec)}
        dialog.invoice-preview[open]{display:flex;flex-direction:column}
        dialog.invoice-preview::backdrop{background:rgba(11,43,64,.45)}
        .invoice-preview-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex:0 0 auto;padding:16px 20px 10px}
        .invoice-preview-head strong{font-size:18px;letter-spacing:-.02em;color:var(--navy)}
        .invoice-preview-frame{display:block;flex:1 1 auto;min-height:0;width:calc(100% - 24px);margin:0 12px;border:0;border-radius:18px;background:#fff}
        .invoice-preview-actions{display:flex;gap:10px;flex-wrap:wrap;flex:0 0 auto;padding:12px 20px calc(16px + env(safe-area-inset-bottom))}
        @media (max-width:640px){
            dialog.invoice-preview{width:calc(100vw - 16px);height:calc(100dvh - 16px);max-height:calc(100dvh - 16px);border-radius:22px}
            .invoice-preview-head{padding:14px 16px 8px}
            .invoice-preview-frame{width:calc(100% - 16px);margin:0 8px;border-radius:14px}
            .invoice-preview-actions{padding:10px 14px calc(14px + env(safe-area-inset-bottom))}
            .invoice-preview-actions .btn{flex:1 1 auto}
        }
        @media print{
            header,nav.mainnav,.no-print,.flash,.errors,nav[aria-label="Pagination Navigation"],.pagination{display:none!important}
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
        body{line-height:1.6}
        header,main{max-width:1120px}
        main{padding:24px 18px 76px}
        header{padding:16px 22px;border-radius:30px}
        h2{margin:28px 0 12px}
        .muted{font-size:14px}
        .stat:hover,.trip-card:hover,.content-card:hover{transform:none}
        .stat::before{background:linear-gradient(90deg,var(--azure),var(--pink))}
        label{font-weight:600;margin:18px 0 7px}
        nav.mainnav{border-radius:999px;padding:7px}
        nav.mainnav a,nav.mainnav .nav-toggle{padding:10px 17px}
        nav.mainnav a:hover,nav.mainnav .nav-toggle:hover{background:rgba(255,255,255,.75)}
        .nav-sub a{background:rgba(255,255,255,.72)}
        .bell,.logout{background:rgba(255,255,255,.72);color:var(--nav-ink);border-color:rgba(255,255,255,.8)}
        .bell:hover,.logout:hover{background:#fff}
        .theme-toggle{display:inline-grid;place-items:center;width:44px;height:44px;border-radius:999px;cursor:pointer;color:var(--nav-ink);border:1px solid rgba(255,255,255,.8);background:rgba(255,255,255,.72);box-shadow:0 4px 14px rgba(0,90,150,.08),inset 0 1px 0 rgba(255,255,255,.9);transition:background .25s var(--ease),transform .25s var(--ease)}
        .theme-toggle:hover{background:#fff;transform:translateY(-1px)}
        .theme-toggle svg{width:20px;height:20px}
        .theme-toggle .icon-sun{display:none}
        html[data-theme="dark"] .theme-toggle .icon-sun{display:block}
        html[data-theme="dark"] .theme-toggle .icon-moon{display:none}
        table{border-collapse:collapse}
        th,td{padding:10px 12px}
        html[data-theme="dark"]{--line:rgba(140,205,245,.20);--line-soft:rgba(140,205,245,.12);--glass-top:rgba(16,44,64,.88);--glass-mid:rgba(13,38,56,.80);--glass-low:rgba(10,32,48,.72);--field:rgba(8,28,42,.92);--field-line:rgba(140,205,245,.28);--nav-ink:#C7DFEC;--hover-bg:rgba(0,170,255,.16);--spec:inset 0 1px 0 rgba(255,255,255,.10);--ok:#4ADE9E;--warn:#FFD34D;--bad:#FF8FA8;--glass:rgba(38,72,98,.62);--shadow:0 18px 44px rgba(4,26,42,.34);color-scheme:dark;--navy:#FFFFFF;--ink:#F2F8FC;--muted:#D9EAF4;--faint:#B9D2E0}
        html[data-theme="dark"] .card.highlight{background:linear-gradient(150deg,rgba(84,62,8,.55),rgba(13,38,56,.82) 55%);border-color:rgba(255,211,77,.35)}
        html[data-theme="dark"] input:focus,html[data-theme="dark"] select:focus,html[data-theme="dark"] textarea:focus{background:rgba(10,36,54,.96)}
        html[data-theme="dark"] select option{color:#E6F2F9;background:#0C2C42}
        html[data-theme="dark"] .btn.danger{background:rgba(120,20,45,.35);color:#FFB3C4;border-color:rgba(255,143,168,.4)}
        html[data-theme="dark"] .bell,html[data-theme="dark"] .logout,html[data-theme="dark"] .theme-toggle{background:rgba(16,50,72,.72);color:var(--nav-ink);border-color:rgba(140,205,245,.24)}
        html[data-theme="dark"] .bell:hover,html[data-theme="dark"] .logout:hover,html[data-theme="dark"] .theme-toggle:hover{background:rgba(0,170,255,.20)}
        html[data-theme="dark"] a:hover{color:#BDE9FF}
        html[data-theme="dark"] .flash{background:rgba(6,80,52,.45);border-color:rgba(74,222,158,.4);color:#A7F3D0}
        html[data-theme="dark"] .errors{background:rgba(120,20,45,.42);border-color:rgba(255,143,168,.4);color:#FFC9D4}
        html[data-theme="dark"] .badge.belum,html[data-theme="dark"] .badge.overdue{background:rgba(160,30,60,.4);color:#FFC9D4;border-color:rgba(255,143,168,.4)}
        html[data-theme="dark"] .badge.dp{background:rgba(120,86,0,.45);color:#FFE29A;border-color:rgba(255,211,77,.4)}
        html[data-theme="dark"] .badge.lunas,html[data-theme="dark"] .badge.posted{background:rgba(6,90,58,.45);color:#A7F3D0;border-color:rgba(74,222,158,.4)}
        html[data-theme="dark"] .badge.refund,html[data-theme="dark"] .badge.draft{background:rgba(60,90,110,.4);color:#C7DFEC}
        html[data-theme="dark"] .badge.scheduled{background:rgba(0,90,150,.45);color:#BDE9FF;border-color:rgba(127,212,255,.4)}
        html[data-theme="dark"] .progress{background:rgba(8,28,42,.8)}
        html[data-theme="dark"] table.cal td{background:rgba(13,38,56,.75)}
        html[data-theme="dark"] table.cal td.today{background:linear-gradient(160deg,rgba(84,62,8,.55),rgba(13,38,56,.85))}
        html[data-theme="dark"] table.cal .chip{background:rgba(0,90,150,.5);color:#BDE9FF;border-color:rgba(127,212,255,.35)}
        html[data-theme="dark"] pre.report{background:rgba(8,28,42,.85);color:var(--ink)}
        html[data-theme="dark"] .note{background:rgba(13,38,56,.7)}
        html[data-theme="dark"] .note.important{background:linear-gradient(150deg,rgba(84,62,8,.5),rgba(13,38,56,.78));border-color:rgba(255,211,77,.35)}
        html[data-theme="dark"] .empty-icon{background:rgba(0,90,150,.4);border-color:rgba(127,212,255,.3);color:#BDE9FF}
        html[data-theme="dark"] dialog.invoice-preview{background:rgba(10,34,52,.98);color:var(--ink)}
        html[data-theme="dark"] .money b{color:#F2F9FD}
        html[data-theme="dark"] ::-webkit-scrollbar-thumb{background:rgba(140,205,245,.35);border:2px solid transparent;background-clip:content-box}
        @media (max-width:700px){
            body{background-attachment:scroll}
            .glass-surface,nav.mainnav{backdrop-filter:blur(12px) saturate(160%);-webkit-backdrop-filter:blur(12px) saturate(160%)}
            nav.mainnav{border-radius:24px}
            .theme-toggle{width:40px;height:40px}
            main{padding:20px 12px 60px}
        }
        body{font-size:15.5px}
        body::before{content:"";position:fixed;z-index:0;right:-150px;top:16%;width:440px;height:440px;border-radius:50%;pointer-events:none;background:radial-gradient(circle,rgba(246,168,200,.55),rgba(246,168,200,0) 68%)}
        body::after{content:"";position:fixed;z-index:0;left:-170px;bottom:-140px;width:480px;height:480px;border-radius:50%;pointer-events:none;background:radial-gradient(circle,rgba(0,170,255,.34),rgba(0,170,255,0) 68%)}
        .glass-surface,nav.mainnav{background:linear-gradient(155deg,rgba(255,255,255,.72),rgba(255,255,255,.44));border:1px solid rgba(255,255,255,.85);backdrop-filter:blur(18px) saturate(175%);-webkit-backdrop-filter:blur(18px) saturate(175%);box-shadow:0 20px 48px rgba(0,92,155,.16),inset 0 1px 0 rgba(255,255,255,.95)}
        h1{font-size:clamp(32px,4.6vw,46px);font-weight:600;letter-spacing:-.032em;color:var(--navy)}
        h2{font-size:21px;font-weight:600}
        .page-head{display:flex;flex-wrap:wrap;gap:14px 20px;align-items:flex-end;justify-content:space-between;margin:4px 0 20px}
        .page-head .muted{max-width:62ch;margin:2px 0 0}
        .card,.stat{border:1px solid rgba(255,255,255,.9);border-radius:30px;padding:26px;box-shadow:var(--shadow)}
        .card:hover,.stat:hover{transform:none;border-color:#fff}
        .stat::before{display:none}
        .stat .label{display:flex;align-items:center;gap:8px;font-size:11px;letter-spacing:.16em}
        .stat .label::before{content:"";width:8px;height:8px;border-radius:50%;background:linear-gradient(145deg,var(--azure),var(--pink-deep))}
        .stat .value{font-size:clamp(24px,3vw,32px);font-weight:700;margin-top:8px}
        .btn{border-radius:999px;padding:13px 24px;font-weight:600;border-color:transparent}
        .page-head .btn{background:#0B2233;box-shadow:0 14px 30px rgba(6,32,50,.30),inset 0 1px 0 rgba(255,255,255,.22)}
        .page-head .btn:hover{background:#12344E}
        .btn.ghost{background:rgba(255,255,255,.75);color:var(--navy);border:1px solid rgba(255,255,255,.95);box-shadow:0 8px 20px rgba(0,92,155,.10),inset 0 1px 0 #fff}
        input,select,textarea{background:rgba(255,255,255,.88);border:1px solid rgba(0,105,170,.16);border-radius:18px;padding:14px 18px}
        .trip-photo{width:calc(100% + 52px);height:215px;margin:-26px -26px 20px;border-bottom:0}
        .money{gap:8px 22px;font-size:13.5px}
        .money b{font-size:15px}
        body:not(.app-shell) header{position:sticky;top:14px;z-index:50;margin:14px auto 0;width:calc(100% - 28px);max-width:1120px;border-radius:26px;padding:14px 20px}
        body:not(.app-shell) main{max-width:1120px;margin:0 auto;padding:26px 18px 76px}
        nav.mainnav a,nav.mainnav .nav-toggle{color:#2C5269;font-weight:500}
        nav.mainnav a svg,nav.mainnav .nav-toggle svg{stroke-width:1.6}
        @media (min-width:1100px){
            body.app-shell header{position:fixed;z-index:60;left:18px;top:18px;width:258px;margin:0;border-radius:34px;display:flex;flex-direction:column;align-items:stretch;justify-content:flex-start;animation:none}
            body.app-shell header .brand{overflow:visible}
            body.app-shell nav.mainnav{flex:1 1 auto;min-height:0}
            body.app-shell .nav-sub a{border-radius:999px}
            body.app-shell main{margin:0 0 0 294px;max-width:1160px}
        }
        @media (max-width:1099px){
            body.app-shell header{position:sticky;top:12px;z-index:55;margin:12px auto 0;max-width:1120px;animation:none}
            body.app-shell main{max-width:1120px;margin:0 auto;padding:22px 14px 128px}
            body.app-shell nav.mainnav{position:fixed;z-index:60;bottom:12px;top:auto;margin:0}
            body.app-shell .nav-scroll{scrollbar-width:none}
            body.app-shell .nav-scroll::-webkit-scrollbar{display:none}
            body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{flex-direction:column;gap:4px;padding:7px 10px;border-radius:22px;font-size:10px;font-weight:600;line-height:1.15;text-align:center}
            body.app-shell nav.mainnav a svg,body.app-shell nav.mainnav .nav-toggle svg{width:42px;height:42px;padding:10px;border-radius:50%;background:rgba(255,255,255,.72);border:1px solid rgba(255,255,255,.95)}
            body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active{background:transparent;box-shadow:none}
            body.app-shell nav.mainnav a.active svg,body.app-shell nav.mainnav .nav-toggle.active svg{background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent;box-shadow:0 10px 22px rgba(0,140,220,.38)}
            body.app-shell .nav-sub{position:fixed;bottom:104px;z-index:59;overflow:visible;margin:0;border-radius:26px;background:linear-gradient(155deg,rgba(255,255,255,.88),rgba(255,255,255,.66));border:1px solid rgba(255,255,255,.9);backdrop-filter:blur(18px) saturate(175%);-webkit-backdrop-filter:blur(18px) saturate(175%);box-shadow:0 20px 48px rgba(0,92,155,.20)}
            .trip-photo{width:calc(100% + 40px);margin:-20px -20px 18px;height:190px}
            .card,.stat{padding:20px;border-radius:26px}
        }
        html[data-theme="dark"] nav.mainnav a svg,html[data-theme="dark"] nav.mainnav .nav-toggle svg{box-shadow:none}
        html[data-theme="dark"] nav.mainnav a.active,html[data-theme="dark"] nav.mainnav .nav-toggle.active{background:rgba(255,255,255,.92);color:#0A2E47}
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell nav.mainnav a.active, html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.active{background:transparent;color:#fff}
        }
        @media print{
            body::before,body::after{display:none}
            body.app-shell main{margin:0;padding:0}
        }
        .card,.stat{background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.74))}
        .stat .value,.card strong{color:var(--navy)}
        .muted{color:var(--muted)}
        @media (min-width:1100px){
            body.app-shell header{bottom:auto}
            body.app-shell nav.mainnav{position:fixed;z-index:59;left:18px;width:258px;margin:0;padding:14px;border-radius:34px;background:linear-gradient(155deg,rgba(255,255,255,.72),rgba(255,255,255,.44));border:1px solid rgba(255,255,255,.85);backdrop-filter:blur(18px) saturate(175%);-webkit-backdrop-filter:blur(18px) saturate(175%);box-shadow:0 20px 48px rgba(0,92,155,.16),inset 0 1px 0 rgba(255,255,255,.95)}
            body.app-shell nav.mainnav::-webkit-scrollbar{display:none}
            body.app-shell .nav-scroll{flex-direction:column;overflow:visible;gap:4px;padding:0}
            body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{width:100%;padding:8px 10px;border-radius:20px;font-size:14px;gap:12px}
            body.app-shell nav.mainnav a svg,body.app-shell nav.mainnav .nav-toggle svg{width:40px;height:40px;padding:10px;border-radius:50%;flex:0 0 auto;background:rgba(255,255,255,.85);border:1px solid #fff;box-shadow:inset 0 1px 0 #fff,0 4px 12px rgba(0,92,155,.10)}
            body.app-shell nav.mainnav a:hover,body.app-shell nav.mainnav .nav-toggle:hover{background:rgba(255,255,255,.62);color:var(--navy)}
            body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active{background:#fff;color:var(--navy);font-weight:700;box-shadow:0 12px 28px rgba(0,92,155,.18),inset 0 1px 0 #fff}
            body.app-shell nav.mainnav a.active svg,body.app-shell nav.mainnav .nav-toggle.active svg{background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent}
            body.app-shell .nav-sub{flex-direction:column;overflow:visible;border-top:0;margin:2px 0 8px 52px;padding:0;gap:2px}
            body.app-shell .nav-sub a{width:auto;padding:8px 14px;font-size:13px;background:transparent;border:0}
            body.app-shell .nav-sub a.active{background:#fff}
        }
        @media (max-width:1099px){
            body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{color:#2C5269}
            body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active{color:var(--navy)}
        }
        html[data-theme="dark"] .stat .value,html[data-theme="dark"] .card strong{color:#fff}
        html[data-theme="dark"] .muted{color:#C9DEEA}
        .bell,.theme-toggle{flex:0 0 auto}
        @media (min-width:1100px){
            body.app-shell .logout{padding:10px 13px;font-size:12.5px}
        }
        html[data-theme="dark"] body.app-shell nav.mainnav a, html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle{color:#D7E9F3}
        html{color-scheme:light}
        .header-search{display:inline-grid;place-items:center;width:44px;height:44px;border-radius:999px;flex:0 0 auto;color:var(--navy);text-decoration:none;background:rgba(255,255,255,.78);border:1px solid rgba(255,255,255,.95);box-shadow:0 6px 16px rgba(0,92,155,.10),inset 0 1px 0 #fff;transition:background .25s var(--ease),transform .25s var(--ease)}
        .header-search:hover{background:#fff;transform:translateY(-1px)}
        .header-search.active{background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent}
        .header-search svg{width:20px;height:20px}
        .nav-label-short{display:none}
        .dock-more-links{display:none}
        @media (max-width:1099px){
            .header-search{width:40px;height:40px}
            body.app-shell nav.mainnav{bottom:10px;padding-bottom:calc(8px + env(safe-area-inset-bottom))}
            body.app-shell nav.mainnav a.dock-primary, body.app-shell nav.mainnav .nav-toggle.dock-primary{flex:1 1 0;flex-direction:column}
            body.app-shell nav.mainnav .dock-secondary{display:none!important}
            body.app-shell nav.mainnav a.dock-primary svg, body.app-shell nav.mainnav .nav-toggle.dock-primary svg{width:40px;height:40px;padding:10px}
            .nav-label-full{display:none}
            .nav-label-short{display:block}
            .nav-label{max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.2}
            body.app-shell nav.mainnav .chev{display:none}
            body.app-shell .nav-sub{bottom:calc(92px + env(safe-area-inset-bottom));max-height:62dvh}
            .dock-more-links{display:contents}
            body.app-shell main{padding-bottom:calc(118px + env(safe-area-inset-bottom))}
        }
        html[data-theme="dark"] body::before{background:radial-gradient(circle,rgba(246,168,200,.50),rgba(246,168,200,0) 68%)}
        html[data-theme="dark"] body::after{background:radial-gradient(circle,rgba(0,190,255,.45),rgba(0,190,255,0) 68%)}
        html[data-theme="dark"] .glass-surface,html[data-theme="dark"] nav.mainnav{box-shadow:0 20px 48px rgba(10,44,70,.30),inset 0 1px 0 rgba(255,255,255,.35)}
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat{background:linear-gradient(155deg,rgba(255,255,255,.26),rgba(255,255,255,.14));border-color:rgba(255,255,255,.38)}
        html[data-theme="dark"] .card:hover,html[data-theme="dark"] .stat:hover{border-color:rgba(255,255,255,.6)}
        html[data-theme="dark"] header .brand-text{color:#fff}
        html[data-theme="dark"] nav.mainnav a,html[data-theme="dark"] nav.mainnav .nav-toggle{color:#EFF7FC}
        html[data-theme="dark"] nav.mainnav a svg,html[data-theme="dark"] nav.mainnav .nav-toggle svg{background:rgba(255,255,255,.22);border-color:rgba(255,255,255,.40)}
        html[data-theme="dark"] nav.mainnav a:hover,html[data-theme="dark"] nav.mainnav .nav-toggle:hover{background:rgba(255,255,255,.20);color:#fff}
        html[data-theme="dark"] .bell,html[data-theme="dark"] .logout, html[data-theme="dark"] .theme-toggle,html[data-theme="dark"] .header-search{background:rgba(255,255,255,.22);color:#fff;border-color:rgba(255,255,255,.40)}
        html[data-theme="dark"] .bell:hover,html[data-theme="dark"] .logout:hover, html[data-theme="dark"] .theme-toggle:hover,html[data-theme="dark"] .header-search:hover{background:rgba(255,255,255,.34)}
        html[data-theme="dark"] .btn.ghost{background:rgba(255,255,255,.20);color:#fff;border-color:rgba(255,255,255,.42)}
        html[data-theme="dark"] .btn.ghost:hover{background:rgba(255,255,255,.32)}
        html[data-theme="dark"] input,html[data-theme="dark"] select,html[data-theme="dark"] textarea{background:rgba(18,52,78,.55);border-color:rgba(255,255,255,.36);color:#fff}
        html[data-theme="dark"] label{color:#EFF7FC}
        html[data-theme="dark"] .nav-sub a{background:rgba(255,255,255,.20);color:#fff}
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell .nav-sub{background:linear-gradient(155deg,rgba(96,140,172,.94),rgba(64,108,142,.94));border-color:rgba(255,255,255,.42)}
        }
        @media (min-width:1100px){
            html[data-theme="dark"] body.app-shell nav.mainnav{background:linear-gradient(155deg,rgba(255,255,255,.28),rgba(255,255,255,.15));border-color:rgba(255,255,255,.42)}
            html[data-theme="dark"] body.app-shell nav.mainnav a.active, html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.active{background:rgba(255,255,255,.94);color:#0A2E47}
        }
        @media (max-width:560px){
            header .bell{display:none}
            header .brand-text{font-size:16px}
            header .brand-text small{letter-spacing:.07em}
        }
        .menu-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(300px,100%),1fr));gap:14px;margin:14px 0}
        .menu-card{gap:14px;padding:18px 20px;border-radius:26px;text-decoration:none;color:var(--ink);background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.70));border:1px solid rgba(255,255,255,.95);box-shadow:0 14px 34px rgba(0,92,155,.11),inset 0 1px 0 #fff;transition:transform .25s var(--ease),box-shadow .25s var(--ease)}
        .menu-card:hover{transform:translateY(-3px);color:var(--ink);box-shadow:0 20px 42px rgba(0,92,155,.17),inset 0 1px 0 #fff}
        .menu-icon{flex:0 0 auto;width:52px;height:52px;border-radius:50%;display:grid;place-items:center;color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);box-shadow:0 10px 22px rgba(0,140,220,.34),inset 0 1px 0 rgba(255,255,255,.55)}
        .menu-icon svg{width:25px;height:25px}
        .menu-text{flex:1 1 auto;min-width:0}
        .menu-text strong{display:block;font-size:15.5px;font-weight:700;color:var(--navy);letter-spacing:-.01em}
        .menu-text small{display:block;font-size:12.5px;color:var(--muted);margin-top:2px;line-height:1.4}
        .menu-arrow{flex:0 0 auto;font-size:24px;font-weight:600;color:var(--azure-deep);line-height:1}
        .dash-stats{grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr))}
        html[data-theme="dark"] .menu-card{background:linear-gradient(155deg,rgba(58,98,128,.80),rgba(40,74,100,.66));border-color:rgba(190,228,250,.36);color:#EFF7FC}
        html[data-theme="dark"] .menu-card:hover{color:#fff}
        html[data-theme="dark"] .menu-text strong{color:#fff}
        html[data-theme="dark"] .menu-text small{color:#C9DEEA}
        html[data-theme="dark"] .menu-arrow{color:#BDE9FF}
        @media (max-width:1099px){
            body.app-shell .nav-sub{flex-wrap:wrap;overflow-y:auto;gap:8px;padding:16px}
            body.app-shell .nav-sub a{flex:1 1 calc(50% - 4px);justify-content:center;text-align:center;padding:12px 10px;font-size:13px;font-weight:600;border-radius:999px;background:rgba(255,255,255,.92);border:1px solid rgba(0,105,170,.14);color:var(--navy)}
            body.app-shell .nav-sub a.active{background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent}
            .dash-stats{grid-template-columns:repeat(2,1fr);gap:10px}
            .dash-stats .stat{padding:16px 14px;border-radius:22px}
            .dash-stats .stat .label{font-size:9.5px;letter-spacing:.08em}
            .dash-stats .stat .value{font-size:19px;overflow-wrap:anywhere}
            .menu-card{padding:16px}
            .menu-icon{width:48px;height:48px}
            html[data-theme="dark"] body.app-shell .nav-sub a{background:rgba(255,255,255,.20);border-color:rgba(255,255,255,.36);color:#fff}
            html[data-theme="dark"] body.app-shell .nav-sub a.active{background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff}
        }
        .page-head-text{min-width:0}
        .page-head .eyebrow{margin-left:2px}
        @media (min-width:1100px){
            body.app-shell main{padding:44px 48px 84px}
            body.app-shell .nav-sub a{white-space:normal;line-height:1.4}
        }
        @media (max-width:1099px){
            body.app-shell .nav-sub{left:18px;right:18px}
            .page-head{margin-bottom:18px}
        }
        @media (max-width:400px){
            body.app-shell header{width:calc(100% - 32px)}
            body.app-shell main{padding-left:16px;padding-right:16px}
            body.app-shell nav.mainnav{left:16px;right:16px}
            body.app-shell .nav-sub{left:16px;right:16px}
        }
        .nav-icon{flex:0 0 auto;width:42px;height:42px;border-radius:50%;display:inline-grid;place-items:center;color:var(--azure-deep);background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.55));border:1px solid rgba(255,255,255,.95);box-shadow:0 8px 20px rgba(0,92,155,.13),inset 0 1px 0 #fff}
        .nav-icon svg{width:20px;height:20px}
        nav.mainnav a.active .nav-icon,nav.mainnav .nav-toggle.active .nav-icon{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);border-color:transparent;box-shadow:0 10px 22px rgba(0,140,220,.36),inset 0 1px 0 rgba(255,255,255,.55)}
        .nav-backdrop{position:fixed;inset:0;z-index:58;display:none;background:rgba(6,42,72,.30);backdrop-filter:blur(6px) saturate(1.2);-webkit-backdrop-filter:blur(6px) saturate(1.2)}
        .nav-backdrop.show{display:block}
        body.app-shell .nav-sub#nav-lainnya{padding:16px}
        .more-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;width:100%}
        body.app-shell .nav-sub .more-grid a.more-item{flex:none;justify-content:flex-start}
        .more-item{display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px 8px 13px;border-radius:22px;text-align:center;text-decoration:none;color:var(--navy);font-size:12.5px;font-weight:650;line-height:1.3;background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.68));border:1px solid rgba(255,255,255,.95);box-shadow:0 10px 26px rgba(0,92,155,.10),inset 0 1px 0 #fff}
        .more-item:hover{color:var(--navy);transform:translateY(-2px)}
        .more-item.active{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);border-color:transparent}
        .more-item.active .nav-icon{color:#fff;background:rgba(255,255,255,.22);border-color:rgba(255,255,255,.4);box-shadow:none}
        .more-hint{grid-column:1/-1;text-align:center;color:var(--muted);font-size:12.5px;line-height:1.5;padding:4px 8px 2px}
        .more-hint a{color:var(--azure-deep);font-weight:700;text-decoration:none}
        .menu-editor-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(230px,100%),1fr));gap:10px;margin:14px 0}
        .menu-editor-item{display:flex;align-items:center;gap:12px;padding:13px 15px;cursor:pointer;border-radius:22px;background:linear-gradient(155deg,rgba(255,255,255,.85),rgba(255,255,255,.60));border:1.5px solid rgba(0,105,170,.14);transition:border-color .2s var(--ease),box-shadow .2s var(--ease)}
        .menu-editor-item input{position:absolute;opacity:0;pointer-events:none}
        .menu-editor-item.checked{border-color:var(--azure);box-shadow:0 12px 28px rgba(0,140,220,.18),inset 0 1px 0 #fff}
        .menu-editor-item.checked .nav-icon{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);border-color:transparent}
        .menu-editor-item:has(input:disabled){opacity:.45;cursor:not-allowed}
        .menu-editor-text{flex:1 1 auto;min-width:0}
        .menu-editor-text strong{display:block;font-size:14.5px;font-weight:700;color:var(--navy)}
        .menu-editor-text small{display:block;font-size:12px;color:var(--muted);margin-top:1px}
        .menu-editor-check{flex:0 0 auto;width:26px;height:26px;border-radius:50%;display:grid;place-items:center;font-size:14px;font-weight:800;color:transparent;background:rgba(0,105,170,.10)}
        .menu-editor-item.checked .menu-editor-check{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6)}
        html[data-theme="dark"] .nav-icon{color:#BDE9FF;background:linear-gradient(155deg,rgba(255,255,255,.22),rgba(255,255,255,.10));border-color:rgba(190,228,250,.36);box-shadow:none}
        html[data-theme="dark"] .more-item{color:#EFF7FC;background:linear-gradient(155deg,rgba(58,98,128,.85),rgba(40,74,100,.72));border-color:rgba(190,228,250,.32);box-shadow:none}
        html[data-theme="dark"] .more-item:hover{color:#fff}
        html[data-theme="dark"] .more-hint{color:#C9DEEA}
        html[data-theme="dark"] .more-hint a{color:#BDE9FF}
        html[data-theme="dark"] .menu-editor-item{background:linear-gradient(155deg,rgba(58,98,128,.80),rgba(40,74,100,.66));border-color:rgba(190,228,250,.30)}
        html[data-theme="dark"] .menu-editor-text strong{color:#fff}
        html[data-theme="dark"] .menu-editor-text small{color:#C9DEEA}
        @media (min-width:1100px){
            body.app-shell nav.mainnav .nav-scroll a, body.app-shell nav.mainnav .nav-scroll .nav-toggle{gap:12px}
            .more-grid{grid-template-columns:repeat(2,1fr)}
            body.app-shell .nav-sub#nav-lainnya{padding:10px 4px 4px;margin:0}
            .nav-backdrop{display:none!important}
        }
        @media (max-width:1099px){
            body.app-shell .nav-sub#nav-lainnya{border-radius:28px}
        }
        .live-search{position:fixed;inset:0;z-index:90;display:none}
        .live-search.open{display:block}
        .live-search-backdrop{position:absolute;inset:0;background:rgba(6,42,72,.34);backdrop-filter:blur(7px) saturate(1.25);-webkit-backdrop-filter:blur(7px) saturate(1.25);animation:liveSearchFade .22s var(--ease)}
        .live-search-panel{position:relative;max-width:640px;margin:18px auto 0;width:calc(100% - 36px);animation:liveSearchDrop .28s var(--ease)}
        @keyframes liveSearchFade{
            from{opacity:0}
            to{opacity:1}
        }
        @keyframes liveSearchDrop{
            from{opacity:0;transform:translateY(-14px) scale(.985)}
            to{opacity:1;transform:none}
        }
        .live-search-bar{gap:10px;padding:8px 8px 8px 18px;border-radius:999px;background:rgba(255,255,255,.94);border:1px solid rgba(255,255,255,.95);box-shadow:0 22px 52px rgba(0,72,128,.28),inset 0 1px 0 #fff}
        .live-search-bar>svg{flex:0 0 auto;width:20px;height:20px;color:var(--azure-deep)}
        .live-search-bar input{flex:1 1 auto;min-width:0;border:0!important;outline:0!important;background:transparent!important;box-shadow:none!important;font:inherit;font-size:16px;font-weight:600;color:var(--navy);padding:9px 0}
        .live-search-bar input::placeholder{font-weight:500}
        .live-search-bar input::-webkit-search-cancel-button{-webkit-appearance:none}
        .live-search-clear{flex:0 0 auto;width:34px;height:34px;border:0;border-radius:50%;display:none;place-items:center;cursor:pointer;font-size:17px;line-height:1;background:rgba(0,105,170,.10);color:var(--navy)}
        .live-search-clear.show{display:grid}
        .live-search-cancel{flex:0 0 auto;border:0;cursor:pointer;font:inherit;font-size:14.5px;font-weight:700;color:#fff;padding:11px 18px;border-radius:999px;background:linear-gradient(145deg,#2EBDFF,#0086D6);box-shadow:0 10px 22px rgba(0,140,220,.34),inset 0 1px 0 rgba(255,255,255,.55)}
        .live-search-results{margin-top:12px;border-radius:28px;overflow:hidden auto;max-height:calc(100dvh - 128px);background:rgba(255,255,255,.94);border:1px solid rgba(255,255,255,.95);box-shadow:0 26px 60px rgba(0,72,128,.26),inset 0 1px 0 #fff;backdrop-filter:blur(18px) saturate(1.3);-webkit-backdrop-filter:blur(18px) saturate(1.3)}
        .live-search-results:empty{display:none}
        .live-search-hint{padding:20px 22px;color:var(--muted);font-size:14px;line-height:1.55}
        .live-search-group{padding:14px 10px 6px}
        .live-search-group+.live-search-group{border-top:1px solid rgba(0,105,170,.09)}
        .live-search-group-label{padding:0 12px 8px;font-size:11px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--azure-deep)}
        .live-search-item{display:flex;align-items:center;gap:13px;padding:10px 12px;border-radius:18px;text-decoration:none;color:var(--ink)}
        .live-search-item:hover,.live-search-item.selected{background:rgba(0,170,255,.10);color:var(--ink)}
        .live-search-avatar{flex:0 0 auto;width:44px;height:44px;border-radius:50%;display:grid;place-items:center;color:#fff;font-size:16px;font-weight:800;background:linear-gradient(145deg,#2EBDFF,#0086D6);box-shadow:0 8px 18px rgba(0,140,220,.30),inset 0 1px 0 rgba(255,255,255,.55)}
        .live-search-text{flex:1 1 auto;min-width:0}
        .live-search-text strong{display:block;font-size:15px;font-weight:700;color:var(--navy);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .live-search-text small{display:block;font-size:12.5px;color:var(--muted);margin-top:1px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .live-search-arrow{flex:0 0 auto;font-size:20px;font-weight:600;color:var(--azure-deep)}
        html[data-theme="dark"] .live-search-backdrop{background:rgba(10,34,54,.48)}
        html[data-theme="dark"] .live-search-bar, html[data-theme="dark"] .live-search-results{background:linear-gradient(155deg,rgba(58,98,128,.94),rgba(40,74,100,.92));border-color:rgba(190,228,250,.36)}
        html[data-theme="dark"] .live-search-bar input{color:#fff}
        html[data-theme="dark"] .live-search-bar>svg{color:#BDE9FF}
        html[data-theme="dark"] .live-search-clear{background:rgba(255,255,255,.18);color:#fff}
        html[data-theme="dark"] .live-search-hint{color:#C9DEEA}
        html[data-theme="dark"] .live-search-group+.live-search-group{border-top-color:rgba(190,228,250,.18)}
        html[data-theme="dark"] .live-search-group-label{color:#BDE9FF}
        html[data-theme="dark"] .live-search-item{color:#EFF7FC}
        html[data-theme="dark"] .live-search-item:hover, html[data-theme="dark"] .live-search-item.selected{background:rgba(255,255,255,.14);color:#fff}
        html[data-theme="dark"] .live-search-text strong{color:#fff}
        html[data-theme="dark"] .live-search-text small{color:#C9DEEA}
        html[data-theme="dark"] .live-search-arrow{color:#BDE9FF}
        @media (max-width:1099px){
            .live-search-panel{margin-top:12px;width:calc(100% - 24px)}
            .live-search-results{max-height:calc(100dvh - 112px);border-radius:24px}
            .live-search-cancel{padding:11px 15px}
        }
        @media print{
            .live-search{display:none!important}
        }
        @keyframes premiumIn{
            from{opacity:0;transform:translateY(14px)}
            to{opacity:1;transform:translateY(0)}
        }
        @keyframes shimmer{
            from{background-position:200% 0}
            to{background-position:-200% 0}
        }
        @keyframes seatFill{
            from{width:0}
            to{width:var(--seat-pct,0%)}
        }
        @keyframes elenaFloat{
            0%,100%{transform:translateY(0)}
            50%{transform:translateY(-5px)}
        }
        main .page-head,main .grid,main .menu-grid,main .card,main h2{animation:premiumIn .55s var(--ease) both}
        main .menu-grid{animation-delay:.06s}
        main .card{animation-delay:.1s}
        .card,.stat,.menu-card{backdrop-filter:blur(16px) saturate(165%);-webkit-backdrop-filter:blur(16px) saturate(165%);transition:transform .28s var(--ease),box-shadow .28s var(--ease),border-color .28s var(--ease)}
        @media (hover:hover){
            .card:hover,.stat:hover,.menu-card:hover{transform:translateY(-4px);box-shadow:0 24px 48px rgba(0,92,155,.18),inset 0 1px 0 #fff;border-color:rgba(255,255,255,.95)}
            .menu-card:hover .menu-icon{transform:scale(1.06)}
            .btn:hover{transform:translateY(-2px)}
        }
        .menu-icon{transition:transform .28s var(--ease)}
        .btn{transition:transform .22s var(--ease),box-shadow .22s var(--ease),background .22s var(--ease)}
        .btn:active,.menu-card:active{transform:translateY(0) scale(.985)}
        .seat-progress{margin-top:14px}
        .seat-progress-head{display:flex;justify-content:space-between;gap:12px;font-size:12.5px;color:var(--muted);margin-bottom:7px}
        .seat-progress-head b{color:var(--navy);font-variant-numeric:tabular-nums}
        html[data-theme="dark"] .seat-progress-head b{color:#fff}
        .seat-track{height:10px;border-radius:999px;overflow:hidden;background:rgba(0,105,170,.14);box-shadow:inset 0 1px 3px rgba(0,70,120,.18)}
        html[data-theme="dark"] .seat-track{background:rgba(255,255,255,.18)}
        .seat-fill{height:100%;width:var(--seat-pct,0%);border-radius:999px;box-shadow:0 2px 10px rgba(0,170,255,.45);animation:seatFill .9s var(--ease) both}
        .seat-fill.nearly-full{background:linear-gradient(90deg,#FFBC11,#FF8A5B)}
        .elena-avatar,.elena-float{animation:elenaFloat 4.5s ease-in-out infinite}
        body.app-shell .logout{max-width:100%;box-sizing:border-box;overflow:hidden}
        body.app-shell .logout svg{flex:0 0 auto}
        body.app-shell .logout .logout-name{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        @media (prefers-reduced-motion:reduce){
            *,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important;scroll-behavior:auto!important}
            .card:hover,.stat:hover,.menu-card:hover,.btn:hover{transform:none}
        }
        @media print{
            .seat-fill{animation:none}
        }
        .sr-only{position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0}
        .btn.yellow:hover{background:linear-gradient(145deg,#FFE29A,#FFBC11 48%,#F5A400)}
        .btn.wa:hover{background:linear-gradient(145deg,#5CF2BC,#25D366 55%,#12B76A)}
        .btn.ghost:hover{background:#EAF7FF}
        .btn.danger:hover{background:#FFE3EA}
        a{color:#00629E}
        summary{color:#00629E}
        .eyebrow{color:#A61E5E}
        .eyebrow::before{background:linear-gradient(90deg,#A61E5E,transparent)}
        input::placeholder,textarea::placeholder{color:#47687C;opacity:1}
        .live-search-bar input::placeholder{color:#47687C;opacity:1}
        html[data-theme="dark"] .eyebrow{color:#FFC2D9}
        html[data-theme="dark"] .eyebrow::before{background:linear-gradient(90deg,#FFC2D9,transparent)}
        html[data-theme="dark"] input::placeholder, html[data-theme="dark"] textarea::placeholder{color:#E3F1F9;opacity:1}
        html[data-theme="dark"] .live-search-bar input::placeholder{color:#D7EAF5;opacity:1}
        html[data-theme="dark"] a{color:#BDE9FF}
        .sidebar-extra,.sidebar-section{display:none!important}
        @media (min-width:1100px){
            body.app-shell header{height:176px;padding:18px;gap:12px;overflow:hidden}
            body.app-shell header .brand{flex-direction:column;align-items:flex-start;gap:8px;min-width:0}
            body.app-shell header .brand-logo{height:28px;max-width:150px}
            body.app-shell header .brand-text{font-size:19px;white-space:nowrap}
            body.app-shell .header-actions{order:initial;margin-top:auto;flex-wrap:nowrap;justify-content:flex-start;gap:8px;width:100%}
            body.app-shell .header-search,body.app-shell .theme-toggle, body.app-shell .bell{width:40px;height:40px}
            body.app-shell .header-actions form{flex:1 1 auto;min-width:0;margin:0}
            body.app-shell header .logout{display:flex;width:100%;min-width:0;justify-content:center;padding:10px 8px;font-size:12.5px}
            body.app-shell .logout .logout-name{display:none}
            body.app-shell nav.mainnav{top:206px;bottom:18px;overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;scrollbar-width:thin}
            body.app-shell .sidebar-extra{display:inline-flex!important}
            body.app-shell .sidebar-section{display:block!important;margin:14px 12px 4px;font-size:10.5px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:var(--muted)}
            html[data-theme="dark"] body.app-shell .sidebar-section{color:#C9DEEA}
            body.app-shell .nav-toggle-lainnya{display:none!important}
            body.app-shell .nav-sub{display:none!important}
        }
        @media (max-width:1099px){
            body.app-shell .nav-sub#nav-lainnya{max-height:min(64dvh,calc(100dvh - 148px));overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;scrollbar-width:thin;display:none}
            body.app-shell .nav-sub#nav-lainnya.open{display:block}
            body.app-shell .nav-sub#nav-lainnya{background:linear-gradient(155deg,rgba(255,255,255,.97),rgba(240,249,255,.95))}
            .more-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
            .more-item{font-size:12px;padding:14px 6px 11px;min-width:0;overflow-wrap:anywhere}
            .more-item>span{min-width:0}
        }
        @media (max-width:340px){
            .more-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
        }
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell .nav-sub#nav-lainnya{background:linear-gradient(155deg,rgba(58,98,128,.97),rgba(40,74,100,.96))}
        }
        @media (max-width:700px){
            body.app-shell header,body:not(.app-shell) header{gap:8px;padding:11px 12px}
            header .brand{gap:8px;min-width:0}
            header .brand-logo{height:20px;max-width:64px}
            header .brand-text{font-size:15px}
            header .brand-text small{font-size:9.5px;letter-spacing:.06em}
            header .bell{display:none}
            .header-actions{gap:7px}
            .header-search,.theme-toggle{width:40px;height:40px}
            .logout{padding:10px 12px}
            .trip-dashboard .grid{grid-template-columns:repeat(3,1fr);gap:8px}
            .trip-dashboard .stat{padding:14px 12px;border-radius:22px}
            .trip-dashboard .stat .label{font-size:9.5px;letter-spacing:.08em}
            .trip-dashboard .stat .value{font-size:16.5px}
        }
        @media (max-width:640px){
            .logout .logout-label,.logout .logout-name{display:none}
            .logout{width:44px;height:44px;padding:0;justify-content:center}
        }
        @media (max-width:400px){
            header .brand-logo{max-width:52px}
            header .brand-text{font-size:14.5px}
        }
        body{background:radial-gradient(860px 480px at 92% -12%,rgba(0,170,255,.16),transparent 62%),
            radial-gradient(680px 440px at -8% 30%,rgba(246,168,200,.14),transparent 62%),
            linear-gradient(160deg,#DDF2FF 0%,#EDF8FF 38%,#F9FDFF 66%,#FFF5F9 100%);background-attachment:fixed}
        .glass-surface,header.glass-surface{background:linear-gradient(155deg,rgba(255,255,255,.94),rgba(255,255,255,.78));border-color:rgba(255,255,255,.95);box-shadow:0 18px 44px rgba(0,105,170,.13),inset 0 1px 0 #fff}
        .card,.stat,.menu-card{background:linear-gradient(155deg,rgba(255,255,255,.94),rgba(255,255,255,.76));border-color:rgba(255,255,255,.95);box-shadow:0 16px 40px rgba(0,105,170,.11),inset 0 1px 0 #fff}
        .grid{gap:16px}
        .btn{background:linear-gradient(145deg,#0077CC,#006BA8);box-shadow:0 10px 24px rgba(0,119,204,.30),inset 0 1px 0 rgba(255,255,255,.55)}
        .btn:hover{background:linear-gradient(145deg,#006BA8,#005E94)}
        .menu-icon,.live-search-cancel,.live-search-avatar,.header-search.active, nav.mainnav a.active .nav-icon,nav.mainnav .nav-toggle.active .nav-icon, .more-item.active,.menu-editor-item.checked .nav-icon, .menu-editor-item.checked .menu-editor-check{background:linear-gradient(145deg,#2EBDFF,#0077CC)}
        .menu-card .menu-arrow{transition:transform .25s var(--ease)}
        @media (hover:hover){
            .menu-card:hover .menu-arrow{transform:translateX(4px)}
        }
        input,select,textarea{border-color:rgba(0,105,170,.20)}
        input:focus,select:focus,textarea:focus{border-color:#33BEFF;box-shadow:0 0 0 4px rgba(51,190,255,.22)}
        .seat-fill{background:linear-gradient(90deg,#33BEFF,#00AAFF 55%,var(--pink))}
        @media (max-width:1099px){
            body.app-shell nav.mainnav{background:linear-gradient(155deg,rgba(255,255,255,.94),rgba(240,249,255,.86));border-color:rgba(255,255,255,.95);box-shadow:0 20px 48px rgba(0,105,170,.20),inset 0 1px 0 #fff}
        }
        html[data-theme="dark"] body{background:radial-gradient(860px 480px at 92% -12%,rgba(51,190,255,.28),transparent 62%),
            radial-gradient(680px 440px at -8% 30%,rgba(246,168,200,.20),transparent 62%),
            linear-gradient(160deg,#6FA3C4 0%,#5587AC 42%,#42749B 74%,#4E6E96 100%);background-attachment:fixed}
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat, html[data-theme="dark"] .menu-card,html[data-theme="dark"] .more-item{background:linear-gradient(155deg,rgba(255,255,255,.30),rgba(255,255,255,.17));border-color:rgba(255,255,255,.44)}
        html[data-theme="dark"] .glass-surface,html[data-theme="dark"] nav.mainnav{background:linear-gradient(155deg,rgba(255,255,255,.32),rgba(255,255,255,.18));border-color:rgba(255,255,255,.46)}
        .theme-toggle svg{transition:transform .55s var(--ease),opacity .3s var(--ease)}
        .theme-toggle:active svg{transform:rotate(140deg) scale(.82)}
        html.theme-animating body,html.theme-animating .card,html.theme-animating .stat, html.theme-animating .menu-card,html.theme-animating .glass-surface, html.theme-animating header,html.theme-animating nav.mainnav, html.theme-animating .more-item,html.theme-animating .btn, html.theme-animating input,html.theme-animating select,html.theme-animating textarea, html.theme-animating .badge,html.theme-animating .nav-sub, html.theme-animating .live-search-panel,html.theme-animating dialog{transition:background-color .55s var(--ease),background .55s var(--ease),
                color .45s var(--ease),border-color .55s var(--ease),
                box-shadow .55s var(--ease),fill .45s var(--ease),stroke .45s var(--ease)}
        html.theme-animating h1,html.theme-animating h2,html.theme-animating h3, html.theme-animating p,html.theme-animating span,html.theme-animating strong, html.theme-animating small,html.theme-animating a,html.theme-animating label, html.theme-animating td,html.theme-animating th,html.theme-animating .muted{transition:color .45s var(--ease)}
        ::view-transition-old(root),::view-transition-new(root){animation:none;mix-blend-mode:normal}
        ::view-transition-old(root){z-index:1}
        ::view-transition-new(root){z-index:2}
        @media (prefers-reduced-motion:reduce){
            .theme-toggle svg{transition:none}
            .theme-toggle:active svg{transform:none}
            ::view-transition-old(root),::view-transition-new(root){animation:none!important}
        }
        @media (max-width:1099px){
            body.app-shell header{top:calc(10px + env(safe-area-inset-top));margin:calc(10px + env(safe-area-inset-top)) auto 0;width:calc(100% - 24px);padding:10px 12px;border-radius:24px;gap:10px}
            body.app-shell header .brand{gap:8px;flex:1 1 auto;min-width:0}
            body.app-shell header .brand-text{font-size:15.5px;line-height:1.15}
            body.app-shell header .brand-text small{font-size:8.5px;letter-spacing:.13em;margin-top:2px}
            body.app-shell .header-actions{gap:6px;flex:0 0 auto}
            body.app-shell .header-search,body.app-shell .theme-toggle, body.app-shell .bell,body.app-shell .logout{width:40px;height:40px;min-height:40px;padding:0;flex:0 0 auto;display:inline-grid;place-items:center;border-radius:50%;background:#fff;color:#0A2E47;border:1px solid rgba(0,105,170,.14);box-shadow:0 4px 14px rgba(0,92,155,.12),inset 0 1px 0 #fff}
            body.app-shell .header-search svg,body.app-shell .theme-toggle svg, body.app-shell .bell svg,body.app-shell .logout svg{width:19px;height:19px}
            body.app-shell .header-search.active{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent}
            body.app-shell nav.mainnav{width:auto;max-width:none;box-sizing:border-box;left:12px;right:12px;bottom:calc(10px + env(safe-area-inset-bottom));padding:8px 6px;border-radius:26px}
            body.app-shell .nav-scroll{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:2px;overflow:visible;padding:0}
            body.app-shell nav.mainnav a.dock-primary, body.app-shell nav.mainnav .nav-toggle.dock-primary{min-width:0;width:100%;padding:4px 0 2px;gap:3px;border-radius:18px;font-size:10.5px;font-weight:600;color:#33566B;background:transparent}
            body.app-shell nav.mainnav .nav-icon{width:40px;height:40px;color:#00629E;background:#fff;border:1px solid rgba(0,105,170,.12);box-shadow:0 4px 12px rgba(0,92,155,.12),inset 0 1px 0 #fff}
            body.app-shell nav.mainnav .nav-icon svg{width:20px;height:20px;stroke-width:1.9}
            body.app-shell nav.mainnav a.dock-primary.active, body.app-shell nav.mainnav .nav-toggle.dock-primary.active{color:#00629E;font-weight:800}
            body.app-shell nav.mainnav a.dock-primary.active .nav-icon, body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent;box-shadow:0 8px 18px rgba(0,140,220,.38),inset 0 1px 0 rgba(255,255,255,.55)}
            body.app-shell .nav-label{max-width:100%;text-align:center}
            body.app-shell .nav-sub#nav-lainnya{left:12px;right:12px;bottom:calc(96px + env(safe-area-inset-bottom))}
            body.app-shell main{padding:22px 16px calc(112px + env(safe-area-inset-bottom))}
            html[data-theme="dark"] body.app-shell header, html[data-theme="dark"] body.app-shell nav.mainnav{background:linear-gradient(155deg,rgba(30,68,98,.94),rgba(20,52,78,.92));border-color:rgba(190,228,250,.36);box-shadow:0 18px 44px rgba(6,32,52,.42),inset 0 1px 0 rgba(255,255,255,.16)}
            html[data-theme="dark"] body.app-shell header .brand-text{color:#fff}
            html[data-theme="dark"] body.app-shell header .brand-text small{color:#C9DEEA}
            html[data-theme="dark"] body.app-shell .header-search, html[data-theme="dark"] body.app-shell .theme-toggle, html[data-theme="dark"] body.app-shell .bell, html[data-theme="dark"] body.app-shell .logout{background:rgba(255,255,255,.16);color:#fff;border-color:rgba(190,228,250,.40);box-shadow:none}
            html[data-theme="dark"] body.app-shell .header-search.active{background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent}
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary, html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary{color:#D7EAF5}
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-icon{color:#BDE9FF;background:rgba(255,255,255,.16);border-color:rgba(190,228,250,.36);box-shadow:none}
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary.active, html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary.active{color:#fff}
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary.active .nav-icon, html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent}
        }
        @media (max-width:360px){
            body.app-shell header .brand-text{font-size:14px}
            body.app-shell header .brand-text small{display:none}
            body.app-shell nav.mainnav .nav-icon{width:36px;height:36px}
            body.app-shell nav.mainnav a.dock-primary, body.app-shell nav.mainnav .nav-toggle.dock-primary{font-size:10px}
        }
        /* ============================================================
           AUDIT v13 + MIGRASI TAILWIND BERTAHAP (tahap 1).
           Pola migrasi: satu halaman/komponen per tahap; utility
           Tailwind statis (public/css/tailwind-utilities.css, tanpa
           preflight/CDN) hanya untuk primitif layout yang persis
           sama (flex/items-center/min-w-0/shrink-0/grid); warna,
           state, responsif & tema tetap CSS komponen di blok ini
           sampai halaman itu dimigrasi penuh. CSS v1-v12 di atas
           sudah dideduplikasi cascade-aman (deklarasi yang tidak
           pernah menang + selektor mati dibuang, hasil akhir sama);
           aturan final komponen yang disentuh hidup di blok ini,
           bukan ditumpuk versi baru lagi.
           Kontras: teks putih hanya di atas gradien mulai #0077CC
           (4,66:1) atau slate pekat pola dock v12 (>=7:1).
           ============================================================ */
        .skip-link{position:fixed;left:16px;top:-80px;z-index:200;display:inline-flex;align-items:center;
            min-height:44px;padding:10px 18px;border-radius:999px;background:#06283F;color:#fff;
            font-weight:700;text-decoration:none;box-shadow:0 12px 28px rgba(6,40,63,.35);
            transition:top .2s var(--ease)}
        .skip-link:focus-visible{top:calc(12px + env(safe-area-inset-top));color:#fff}
        main:focus{outline:none}
        /* Fokus keyboard: garis solid, bukan halo transparan. */
        a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,
        textarea:focus-visible,summary:focus-visible,[tabindex]:focus-visible{
            outline:3px solid #005E94;outline-offset:2px}
        input:focus,select:focus,textarea:focus{outline:3px solid #0077CC;outline-offset:1px;
            border-color:#0077CC}
        html[data-theme="dark"] a:focus-visible,html[data-theme="dark"] button:focus-visible,
        html[data-theme="dark"] input:focus-visible,html[data-theme="dark"] select:focus-visible,
        html[data-theme="dark"] textarea:focus-visible,html[data-theme="dark"] summary:focus-visible,
        html[data-theme="dark"] [tabindex]:focus-visible{outline:3px solid #FFBC11;outline-offset:2px}
        html[data-theme="dark"] input:focus,html[data-theme="dark"] select:focus,
        html[data-theme="dark"] textarea:focus{outline:3px solid #FFBC11;outline-offset:1px}
        .live-search-bar:focus-within{outline:3px solid #005E94;outline-offset:2px}
        html[data-theme="dark"] .live-search-bar:focus-within{outline-color:#FFBC11}
        .live-search-bar input:focus{outline:none}
        /* Gradien pembawa teks/ikon putih mulai #0077CC. */
        .btn,.menu-icon,.live-search-cancel,.live-search-avatar,.header-search.active,
        nav.mainnav a.active .nav-icon,nav.mainnav .nav-toggle.active .nav-icon,
        .more-item.active,.menu-editor-item.checked .nav-icon,
        .menu-editor-item.checked .menu-editor-check,
        body.app-shell nav.mainnav a.dock-primary.active .nav-icon,
        body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{
            background:linear-gradient(145deg,#0077CC,#005E94)}
        .btn:hover{background:linear-gradient(145deg,#006BA8,#00527F)}
        .btn.yellow,.btn.yellow:hover{background:linear-gradient(145deg,#FFE29A,#FFBC11 48%,#F5A400);color:#4a3500}
        .btn.wa,.btn.wa:hover{background:linear-gradient(145deg,#5CF2BC,#25D366 55%,#12B76A);color:#04351b}
        .btn.ghost,.btn.ghost:hover{background:rgba(255,255,255,.92);color:#005E94}
        .btn.danger,.btn.danger:hover{background:#FFF1F4;color:#B4233F}
        .page-head .btn{background:#0B2233}
        .page-head .btn:hover{background:#12344E}
        /* Blur selektif: kartu isi tanpa backdrop-filter berat;
           blur hanya shell melayang (header/sidebar/dock/panel). */
        .card,.stat,.menu-card,.more-item,.menu-editor-item,.live-search-bar,
        .live-search-results{backdrop-filter:none;-webkit-backdrop-filter:none}
        .live-search-bar,.live-search-results{background:rgba(255,255,255,.97)}
        /* Target sentuh >=44px untuk kontrol shell & pencarian. */
        .header-search,.theme-toggle,.bell{width:44px;height:44px;min-width:44px;min-height:44px}
        .logout{min-height:44px}
        .live-search-clear{width:44px;height:44px;min-width:44px}
        .live-search-cancel{min-height:44px}
        .live-search-item{min-height:44px}
        .live-search-item.selected{outline:2px solid #0077CC;outline-offset:-2px}
        html[data-theme="dark"] .live-search-item.selected{outline-color:#FFBC11}
        .more-item{min-height:44px}
        /* Ikon menu: lingkaran pembawanya .nav-icon, jadi svg di
           dalamnya tidak boleh ikut aturan lama nav a svg
           (40px + padding 10px + latar lingkaran). Di panel
           Lainnya svg-nya 20px, terjepit padding 10px kiri-kanan
           dengan box-sizing:border-box sampai gambarnya habis —
           tersisa lingkaran kosong. Dock selamat karena aturan
           dock-primary memaksa svg 40px. */
        body.app-shell nav.mainnav .nav-icon svg{width:21px;height:21px;
            padding:0;background:none;border:0;box-shadow:none;
            stroke-width:1.9}
        body.app-shell nav.mainnav a.active .nav-icon svg,
        body.app-shell nav.mainnav .nav-toggle.active .nav-icon svg{
            background:none;box-shadow:none}
        body.app-shell nav.mainnav .more-item .nav-icon{width:46px;height:46px;
            color:#00629E;background:#FFFFFF;
            border:1px solid rgba(0,105,170,.16);
            box-shadow:0 4px 12px rgba(0,92,155,.12),inset 0 1px 0 #fff}
        /* Item aktif panel Lainnya: aturan dock a.active membuat
           latarnya transparan, jadi ditegaskan lagi di sini agar
           ikon putih tidak hilang di atas kartu putih (terang). */
        body.app-shell nav.mainnav .more-item.active{color:#FFFFFF;
            background:linear-gradient(145deg,#0077CC,#005E94);
            border-color:transparent}
        body.app-shell nav.mainnav .more-item.active .nav-icon{color:#FFFFFF;
            background:rgba(255,255,255,.24);border-color:rgba(255,255,255,.45);
            box-shadow:none}
        html[data-theme="dark"] body.app-shell nav.mainnav .more-item .nav-icon{
            color:#BDE9FF;background:rgba(36,74,102,.92);
            border-color:rgba(190,228,250,.42);box-shadow:none}
        html[data-theme="dark"] body.app-shell nav.mainnav .more-item.active .nav-icon{
            color:#FFFFFF;background:rgba(255,255,255,.24);
            border-color:rgba(255,255,255,.45)}
        html[data-theme="dark"] body.app-shell nav.mainnav .more-item.active{
            color:#FFFFFF;background:linear-gradient(145deg,#0077CC,#005E94);
            border-color:transparent}
        /* Panel lipat peserta (Catat pembayaran / edit peserta):
           summary lama teks #00629E polos di atas kartu slate
           gelap, kontrasnya rendah sampai tidak kelihatan.
           Sekarang tombol penuh kontras tinggi di kedua tema,
           isi panel berlatar tegas dan input bergaris jelas. */
        /* Tombol pembukanya sejajar Pratinjau Invoice di baris
           aksi peserta; panel form di bawah hanya tampil saat
           dibuka dari tombol itu. */
        details.participant-actions:not([open]){display:none}
        details.participant-actions{margin-top:14px;border-radius:20px;
            border:1.5px solid rgba(0,105,170,.28);
            background:rgba(234,247,255,.72);padding:6px 14px 14px}
        details.participant-actions>summary{display:flex;align-items:center;
            gap:8px;min-height:44px;padding:8px 4px;cursor:pointer;
            font-size:14.5px;font-weight:800;color:#005E94;list-style:none}
        details.participant-actions>summary::-webkit-details-marker{display:none}
        details.participant-actions>summary::after{content:"▾";margin-left:auto;
            font-size:16px;line-height:1;color:#005E94}
        details.participant-actions[open]>summary::after{content:"▴"}
        details.participant-actions label{color:#12344E}
        details.participant-actions input,
        details.participant-actions select,
        details.participant-actions textarea{background:#FFFFFF;color:#12303F;
            border:1.5px solid rgba(0,105,170,.42)}
        details.participant-actions input::placeholder{color:#4A6B7E;opacity:1}
        html[data-theme="dark"] details.participant-actions{
            border-color:rgba(127,212,255,.55);
            background:rgba(10,44,70,.88)}
        html[data-theme="dark"] details.participant-actions>summary,
        html[data-theme="dark"] details.participant-actions>summary::after{
            color:#FFFFFF}
        html[data-theme="dark"] details.participant-actions label{color:#FFFFFF}
        html[data-theme="dark"] details.participant-actions input,
        html[data-theme="dark"] details.participant-actions select,
        html[data-theme="dark"] details.participant-actions textarea{
            background:#0B2A44;color:#FFFFFF;
            border:1.5px solid rgba(190,228,250,.65)}
        html[data-theme="dark"] details.participant-actions input::placeholder{
            color:#C9DEEA;opacity:1}
        @media (max-width:1099px){
            body.app-shell .header-search,body.app-shell .theme-toggle,
            body.app-shell .bell{width:44px;height:44px;min-height:44px}
            /* Dock fleksibel 1-4 menu utama + Lainnya: kolom sama
               lebar mengikuti jumlah menu, bukan grid 5 tetap. */
            body.app-shell .nav-scroll{display:flex;gap:2px;overflow:visible;padding:0}
            body.app-shell nav.mainnav a.dock-primary,
            body.app-shell nav.mainnav .nav-toggle.dock-primary{
                flex:1 1 0;min-width:0;min-height:56px}
            /* Panel Lainnya: ancestor dock punya backdrop-filter,
               jadi fixed dihitung dari kotak dock. left/right 0 +
               bottom 100% membuat panel selebar dock & sejajar
               tepinya, tidak menyempit 24px lagi. */
            body.app-shell .nav-sub#nav-lainnya{left:0;right:0;width:auto;
                bottom:calc(100% + 10px)}
            /* Tablet: Keluar pill berlabel (nama tetap di aria). */
            body.app-shell .logout{width:auto;height:44px;min-height:44px;
                padding:0 16px;border-radius:999px;display:inline-flex;
                align-items:center;justify-content:center;gap:8px}
            body.app-shell .logout .logout-label{display:inline}
            body.app-shell .logout .logout-name{display:none}
        }
        @media (max-width:700px){
            /* Regresi v12: lonceng muncul lagi & menyempitkan brand.
               Di HP notifikasi lewat Lainnya/Dashboard seperti v8. */
            body.app-shell header .bell{display:none}
            body.app-shell .logout{width:44px;padding:0;border-radius:50%}
            body.app-shell .logout .logout-label{display:none}
            body.app-shell header .brand{min-width:0}
            body.app-shell header .brand-text{min-width:0;overflow:hidden;text-overflow:ellipsis}
        }
        /* ---------- Mode gelap slate pekat (pola dock v12) ---------- */
        html[data-theme="dark"]{--navy:#FFFFFF;--ink:#F2F8FC;--muted:#D9EAF4;--faint:#C9DEEA;
            --nav-ink:#EFF7FC;--field:#0F2E47;--field-line:rgba(190,228,250,.42)}
        html[data-theme="dark"] body{background:
            radial-gradient(860px 480px at 92% -12%,rgba(51,190,255,.20),transparent 62%),
            radial-gradient(680px 440px at -8% 30%,rgba(246,168,200,.12),transparent 62%),
            linear-gradient(160deg,#2A5878 0%,#1E4767 42%,#173A57 74%,#102E47 100%);
            background-attachment:fixed}
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat,
        html[data-theme="dark"] .menu-card,html[data-theme="dark"] .more-item,
        html[data-theme="dark"] .menu-editor-item,html[data-theme="dark"] .note,
        html[data-theme="dark"] pre.report,html[data-theme="dark"] table.cal td{
            background:linear-gradient(155deg,rgba(30,68,98,.96),rgba(20,52,78,.94));
            border-color:rgba(190,228,250,.36);color:#F2F8FC}
        html[data-theme="dark"] .card.highlight,html[data-theme="dark"] .note.important,
        html[data-theme="dark"] table.cal td.today{
            background:linear-gradient(155deg,rgba(84,62,8,.72),rgba(20,52,78,.95));
            border-color:rgba(255,211,77,.45)}
        html[data-theme="dark"] .glass-surface,html[data-theme="dark"] nav.mainnav,
        html[data-theme="dark"] body.app-shell header,
        html[data-theme="dark"] body.app-shell nav.mainnav,
        html[data-theme="dark"] body.app-shell .nav-sub#nav-lainnya,
        html[data-theme="dark"] .live-search-bar,html[data-theme="dark"] .live-search-results,
        html[data-theme="dark"] dialog.invoice-preview{
            background:linear-gradient(155deg,rgba(30,68,98,.96),rgba(20,52,78,.94));
            border-color:rgba(190,228,250,.36);color:#F2F8FC}
        html[data-theme="dark"] .muted,html[data-theme="dark"] .menu-text small,
        html[data-theme="dark"] .more-hint,html[data-theme="dark"] .live-search-hint,
        html[data-theme="dark"] .live-search-text small{color:#D9EAF4}
        html[data-theme="dark"] h1,html[data-theme="dark"] h2,html[data-theme="dark"] h3,
        html[data-theme="dark"] .card-title,html[data-theme="dark"] .stat .value,
        html[data-theme="dark"] .menu-text strong,html[data-theme="dark"] .money b,
        html[data-theme="dark"] header .brand-text,html[data-theme="dark"] .live-search-text strong,
        html[data-theme="dark"] .more-item,html[data-theme="dark"] .menu-editor-text strong{color:#FFFFFF}
        html[data-theme="dark"] header .brand-text small{color:#D9EAF4}
        html[data-theme="dark"] a{color:#BDE9FF}
        html[data-theme="dark"] a:hover{color:#FFFFFF}
        html[data-theme="dark"] .eyebrow{color:#FFC2D9}
        html[data-theme="dark"] label{color:#EFF7FC}
        html[data-theme="dark"] input,html[data-theme="dark"] select,
        html[data-theme="dark"] textarea{background:rgba(15,46,71,.96);
            border-color:rgba(190,228,250,.42);color:#FFFFFF}
        html[data-theme="dark"] input::placeholder,html[data-theme="dark"] textarea::placeholder,
        html[data-theme="dark"] .live-search-bar input::placeholder{color:#D7EAF5;opacity:1}
        html[data-theme="dark"] .btn.ghost{background:rgba(255,255,255,.14);color:#FFFFFF;
            border-color:rgba(190,228,250,.48)}
        html[data-theme="dark"] .btn.ghost:hover{background:rgba(255,255,255,.22);color:#FFFFFF}
        html[data-theme="dark"] .btn.danger{background:rgba(120,20,45,.55);color:#FFC9D4}
        html[data-theme="dark"] .header-search,html[data-theme="dark"] .theme-toggle,
        html[data-theme="dark"] .bell,html[data-theme="dark"] .logout,
        html[data-theme="dark"] body.app-shell .header-search,
        html[data-theme="dark"] body.app-shell .theme-toggle,
        html[data-theme="dark"] body.app-shell .bell,
        html[data-theme="dark"] body.app-shell .logout{
            background:rgba(255,255,255,.16);color:#FFFFFF;border-color:rgba(190,228,250,.44)}
        html[data-theme="dark"] .header-search.active,
        html[data-theme="dark"] body.app-shell .header-search.active{
            background:linear-gradient(145deg,#0077CC,#005E94);color:#FFFFFF;border-color:transparent}
        html[data-theme="dark"] nav.mainnav a,html[data-theme="dark"] nav.mainnav .nav-toggle,
        html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary,
        html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary{color:#EFF7FC}
        html[data-theme="dark"] .nav-icon,html[data-theme="dark"] body.app-shell nav.mainnav .nav-icon{
            background:rgba(36,74,102,.92);color:#BDE9FF;border-color:rgba(190,228,250,.42);box-shadow:none}
        html[data-theme="dark"] nav.mainnav a.active .nav-icon,
        html[data-theme="dark"] nav.mainnav .nav-toggle.active .nav-icon,
        html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary.active .nav-icon,
        html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{
            background:linear-gradient(145deg,#0077CC,#005E94);color:#FFFFFF;border-color:transparent}
        @media (min-width:1100px){
            html[data-theme="dark"] body.app-shell nav.mainnav a.active,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.active{
                background:#FFFFFF;color:#06283F}
            html[data-theme="dark"] body.app-shell .nav-sub a.active{background:#FFFFFF;color:#06283F}
        }
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary.active,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary.active{color:#FFFFFF}
        }
        html[data-theme="dark"] .flash{background:rgba(6,80,52,.72);border-color:rgba(74,222,158,.55);color:#A7F3D0}
        html[data-theme="dark"] .errors{background:rgba(120,20,45,.72);border-color:rgba(255,143,168,.55);color:#FFC9D4}
        html[data-theme="dark"] .live-search-bar input{color:#FFFFFF;background:transparent}
        html[data-theme="dark"] .live-search-clear{background:rgba(255,255,255,.18);color:#FFFFFF}
        html[data-theme="dark"] .live-search-item{color:#EFF7FC}
        html[data-theme="dark"] .live-search-item:hover,
        html[data-theme="dark"] .live-search-item.selected{background:rgba(255,255,255,.16);color:#FFFFFF}
        /* Visual workspace: satu sistem permukaan, garis, tipografi, dan
           tindakan untuk seluruh halaman staf. Terisolasi dari halaman
           publik/login dan semua hasil cetak. Komponen khusus (chat,
           sharelock, invoice preview, dsb.) tetap mengatur warna sendiri. */
        @media screen {
            body.app-shell {
                --workspace-bg:#F1F5F9;--workspace-surface:#FFFFFF;
                --workspace-subtle:#F7FAFC;--workspace-line:#D5E2EB;
                --workspace-accent:#006BA5;--workspace-accent-hover:#005783;
                --workspace-selected:#E5F4FC;--workspace-selected-ink:#005A8C;
                --workspace-text:#102C40;--workspace-muted:#496579;
                --workspace-shadow:0 2px 3px #112F4310,0 8px 24px #112F4307;
                --workspace-shadow-hover:0 6px 20px #112F4315;
                --navy:var(--workspace-text);--ink:var(--workspace-text);--muted:var(--workspace-muted);
                --faint:var(--workspace-muted);--line-soft:var(--workspace-line);
                background:var(--workspace-bg);color:var(--workspace-text);font-size:15px;
            }
            html[data-theme="dark"] body.app-shell {
                --workspace-bg:#0E2130;--workspace-surface:#17374D;
                --workspace-subtle:#102C40;--workspace-line:#365D74;
                --workspace-accent:#006CA6;--workspace-accent-hover:#005A8B;
                --workspace-selected:#22506B;--workspace-selected-ink:#D2EEFF;
                --workspace-text:#F2F8FC;--workspace-muted:#C0D7E5;
                --workspace-shadow:0 2px 3px #07192535,0 8px 22px #07192525;
                --workspace-shadow-hover:0 6px 20px #07192555;
                background:var(--workspace-bg);color:var(--workspace-text);
            }
            body.app-shell::before,body.app-shell::after{display:none}
            body.app-shell h1{font-size:clamp(27px,3vw,40px);font-weight:700;letter-spacing:-.04em;line-height:1.16}
            body.app-shell h2{font-size:21px;font-weight:700;letter-spacing:-.025em}
            body.app-shell .eyebrow{color:var(--workspace-accent);letter-spacing:.12em;font-size:11px}
            body.app-shell .eyebrow::before{width:18px;background:#00AAFF}
            html[data-theme="dark"] body.app-shell .eyebrow{color:#9EDFFF}
            body.app-shell .page-head{margin:4px 0 24px;gap:16px 22px;align-items:center}
            body.app-shell .page-head .muted{margin:5px 0 0;line-height:1.6}
            body.app-shell :where(.card:not(.highlight),.stat,.menu-card),
            html[data-theme="dark"] body.app-shell :where(.card:not(.highlight),.stat,.menu-card){
                background:var(--workspace-surface);border:1px solid var(--workspace-line);
                border-radius:18px;box-shadow:var(--workspace-shadow);
            }
            body.app-shell :where(.card,.stat,.menu-card):hover,
            html[data-theme="dark"] body.app-shell :where(.card,.stat,.menu-card):hover{
                transform:none;border-color:var(--workspace-line);box-shadow:var(--workspace-shadow);
            }
            body.app-shell .menu-card:hover{background:var(--workspace-selected);box-shadow:var(--workspace-shadow-hover)}
            body.app-shell .menu-icon{width:44px;height:44px;border-radius:12px;
                background:var(--workspace-selected);color:var(--workspace-selected-ink);box-shadow:none}
            body.app-shell .menu-icon svg{width:23px;height:23px}
            body.app-shell .menu-text strong{font-size:14px}
            body.app-shell .menu-text small{font-size:12.5px}
            body.app-shell .menu-arrow{color:var(--workspace-accent)}
            html[data-theme="dark"] body.app-shell .menu-arrow{color:#9EDFFF}
            body.app-shell .stat .label{font-size:12px;letter-spacing:.02em;text-transform:none;line-height:1.4}
            body.app-shell .stat .label::before{background:#00AAFF}
            body.app-shell .stat .value{font-size:clamp(19px,2.25vw,30px);line-height:1.2}
            body.app-shell :where(.btn):not(.ghost,.danger,.yellow,.wa){
                background:var(--workspace-accent);color:#fff;border:1px solid transparent;
                box-shadow:0 2px 4px #07283B20;
            }
            body.app-shell :where(.btn):not(.ghost,.danger,.yellow,.wa):hover{
                background:var(--workspace-accent-hover);transform:none;box-shadow:0 4px 10px #07283B26;
            }
            body.app-shell :where(.btn){border-radius:11px;min-height:44px}
            body.app-shell :where(.btn.ghost){
                background:var(--workspace-surface);color:var(--workspace-selected-ink);
                border:1px solid var(--workspace-line);box-shadow:none;
            }
            body.app-shell :where(input:not([type="checkbox"],[type="radio"],[type="range"],[type="color"]),select,textarea){
                background:var(--workspace-surface);color:var(--workspace-text);
                border:1px solid var(--workspace-line);border-radius:11px;box-shadow:none;
            }
            body.app-shell :where(input,textarea)::placeholder{color:var(--workspace-muted)}
            html[data-theme="dark"] body.app-shell :where(input:not([type="checkbox"],[type="radio"],[type="range"],[type="color"]),select,textarea){
                background:var(--workspace-subtle);color:var(--workspace-text);border-color:var(--workspace-line);
            }
            body.app-shell .header-search,body.app-shell .theme-toggle,body.app-shell .bell,
            body.app-shell header .logout,html[data-theme="dark"] body.app-shell .header-search,
            html[data-theme="dark"] body.app-shell .theme-toggle,html[data-theme="dark"] body.app-shell .bell,
            html[data-theme="dark"] body.app-shell header .logout{border-radius:12px;background:var(--workspace-subtle);
                color:var(--workspace-text);border-color:var(--workspace-line);box-shadow:none}
            html[data-theme="dark"] body.app-shell .header-search.active,
            body.app-shell .header-search.active{background:var(--workspace-accent);color:white;border-color:transparent}
            html[data-theme="dark"] body.app-shell header,html[data-theme="dark"] body.app-shell nav.mainnav,
            body.app-shell header,body.app-shell nav.mainnav{
                background:var(--workspace-surface);border:1px solid var(--workspace-line);
                box-shadow:var(--workspace-shadow);backdrop-filter:none;-webkit-backdrop-filter:none;
            }
            body.app-shell .nav-icon,html[data-theme="dark"] body.app-shell nav.mainnav .nav-icon{
                border-radius:10px;background:transparent;color:var(--workspace-muted);
                border:0;box-shadow:none;
            }
            body.app-shell nav.mainnav a.active .nav-icon,
            body.app-shell nav.mainnav .nav-toggle.active .nav-icon,
            html[data-theme="dark"] body.app-shell nav.mainnav a.active .nav-icon,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.active .nav-icon{
                background:var(--workspace-accent);color:white;border-radius:10px;box-shadow:none;
            }
            body.app-shell .live-search-results,body.app-shell .live-search-bar,
            html[data-theme="dark"] body.app-shell .live-search-results,
            html[data-theme="dark"] body.app-shell .live-search-bar{
                background:var(--workspace-surface);border-color:var(--workspace-line);
                border-radius:18px;box-shadow:var(--workspace-shadow-hover);
            }
            body.app-shell .live-search-bar input{background:transparent;border:0}
            body.app-shell :where(table:not(.cal):not(dialog *)) th{background:var(--workspace-subtle);color:var(--workspace-muted);font-weight:700;border-bottom:1px solid var(--workspace-line)}
            body.app-shell :where(table:not(.cal):not(dialog *)) td{border-bottom-color:var(--workspace-line)}
            body.app-shell :where(table:not(.cal):not(dialog *)) th:first-child{border-radius:9px 0 0 9px}
            body.app-shell :where(table:not(.cal):not(dialog *)) th:last-child{border-radius:0 9px 9px 0}
            @media (min-width:1100px){
                body.app-shell header{left:16px;top:16px;width:252px;height:156px;border-radius:18px;padding:14px}
                body.app-shell .header-actions{gap:5px}
                body.app-shell nav.mainnav{left:16px;top:184px;bottom:16px;width:252px;border-radius:18px;padding:10px}
                body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{
                    min-height:46px;padding:5px 11px;gap:11px;border-radius:10px;font-size:13px;
                }
                body.app-shell nav.mainnav .nav-icon{width:34px;height:34px}
                body.app-shell nav.mainnav a:hover,body.app-shell nav.mainnav .nav-toggle:hover,
                body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active,
                html[data-theme="dark"] body.app-shell nav.mainnav a.active,
                html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.active{
                    background:var(--workspace-selected);color:var(--workspace-selected-ink);box-shadow:none;
                }
                body.app-shell .nav-sub a.active,html[data-theme="dark"] body.app-shell .nav-sub a.active{
                    background:var(--workspace-selected);color:var(--workspace-selected-ink);
                }
                body.app-shell main{margin-left:284px;padding:34px clamp(24px,3vw,44px) 92px;max-width:1440px}
            }
            @media (max-width:1099px){
                body.app-shell header{border-radius:16px}
                body.app-shell nav.mainnav,html[data-theme="dark"] body.app-shell nav.mainnav{border-radius:18px;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px)}
                body.app-shell nav.mainnav .nav-icon{background:transparent;box-shadow:none}
                body.app-shell nav.mainnav a.dock-primary.active .nav-icon,
                body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{
                    background:var(--workspace-accent);box-shadow:none;
                }
                body.app-shell .nav-sub#nav-lainnya,html[data-theme="dark"] body.app-shell .nav-sub#nav-lainnya{
                    background:var(--workspace-surface);border-color:var(--workspace-line);border-radius:18px;
                    box-shadow:var(--workspace-shadow-hover)
                }
                body.app-shell .nav-sub#nav-lainnya .more-item:not(.active){background:var(--workspace-subtle);color:var(--workspace-text);border-color:var(--workspace-line);box-shadow:none}
            }
            @media (max-width:700px){
                body.app-shell h1{font-size:27px}
                body.app-shell .page-head{gap:12px;margin-bottom:18px}
                body.app-shell .page-head-text{flex:1 1 100%}
                body.app-shell .page-head>.btn{flex:1 1 auto}
                body.app-shell .stat .label{font-size:11px}
                body.app-shell .stat .value{font-size:clamp(18px,4.8vw,23px)}
                body.app-shell .grid{gap:10px}
            }
        }
        @media print{
            .skip-link{display:none!important}
            html[data-theme="dark"] body{background:#FFFFFF;color:#12303F}
            html[data-theme="dark"] .card,html[data-theme="dark"] .stat,
            html[data-theme="dark"] .menu-card{background:#FFFFFF;color:#12303F;border-color:#D9EDF7}
            html[data-theme="dark"] h1,html[data-theme="dark"] h2,html[data-theme="dark"] .muted{color:#12303F}
        }
    </style>
    @include('partials.frontend-guard')
</head>
<body class="@auth app-shell @endauth">
<a class="skip-link no-print" href="#konten-utama">Lewati ke konten utama</a>
<header class="glass-surface">
    <div class="brand flex items-center min-w-0">
        <img class="brand-logo" src="{{ asset('images/logo-barokah.png') }}" alt="Barokah tour and travel" width="744" height="194" loading="eager" fetchpriority="high" decoding="async" onerror="this.style.display='none'">
        <span class="brand-text">Barokah Manifest<span class="dot">.</span><small>Barokah Tour Indonesia</small></span>
    </div>
    @auth
        @php
            // syncReminders tidak lagi jalan tiap page load: cukup lewat
            // polling badge / halaman notifikasi (di-throttle 15 menit).
            // Notifikasi peserta/pembayaran khusus Admin;
            // akun marketing tidak melihat loncengnya sama sekali.
            $unreadNotifications = auth()->user()->canMonitor()
                ? \App\Models\AdminNotification::unreadCount() : 0;
        @endphp
        <div class="header-actions flex items-center shrink-0">
        <a class="header-search {{ request()->routeIs('search.*') ? 'active' : '' }}" href="{{ route('search.index') }}" data-live-search-open aria-haspopup="dialog" aria-expanded="false" aria-controls="live-search" aria-label="Cari" title="Cari">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg>
        </a>
        <button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Mode gelap" title="Mode terang/gelap">
            <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 14.5A8.5 8.5 0 1 1 9.5 3.5a7 7 0 0 0 11 11Z"/></svg>
            <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.4M12 19.1v2.4M2.5 12h2.4M19.1 12h2.4M5 5l1.7 1.7M17.3 17.3 19 19M19 5l-1.7 1.7M6.7 17.3 5 19"/></svg>
        </button>
        
        @if (auth()->user()->canMonitor())
        <a class="bell" href="{{ route('notifications.index') }}" aria-label="Notifikasi admin{{ $unreadNotifications ? ', '.$unreadNotifications.' belum dibaca' : '' }}" title="Notifikasi admin">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/></svg>
            @if ($unreadNotifications > 0)
                <span class="bell-badge" id="bell-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
            @endif
        </a>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="logout" type="submit" title="Keluar ({{ auth()->user()->name }})" aria-label="Keluar ({{ auth()->user()->name }})">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="m10 16 4-4-4-4M14 12H4"/></svg>
                <span class="logout-label">Keluar</span><span class="logout-name">&nbsp;({{ auth()->user()->name }})</span>
            </button>
        </form>
        </div>
    @else
    <div class="header-actions flex items-center shrink-0"><button type="button" class="theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Mode gelap" title="Mode terang/gelap">
            <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 14.5A8.5 8.5 0 1 1 9.5 3.5a7 7 0 0 0 11 11Z"/></svg>
            <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.4M12 19.1v2.4M2.5 12h2.4M19.1 12h2.4M5 5l1.7 1.7M17.3 17.3 19 19M19 5l-1.7 1.7M6.7 17.3 5 19"/></svg>
        </button>
        </div>
    @endauth
</header>
    @auth
    {{-- Pencarian live seperti Instagram: overlay di tempat, ketik
         langsung hasil muncul. Tanpa JavaScript ikon search tetap
         membuka halaman /cari sebagai fallback. --}}
    <div class="live-search" id="live-search" role="dialog" aria-modal="true" aria-label="Pencarian" hidden>
        <div class="live-search-backdrop" data-live-search-close></div>
        <div class="live-search-panel">
            <div class="live-search-bar flex items-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg>
                <input type="search" id="live-search-input" autocomplete="off" autocapitalize="off" spellcheck="false"
                       placeholder="{{ auth()->user()->isOperasional() ? 'Cari trip, peserta, nomor WA, invoice…' : 'Cari konten atau ide…' }}"
                       role="combobox" aria-expanded="true" aria-controls="live-search-results"
                       aria-autocomplete="list" aria-label="Kata kunci pencarian">
                <button type="button" class="live-search-clear" id="live-search-clear" aria-label="Hapus kata kunci">×</button>
                <button type="button" class="live-search-cancel" data-live-search-close>Batal</button>
            </div>
            <div class="live-search-results" id="live-search-results" role="listbox" aria-label="Hasil pencarian"></div>
            <p class="sr-only" id="live-search-status" role="status" aria-live="polite"></p>
        </div>
    </div>
    @endauth
    @auth
    @php
        // Menu utama per user (diatur di Settings, maks 4 + Lainnya);
        // sisanya masuk panel Lainnya. Katalog dibatasi role.
        $menuUser = auth()->user();
        $menuItems = \App\Support\MenuCatalog::allowedFor($menuUser);
        $mainMenuKeys = \App\Support\MenuCatalog::mainKeysFor($menuUser);
        $moreMenuKeys = \App\Support\MenuCatalog::moreKeysFor($menuUser);
        $moreActive = collect($moreMenuKeys)->contains(
            fn ($key) => request()->routeIs(...$menuItems[$key]['active'])
        );
    @endphp
    <div class="nav-backdrop" id="nav-backdrop" aria-hidden="true"></div>
    <nav class="mainnav" aria-label="Navigasi utama">
        <div class="nav-scroll flex">
        @foreach ($mainMenuKeys as $key)
            @php $item = $menuItems[$key]; @endphp
            <a href="{{ route($item['route']) }}" class="dock-primary {{ request()->routeIs(...$item['active']) ? 'active' : '' }}"
               @if (request()->routeIs(...$item['active'])) aria-current="page" @endif
               @if ($key === 'trips') title="Peserta &amp; Denah Duduk ada di dalam tiap trip: buka trip, lalu Manifest Peserta / Denah Duduk" @endif>
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                <span class="nav-label nav-label-full">{{ $item['label'] }}</span><span class="nav-label nav-label-short">{{ $item['short'] }}</span>
                @if ($key === 'notifications' && ($unreadNotifications ?? 0) > 0)<span class="nav-badge" id="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
            </a>
        @endforeach

        {{-- Desktop: sidebar menampilkan SEMUA menu katalog (bukan
             hanya 4 menu utama). Di HP item ini disembunyikan dan
             tetap diakses lewat panel Lainnya di dock bawah. --}}
        @if ($moreMenuKeys !== [])
            <span class="sidebar-section" aria-hidden="true">Menu Lainnya</span>
            @foreach ($moreMenuKeys as $key)
                @php $item = $menuItems[$key]; @endphp
                <a href="{{ route($item['route']) }}" class="dock-secondary sidebar-extra {{ request()->routeIs(...$item['active']) ? 'active' : '' }}"
                   @if (request()->routeIs(...$item['active'])) aria-current="page" @endif>
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                    <span class="nav-label nav-label-full">{{ $item['label'] }}</span>
                    @if ($key === 'notifications' && ($unreadNotifications ?? 0) > 0)<span class="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
                </a>
            @endforeach
        @endif
        @if ($menuUser->isOperasional())
            <span class="sidebar-section" aria-hidden="true">Invoice</span>
            <a href="{{ route('invoices.advance.create') }}" class="dock-secondary sidebar-extra">
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg></span>
                <span class="nav-label nav-label-full">Buat Invoice Lanjutan</span>
            </a>
            <a href="{{ route('invoices.advance.purchase-orders.index') }}" class="dock-secondary sidebar-extra {{ request()->routeIs('invoices.advance.purchase-orders.*') ? 'active' : '' }}" @if (request()->routeIs('invoices.advance.purchase-orders.*')) aria-current="page" @endif>
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7.5 12 3.5l8 4v9l-8 4-8-4Z"/><path d="M4 7.5 12 11.5l8-4M12 11.5v9"/></svg></span>
                <span class="nav-label nav-label-full">Pesanan Vendor</span>
            </a>
            <a href="{{ route('invoices.advance.inventory.index') }}" class="dock-secondary sidebar-extra {{ request()->routeIs('invoices.advance.inventory.*') ? 'active' : '' }}" @if (request()->routeIs('invoices.advance.inventory.*')) aria-current="page" @endif>
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V9.5L12 4l8 5.5V20"/><path d="M8.5 20v-6h7v6"/></svg></span>
                <span class="nav-label nav-label-full">Stok Barang</span>
            </a>
            <a href="{{ route('invoices.advance.receipts.index') }}" class="dock-secondary sidebar-extra {{ request()->routeIs('invoices.advance.receipts.*') ? 'active' : '' }}" @if (request()->routeIs('invoices.advance.receipts.*')) aria-current="page" @endif>
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="M9.5 8.5h5M9.5 12h5"/></svg></span>
                <span class="nav-label nav-label-full">Kwitansi</span>
            </a>
            <a href="{{ route('invoice-settings.edit') }}" class="dock-secondary sidebar-extra {{ request()->routeIs('invoice-settings.*', 'invoice-signers.*') ? 'active' : '' }}" @if (request()->routeIs('invoice-settings.*', 'invoice-signers.*')) aria-current="page" @endif>
                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7h9M18 7h1M5 12h3M12 12h7M5 17h11M20 17h-1"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="17" r="2"/></svg></span>
                <span class="nav-label nav-label-full">Pengaturan Invoice</span>
            </a>
        @endif
        <button type="button" class="nav-toggle nav-toggle-lainnya dock-primary {{ $moreActive ? 'active' : '' }}" data-nav-toggle="nav-lainnya" aria-expanded="false" aria-controls="nav-lainnya">
            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor" stroke="none"><circle cx="5" cy="12" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="19" cy="12" r="1.9"/></svg></span>
            <span class="nav-label">Lainnya</span> <span class="chev" aria-hidden="true">▾</span>
        </button>
        </div>
        <div class="nav-sub dock-more-links" id="nav-lainnya" role="region" aria-label="Menu lainnya">
            <div class="more-grid">
            @foreach ($moreMenuKeys as $key)
                @php $item = $menuItems[$key]; @endphp
                <a href="{{ route($item['route']) }}" class="more-item {{ request()->routeIs(...$item['active']) ? 'active' : '' }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                    <span>{{ $item['label'] }}@if ($key === 'notifications' && ($unreadNotifications ?? 0) > 0) ({{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }})@endif</span>
                </a>
            @endforeach
            @if ($menuUser->isOperasional())
                {{-- Tautan invoice lanjutan yang tidak masuk katalog menu utama --}}
                <a href="{{ route('invoices.advance.create') }}" class="more-item">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg></span>
                    <span>Buat Invoice Lanjutan</span>
                </a>
                <a href="{{ route('invoices.advance.purchase-orders.index') }}" class="more-item {{ request()->routeIs('invoices.advance.purchase-orders.*') ? 'active' : '' }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7.5 12 3.5l8 4v9l-8 4-8-4Z"/><path d="M4 7.5 12 11.5l8-4M12 11.5v9"/></svg></span>
                    <span>Pesanan Vendor</span>
                </a>
                <a href="{{ route('invoices.advance.inventory.index') }}" class="more-item {{ request()->routeIs('invoices.advance.inventory.*') ? 'active' : '' }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V9.5L12 4l8 5.5V20"/><path d="M8.5 20v-6h7v6"/></svg></span>
                    <span>Stok Barang</span>
                </a>
                <a href="{{ route('invoices.advance.receipts.index') }}" class="more-item {{ request()->routeIs('invoices.advance.receipts.*') ? 'active' : '' }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="M9.5 8.5h5M9.5 12h5"/></svg></span>
                    <span>Kwitansi</span>
                </a>
                <a href="{{ route('invoice-settings.edit') }}" class="more-item {{ request()->routeIs('invoice-settings.*', 'invoice-signers.*') ? 'active' : '' }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7h9M18 7h1M5 12h3M12 12h7M5 17h11M20 17h-1"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="17" r="2"/></svg></span>
                    <span>Pengaturan Invoice</span>
                </a>
                <p class="more-hint">Peserta &amp; Denah Duduk ada di dalam tiap trip:<br>
                    <a href="{{ route('trips.index') }}">Daftar Trip → pilih trip → Manifest Peserta / Denah Duduk</a></p>
            @endif
            </div>
        </div>
        <noscript><style>@media (max-width:1099px){.nav-sub{display:block;position:static;max-height:none;margin-top:8px}}</style></noscript>
    </nav>
    @endauth

<main id="konten-utama" tabindex="-1">
    @if (session('success'))
        <div class="flash no-print" role="status">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="errors no-print" role="alert"><div>{{ session('error') }}</div></div>
    @endif
    @if ($errors->any())
        <div class="errors no-print" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif
    @yield('content')
</main>
@auth
<script>
// Panel Lainnya: backdrop blur di HP, klik luar / Escape menutup,
// supaya panel tidak menimpa konten secara jelek.
(function () {
    var backdrop = document.getElementById('nav-backdrop');
    var lastToggle = null;
    function closeAll(restoreFocus) {
        document.querySelectorAll('.nav-sub').forEach(function (el) { el.classList.remove('open'); });
        document.querySelectorAll('[data-nav-toggle]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
        if (backdrop) backdrop.classList.remove('show');
        document.body.style.overflow = '';
        if (restoreFocus && lastToggle) lastToggle.focus();
    }
    document.querySelectorAll('[data-nav-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.dataset.navToggle);
            var willOpen = target && !target.classList.contains('open');
            closeAll(false);
            if (willOpen) {
                lastToggle = btn;
                target.classList.add('open');
                btn.setAttribute('aria-expanded', 'true');
                if (backdrop) backdrop.classList.add('show');
                // Panel sendiri yang scroll; halaman di belakang diam.
                if (window.innerWidth <= 1099) document.body.style.overflow = 'hidden';
                target.scrollTop = 0;
            }
        });
    });
    if (backdrop) backdrop.addEventListener('click', function () { closeAll(true); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll(true);
    });
})();
</script>
@if (auth()->user()->isOperasional())
<script>
// Badge lonceng diperbarui berkala; notifikasi muncul selama
// aplikasi/tab terbuka dan izin diberikan.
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
@endif
@endauth
<script>
// Toggle terang/gelap beranimasi premium (THEME-ANIM v1): lingkaran
// menyebar dari tombol lewat View Transitions, fallback transisi
// warna halus. Tersimpan di perangkat, berlaku semua halaman.
// prefers-reduced-motion: ganti seketika tanpa animasi.
function syncThemeUi() {
    var dark = document.documentElement.dataset.theme === 'dark';
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
        btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
    });
    var meta = document.getElementById('theme-color');
    if (meta) meta.content = dark ? '#173A57' : '#DDF2FF';
}
syncThemeUi();
document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
    btn.dataset.themeBound = '1';
    btn.addEventListener('click', function (event) {
        var root = document.documentElement;
        var dark = root.dataset.theme === 'dark';
        var apply = function () {
            if (dark) { delete root.dataset.theme; }
            else { root.dataset.theme = 'dark'; }
            try { localStorage.setItem('manifest-theme-v2', dark ? 'light' : 'dark'); } catch (e) {}
            syncThemeUi();
        };
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduced) { apply(); return; }
        if (document.startViewTransition) {
            var rect = btn.getBoundingClientRect();
            var x = event.clientX || (rect.left + rect.width / 2);
            var y = event.clientY || (rect.top + rect.height / 2);
            var radius = Math.hypot(Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y));
            var transition = document.startViewTransition(apply);
            transition.ready.then(function () {
                root.animate(
                    { clipPath: ['circle(0px at ' + x + 'px ' + y + 'px)',
                        'circle(' + radius + 'px at ' + x + 'px ' + y + 'px)'] },
                    { duration: 620, easing: 'cubic-bezier(.22,1,.36,1)',
                      pseudoElement: '::view-transition-new(root)' }
                );
            }).catch(function () {});
            return;
        }
        root.classList.add('theme-animating');
        apply();
        window.setTimeout(function () { root.classList.remove('theme-animating'); }, 600);
    });
});
</script>
@auth
<script>
// Pencarian live seperti Instagram: klik ikon search membuka overlay
// di tempat, ketik langsung hasil muncul (debounce, tanpa tombol Cari,
// tanpa pindah halaman). Hasil dirender pakai textContent supaya nama
// peserta/konten tidak pernah jadi HTML. Panah atas/bawah + Enter bisa.
(function () {
    var overlay = document.getElementById('live-search');
    var input = document.getElementById('live-search-input');
    var results = document.getElementById('live-search-results');
    var clearBtn = document.getElementById('live-search-clear');
    var status = document.getElementById('live-search-status');
    var openers = document.querySelectorAll('[data-live-search-open]');
    if (!overlay || !input || !results) return;
    var endpoint = @json(route('search.live'));
    var timer = null, controller = null, lastQuery = '', selected = -1;
    var lastOpener = null, prevOverflow = '';
    function setSelected(index) {
        var items = results.querySelectorAll('.live-search-item');
        selected = index;
        items.forEach(function (el, i) {
            el.classList.toggle('selected', i === selected);
            el.setAttribute('aria-selected', i === selected ? 'true' : 'false');
        });
        if (selected >= 0 && items[selected]) {
            input.setAttribute('aria-activedescendant', items[selected].id);
            items[selected].scrollIntoView({block: 'nearest'});
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function hint(text) {
        results.textContent = '';
        selected = -1;
        input.removeAttribute('aria-activedescendant');
        var p = document.createElement('p');
        p.className = 'live-search-hint';
        p.textContent = text;
        results.appendChild(p);
        if (status) status.textContent = text;
    }
    function setBackgroundInert(on) {
        document.querySelectorAll('header, nav.mainnav, main, .nav-backdrop, .skip-link')
            .forEach(function (el) { if ('inert' in el) el.inert = on; });
    }
    function open(opener) {
        lastOpener = opener || document.activeElement;
        prevOverflow = document.body.style.overflow;
        overlay.hidden = false;
        overlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        setBackgroundInert(true);
        openers.forEach(function (el) { el.setAttribute('aria-expanded', 'true'); });
        if (!input.value.trim()) {
            hint('Ketik minimal 2 huruf, hasil langsung muncul di sini.');
        }
        setTimeout(function () { input.focus(); input.select(); }, 30);
    }
    function close() {
        if (!overlay.classList.contains('open')) return;
        overlay.classList.remove('open');
        overlay.hidden = true;
        document.body.style.overflow = prevOverflow;
        setBackgroundInert(false);
        openers.forEach(function (el) { el.setAttribute('aria-expanded', 'false'); });
        if (controller) controller.abort();
        // Fokus kembali ke pembuka (ikon cari / elemen sebelum Ctrl+K).
        if (lastOpener && document.contains(lastOpener)) lastOpener.focus();
        lastOpener = null;
    }
    openers.forEach(function (el) {
        el.addEventListener('click', function (e) { e.preventDefault(); open(el); });
    });
    // Focus trap: Tab berputar di dalam dialog saja.
    overlay.addEventListener('keydown', function (e) {
        if (e.key !== 'Tab') return;
        var focusables = Array.prototype.filter.call(
            overlay.querySelectorAll('input, button, a[href]'),
            function (el) { return el.offsetParent !== null || el === input; });
        if (!focusables.length) return;
        var first = focusables[0], last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault(); last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault(); first.focus();
        }
    });
    overlay.querySelectorAll('[data-live-search-close]').forEach(function (el) {
        el.addEventListener('click', close);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && overlay.classList.contains('open')) close();
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            overlay.classList.contains('open') ? close() : open();
        }
    });
    clearBtn.addEventListener('click', function () {
        input.value = '';
        clearBtn.classList.remove('show');
        lastQuery = '';
        hint('Ketik minimal 2 huruf, hasil langsung muncul di sini.');
        input.focus();
    });

    function render(groups, q) {
        results.textContent = '';
        selected = -1;
        if (!groups.length) {
            hint('Tidak ada hasil untuk “' + q + '”. Coba kata lain ya.');
            return;
        }
        var total = 0;
        groups.forEach(function (group, gi) {
            var box = document.createElement('div');
            box.className = 'live-search-group';
            box.setAttribute('role', 'group');
            box.setAttribute('aria-label', group.label);
            var label = document.createElement('div');
            label.className = 'live-search-group-label';
            label.setAttribute('aria-hidden', 'true');
            label.textContent = group.label;
            box.appendChild(label);
            group.items.forEach(function (item, ii) {
                total++;
                var a = document.createElement('a');
                a.className = 'live-search-item';
                a.id = 'live-search-item-' + gi + '-' + ii;
                a.setAttribute('role', 'option');
                a.setAttribute('aria-selected', 'false');
                a.href = item.url;
                var avatar = document.createElement('span');
                avatar.className = 'live-search-avatar';
                avatar.textContent = (item.title || '?').trim().charAt(0).toUpperCase() || '?';
                var text = document.createElement('span');
                text.className = 'live-search-text';
                var strong = document.createElement('strong');
                strong.textContent = item.title;
                text.appendChild(strong);
                if (item.subtitle) {
                    var small = document.createElement('small');
                    small.textContent = item.subtitle;
                    text.appendChild(small);
                }
                var arrow = document.createElement('span');
                arrow.className = 'live-search-arrow';
                arrow.textContent = '›';
                a.appendChild(avatar);
                a.appendChild(text);
                a.appendChild(arrow);
                box.appendChild(a);
            });
            results.appendChild(box);
        });
        if (status) status.textContent = total + ' hasil untuk ' + q + '.';
    }

    function search(q) {
        if (controller) controller.abort();
        controller = ('AbortController' in window) ? new AbortController() : null;
        hint('Mencari “' + q + '”…');
        fetch(endpoint + '?q=' + encodeURIComponent(q), {
            headers: {'Accept': 'application/json'},
            signal: controller ? controller.signal : undefined
        }).then(function (r) {
            if (!r.ok) throw new Error(r.status);
            return r.json();
        }).then(function (data) {
            if (input.value.trim() !== q) return; // hasil lama, abaikan
            render(data.groups || [], q);
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            hint('Pencarian gagal dimuat. Cek koneksi lalu ketik lagi ya.');
        });
    }

    input.addEventListener('input', function () {
        var q = input.value.trim();
        clearBtn.classList.toggle('show', q.length > 0);
        clearTimeout(timer);
        if (q.length < 2) {
            if (controller) controller.abort();
            lastQuery = '';
            hint(q.length === 1
                ? 'Ketik 1 huruf lagi…'
                : 'Ketik minimal 2 huruf, hasil langsung muncul di sini.');
            return;
        }
        if (q === lastQuery) return;
        timer = setTimeout(function () { lastQuery = q; search(q); }, 250);
    });

    input.addEventListener('keydown', function (e) {
        var items = results.querySelectorAll('.live-search-item');
        if (!items.length) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            setSelected(e.key === 'ArrowDown'
                ? Math.min(selected + 1, items.length - 1)
                : Math.max(selected - 1, 0));
        } else if (e.key === 'Enter' && selected >= 0) {
            e.preventDefault();
            window.location.href = items[selected].href;
        }
    });
})();
</script>
@endauth
@include('tour-leader._sharelock-global')
</body>
</html>
