<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#EAF6FF">
    <script>try{localStorage.removeItem("manifest-theme");if(localStorage.getItem("manifest-theme-v2")==="dark")document.documentElement.dataset.theme="dark"}catch(e){}</script>
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Barokah Manifest') — Barokah Tour Indonesia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/tailwind-utilities.css') }}?v=1">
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
        main>*{animation:none}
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
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(170px,100%),1fr));gap:14px;margin:14px 0}
        .grid>*{min-width:0}
        form .grid{margin:0}
        img{max-width:100%}
        .stat{margin:0;padding:20px}
        .stat .label{font-size:11.5px;color:var(--muted);font-weight:600;letter-spacing:.13em;text-transform:uppercase}
        .stat .value{font-size:27px;font-weight:800;letter-spacing:-.028em;margin-top:5px;font-variant-numeric:tabular-nums;color:var(--navy)}
        .stat .value small{font-size:12px;font-weight:500;color:var(--muted);letter-spacing:0;margin-left:.18em}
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
        input,select,textarea{width:100%;min-width:0;font-family:inherit;font-size:15px;padding:13px 16px;color:var(--ink);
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
        /* Navigasi ringkas: satu baris scroll horizontal (tidak wrap
           berbaris-baris di layar sempit) + baris submenu yang dibuka
           tombol Invoice / Lainnya. Terang putih, biru aksen saja. */
        nav.mainnav{position:sticky;top:10px;z-index:40;
            margin:2px 0 22px;padding:7px;width:100%;max-width:100%;border-radius:26px;
            background:linear-gradient(150deg,rgba(255,255,255,.92),rgba(255,255,255,.78));
            border:1px solid var(--line);
            backdrop-filter:blur(14px) saturate(160%);-webkit-backdrop-filter:blur(14px) saturate(160%);
            box-shadow:0 10px 26px rgba(11,60,90,.10),var(--spec)}
        .nav-scroll{display:flex;gap:6px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;
            scrollbar-width:thin;-webkit-overflow-scrolling:touch;padding-bottom:2px}
        nav.mainnav a,nav.mainnav .nav-toggle{display:inline-flex;align-items:center;gap:8px;flex:0 0 auto;
            font-family:inherit;font-weight:600;font-size:13.5px;white-space:nowrap;cursor:pointer;
            text-decoration:none;color:#33566B;padding:10px 16px;border:0;border-radius:999px;background:transparent;
            transition:background .25s var(--ease),color .25s var(--ease)}
        nav.mainnav a svg,nav.mainnav .nav-toggle svg{width:17px;height:17px;opacity:.92;flex:0 0 auto}
        nav.mainnav a:hover,nav.mainnav .nav-toggle:hover{background:#EAF7FF;color:var(--azure-deep)}
        nav.mainnav a.active,nav.mainnav .nav-toggle.active{color:#fff;font-weight:700;
            background:linear-gradient(145deg,#33BEFF,#00AAFF 45%,#0077CC);
            box-shadow:0 8px 20px rgba(0,119,204,.30),inset 0 1px 0 rgba(255,255,255,.55)}
        nav.mainnav .nav-toggle .chev{transition:transform .25s var(--ease);font-size:11px}
        nav.mainnav .nav-toggle[aria-expanded="true"] .chev{transform:rotate(180deg)}
        .nav-sub{display:none;gap:6px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;
            scrollbar-width:thin;-webkit-overflow-scrolling:touch;
            margin-top:6px;padding:8px 4px 4px;border-top:1px solid var(--line-soft)}
        .nav-sub.open{display:flex}
        .nav-sub a{background:rgba(255,255,255,.86);border:1px solid var(--line-soft);padding:8px 14px;font-size:13px}
        .nav-sub .nav-hint{display:inline-flex;align-items:center;flex:0 0 auto;white-space:nowrap;
            font-size:12.5px;color:var(--muted);padding:8px 6px}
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
        .logout{display:inline-flex;align-items:center;gap:8px;white-space:nowrap;color:#33566B;cursor:pointer;font-family:inherit;
            font-weight:600;font-size:13px;padding:11px 17px;border-radius:999px;
            background:rgba(255,255,255,.86);
            border:1px solid var(--line);
            box-shadow:0 4px 14px rgba(11,60,90,.07),var(--spec);
            transition:background .25s var(--ease),transform .25s var(--ease)}
        .logout:hover{background:#EAF7FF;color:var(--azure-deep);transform:translateY(-1px)}
        .logout svg{width:16px;height:16px}
        .header-actions{display:flex;align-items:center;gap:10px;flex:0 0 auto}
        header{flex-wrap:nowrap}
        header .brand{flex:1 1 auto;overflow:hidden}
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
            header{padding:13px 15px;border-radius:24px;gap:10px}
            header .brand{gap:10px}
            header .brand-text{font-size:17px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
            header .brand-text small{font-size:10px;letter-spacing:.1em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
            header .mark{width:40px;height:40px;border-radius:13px}
            header .brand-logo{height:22px;max-width:78px}
            .header-actions{gap:8px}
            .bell{width:40px;height:40px}
            .logout{padding:10px 13px}
            main{padding:20px 12px 60px}
            .card,.stat{padding:19px;border-radius:24px}
            nav.mainnav{border-radius:22px;top:8px}
            nav.mainnav a,nav.mainnav .nav-toggle{padding:9px 13px;font-size:13px}
            .login-wrap{margin:26px auto}
            .stat .value{overflow-wrap:anywhere}
        }
        @media (max-width:400px){
            header{width:calc(100% - 16px);padding:11px 12px;gap:8px}
            header .mark{display:none}
            header .brand-text{font-size:15px}
            main{padding-left:10px;padding-right:10px}
            .card,.stat{padding:16px 14px}
            h1{font-size:26px}
        }
        @media (max-width:560px){
            /* Nama di tombol Keluar disembunyikan visual saja (tetap di
               title/aria-label) supaya header satu baris di ~500px. */
            .logout .logout-name{display:none}
            header .brand-logo{display:none}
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
        /* Modal preview: kolom flex setinggi layar — kepala & tombol aksi
           selalu terlihat, hanya iframe yang menyusut/scroll. */
        dialog.invoice-preview{border:1px solid var(--line);border-radius:28px;padding:0;
            width:min(920px,calc(100vw - 24px));height:min(92dvh,920px);max-height:92dvh;
            background:rgba(255,255,255,.97);color:var(--ink);overflow:hidden;
            box-shadow:0 24px 60px rgba(11,60,90,.20),var(--spec)}
        dialog.invoice-preview[open]{display:flex;flex-direction:column}
        dialog.invoice-preview::backdrop{background:rgba(11,43,64,.45)}
        .invoice-preview-head{display:flex;align-items:center;justify-content:space-between;gap:12px;
            flex:0 0 auto;padding:16px 20px 10px}
        .invoice-preview-head strong{font-size:18px;letter-spacing:-.02em;color:var(--navy)}
        .invoice-preview-frame{display:block;flex:1 1 auto;min-height:0;width:calc(100% - 24px);
            margin:0 12px;border:0;border-radius:18px;background:#fff}
        .invoice-preview-actions{display:flex;gap:10px;flex-wrap:wrap;flex:0 0 auto;
            padding:12px 20px calc(16px + env(safe-area-inset-bottom))}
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

        /* ============================================================
           REDESIGN opsi E — Vivid Azure #00AAFF, frosted glass blur,
           aksen pink Elena secukupnya, ikon garis tipis lingkaran kaca.
           Kunci: fungsional, cepat dibaca, tidak bikin pusing dipakai
           lama/lembur. Hanya tampilan; semua fungsi & backend utuh.
           Blur hanya di header/nav (sticky) agar HP RAM 4GB ringan;
           kartu memakai kaca semi-transparan tanpa backdrop-filter.
           ============================================================ */
        :root{
            --pink:#F4A6C1;--pink-deep:#D96C9B;
            --ink:#0E2E42;--muted:#3F6073;--faint:#5F7E8F;
            --line:rgba(0,105,170,.16);--line-soft:rgba(0,105,170,.10);
            --glass-top:rgba(255,255,255,.88);--glass-mid:rgba(255,255,255,.74);--glass-low:rgba(240,249,255,.62);
            --field:rgba(255,255,255,.96);--field-line:rgba(0,105,170,.22);
            --nav-ink:#24506B;--hover-bg:#E3F4FF;
            --shadow:0 12px 32px rgba(0,90,150,.10),0 2px 8px rgba(0,90,150,.05);
        }
        body{
            font-size:15.5px;line-height:1.6;
            background:
                radial-gradient(900px 520px at 96% -14%,rgba(0,170,255,.30),transparent 62%),
                radial-gradient(680px 460px at -8% 30%,rgba(244,166,193,.20),transparent 62%),
                radial-gradient(760px 520px at 55% 112%,rgba(0,170,255,.16),transparent 64%),
                linear-gradient(165deg,#F7FCFF 0%,#E8F6FF 48%,#DDF1FE 100%);
            background-attachment:fixed;
        }
        header,main{max-width:1120px}
        main{padding:24px 18px 76px}
        header{padding:16px 22px;border-radius:30px}
        .glass-surface,nav.mainnav{
            background:linear-gradient(150deg,rgba(255,255,255,.72),rgba(255,255,255,.46) 55%,rgba(224,244,255,.40));
            border:1px solid rgba(255,255,255,.75);
            backdrop-filter:blur(16px) saturate(170%);-webkit-backdrop-filter:blur(16px) saturate(170%);
            box-shadow:0 14px 36px rgba(0,90,150,.13),inset 0 1px 0 rgba(255,255,255,.95);
        }
        h1{font-size:clamp(28px,4vw,38px);font-weight:700;letter-spacing:-.03em}
        h2{font-size:19px;margin:28px 0 12px}
        .muted{font-size:14px}
        .card,.stat{padding:24px;border-radius:26px}
        .card:hover,.stat:hover{transform:none;border-color:rgba(0,170,255,.42)}
        .stat:hover,.trip-card:hover,.content-card:hover{transform:none}
        .stat::before{background:linear-gradient(90deg,var(--azure),var(--pink))}
        .btn{padding:12px 22px;font-weight:600}
        .btn.ghost{background:rgba(255,255,255,.78)}
        input,select,textarea{background:var(--field);border-color:var(--field-line);border-radius:16px;padding:13px 16px}
        label{font-weight:600;margin:18px 0 7px}
        nav.mainnav{border-radius:999px;padding:7px}
        nav.mainnav a,nav.mainnav .nav-toggle{color:var(--nav-ink);padding:10px 17px}
        nav.mainnav a svg,nav.mainnav .nav-toggle svg{stroke-width:1.6}
        nav.mainnav a:hover,nav.mainnav .nav-toggle:hover{background:rgba(255,255,255,.75)}
        .nav-sub a{background:rgba(255,255,255,.72)}
        .bell,.logout{background:rgba(255,255,255,.72);color:var(--nav-ink);border-color:rgba(255,255,255,.8)}
        .bell:hover,.logout:hover{background:#fff}
        /* Toggle terang/gelap: ikon garis tipis lingkaran kaca */
        .theme-toggle{display:inline-grid;place-items:center;width:44px;height:44px;border-radius:999px;cursor:pointer;
            color:var(--nav-ink);border:1px solid rgba(255,255,255,.8);background:rgba(255,255,255,.72);
            box-shadow:0 4px 14px rgba(0,90,150,.08),inset 0 1px 0 rgba(255,255,255,.9);
            transition:background .25s var(--ease),transform .25s var(--ease)}
        .theme-toggle:hover{background:#fff;transform:translateY(-1px)}
        .theme-toggle svg{width:20px;height:20px}
        .theme-toggle .icon-sun{display:none}
        html[data-theme="dark"] .theme-toggle .icon-sun{display:block}
        html[data-theme="dark"] .theme-toggle .icon-moon{display:none}
        table{border-collapse:collapse}
        th,td{padding:10px 12px}
        /* ---------- MODE GELAP: nyaman lembur, kontras lembut ---------- */
        html[data-theme="dark"]{
            --ink:#E6F2F9;--navy:#F2F9FD;--muted:#A9C4D4;--faint:#87A6B8;
            --line:rgba(140,205,245,.20);--line-soft:rgba(140,205,245,.12);
            --glass-top:rgba(16,44,64,.88);--glass-mid:rgba(13,38,56,.80);--glass-low:rgba(10,32,48,.72);
            --field:rgba(8,28,42,.92);--field-line:rgba(140,205,245,.28);
            --nav-ink:#C7DFEC;--hover-bg:rgba(0,170,255,.16);
            --shadow:0 12px 32px rgba(0,0,0,.35),0 2px 8px rgba(0,0,0,.25);
            --spec:inset 0 1px 0 rgba(255,255,255,.10);
            --ok:#4ADE9E;--warn:#FFD34D;--bad:#FF8FA8;
            color-scheme:dark;
        }
        html[data-theme="dark"] body{
            background:
                radial-gradient(900px 520px at 96% -14%,rgba(0,170,255,.22),transparent 62%),
                radial-gradient(680px 460px at -8% 30%,rgba(217,108,155,.14),transparent 62%),
                linear-gradient(165deg,#071E30 0%,#0A2A42 52%,#0C324E 100%);
            background-attachment:fixed;
        }
        html[data-theme="dark"] .glass-surface,html[data-theme="dark"] nav.mainnav{
            background:linear-gradient(150deg,rgba(18,50,72,.72),rgba(12,38,56,.55) 55%,rgba(10,34,52,.46));
            border-color:rgba(140,205,245,.24);
            box-shadow:0 14px 36px rgba(0,0,0,.38),inset 0 1px 0 rgba(255,255,255,.10);
        }
        html[data-theme="dark"] header .brand-text{color:#F2F9FD}
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat{border-color:var(--line)}
        html[data-theme="dark"] .card.highlight{background:linear-gradient(150deg,rgba(84,62,8,.55),rgba(13,38,56,.82) 55%);border-color:rgba(255,211,77,.35)}
        html[data-theme="dark"] label{color:#C7DFEC}
        html[data-theme="dark"] input,html[data-theme="dark"] select,html[data-theme="dark"] textarea{color:var(--ink)}
        html[data-theme="dark"] input:focus,html[data-theme="dark"] select:focus,html[data-theme="dark"] textarea:focus{background:rgba(10,36,54,.96)}
        html[data-theme="dark"] select option{color:#E6F2F9;background:#0C2C42}
        html[data-theme="dark"] .btn.ghost{background:rgba(16,50,72,.85);color:#7FD4FF;border-color:rgba(0,170,255,.45)}
        html[data-theme="dark"] .btn.ghost:hover{background:rgba(0,170,255,.18)}
        html[data-theme="dark"] .btn.danger{background:rgba(120,20,45,.35);color:#FFB3C4;border-color:rgba(255,143,168,.4)}
        html[data-theme="dark"] .bell,html[data-theme="dark"] .logout,html[data-theme="dark"] .theme-toggle{
            background:rgba(16,50,72,.72);color:var(--nav-ink);border-color:rgba(140,205,245,.24)}
        html[data-theme="dark"] .bell:hover,html[data-theme="dark"] .logout:hover,html[data-theme="dark"] .theme-toggle:hover{background:rgba(0,170,255,.20)}
        html[data-theme="dark"] nav.mainnav a:hover,html[data-theme="dark"] nav.mainnav .nav-toggle:hover{background:rgba(0,170,255,.16);color:#BDE9FF}
        html[data-theme="dark"] .nav-sub a{background:rgba(16,50,72,.80)}
        html[data-theme="dark"] a{color:#7FD4FF}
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

        /* ============================================================
           REDESIGN TOTAL v2 — premium frosted glass opsi E.
           Tata letak baru: sidebar kaca melayang (desktop),
           dock bawah kaca (HP), top bar hanya untuk login/tamu.
           Default TERANG vivid azure; gelap = biru slate lembut,
           bukan hitam pekat. Blur hanya sidebar/dock/header.
           ============================================================ */
        :root{--pink:#F6B8D0;--pink-deep:#D96C9B;--navy:#0A2E47;--ink:#10344C;
            --muted:#47687C;--faint:#6C8A9B;--line:rgba(255,255,255,.85);
            --glass:rgba(255,255,255,.62);--glass-strong:rgba(255,255,255,.82);
            --shadow:0 18px 44px rgba(0,92,155,.13),0 3px 10px rgba(0,92,155,.06)}
        body{background:linear-gradient(160deg,#AEE3FF 0%,#D8F2FF 34%,#F2FAFF 62%,#FFF5F9 100%);
            background-attachment:fixed;font-size:15.5px}
        body::before{content:"";position:fixed;z-index:0;right:-150px;top:16%;width:440px;height:440px;
            border-radius:50%;pointer-events:none;
            background:radial-gradient(circle,rgba(246,168,200,.55),rgba(246,168,200,0) 68%)}
        body::after{content:"";position:fixed;z-index:0;left:-170px;bottom:-140px;width:480px;height:480px;
            border-radius:50%;pointer-events:none;
            background:radial-gradient(circle,rgba(0,170,255,.34),rgba(0,170,255,0) 68%)}
        .glass-surface,nav.mainnav{background:linear-gradient(155deg,rgba(255,255,255,.72),rgba(255,255,255,.44));
            border:1px solid rgba(255,255,255,.85);
            backdrop-filter:blur(18px) saturate(175%);-webkit-backdrop-filter:blur(18px) saturate(175%);
            box-shadow:0 20px 48px rgba(0,92,155,.16),inset 0 1px 0 rgba(255,255,255,.95)}
        h1{font-size:clamp(32px,4.6vw,46px);font-weight:600;letter-spacing:-.032em;color:var(--navy)}
        h2{font-size:21px;font-weight:600}
        .eyebrow{color:var(--pink-deep)}
        .eyebrow::before{background:linear-gradient(90deg,var(--pink-deep),transparent)}
        .page-head{display:flex;flex-wrap:wrap;gap:14px 20px;align-items:flex-end;justify-content:space-between;margin:4px 0 20px}
        .page-head .muted{max-width:62ch;margin:2px 0 0}
        .card,.stat{background:linear-gradient(155deg,rgba(255,255,255,.78),rgba(255,255,255,.52));
            border:1px solid rgba(255,255,255,.9);border-radius:30px;padding:26px;box-shadow:var(--shadow)}
        .card:hover,.stat:hover{transform:none;border-color:#fff}
        .stat::before{display:none}
        .stat .label{display:flex;align-items:center;gap:8px;font-size:11px;letter-spacing:.16em}
        .stat .label::before{content:"";width:8px;height:8px;border-radius:50%;
            background:linear-gradient(145deg,var(--azure),var(--pink-deep))}
        .stat .value{font-size:clamp(24px,3vw,32px);font-weight:700;margin-top:8px}
        .btn{border-radius:999px;padding:13px 24px;font-weight:600;border-color:transparent;
            background:linear-gradient(145deg,#2EBDFF,#00AAFF 48%,#0086D6);
            box-shadow:0 12px 26px rgba(0,140,220,.32),inset 0 1px 0 rgba(255,255,255,.55)}
        .page-head .btn{background:#0B2233;box-shadow:0 14px 30px rgba(6,32,50,.30),inset 0 1px 0 rgba(255,255,255,.22)}
        .page-head .btn:hover{background:#12344E}
        .btn.ghost{background:rgba(255,255,255,.75);color:var(--navy);border:1px solid rgba(255,255,255,.95);
            box-shadow:0 8px 20px rgba(0,92,155,.10),inset 0 1px 0 #fff}
        .btn.ghost:hover{background:#fff}
        input,select,textarea{background:rgba(255,255,255,.88);border:1px solid rgba(0,105,170,.16);
            border-radius:18px;padding:14px 18px}
        .trip-photo{width:calc(100% + 52px);height:215px;margin:-26px -26px 20px;border-bottom:0}
        .money{gap:8px 22px;font-size:13.5px}
        .money b{font-size:15px}
        /* ---------- Header tamu/login: top bar kaca ---------- */
        body:not(.app-shell) header{position:sticky;top:14px;z-index:50;margin:14px auto 0;
            width:calc(100% - 28px);max-width:1120px;border-radius:26px;padding:14px 20px}
        body:not(.app-shell) main{max-width:1120px;margin:0 auto;padding:26px 18px 76px}
        /* ---------- Nav: ikon garis tipis dalam lingkaran kaca ---------- */
        nav.mainnav a,nav.mainnav .nav-toggle{color:#2C5269;font-weight:500}
        nav.mainnav a svg,nav.mainnav .nav-toggle svg{stroke-width:1.6}
        /* ---------- Desktop: sidebar kaca melayang ---------- */
        @media (min-width:1100px){
            body.app-shell header{position:fixed;z-index:60;left:18px;top:18px;bottom:18px;width:258px;
                margin:0;padding:24px 18px;border-radius:34px;display:flex;flex-direction:column;
                align-items:stretch;justify-content:flex-start;gap:18px;animation:none}
            body.app-shell header .brand{flex-direction:column;align-items:flex-start;gap:12px;overflow:visible}
            body.app-shell header .brand-logo{height:38px;max-width:170px}
            body.app-shell header .brand-text{font-size:21px;white-space:normal}
            body.app-shell nav.mainnav{position:static;flex:1 1 auto;min-height:0;overflow-y:auto;
                margin:0;padding:0;background:none;border:0;box-shadow:none;
                backdrop-filter:none;-webkit-backdrop-filter:none;scrollbar-width:none}
            body.app-shell nav.mainnav::-webkit-scrollbar{display:none}
            body.app-shell .nav-scroll{flex-direction:column;overflow:visible;gap:4px;padding:0}
            body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{
                width:100%;padding:9px 12px;border-radius:18px;font-size:14px;gap:12px}
            body.app-shell nav.mainnav a svg,body.app-shell nav.mainnav .nav-toggle svg{
                width:38px;height:38px;padding:9px;border-radius:50%;flex:0 0 auto;
                background:rgba(255,255,255,.72);border:1px solid rgba(255,255,255,.95);
                box-shadow:inset 0 1px 0 #fff,0 4px 12px rgba(0,92,155,.08)}
            body.app-shell nav.mainnav a:hover,body.app-shell nav.mainnav .nav-toggle:hover{
                background:rgba(255,255,255,.55);color:var(--navy)}
            body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active{
                background:rgba(255,255,255,.92);color:var(--navy);font-weight:700;
                box-shadow:0 12px 28px rgba(0,92,155,.16),inset 0 1px 0 #fff}
            body.app-shell nav.mainnav a.active svg,body.app-shell nav.mainnav .nav-toggle.active svg{
                background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent}
            body.app-shell .nav-sub{flex-direction:column;overflow:visible;border-top:0;
                margin:2px 0 8px 50px;padding:0;gap:2px}
            body.app-shell .nav-sub a{width:auto;padding:8px 14px;font-size:13px;background:transparent;border:0;border-radius:999px}
            body.app-shell .nav-sub a.active{background:rgba(255,255,255,.9)}
            body.app-shell .header-actions{order:3;justify-content:space-between;width:100%}
            body.app-shell main{margin:0 0 0 294px;max-width:1160px;padding:38px 40px 80px}
        }
        /* ---------- HP/tablet: top bar + dock bawah ---------- */
        @media (max-width:1099px){
            body.app-shell header{position:sticky;top:12px;z-index:55;margin:12px auto 0;
                width:calc(100% - 24px);max-width:1120px;border-radius:26px;padding:12px 16px;animation:none}
            body.app-shell main{max-width:1120px;margin:0 auto;padding:22px 14px 128px}
            body.app-shell nav.mainnav{position:fixed;z-index:60;left:12px;right:12px;bottom:12px;top:auto;
                margin:0;padding:8px;border-radius:30px}
            body.app-shell .nav-scroll{gap:2px;padding:0;scrollbar-width:none}
            body.app-shell .nav-scroll::-webkit-scrollbar{display:none}
            body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{
                flex-direction:column;gap:4px;padding:7px 10px;border-radius:22px;
                font-size:10px;font-weight:600;line-height:1.15;text-align:center}
            body.app-shell nav.mainnav a svg,body.app-shell nav.mainnav .nav-toggle svg{
                width:42px;height:42px;padding:10px;border-radius:50%;
                background:rgba(255,255,255,.72);border:1px solid rgba(255,255,255,.95)}
            body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active{
                background:transparent;box-shadow:none;color:var(--navy)}
            body.app-shell nav.mainnav a.active svg,body.app-shell nav.mainnav .nav-toggle.active svg{
                background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent;
                box-shadow:0 10px 22px rgba(0,140,220,.38)}
            body.app-shell .nav-sub{position:fixed;left:12px;right:12px;bottom:104px;z-index:59;
                flex-wrap:wrap;overflow:visible;margin:0;padding:14px;border-radius:26px;
                background:linear-gradient(155deg,rgba(255,255,255,.88),rgba(255,255,255,.66));
                border:1px solid rgba(255,255,255,.9);
                backdrop-filter:blur(18px) saturate(175%);-webkit-backdrop-filter:blur(18px) saturate(175%);
                box-shadow:0 20px 48px rgba(0,92,155,.20)}
            body.app-shell .nav-sub a{padding:9px 15px}
            .trip-photo{width:calc(100% + 40px);margin:-20px -20px 18px;height:190px}
            .card,.stat{padding:20px;border-radius:26px}
        }
        /* ---------- Mode gelap LEMBUT: biru slate, bukan hitam ---------- */
        html[data-theme="dark"]{--navy:#F4FAFE;--ink:#EAF4FA;--muted:#B9D2E0;--faint:#93B4C6;
            --glass:rgba(38,72,98,.62);--shadow:0 18px 44px rgba(4,26,42,.34)}
        html[data-theme="dark"] body{background:linear-gradient(160deg,#2A5878 0%,#1E4767 42%,#173A57 72%,#2A3D5C 100%)}
        html[data-theme="dark"] .glass-surface,html[data-theme="dark"] nav.mainnav{
            background:linear-gradient(155deg,rgba(64,104,132,.58),rgba(38,72,98,.46));
            border-color:rgba(190,228,250,.34);
            box-shadow:0 20px 48px rgba(4,26,42,.36),inset 0 1px 0 rgba(255,255,255,.16)}
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat{
            background:linear-gradient(155deg,rgba(52,90,118,.66),rgba(34,66,92,.54));
            border-color:rgba(190,228,250,.30)}
        html[data-theme="dark"] nav.mainnav a,html[data-theme="dark"] nav.mainnav .nav-toggle{color:#D7E9F3}
        html[data-theme="dark"] nav.mainnav a svg,html[data-theme="dark"] nav.mainnav .nav-toggle svg{
            background:rgba(255,255,255,.14);border-color:rgba(190,228,250,.34);box-shadow:none}
        html[data-theme="dark"] nav.mainnav a.active,html[data-theme="dark"] nav.mainnav .nav-toggle.active{
            background:rgba(255,255,255,.92);color:#0A2E47}
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell nav.mainnav a.active,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.active{background:transparent;color:#fff}
            html[data-theme="dark"] body.app-shell .nav-sub{
                background:linear-gradient(155deg,rgba(64,104,132,.9),rgba(38,72,98,.86));
                border-color:rgba(190,228,250,.34)}
        }
        html[data-theme="dark"] .btn.ghost{background:rgba(255,255,255,.14);color:#EAF4FA;border-color:rgba(190,228,250,.34)}
        html[data-theme="dark"] input,html[data-theme="dark"] select,html[data-theme="dark"] textarea{
            background:rgba(16,44,66,.72);border-color:rgba(190,228,250,.30);color:#EAF4FA}
        @media print{body::before,body::after{display:none}body.app-shell main{margin:0;padding:0}}

        /* REDESIGN v3 — kontras tegas + sidebar/dock terpisah dari header.
           Teks tidak boleh pucat: tinta navy pekat di atas kaca putih. */
        :root{--navy:#06283F;--ink:#0C3049;--muted:#33566B;--faint:#527488}
        .card,.stat{background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.74))}
        .stat .value,.card strong{color:var(--navy)}
        .muted{color:var(--muted)}
        @media (min-width:1100px){
            body.app-shell header{bottom:auto;height:auto;padding:22px 20px;gap:16px}
            body.app-shell nav.mainnav{position:fixed;z-index:59;left:18px;top:196px;bottom:18px;width:258px;
                margin:0;padding:14px;border-radius:34px;overflow-y:auto;scrollbar-width:none;
                background:linear-gradient(155deg,rgba(255,255,255,.72),rgba(255,255,255,.44));
                border:1px solid rgba(255,255,255,.85);
                backdrop-filter:blur(18px) saturate(175%);-webkit-backdrop-filter:blur(18px) saturate(175%);
                box-shadow:0 20px 48px rgba(0,92,155,.16),inset 0 1px 0 rgba(255,255,255,.95)}
            body.app-shell nav.mainnav::-webkit-scrollbar{display:none}
            body.app-shell .nav-scroll{flex-direction:column;overflow:visible;gap:4px;padding:0}
            body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{
                width:100%;padding:8px 10px;border-radius:20px;font-size:14px;gap:12px}
            body.app-shell nav.mainnav a svg,body.app-shell nav.mainnav .nav-toggle svg{
                width:40px;height:40px;padding:10px;border-radius:50%;flex:0 0 auto;
                background:rgba(255,255,255,.85);border:1px solid #fff;
                box-shadow:inset 0 1px 0 #fff,0 4px 12px rgba(0,92,155,.10)}
            body.app-shell nav.mainnav a:hover,body.app-shell nav.mainnav .nav-toggle:hover{
                background:rgba(255,255,255,.62);color:var(--navy)}
            body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active{
                background:#fff;color:var(--navy);font-weight:700;
                box-shadow:0 12px 28px rgba(0,92,155,.18),inset 0 1px 0 #fff}
            body.app-shell nav.mainnav a.active svg,body.app-shell nav.mainnav .nav-toggle.active svg{
                background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent}
            body.app-shell .nav-sub{flex-direction:column;overflow:visible;border-top:0;
                margin:2px 0 8px 52px;padding:0;gap:2px}
            body.app-shell .nav-sub a{width:auto;padding:8px 14px;font-size:13px;background:transparent;border:0}
            body.app-shell .nav-sub a.active{background:#fff}
        }
        @media (max-width:1099px){
            body.app-shell nav.mainnav a,body.app-shell nav.mainnav .nav-toggle{color:#2C5269}
            body.app-shell nav.mainnav a.active,body.app-shell nav.mainnav .nav-toggle.active{color:var(--navy)}
        }
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat{
            background:linear-gradient(155deg,rgba(58,98,128,.78),rgba(40,74,100,.66))}
        html[data-theme="dark"] .stat .value,html[data-theme="dark"] .card strong{color:#fff}
        html[data-theme="dark"] .muted{color:#C9DEEA}
        @media (min-width:1100px){
            html[data-theme="dark"] body.app-shell nav.mainnav{
                background:linear-gradient(155deg,rgba(64,104,132,.62),rgba(38,72,98,.50));
                border-color:rgba(190,228,250,.34)}
        }

        /* poles v3 */
        .bell,.theme-toggle{flex:0 0 auto}
        @media (min-width:1100px){body.app-shell .logout{padding:10px 13px;font-size:12.5px}}
        @media (max-width:700px){
            #react-trip-dashboard .grid{grid-template-columns:repeat(3,1fr);gap:8px}
            #react-trip-dashboard .stat{padding:14px 12px;border-radius:22px}
            #react-trip-dashboard .stat .label{font-size:9.5px;letter-spacing:.08em}
            #react-trip-dashboard .stat .value{font-size:16.5px}
        }
        html[data-theme="dark"] body.app-shell nav.mainnav a,
        html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle{color:#D7E9F3}

        /* ============================================================
           REDESIGN v4 — perbaikan dari screenshot HP user:
           1) Default TERANG sungguhan (kunci tema baru, abaikan
              sistem gelap & pilihan lama yang tersimpan gelap).
           2) Gelap LEMBUT premium: slate terang + kaca putih
              transparan, bukan biru gelap dominan.
           3) Dock HP rapih: maks 5 ikon utama + Lainnya, label
              pendek terbaca, tidak ada yang kepotong.
           4) Ikon pencarian di header atas.
           ============================================================ */
        html{color-scheme:light}
        html[data-theme="dark"]{color-scheme:dark}
        body{background:linear-gradient(160deg,#BDE9FF 0%,#E1F5FF 36%,#F7FCFF 64%,#FFF3F8 100%);
            background-attachment:fixed}
        .header-search{display:inline-grid;place-items:center;width:44px;height:44px;border-radius:999px;
            flex:0 0 auto;color:var(--navy);text-decoration:none;
            background:rgba(255,255,255,.78);border:1px solid rgba(255,255,255,.95);
            box-shadow:0 6px 16px rgba(0,92,155,.10),inset 0 1px 0 #fff;
            transition:background .25s var(--ease),transform .25s var(--ease)}
        .header-search:hover{background:#fff;transform:translateY(-1px)}
        .header-search.active{background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent}
        .header-search svg{width:20px;height:20px}
        .nav-label-short{display:none}
        .dock-more-links{display:none}
        @media (max-width:1099px){
            .header-search{width:40px;height:40px}
            body.app-shell nav.mainnav{left:10px;right:10px;bottom:10px;padding:8px 6px;
                padding-bottom:calc(8px + env(safe-area-inset-bottom));border-radius:28px}
            body.app-shell .nav-scroll{display:flex;gap:0;overflow:visible;padding:0}
            body.app-shell nav.mainnav a.dock-primary,
            body.app-shell nav.mainnav .nav-toggle.dock-primary{
                flex:1 1 0;min-width:0;flex-direction:column;gap:4px;
                padding:6px 2px;border-radius:20px;font-size:10.5px}
            body.app-shell nav.mainnav .dock-secondary{display:none!important}
            body.app-shell nav.mainnav a.dock-primary svg,
            body.app-shell nav.mainnav .nav-toggle.dock-primary svg{
                width:40px;height:40px;padding:10px}
            .nav-label-full{display:none}
            .nav-label-short{display:block}
            .nav-label{max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.2}
            body.app-shell nav.mainnav .chev{display:none}
            body.app-shell .nav-sub{left:10px;right:10px;bottom:calc(92px + env(safe-area-inset-bottom));
                max-height:62dvh;overflow-y:auto}
            .dock-more-links{display:contents}
            body.app-shell main{padding-bottom:calc(118px + env(safe-area-inset-bottom))}
        }
        /* ---------- Gelap lembut premium ---------- */
        html[data-theme="dark"]{--navy:#FFFFFF;--ink:#F2F8FC;--muted:#D9EAF4;--faint:#B9D2E0}
        html[data-theme="dark"] body{
            background:linear-gradient(160deg,#5B8DB4 0%,#40719A 40%,#315E83 72%,#3D5A7E 100%);
            background-attachment:fixed}
        html[data-theme="dark"] body::before{background:radial-gradient(circle,rgba(246,168,200,.50),rgba(246,168,200,0) 68%)}
        html[data-theme="dark"] body::after{background:radial-gradient(circle,rgba(0,190,255,.45),rgba(0,190,255,0) 68%)}
        html[data-theme="dark"] .glass-surface,html[data-theme="dark"] nav.mainnav{
            background:linear-gradient(155deg,rgba(255,255,255,.30),rgba(255,255,255,.16));
            border-color:rgba(255,255,255,.42);
            box-shadow:0 20px 48px rgba(10,44,70,.30),inset 0 1px 0 rgba(255,255,255,.35)}
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat{
            background:linear-gradient(155deg,rgba(255,255,255,.26),rgba(255,255,255,.14));
            border-color:rgba(255,255,255,.38)}
        html[data-theme="dark"] .card:hover,html[data-theme="dark"] .stat:hover{border-color:rgba(255,255,255,.6)}
        html[data-theme="dark"] header .brand-text{color:#fff}
        html[data-theme="dark"] nav.mainnav a,html[data-theme="dark"] nav.mainnav .nav-toggle{color:#EFF7FC}
        html[data-theme="dark"] nav.mainnav a svg,html[data-theme="dark"] nav.mainnav .nav-toggle svg{
            background:rgba(255,255,255,.22);border-color:rgba(255,255,255,.40)}
        html[data-theme="dark"] nav.mainnav a:hover,html[data-theme="dark"] nav.mainnav .nav-toggle:hover{
            background:rgba(255,255,255,.20);color:#fff}
        html[data-theme="dark"] .bell,html[data-theme="dark"] .logout,
        html[data-theme="dark"] .theme-toggle,html[data-theme="dark"] .header-search{
            background:rgba(255,255,255,.22);color:#fff;border-color:rgba(255,255,255,.40)}
        html[data-theme="dark"] .bell:hover,html[data-theme="dark"] .logout:hover,
        html[data-theme="dark"] .theme-toggle:hover,html[data-theme="dark"] .header-search:hover{
            background:rgba(255,255,255,.34)}
        html[data-theme="dark"] .btn.ghost{background:rgba(255,255,255,.20);color:#fff;border-color:rgba(255,255,255,.42)}
        html[data-theme="dark"] .btn.ghost:hover{background:rgba(255,255,255,.32)}
        html[data-theme="dark"] input,html[data-theme="dark"] select,html[data-theme="dark"] textarea{
            background:rgba(18,52,78,.55);border-color:rgba(255,255,255,.36);color:#fff}
        html[data-theme="dark"] input::placeholder,html[data-theme="dark"] textarea::placeholder{color:#BCD6E6}
        html[data-theme="dark"] label{color:#EFF7FC}
        html[data-theme="dark"] .nav-sub a{background:rgba(255,255,255,.20);color:#fff}
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell .nav-sub{
                background:linear-gradient(155deg,rgba(96,140,172,.94),rgba(64,108,142,.94));
                border-color:rgba(255,255,255,.42)}
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary.active,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary.active{color:#fff}
        }
        @media (min-width:1100px){
            html[data-theme="dark"] body.app-shell nav.mainnav{
                background:linear-gradient(155deg,rgba(255,255,255,.28),rgba(255,255,255,.15));
                border-color:rgba(255,255,255,.42)}
            html[data-theme="dark"] body.app-shell nav.mainnav a.active,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.active{
                background:rgba(255,255,255,.94);color:#0A2E47}
        }
        @media (max-width:560px){
            header .bell{display:none}
            header .brand-text{font-size:16px}
            header .brand-text small{letter-spacing:.07em}
        }

        /* ============================================================
           NAV v5 — Dashboard beranda + Settings.
           Menu Lainnya terlihat jelas (grid pill wrap, bukan scroll
           menyamping); Audit/Cadangan/Sesi/Reminder/Password hanya
           di Settings. Kartu menu Dashboard & Settings premium.
           ============================================================ */
        .menu-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(300px,100%),1fr));gap:14px;margin:14px 0}
        .menu-card{display:flex;align-items:center;gap:14px;padding:18px 20px;border-radius:26px;
            text-decoration:none;color:var(--ink);
            background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.70));
            border:1px solid rgba(255,255,255,.95);
            box-shadow:0 14px 34px rgba(0,92,155,.11),inset 0 1px 0 #fff;
            transition:transform .25s var(--ease),box-shadow .25s var(--ease)}
        .menu-card:hover{transform:translateY(-3px);color:var(--ink);
            box-shadow:0 20px 42px rgba(0,92,155,.17),inset 0 1px 0 #fff}
        .menu-icon{flex:0 0 auto;width:52px;height:52px;border-radius:50%;display:grid;place-items:center;
            color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);
            box-shadow:0 10px 22px rgba(0,140,220,.34),inset 0 1px 0 rgba(255,255,255,.55)}
        .menu-icon svg{width:25px;height:25px}
        .menu-text{flex:1 1 auto;min-width:0}
        .menu-text strong{display:block;font-size:15.5px;font-weight:700;color:var(--navy);letter-spacing:-.01em}
        .menu-text small{display:block;font-size:12.5px;color:var(--muted);margin-top:2px;line-height:1.4}
        .menu-arrow{flex:0 0 auto;font-size:24px;font-weight:600;color:var(--azure-deep);line-height:1}
        .dash-stats{grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr))}
        html[data-theme="dark"] .menu-card{
            background:linear-gradient(155deg,rgba(58,98,128,.80),rgba(40,74,100,.66));
            border-color:rgba(190,228,250,.36);color:#EFF7FC}
        html[data-theme="dark"] .menu-card:hover{color:#fff}
        html[data-theme="dark"] .menu-text strong{color:#fff}
        html[data-theme="dark"] .menu-text small{color:#C9DEEA}
        html[data-theme="dark"] .menu-arrow{color:#BDE9FF}
        @media (max-width:1099px){
            /* Panel Lainnya: semua menu terlihat, pill wrap rapi */
            body.app-shell .nav-sub{flex-wrap:wrap;overflow-y:auto;gap:8px;padding:16px}
            body.app-shell .nav-sub a{flex:1 1 calc(50% - 4px);justify-content:center;text-align:center;
                padding:12px 10px;font-size:13px;font-weight:600;border-radius:999px;
                background:rgba(255,255,255,.92);border:1px solid rgba(0,105,170,.14);color:var(--navy)}
            body.app-shell .nav-sub a.active{background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff;border-color:transparent}
            body.app-shell .nav-sub .nav-hint{flex:1 1 100%;justify-content:center;text-align:center;white-space:normal}
            .dash-stats{grid-template-columns:repeat(2,1fr);gap:10px}
            .dash-stats .stat{padding:16px 14px;border-radius:22px}
            .dash-stats .stat .label{font-size:9.5px;letter-spacing:.08em}
            .dash-stats .stat .value{font-size:19px;overflow-wrap:anywhere}
            .menu-card{padding:16px}
            .menu-icon{width:48px;height:48px}
        }
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell .nav-sub a{
                background:rgba(255,255,255,.20);border-color:rgba(255,255,255,.36);color:#fff}
            html[data-theme="dark"] body.app-shell .nav-sub a.active{
                background:linear-gradient(145deg,#2EBDFF,#0086D6);color:#fff}
        }

        /* Spacing kiri profesional: header, eyebrow, judul,
           deskripsi, stat & kartu sejajar satu garis kiri dengan
           padding konsisten, tidak mepet tepi. */
        .page-head-text{min-width:0}
        .page-head .eyebrow{margin-left:2px}
        @media (min-width:1100px){
            body.app-shell main{padding:44px 48px 84px}
            body.app-shell .nav-sub .nav-hint{white-space:normal;line-height:1.45;padding:8px 14px}
            body.app-shell .nav-sub a{white-space:normal;line-height:1.4}
        }
        @media (max-width:1099px){
            body.app-shell header{width:calc(100% - 36px);padding:12px 16px}
            body.app-shell main{padding:24px 18px calc(128px + env(safe-area-inset-bottom))}
            body.app-shell nav.mainnav{left:18px;right:18px}
            body.app-shell .nav-sub{left:18px;right:18px}
            .page-head{margin-bottom:18px}
        }
        @media (max-width:400px){
            body.app-shell header{width:calc(100% - 32px)}
            body.app-shell main{padding-left:16px;padding-right:16px}
            body.app-shell nav.mainnav{left:16px;right:16px}
            body.app-shell .nav-sub{left:16px;right:16px}
        }
        /* ============================================================
           MENU v6 — ikon lingkaran kaca semua menu, panel Lainnya
           grid rapi + backdrop, editor Menu Utama di Settings.
           Menu utama per user (maks 4 + Lainnya).
           ============================================================ */
        .nav-icon{flex:0 0 auto;width:42px;height:42px;border-radius:50%;
            display:inline-grid;place-items:center;color:var(--azure-deep);
            background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.55));
            border:1px solid rgba(255,255,255,.95);
            box-shadow:0 8px 20px rgba(0,92,155,.13),inset 0 1px 0 #fff}
        .nav-icon svg{width:20px;height:20px}
        nav.mainnav a.active .nav-icon,nav.mainnav .nav-toggle.active .nav-icon{
            color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);border-color:transparent;
            box-shadow:0 10px 22px rgba(0,140,220,.36),inset 0 1px 0 rgba(255,255,255,.55)}
        .nav-backdrop{position:fixed;inset:0;z-index:58;display:none;
            background:rgba(6,42,72,.30);backdrop-filter:blur(6px) saturate(1.2);
            -webkit-backdrop-filter:blur(6px) saturate(1.2)}
        .nav-backdrop.show{display:block}
        /* Panel Lainnya: grid ikon, tidak menimpa konten secara jelek */
        body.app-shell .nav-sub#nav-lainnya{padding:16px}
        .more-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;width:100%}
        body.app-shell .nav-sub .more-grid a.more-item{flex:none;justify-content:flex-start}
        .more-item{display:flex;flex-direction:column;align-items:center;gap:8px;
            padding:16px 8px 13px;border-radius:22px;text-align:center;
            text-decoration:none;color:var(--navy);font-size:12.5px;font-weight:650;line-height:1.3;
            background:linear-gradient(155deg,rgba(255,255,255,.92),rgba(255,255,255,.68));
            border:1px solid rgba(255,255,255,.95);
            box-shadow:0 10px 26px rgba(0,92,155,.10),inset 0 1px 0 #fff}
        .more-item:hover{color:var(--navy);transform:translateY(-2px)}
        .more-item.active{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);border-color:transparent}
        .more-item.active .nav-icon{color:#fff;background:rgba(255,255,255,.22);border-color:rgba(255,255,255,.4);box-shadow:none}
        .more-hint{grid-column:1/-1;text-align:center;color:var(--muted);font-size:12.5px;
            line-height:1.5;padding:4px 8px 2px}
        .more-hint a{color:var(--azure-deep);font-weight:700;text-decoration:none}
        /* Editor Menu Utama (Settings) */
        .menu-editor-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(230px,100%),1fr));gap:10px;margin:14px 0}
        .menu-editor-item{display:flex;align-items:center;gap:12px;padding:13px 15px;cursor:pointer;
            border-radius:22px;background:linear-gradient(155deg,rgba(255,255,255,.85),rgba(255,255,255,.60));
            border:1.5px solid rgba(0,105,170,.14);transition:border-color .2s var(--ease),box-shadow .2s var(--ease)}
        .menu-editor-item input{position:absolute;opacity:0;pointer-events:none}
        .menu-editor-item.checked{border-color:var(--azure);
            box-shadow:0 12px 28px rgba(0,140,220,.18),inset 0 1px 0 #fff}
        .menu-editor-item.checked .nav-icon{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6);border-color:transparent}
        .menu-editor-item:has(input:disabled){opacity:.45;cursor:not-allowed}
        .menu-editor-text{flex:1 1 auto;min-width:0}
        .menu-editor-text strong{display:block;font-size:14.5px;font-weight:700;color:var(--navy)}
        .menu-editor-text small{display:block;font-size:12px;color:var(--muted);margin-top:1px}
        .menu-editor-check{flex:0 0 auto;width:26px;height:26px;border-radius:50%;
            display:grid;place-items:center;font-size:14px;font-weight:800;color:transparent;
            background:rgba(0,105,170,.10)}
        .menu-editor-item.checked .menu-editor-check{color:#fff;background:linear-gradient(145deg,#2EBDFF,#0086D6)}
        html[data-theme="dark"] .nav-icon{color:#BDE9FF;
            background:linear-gradient(155deg,rgba(255,255,255,.22),rgba(255,255,255,.10));
            border-color:rgba(190,228,250,.36);box-shadow:none}
        html[data-theme="dark"] .more-item{color:#EFF7FC;
            background:linear-gradient(155deg,rgba(58,98,128,.85),rgba(40,74,100,.72));
            border-color:rgba(190,228,250,.32);box-shadow:none}
        html[data-theme="dark"] .more-item:hover{color:#fff}
        html[data-theme="dark"] .more-hint{color:#C9DEEA}
        html[data-theme="dark"] .more-hint a{color:#BDE9FF}
        html[data-theme="dark"] .menu-editor-item{
            background:linear-gradient(155deg,rgba(58,98,128,.80),rgba(40,74,100,.66));
            border-color:rgba(190,228,250,.30)}
        html[data-theme="dark"] .menu-editor-text strong{color:#fff}
        html[data-theme="dark"] .menu-editor-text small{color:#C9DEEA}
        @media (min-width:1100px){
            /* Sidebar: ikon kaca + label sejajar, panel Lainnya grid 2 kolom */
            body.app-shell nav.mainnav .nav-scroll a,
            body.app-shell nav.mainnav .nav-scroll .nav-toggle{gap:12px}
            .more-grid{grid-template-columns:repeat(2,1fr)}
            body.app-shell .nav-sub#nav-lainnya{padding:10px 4px 4px;margin:0}
            .nav-backdrop{display:none!important}
        }
        @media (max-width:1099px){
            body.app-shell nav.mainnav .nav-icon{width:40px;height:40px}
            body.app-shell .nav-sub#nav-lainnya{
                max-height:calc(100dvh - 150px);overflow-y:auto;border-radius:28px}
        }

        /* ============================================================
           PENCARIAN LIVE — overlay seperti Instagram: klik ikon
           search di header, panel muncul di tempat, ketik langsung
           hasil tampil tanpa pindah halaman / tombol Cari.
           ============================================================ */
        .live-search{position:fixed;inset:0;z-index:90;display:none}
        .live-search.open{display:block}
        .live-search-backdrop{position:absolute;inset:0;background:rgba(6,42,72,.34);
            backdrop-filter:blur(7px) saturate(1.25);-webkit-backdrop-filter:blur(7px) saturate(1.25);
            animation:liveSearchFade .22s var(--ease)}
        .live-search-panel{position:relative;max-width:640px;margin:18px auto 0;
            width:calc(100% - 36px);animation:liveSearchDrop .28s var(--ease)}
        @keyframes liveSearchFade{from{opacity:0}to{opacity:1}}
        @keyframes liveSearchDrop{from{opacity:0;transform:translateY(-14px) scale(.985)}to{opacity:1;transform:none}}
        .live-search-bar{display:flex;align-items:center;gap:10px;padding:8px 8px 8px 18px;
            border-radius:999px;background:rgba(255,255,255,.94);
            border:1px solid rgba(255,255,255,.95);
            box-shadow:0 22px 52px rgba(0,72,128,.28),inset 0 1px 0 #fff}
        .live-search-bar>svg{flex:0 0 auto;width:20px;height:20px;color:var(--azure-deep)}
        .live-search-bar input{flex:1 1 auto;min-width:0;border:0!important;outline:0!important;
            background:transparent!important;box-shadow:none!important;
            font:inherit;font-size:16px;font-weight:600;color:var(--navy);padding:9px 0}
        .live-search-bar input::placeholder{color:#7E97A9;font-weight:500}
        .live-search-bar input::-webkit-search-cancel-button{-webkit-appearance:none}
        .live-search-clear{flex:0 0 auto;width:34px;height:34px;border:0;border-radius:50%;
            display:none;place-items:center;cursor:pointer;font-size:17px;line-height:1;
            background:rgba(0,105,170,.10);color:var(--navy)}
        .live-search-clear.show{display:grid}
        .live-search-cancel{flex:0 0 auto;border:0;cursor:pointer;font:inherit;
            font-size:14.5px;font-weight:700;color:#fff;padding:11px 18px;border-radius:999px;
            background:linear-gradient(145deg,#2EBDFF,#0086D6);
            box-shadow:0 10px 22px rgba(0,140,220,.34),inset 0 1px 0 rgba(255,255,255,.55)}
        .live-search-results{margin-top:12px;border-radius:28px;overflow:hidden auto;
            max-height:calc(100dvh - 128px);background:rgba(255,255,255,.94);
            border:1px solid rgba(255,255,255,.95);
            box-shadow:0 26px 60px rgba(0,72,128,.26),inset 0 1px 0 #fff;
            backdrop-filter:blur(18px) saturate(1.3);-webkit-backdrop-filter:blur(18px) saturate(1.3)}
        .live-search-results:empty{display:none}
        .live-search-hint{padding:20px 22px;color:var(--muted);font-size:14px;line-height:1.55}
        .live-search-group{padding:14px 10px 6px}
        .live-search-group+.live-search-group{border-top:1px solid rgba(0,105,170,.09)}
        .live-search-group-label{padding:0 12px 8px;font-size:11px;font-weight:800;
            letter-spacing:.14em;text-transform:uppercase;color:var(--azure-deep)}
        .live-search-item{display:flex;align-items:center;gap:13px;padding:10px 12px;
            border-radius:18px;text-decoration:none;color:var(--ink)}
        .live-search-item:hover,.live-search-item.selected{background:rgba(0,170,255,.10);color:var(--ink)}
        .live-search-avatar{flex:0 0 auto;width:44px;height:44px;border-radius:50%;
            display:grid;place-items:center;color:#fff;font-size:16px;font-weight:800;
            background:linear-gradient(145deg,#2EBDFF,#0086D6);
            box-shadow:0 8px 18px rgba(0,140,220,.30),inset 0 1px 0 rgba(255,255,255,.55)}
        .live-search-text{flex:1 1 auto;min-width:0}
        .live-search-text strong{display:block;font-size:15px;font-weight:700;color:var(--navy);
            white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .live-search-text small{display:block;font-size:12.5px;color:var(--muted);margin-top:1px;
            white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .live-search-arrow{flex:0 0 auto;font-size:20px;font-weight:600;color:var(--azure-deep)}
        html[data-theme="dark"] .live-search-backdrop{background:rgba(10,34,54,.48)}
        html[data-theme="dark"] .live-search-bar,
        html[data-theme="dark"] .live-search-results{
            background:linear-gradient(155deg,rgba(58,98,128,.94),rgba(40,74,100,.92));
            border-color:rgba(190,228,250,.36)}
        html[data-theme="dark"] .live-search-bar input{color:#fff}
        html[data-theme="dark"] .live-search-bar input::placeholder{color:#A9C6D8}
        html[data-theme="dark"] .live-search-bar>svg{color:#BDE9FF}
        html[data-theme="dark"] .live-search-clear{background:rgba(255,255,255,.18);color:#fff}
        html[data-theme="dark"] .live-search-hint{color:#C9DEEA}
        html[data-theme="dark"] .live-search-group+.live-search-group{border-top-color:rgba(190,228,250,.18)}
        html[data-theme="dark"] .live-search-group-label{color:#BDE9FF}
        html[data-theme="dark"] .live-search-item{color:#EFF7FC}
        html[data-theme="dark"] .live-search-item:hover,
        html[data-theme="dark"] .live-search-item.selected{background:rgba(255,255,255,.14);color:#fff}
        html[data-theme="dark"] .live-search-text strong{color:#fff}
        html[data-theme="dark"] .live-search-text small{color:#C9DEEA}
        html[data-theme="dark"] .live-search-arrow{color:#BDE9FF}
        @media (max-width:1099px){
            .live-search-panel{margin-top:12px;width:calc(100% - 24px)}
            .live-search-results{max-height:calc(100dvh - 112px);border-radius:24px}
            .live-search-cancel{padding:11px 15px}
        }
        @media print{.live-search{display:none!important}}

        /* PREMIUM v7 — tanpa 3D: glass blur, hover lift, animasi
           masuk halus, shimmer skeleton, progres kursi. Cepat
           dibaca, tidak pusing lembur, reduced-motion dihormati. */
        @keyframes premiumIn{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
        @keyframes shimmer{from{background-position:200% 0}to{background-position:-200% 0}}
        @keyframes seatFill{from{width:0}to{width:var(--seat-pct,0%)}}
        @keyframes elenaFloat{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
        main .page-head,main .grid,main .menu-grid,main .card,main h2{animation:premiumIn .55s var(--ease) both}
        main .menu-grid{animation-delay:.06s} main .card{animation-delay:.1s}
        .card,.stat,.menu-card{backdrop-filter:blur(16px) saturate(165%);-webkit-backdrop-filter:blur(16px) saturate(165%);
            transition:transform .28s var(--ease),box-shadow .28s var(--ease),border-color .28s var(--ease)}
        @media (hover:hover){
            .card:hover,.stat:hover,.menu-card:hover{transform:translateY(-4px);
                box-shadow:0 24px 48px rgba(0,92,155,.18),inset 0 1px 0 #fff;border-color:rgba(255,255,255,.95)}
            .menu-card:hover .menu-icon{transform:scale(1.06)}
            .btn:hover{transform:translateY(-2px)}
        }
        .menu-icon{transition:transform .28s var(--ease)}
        .btn{transition:transform .22s var(--ease),box-shadow .22s var(--ease),background .22s var(--ease)}
        .btn:active,.menu-card:active{transform:translateY(0) scale(.985)}
        .skeleton{border-radius:22px;min-height:96px;
            background:linear-gradient(100deg,rgba(255,255,255,.55) 40%,rgba(255,255,255,.95) 50%,rgba(255,255,255,.55) 60%);
            background-size:200% 100%;animation:shimmer 1.4s linear infinite}
        html[data-theme="dark"] .skeleton{
            background:linear-gradient(100deg,rgba(255,255,255,.10) 40%,rgba(255,255,255,.28) 50%,rgba(255,255,255,.10) 60%);
            background-size:200% 100%}
        .seat-progress{margin-top:14px}
        .seat-progress-head{display:flex;justify-content:space-between;gap:12px;font-size:12.5px;color:var(--muted);margin-bottom:7px}
        .seat-progress-head b{color:var(--navy);font-variant-numeric:tabular-nums}
        html[data-theme="dark"] .seat-progress-head b{color:#fff}
        .seat-track{height:10px;border-radius:999px;overflow:hidden;background:rgba(0,105,170,.14);
            box-shadow:inset 0 1px 3px rgba(0,70,120,.18)}
        html[data-theme="dark"] .seat-track{background:rgba(255,255,255,.18)}
        .seat-fill{height:100%;width:var(--seat-pct,0%);border-radius:999px;
            background:linear-gradient(90deg,var(--azure),#2EBDFF 55%,var(--pink));
            box-shadow:0 2px 10px rgba(0,170,255,.45);animation:seatFill .9s var(--ease) both}
        .seat-fill.nearly-full{background:linear-gradient(90deg,#FFBC11,#FF8A5B)}
        .elena-avatar,.elena-float{animation:elenaFloat 4.5s ease-in-out infinite}
        /* Tombol Keluar sidebar: tidak melebar keluar panel.
           Desktop: ikon-ikon sebaris, Keluar full-width di bawahnya,
           nama terpotong ellipsis di dalam tombol, bukan meluber. */
        body.app-shell .logout{max-width:100%;box-sizing:border-box;overflow:hidden}
        body.app-shell .logout svg{flex:0 0 auto}
        body.app-shell .logout .logout-name{min-width:0;overflow:hidden;
            text-overflow:ellipsis;white-space:nowrap}
        @media (min-width:1100px){
            body.app-shell .header-actions{flex-wrap:wrap;gap:8px}
            body.app-shell .header-actions form{flex:1 1 100%;min-width:0;margin:0}
            body.app-shell header .logout{display:flex;width:100%;min-width:0;
                justify-content:center;padding:10px 12px}
        }
        @media (prefers-reduced-motion:reduce){
            *,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;
                transition-duration:.01ms!important;scroll-behavior:auto!important}
            .card:hover,.stat:hover,.menu-card:hover,.btn:hover{transform:none}
        }
        @media print{.seat-fill{animation:none}}

        /* ============================================================
           BATCH2 v8 — shell/UX: sidebar desktop tidak tumpang tindih,
           panel Lainnya HP bisa scroll, kontras AA, header HP ringkas,
           sidebar desktop menampilkan semua menu (dock HP tetap
           4 menu pilihan user + Lainnya).
           ============================================================ */
        .sr-only{position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;
            overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0}
        /* Kontras: putih di atas #00AAFF hanya 2,56:1. Tombol utama
           memakai azure gelap (putih 4,66–6,48:1); #00AAFF tetap
           aksen dekoratif (border/ikon besar), bukan latar teks. */
        .btn{background:linear-gradient(145deg,#0077CC,#00629E)}
        .btn:hover{background:linear-gradient(145deg,#00629E,#00527F)}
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
        .live-search-cancel,.live-search-avatar,.menu-icon,.header-search.active,
        nav.mainnav a.active .nav-icon,nav.mainnav .nav-toggle.active .nav-icon,
        .more-item.active,.menu-editor-item.checked .nav-icon,
        .menu-editor-item.checked .menu-editor-check{
            background:linear-gradient(145deg,#0077CC,#00629E)}
        html[data-theme="dark"] .eyebrow{color:#FFC2D9}
        html[data-theme="dark"] .eyebrow::before{background:linear-gradient(90deg,#FFC2D9,transparent)}
        html[data-theme="dark"] input::placeholder,
        html[data-theme="dark"] textarea::placeholder{color:#E3F1F9;opacity:1}
        html[data-theme="dark"] .live-search-bar input::placeholder{color:#D7EAF5;opacity:1}
        html[data-theme="dark"] a{color:#BDE9FF}
        /* Menu tambahan hanya untuk sidebar desktop. */
        .sidebar-extra,.sidebar-section{display:none!important}
        @media (min-width:1100px){
            /* Header tingginya dikunci: nav mulai di bawahnya dengan
               jarak pasti (dulu top:196px menebak tinggi header yang
               berubah mengikuti logo/nama, jadi bisa tumpang tindih). */
            body.app-shell header{height:176px;padding:18px;gap:12px;overflow:hidden}
            body.app-shell header .brand{flex-direction:column;align-items:flex-start;gap:8px;min-width:0}
            body.app-shell header .brand-logo{height:28px;max-width:150px}
            body.app-shell header .brand-text{font-size:19px;white-space:nowrap}
            body.app-shell .header-actions{order:initial;margin-top:auto;flex-wrap:nowrap;
                justify-content:flex-start;gap:8px;width:100%}
            body.app-shell .header-search,body.app-shell .theme-toggle,
            body.app-shell .bell{width:40px;height:40px}
            body.app-shell .header-actions form{flex:1 1 auto;min-width:0;margin:0}
            body.app-shell header .logout{display:flex;width:100%;min-width:0;justify-content:center;
                padding:10px 8px;font-size:12.5px}
            body.app-shell .logout .logout-name{display:none}
            body.app-shell nav.mainnav{top:206px;bottom:18px;overflow-y:auto;overflow-x:hidden;
                overscroll-behavior:contain;scrollbar-width:thin}
            body.app-shell .sidebar-extra{display:inline-flex!important}
            body.app-shell .sidebar-section{display:block!important;margin:14px 12px 4px;
                font-size:10.5px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:var(--muted)}
            html[data-theme="dark"] body.app-shell .sidebar-section{color:#C9DEEA}
            /* Semua menu sudah tampil di sidebar: tombol/panel Lainnya
               (khusus dock HP) tidak dipakai di desktop. */
            body.app-shell .nav-toggle-lainnya{display:none!important}
            body.app-shell .nav-sub{display:none!important}
        }
        @media (max-width:1099px){
            /* Panel Lainnya: tinggi dibatasi dan benar-benar scroll.
               frontend-guard lama memaksa overflow:visible !important
               sehingga panel meluber keluar layar di tablet/HP besar. */
            body.app-shell .nav-sub#nav-lainnya{max-height:min(64dvh,calc(100dvh - 148px));
                overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain;
                -webkit-overflow-scrolling:touch;scrollbar-width:thin}
            /* Aturan lama .dock-more-links{display:contents} tidak
               boleh menghidupkan panel yang sedang tertutup. */
            body.app-shell .nav-sub#nav-lainnya{display:none}
            body.app-shell .nav-sub#nav-lainnya.open{display:block}
            body.app-shell .nav-sub#nav-lainnya{
                background:linear-gradient(155deg,rgba(255,255,255,.97),rgba(240,249,255,.95))}
            /* Kolom grid harus boleh menyusut di bawah lebar label
               terpanjang, kalau tidak panel overflow ke kanan. */
            .more-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
            .more-item{font-size:12px;padding:14px 6px 11px;min-width:0;overflow-wrap:anywhere}
            .more-item>span{min-width:0}
        }
        @media (max-width:340px){
            .more-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
        }
        @media (max-width:1099px){
            html[data-theme="dark"] body.app-shell .nav-sub#nav-lainnya{
                background:linear-gradient(155deg,rgba(58,98,128,.97),rgba(40,74,100,.96))}
        }
        /* Header HP: brand tidak kepotong — lonceng pindah ke
           Lainnya/Dashboard, Keluar jadi ikon saja di layar sempit
           (nama tetap ada di title/aria-label). */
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

        /* ============================================================
           FRONTEND v11 — biru diterangin dikit + poles premium.
           Latar terang lebih airy (azure muda), gelap lembut lebih
           terang; teks tombol tetap kontras AA (gradien azure
           #0077CC→#006BA8, putih >=4,66:1). Spacing/kartu/header/
           dock/panel/invoice/Elena dirapikan tanpa ubah fungsi.
           ============================================================ */
        body{background:
            radial-gradient(860px 480px at 92% -12%,rgba(0,170,255,.16),transparent 62%),
            radial-gradient(680px 440px at -8% 30%,rgba(246,168,200,.14),transparent 62%),
            linear-gradient(160deg,#DDF2FF 0%,#EDF8FF 38%,#F9FDFF 66%,#FFF5F9 100%);
            background-attachment:fixed}
        .glass-surface,header.glass-surface{
            background:linear-gradient(155deg,rgba(255,255,255,.94),rgba(255,255,255,.78));
            border-color:rgba(255,255,255,.95);
            box-shadow:0 18px 44px rgba(0,105,170,.13),inset 0 1px 0 #fff}
        .card,.stat,.menu-card{
            background:linear-gradient(155deg,rgba(255,255,255,.94),rgba(255,255,255,.76));
            border-color:rgba(255,255,255,.95);
            box-shadow:0 16px 40px rgba(0,105,170,.11),inset 0 1px 0 #fff}
        .grid{gap:16px}
        .btn{background:linear-gradient(145deg,#0077CC,#006BA8);
            box-shadow:0 10px 24px rgba(0,119,204,.30),inset 0 1px 0 rgba(255,255,255,.55)}
        .btn:hover{background:linear-gradient(145deg,#006BA8,#005E94)}
        .menu-icon,.live-search-cancel,.live-search-avatar,.header-search.active,
        nav.mainnav a.active .nav-icon,nav.mainnav .nav-toggle.active .nav-icon,
        .more-item.active,.menu-editor-item.checked .nav-icon,
        .menu-editor-item.checked .menu-editor-check{
            background:linear-gradient(145deg,#2EBDFF,#0077CC)}
        .menu-card .menu-arrow{transition:transform .25s var(--ease)}
        @media (hover:hover){.menu-card:hover .menu-arrow{transform:translateX(4px)}}
        input,select,textarea{border-color:rgba(0,105,170,.20)}
        input:focus,select:focus,textarea:focus{border-color:#33BEFF;
            box-shadow:0 0 0 4px rgba(51,190,255,.22)}
        .seat-fill{background:linear-gradient(90deg,#33BEFF,#00AAFF 55%,var(--pink))}
        @media (max-width:1099px){
            body.app-shell nav.mainnav{
                background:linear-gradient(155deg,rgba(255,255,255,.94),rgba(240,249,255,.86));
                border-color:rgba(255,255,255,.95);
                box-shadow:0 20px 48px rgba(0,105,170,.20),inset 0 1px 0 #fff}
            body.app-shell nav.mainnav a.dock-primary.active,
            body.app-shell nav.mainnav .nav-toggle.dock-primary.active{color:#00629E;font-weight:800}
            body.app-shell nav.mainnav a.dock-primary.active .nav-icon,
            body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{
                color:#fff;background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent;
                box-shadow:0 10px 22px rgba(0,140,220,.36),inset 0 1px 0 rgba(255,255,255,.55)}
        }
        html[data-theme="dark"] body{background:
            radial-gradient(860px 480px at 92% -12%,rgba(51,190,255,.28),transparent 62%),
            radial-gradient(680px 440px at -8% 30%,rgba(246,168,200,.20),transparent 62%),
            linear-gradient(160deg,#6FA3C4 0%,#5587AC 42%,#42749B 74%,#4E6E96 100%);
            background-attachment:fixed}
        html[data-theme="dark"] .card,html[data-theme="dark"] .stat,
        html[data-theme="dark"] .menu-card,html[data-theme="dark"] .more-item{
            background:linear-gradient(155deg,rgba(255,255,255,.30),rgba(255,255,255,.17));
            border-color:rgba(255,255,255,.44)}
        html[data-theme="dark"] .glass-surface,html[data-theme="dark"] nav.mainnav{
            background:linear-gradient(155deg,rgba(255,255,255,.32),rgba(255,255,255,.18));
            border-color:rgba(255,255,255,.46)}

        /* ============================================================
           THEME-ANIM v1 — klik mode gelap/terang beranimasi halus.
           Lingkaran menyebar dari tombol (View Transitions) bila
           browser mendukung; fallback transisi warna 550ms lewat
           kelas .theme-animating yang hanya hidup sesaat, jadi
           tidak ada biaya transisi permanen. Ikon bulan/matahari
           berputar lembut. prefers-reduced-motion: ganti seketika.
           ============================================================ */
        .theme-toggle svg{transition:transform .55s var(--ease),opacity .3s var(--ease)}
        .theme-toggle:active svg{transform:rotate(140deg) scale(.82)}
        html.theme-animating body,html.theme-animating .card,html.theme-animating .stat,
        html.theme-animating .menu-card,html.theme-animating .glass-surface,
        html.theme-animating header,html.theme-animating nav.mainnav,
        html.theme-animating .more-item,html.theme-animating .btn,
        html.theme-animating input,html.theme-animating select,html.theme-animating textarea,
        html.theme-animating .badge,html.theme-animating .nav-sub,
        html.theme-animating .live-search-panel,html.theme-animating dialog{
            transition:background-color .55s var(--ease),background .55s var(--ease),
                color .45s var(--ease),border-color .55s var(--ease),
                box-shadow .55s var(--ease),fill .45s var(--ease),stroke .45s var(--ease)}
        html.theme-animating h1,html.theme-animating h2,html.theme-animating h3,
        html.theme-animating p,html.theme-animating span,html.theme-animating strong,
        html.theme-animating small,html.theme-animating a,html.theme-animating label,
        html.theme-animating td,html.theme-animating th,html.theme-animating .muted{
            transition:color .45s var(--ease)}
        ::view-transition-old(root),::view-transition-new(root){
            animation:none;mix-blend-mode:normal}
        ::view-transition-old(root){z-index:1}
        ::view-transition-new(root){z-index:2}
        @media (prefers-reduced-motion:reduce){
            .theme-toggle svg{transition:none}
            .theme-toggle:active svg{transform:none}
            ::view-transition-old(root),::view-transition-new(root){animation:none!important}
        }

        /* ============================================================
           NAV-HP v12 — rapikan header atas + dock bawah di HP
           (screenshot user 27 Des): dock meluber ke kanan karena
           width:100% + left:18px, ikon/label pudar di kaca terang
           mode gelap, spacing header tidak rata. Dock kini grid
           5 kolom sama lebar di dalam layar, ikon lingkaran putih
           pekat dengan glyph azure tegas, label terbaca, safe-area
           atas/bawah dihormati (viewport-fit=cover).
           ============================================================ */
        @media (max-width:1099px){
            body.app-shell header{top:calc(10px + env(safe-area-inset-top));
                margin:calc(10px + env(safe-area-inset-top)) auto 0;
                width:calc(100% - 24px);padding:10px 12px;border-radius:24px;gap:10px}
            body.app-shell header .brand{gap:8px;flex:1 1 auto;min-width:0}
            body.app-shell header .brand-text{font-size:15.5px;line-height:1.15}
            body.app-shell header .brand-text small{font-size:8.5px;letter-spacing:.13em;margin-top:2px}
            body.app-shell .header-actions{gap:6px;flex:0 0 auto}
            body.app-shell .header-search,body.app-shell .theme-toggle,
            body.app-shell .bell,body.app-shell .logout{
                width:40px;height:40px;min-height:40px;padding:0;flex:0 0 auto;
                display:inline-grid;place-items:center;border-radius:50%;
                background:#fff;color:#0A2E47;border:1px solid rgba(0,105,170,.14);
                box-shadow:0 4px 14px rgba(0,92,155,.12),inset 0 1px 0 #fff}
            body.app-shell .header-search svg,body.app-shell .theme-toggle svg,
            body.app-shell .bell svg,body.app-shell .logout svg{width:19px;height:19px}
            body.app-shell .header-search.active{color:#fff;
                background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent}
            body.app-shell nav.mainnav{width:auto;max-width:none;box-sizing:border-box;
                left:12px;right:12px;bottom:calc(10px + env(safe-area-inset-bottom));
                padding:8px 6px;border-radius:26px}
            body.app-shell .nav-scroll{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));
                gap:2px;overflow:visible;padding:0}
            body.app-shell nav.mainnav a.dock-primary,
            body.app-shell nav.mainnav .nav-toggle.dock-primary{
                min-width:0;width:100%;padding:4px 0 2px;gap:3px;border-radius:18px;
                font-size:10.5px;font-weight:600;color:#33566B;background:transparent}
            body.app-shell nav.mainnav .nav-icon{width:40px;height:40px;color:#00629E;
                background:#fff;border:1px solid rgba(0,105,170,.12);
                box-shadow:0 4px 12px rgba(0,92,155,.12),inset 0 1px 0 #fff}
            body.app-shell nav.mainnav .nav-icon svg{width:20px;height:20px;stroke-width:1.9}
            body.app-shell nav.mainnav a.dock-primary.active,
            body.app-shell nav.mainnav .nav-toggle.dock-primary.active{color:#00629E;font-weight:800}
            body.app-shell nav.mainnav a.dock-primary.active .nav-icon,
            body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{color:#fff;
                background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent;
                box-shadow:0 8px 18px rgba(0,140,220,.38),inset 0 1px 0 rgba(255,255,255,.55)}
            body.app-shell .nav-label{max-width:100%;text-align:center}
            body.app-shell .nav-sub#nav-lainnya{left:12px;right:12px;
                bottom:calc(96px + env(safe-area-inset-bottom))}
            body.app-shell main{padding:22px 16px calc(112px + env(safe-area-inset-bottom))}
            /* Mode gelap: header/dock slate pekat supaya ikon dan
               label putih kontras, tidak pudar di kaca putih. */
            html[data-theme="dark"] body.app-shell header,
            html[data-theme="dark"] body.app-shell nav.mainnav{
                background:linear-gradient(155deg,rgba(30,68,98,.94),rgba(20,52,78,.92));
                border-color:rgba(190,228,250,.36);
                box-shadow:0 18px 44px rgba(6,32,52,.42),inset 0 1px 0 rgba(255,255,255,.16)}
            html[data-theme="dark"] body.app-shell header .brand-text{color:#fff}
            html[data-theme="dark"] body.app-shell header .brand-text small{color:#C9DEEA}
            html[data-theme="dark"] body.app-shell .header-search,
            html[data-theme="dark"] body.app-shell .theme-toggle,
            html[data-theme="dark"] body.app-shell .bell,
            html[data-theme="dark"] body.app-shell .logout{
                background:rgba(255,255,255,.16);color:#fff;
                border-color:rgba(190,228,250,.40);box-shadow:none}
            html[data-theme="dark"] body.app-shell .header-search.active{
                background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent}
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary{color:#D7EAF5}
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-icon{color:#BDE9FF;
                background:rgba(255,255,255,.16);border-color:rgba(190,228,250,.36);box-shadow:none}
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary.active,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary.active{color:#fff}
            html[data-theme="dark"] body.app-shell nav.mainnav a.dock-primary.active .nav-icon,
            html[data-theme="dark"] body.app-shell nav.mainnav .nav-toggle.dock-primary.active .nav-icon{
                color:#fff;background:linear-gradient(145deg,#2EBDFF,#0077CC);border-color:transparent}
        }
        @media (max-width:360px){
            body.app-shell header .brand-text{font-size:14px}
            body.app-shell header .brand-text small{display:none}
            body.app-shell nav.mainnav .nav-icon{width:36px;height:36px}
            body.app-shell nav.mainnav a.dock-primary,
            body.app-shell nav.mainnav .nav-toggle.dock-primary{font-size:10px}
        }
    </style>
    @include('partials.frontend-guard')
</head>
<body class="@auth app-shell @endauth">
<header class="glass-surface">
    <div class="brand">
        <img class="brand-logo" src="{{ asset('images/logo-barokah.png') }}" alt="Barokah tour and travel" width="744" height="194" loading="eager" fetchpriority="high" decoding="async" onerror="this.style.display='none'">
        <span class="brand-text">Barokah Manifest<span class="dot">.</span><small>Barokah Tour Indonesia</small></span>
    </div>
    @auth
        @php
            // syncReminders tidak lagi jalan tiap page load: cukup lewat
            // polling badge / halaman notifikasi (di-throttle 15 menit).
            // Notifikasi peserta/pembayaran khusus operasional;
            // akun marketing tidak melihat loncengnya sama sekali.
            $unreadNotifications = auth()->user()->isOperasional()
                ? \App\Models\AdminNotification::unreadCount() : 0;
        @endphp
        <div class="header-actions">
        <a class="header-search {{ request()->routeIs('search.*') ? 'active' : '' }}" href="{{ route('search.index') }}" data-live-search-open aria-haspopup="dialog" aria-label="Cari" title="Cari">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg>
        </a>
        <button type="button" class="theme-toggle" data-theme-toggle aria-label="Ganti mode terang/gelap" title="Mode terang/gelap">
            <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 14.5A8.5 8.5 0 1 1 9.5 3.5a7 7 0 0 0 11 11Z"/></svg>
            <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.4M12 19.1v2.4M2.5 12h2.4M19.1 12h2.4M5 5l1.7 1.7M17.3 17.3 19 19M19 5l-1.7 1.7M6.7 17.3 5 19"/></svg>
        </button>
        
        @if (auth()->user()->isOperasional())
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
    <div class="header-actions"><button type="button" class="theme-toggle" data-theme-toggle aria-label="Ganti mode terang/gelap" title="Mode terang/gelap">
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
            <div class="live-search-bar">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg>
                <input type="search" id="live-search-input" autocomplete="off" autocapitalize="off" spellcheck="false"
                       placeholder="{{ auth()->user()->isOperasional() ? 'Cari trip, peserta, nomor WA, invoice…' : 'Cari konten atau ide…' }}"
                       aria-label="Kata kunci pencarian">
                <button type="button" class="live-search-clear" id="live-search-clear" aria-label="Hapus kata kunci">×</button>
                <button type="button" class="live-search-cancel" data-live-search-close>Batal</button>
            </div>
            <div class="live-search-results" id="live-search-results" aria-live="polite"></div>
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
        <div class="nav-scroll">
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
        <div class="nav-sub dock-more-links" id="nav-lainnya" aria-label="Menu lainnya">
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

<main>
    @if (session('success'))
        <div class="flash no-print">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="errors no-print"><div>{{ session('error') }}</div></div>
    @endif
    @if ($errors->any())
        <div class="errors no-print">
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
document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
    btn.dataset.themeBound = '1';
    btn.addEventListener('click', function (event) {
        var root = document.documentElement;
        var dark = root.dataset.theme === 'dark';
        var apply = function () {
            if (dark) { delete root.dataset.theme; }
            else { root.dataset.theme = 'dark'; }
            try { localStorage.setItem('manifest-theme-v2', dark ? 'light' : 'dark'); } catch (e) {}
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
    if (!overlay || !input || !results) return;
    var endpoint = @json(route('search.live'));
    var timer = null, controller = null, lastQuery = '', selected = -1;

    function hint(text) {
        results.textContent = '';
        var p = document.createElement('p');
        p.className = 'live-search-hint';
        p.textContent = text;
        results.appendChild(p);
    }
    function open() {
        overlay.hidden = false;
        overlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        if (!input.value.trim()) {
            hint('Ketik minimal 2 huruf, hasil langsung muncul di sini.');
        }
        setTimeout(function () { input.focus(); input.select(); }, 30);
    }
    function close() {
        overlay.classList.remove('open');
        overlay.hidden = true;
        document.body.style.overflow = '';
        if (controller) controller.abort();
    }
    document.querySelectorAll('[data-live-search-open]').forEach(function (el) {
        el.addEventListener('click', function (e) { e.preventDefault(); open(); });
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
        groups.forEach(function (group) {
            var box = document.createElement('div');
            box.className = 'live-search-group';
            var label = document.createElement('div');
            label.className = 'live-search-group-label';
            label.textContent = group.label;
            box.appendChild(label);
            group.items.forEach(function (item) {
                var a = document.createElement('a');
                a.className = 'live-search-item';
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
            selected = e.key === 'ArrowDown'
                ? Math.min(selected + 1, items.length - 1)
                : Math.max(selected - 1, 0);
            items.forEach(function (el, i) {
                el.classList.toggle('selected', i === selected);
            });
            items[selected].scrollIntoView({block: 'nearest'});
        } else if (e.key === 'Enter' && selected >= 0) {
            e.preventDefault();
            window.location.href = items[selected].href;
        }
    });
})();
</script>
@endauth
</body>
</html>
