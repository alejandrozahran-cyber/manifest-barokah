<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#041E30">
    <title>@yield('title', 'Barokah Manifest') — Barokah Tour Indonesia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* Barokah Manifest — Premium Apple Glass Biru.
           Vivid Azure #00AAFF → navy, frosted glass, specular highlight,
           orb cahaya elegan, animasi halus. Invoice & denah cetak mandiri,
           tidak memakai layout ini. */
        :root{
            --azure:#00AAFF;--azure-soft:#5AC8FA;--azure-deep:#0077CC;--navy:#041E30;
            --yellow:#FFBC11;--yellow-soft:#FFD34D;--ink:#fff;
            --muted:rgba(235,248,255,.74);--faint:rgba(235,248,255,.52);
            --line:rgba(255,255,255,.34);--line-soft:rgba(255,255,255,.18);
            --glass-top:rgba(255,255,255,.24);--glass-mid:rgba(255,255,255,.13);--glass-low:rgba(255,255,255,.07);
            --ok:#2EE6A8;--warn:#FFBC11;--bad:#FF7A90;
            --radius:28px;--radius-sm:18px;
            --shadow:0 24px 60px rgba(0,16,34,.38),0 4px 18px rgba(0,16,34,.22);
            --spec:inset 0 1px 0 rgba(255,255,255,.55),inset 1px 0 0 rgba(255,255,255,.18),inset 0 -1px 0 rgba(255,255,255,.08);
            --ease:cubic-bezier(.22,1,.36,1);
        }
        *{box-sizing:border-box}
        html{min-height:100%;scroll-behavior:smooth}
        body{
            margin:0;min-height:100vh;position:relative;overflow-x:hidden;color:var(--ink);
            font-family:'Poppins',-apple-system,'SF Pro Display','Segoe UI',system-ui,sans-serif;
            font-size:15px;line-height:1.55;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility;
            background:
                radial-gradient(1100px 620px at 88% -10%,rgba(90,200,250,.55),transparent 60%),
                radial-gradient(820px 520px at 6% 18%,rgba(255,110,199,.34),transparent 62%),
                radial-gradient(760px 500px at 96% 42%,rgba(124,93,250,.36),transparent 64%),
                radial-gradient(700px 460px at 22% 96%,rgba(46,230,168,.30),transparent 62%),
                radial-gradient(720px 460px at 108% 88%,rgba(255,188,17,.24),transparent 60%),
                radial-gradient(560px 380px at 58% 8%,rgba(255,138,101,.22),transparent 62%),
                linear-gradient(148deg,#00AAFF 0%,#0086D6 34%,#005F99 58%,#06334F 82%,#041E30 100%);
            background-attachment:fixed;
        }
        /* Orb cahaya elegan + grain halus */
        body::before,body::after{content:"";position:fixed;border-radius:50%;pointer-events:none;z-index:0;will-change:transform}
        body::before{width:460px;height:460px;top:-190px;right:-110px;filter:blur(90px);
            background:radial-gradient(circle at 35% 35%,rgba(255,211,77,.62),rgba(255,188,17,.18) 55%,transparent 72%);
            animation:orbDrift 22s var(--ease) infinite alternate}
        body::after{width:540px;height:540px;bottom:-210px;left:-170px;filter:blur(100px);
            background:radial-gradient(circle at 40% 40%,rgba(0,229,255,.52),rgba(0,170,255,.16) 55%,transparent 72%);
            animation:orbDrift 28s var(--ease) infinite alternate-reverse}
        .grain{position:fixed;inset:0;z-index:0;pointer-events:none;opacity:.05;mix-blend-mode:overlay;
            background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='2'/%3E%3C/filter%3E%3Crect width='140' height='140' filter='url(%23n)' opacity='.55'/%3E%3C/svg%3E")}
        @keyframes orbDrift{from{transform:translate3d(0,0,0) scale(1)}to{transform:translate3d(-46px,34px,0) scale(1.08)}}
        @keyframes fadeUp{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
        @keyframes shimmer{from{background-position:0 0}to{background-position:200% 0}}
        ::selection{background:rgba(255,188,17,.85);color:#3d2c00}
        ::-webkit-scrollbar{width:10px;height:10px}
        ::-webkit-scrollbar-thumb{background:rgba(255,255,255,.28);border-radius:99px;border:2px solid transparent;background-clip:content-box}
        ::-webkit-scrollbar-track{background:transparent}
        header,main{position:relative;z-index:1}
        .glass-surface{
            background:linear-gradient(150deg,var(--glass-top),var(--glass-mid) 46%,var(--glass-low));
            border:1px solid var(--line);border-radius:var(--radius);
            backdrop-filter:blur(22px) saturate(175%);-webkit-backdrop-filter:blur(22px) saturate(175%);
            box-shadow:var(--shadow),var(--spec);
        }
        header{margin:20px auto 0;max-width:1040px;width:calc(100% - 32px);padding:18px 24px;
            display:flex;align-items:center;justify-content:space-between;gap:16px;animation:fadeUp .7s var(--ease) both}
        header .brand{display:flex;align-items:center;gap:14px;min-width:0}
        header .mark{flex:0 0 auto;width:46px;height:46px;border-radius:15px;display:grid;place-items:center;
            background:linear-gradient(145deg,rgba(255,255,255,.95),rgba(214,242,255,.82));
            box-shadow:0 12px 28px rgba(0,40,80,.32),inset 0 1px 0 #fff;color:#0077CC}
        header .mark svg{width:26px;height:26px}
        header .brand-text{font-weight:800;font-size:22px;line-height:1.12;letter-spacing:-.028em;white-space:nowrap}
        header .brand-text small{display:block;font-weight:500;font-size:11.5px;color:var(--muted);letter-spacing:.14em;text-transform:uppercase;margin-top:3px}
        header .brand .dot{color:var(--yellow)}
        header .brand-logo{height:30px;width:auto;max-width:118px;object-fit:contain;flex:0 0 auto;
            filter:drop-shadow(0 4px 10px rgba(0,20,40,.35))}
        main{max-width:1040px;margin:0 auto;padding:26px 16px 72px}
        main>*{animation:fadeUp .65s var(--ease) both}
        main>*:nth-child(2){animation-delay:.05s}main>*:nth-child(3){animation-delay:.1s}
        main>*:nth-child(4){animation-delay:.15s}main>*:nth-child(5){animation-delay:.2s}
        main>*:nth-child(6){animation-delay:.25s}main>*:nth-child(n+7){animation-delay:.3s}
        .eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:11px;font-weight:700;
            letter-spacing:.22em;text-transform:uppercase;color:var(--yellow-soft);margin:6px 0 2px}
        .eyebrow::before{content:"";width:22px;height:2px;border-radius:2px;background:linear-gradient(90deg,var(--yellow),transparent)}
        h1{font-size:clamp(29px,4.4vw,40px);font-weight:800;letter-spacing:-.035em;line-height:1.08;margin:6px 0 6px;
            text-shadow:0 3px 26px rgba(0,24,48,.42)}
        h2{font-size:19px;font-weight:700;letter-spacing:-.018em;margin:30px 0 12px}
        h3{letter-spacing:-.014em}
        .muted{color:var(--muted);font-size:13.5px}
        .card,.stat{padding:22px;margin:14px 0;border-radius:var(--radius);
            background:linear-gradient(150deg,var(--glass-top),var(--glass-mid) 46%,var(--glass-low));
            border:1px solid var(--line);
            backdrop-filter:blur(22px) saturate(175%);-webkit-backdrop-filter:blur(22px) saturate(175%);
            box-shadow:var(--shadow),var(--spec);
            transition:transform .35s var(--ease),border-color .35s var(--ease),box-shadow .35s var(--ease)}
        .card:hover,.stat:hover{border-color:rgba(255,255,255,.52);
            box-shadow:0 30px 70px rgba(0,16,34,.44),0 6px 22px rgba(0,16,34,.24),var(--spec)}
        .stat:hover,.trip-card:hover,.content-card:hover{transform:translateY(-3px)}
        .card.highlight{border-color:rgba(255,211,77,.72);
            background:linear-gradient(150deg,rgba(255,211,77,.22),rgba(255,255,255,.13) 48%,rgba(255,255,255,.07));
            box-shadow:0 24px 60px rgba(120,78,0,.30),var(--spec)}
        .card-title{display:flex;align-items:center;gap:10px;font-size:16.5px;font-weight:700;letter-spacing:-.015em}
        .card-title svg{width:20px;height:20px;color:var(--yellow-soft);flex:0 0 auto}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px}
        .stat{margin:0;padding:20px}
        .stat .label{font-size:11.5px;color:var(--muted);font-weight:600;letter-spacing:.13em;text-transform:uppercase}
        .stat .value{font-size:27px;font-weight:800;letter-spacing:-.028em;margin-top:5px;font-variant-numeric:tabular-nums}
        .stat .value small{font-size:12px;font-weight:500;color:var(--muted)}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:1px solid rgba(255,255,255,.42);
            cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;letter-spacing:-.01em;
            padding:12px 20px;border-radius:999px;color:#fff;text-decoration:none;text-align:center;
            background:linear-gradient(145deg,#33BEFF,#00AAFF 42%,#0077CC);
            box-shadow:0 14px 30px rgba(0,96,170,.42),inset 0 1px 0 rgba(255,255,255,.65),inset 0 -1px 0 rgba(0,60,110,.35);
            transition:transform .25s var(--ease),filter .25s var(--ease),box-shadow .25s var(--ease)}
        .btn:hover{filter:brightness(1.1);transform:translateY(-2px);box-shadow:0 18px 38px rgba(0,96,170,.5),inset 0 1px 0 rgba(255,255,255,.7)}
        .btn:active{transform:translateY(0) scale(.98)}
        .btn:focus-visible,a:focus-visible,button:focus-visible{outline:3px solid rgba(255,211,77,.9);outline-offset:3px}
        .btn.yellow{background:linear-gradient(145deg,#FFE29A,#FFBC11 48%,#F5A400);color:#4a3500;
            box-shadow:0 14px 30px rgba(190,128,0,.4),inset 0 1px 0 rgba(255,255,255,.8)}
        .btn.ghost{background:linear-gradient(150deg,rgba(255,255,255,.26),rgba(255,255,255,.12));color:#fff;
            backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);
            box-shadow:0 10px 24px rgba(0,20,40,.24),var(--spec)}
        .btn.danger{background:linear-gradient(150deg,rgba(255,122,144,.34),rgba(255,122,144,.16));color:#FFE0E7;border-color:rgba(255,122,144,.65)}
        .btn.wa{background:linear-gradient(145deg,#5CF2BC,#25D366 55%,#12B76A);color:#04351b;
            box-shadow:0 14px 30px rgba(18,183,106,.38),inset 0 1px 0 rgba(255,255,255,.65)}
        .btn.small{padding:9px 16px;font-size:13px}
        .btn.block{display:flex;width:100%}
        .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
        .row.between{justify-content:space-between}
        .list-row{padding:12px 0;border-top:1px solid var(--line-soft)}
        label{display:block;font-weight:600;font-size:13px;letter-spacing:.01em;margin:16px 0 6px;color:rgba(255,255,255,.94)}
        input,select,textarea{width:100%;font-family:inherit;font-size:15px;padding:13px 16px;color:#fff;
            border:1px solid var(--line-soft);border-radius:var(--radius-sm);
            background:linear-gradient(160deg,rgba(4,30,48,.30),rgba(255,255,255,.12));
            box-shadow:inset 0 2px 8px rgba(0,20,40,.22),inset 0 1px 0 rgba(255,255,255,.16);
            backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);
            transition:border-color .25s var(--ease),box-shadow .25s var(--ease),background .25s var(--ease)}
        input::placeholder,textarea::placeholder{color:var(--faint)}
        select option{color:#12303f}
        input:focus,select:focus,textarea:focus{outline:none;border-color:rgba(90,200,250,.95);
            background:linear-gradient(160deg,rgba(4,30,48,.22),rgba(255,255,255,.18));
            box-shadow:0 0 0 4px rgba(0,170,255,.28),inset 0 2px 8px rgba(0,20,40,.18)}
        input[type="checkbox"],input[type="radio"]{accent-color:var(--yellow);width:auto;box-shadow:none}
        .badge{display:inline-flex;align-items:center;gap:7px;padding:4px 12px;border-radius:999px;
            font-size:11.5px;font-weight:700;letter-spacing:.02em;border:1px solid transparent;
            backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
            box-shadow:inset 0 1px 0 rgba(255,255,255,.35)}
        .badge::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor;box-shadow:0 0 10px currentColor}
        .badge.belum,.badge.overdue{background:rgba(255,122,144,.26);color:#FFDCE3;border-color:rgba(255,122,144,.58)}
        .badge.dp{background:rgba(255,188,17,.3);color:#FFF0C2;border-color:rgba(255,211,77,.62)}
        .badge.lunas,.badge.posted{background:rgba(46,230,168,.27);color:#D2FFF0;border-color:rgba(46,230,168,.58)}
        .badge.refund,.badge.draft{background:rgba(255,255,255,.19);color:rgba(255,255,255,.9);border-color:var(--line)}
        .badge.scheduled{background:rgba(0,170,255,.36);color:#E1F5FF;border-color:rgba(90,200,250,.7)}
        .progress{height:13px;background:rgba(4,30,48,.34);border:1px solid var(--line-soft);border-radius:99px;overflow:hidden;
            box-shadow:inset 0 2px 6px rgba(0,20,40,.36)}
        .progress>div{height:100%;border-radius:99px;
            background:linear-gradient(90deg,#2EE6A8,#00AAFF,#FFBC11,#2EE6A8);background-size:200% 100%;
            box-shadow:inset 0 1px 0 rgba(255,255,255,.65);animation:shimmer 5s linear infinite;
            transition:width .8s var(--ease)}
        table.cal{width:100%;border-collapse:separate;border-spacing:5px;table-layout:fixed}
        table.cal th{font-size:11px;color:var(--muted);padding:7px 2px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}
        table.cal td{border:1px solid rgba(255,255,255,.24);border-radius:16px;vertical-align:top;height:80px;padding:7px;
            font-size:11px;background:linear-gradient(160deg,rgba(255,255,255,.16),rgba(255,255,255,.07));
            box-shadow:inset 0 1px 0 rgba(255,255,255,.28);transition:transform .25s var(--ease),border-color .25s var(--ease)}
        table.cal td:hover{border-color:rgba(255,255,255,.55);transform:translateY(-2px)}
        table.cal td.today{background:linear-gradient(160deg,rgba(255,211,77,.34),rgba(255,188,17,.14));
            outline:2px solid var(--yellow);outline-offset:-2px;box-shadow:0 10px 26px rgba(190,128,0,.3)}
        table.cal .daynum{font-weight:800;font-size:13px}
        table.cal .chip{display:block;background:linear-gradient(145deg,rgba(51,190,255,.55),rgba(0,119,204,.45));
            border:1px solid rgba(255,255,255,.38);border-radius:10px;padding:3px 8px;margin-top:4px;
            text-decoration:none;color:#fff;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
            box-shadow:inset 0 1px 0 rgba(255,255,255,.4);transition:filter .2s var(--ease)}
        table.cal .chip:hover{filter:brightness(1.18)}
        table.cal .chip.posted{background:linear-gradient(145deg,rgba(46,230,168,.5),rgba(18,183,106,.4))}
        table.cal .chip.overdue{background:linear-gradient(145deg,rgba(255,122,144,.55),rgba(230,70,100,.42))}
        nav.mainnav{position:sticky;top:14px;z-index:40;display:flex;gap:6px;flex-wrap:wrap;
            margin:2px 0 22px;padding:7px;width:fit-content;max-width:100%;border-radius:999px;
            background:linear-gradient(150deg,rgba(255,255,255,.26),rgba(255,255,255,.12));
            border:1px solid var(--line);
            backdrop-filter:blur(24px) saturate(180%);-webkit-backdrop-filter:blur(24px) saturate(180%);
            box-shadow:0 20px 46px rgba(0,16,34,.36),var(--spec)}
        nav.mainnav a{display:inline-flex;align-items:center;gap:8px;font-weight:600;font-size:13.5px;
            text-decoration:none;color:rgba(255,255,255,.92);padding:10px 16px;border-radius:999px;
            transition:background .25s var(--ease),color .25s var(--ease),transform .25s var(--ease)}
        nav.mainnav a svg{width:17px;height:17px;opacity:.92}
        nav.mainnav a:hover{background:rgba(255,255,255,.24);color:#fff;transform:translateY(-1px)}
        nav.mainnav a.active{color:#fff;font-weight:700;
            background:linear-gradient(145deg,#33BEFF,#0077CC);
            box-shadow:0 10px 24px rgba(0,96,170,.46),inset 0 1px 0 rgba(255,255,255,.65)}
        .flash,.errors{border-radius:20px;padding:15px 19px;margin:14px 0;font-weight:600;
            backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);box-shadow:var(--shadow),var(--spec)}
        .flash{background:linear-gradient(150deg,rgba(46,230,168,.32),rgba(46,230,168,.14));border:1px solid rgba(46,230,168,.6);color:#E8FFF5}
        .errors{background:linear-gradient(150deg,rgba(255,122,144,.32),rgba(255,122,144,.14));border:1px solid rgba(255,122,144,.62);color:#FFE7EC}
        .participant{border-top:1px solid var(--line-soft);padding:18px 0}
        .participant:first-of-type{border-top:0}
        .money{display:flex;gap:10px 20px;flex-wrap:wrap;font-size:13px;margin:10px 0 2px;color:var(--muted);font-variant-numeric:tabular-nums}
        .money b{font-size:14.5px;color:#fff}
        details{margin-top:10px}
        summary{cursor:pointer;font-weight:700;color:#FFE9B0;font-size:13px}
        pre.report{white-space:pre-wrap;font-family:inherit;font-size:13.5px;line-height:1.65;color:#fff;
            background:linear-gradient(160deg,rgba(4,30,48,.46),rgba(4,30,48,.28));
            border:1px solid var(--line-soft);border-radius:20px;padding:18px;
            box-shadow:inset 0 2px 12px rgba(0,16,34,.32)}
        a{color:#BDE9FF}
        a:hover{color:#fff}
        .logout{display:inline-flex;align-items:center;gap:8px;color:#fff;cursor:pointer;font-family:inherit;
            font-weight:600;font-size:13px;padding:11px 17px;border-radius:999px;
            background:linear-gradient(150deg,rgba(255,255,255,.28),rgba(255,255,255,.13));
            border:1px solid var(--line);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);
            box-shadow:0 10px 24px rgba(0,20,40,.24),var(--spec);
            transition:background .25s var(--ease),transform .25s var(--ease)}
        .logout:hover{background:rgba(255,255,255,.34);transform:translateY(-1px)}
        .logout svg{width:16px;height:16px}
        .header-actions{display:flex;align-items:center;gap:10px}
        .bell{position:relative;display:inline-grid;place-items:center;width:44px;height:44px;border-radius:999px;
            color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,.42);
            background:linear-gradient(150deg,rgba(255,255,255,.28),rgba(255,255,255,.12));
            backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);
            box-shadow:0 10px 24px rgba(0,20,40,.24),var(--spec);transition:transform .25s var(--ease),background .25s var(--ease)}
        .bell:hover{transform:translateY(-1px);background:rgba(255,255,255,.34)}
        .bell svg{width:20px;height:20px}
        .bell-badge{position:absolute;top:-4px;right:-4px;min-width:20px;height:20px;padding:0 5px;border-radius:999px;
            display:grid;place-items:center;font-size:11px;font-weight:800;color:#4a3500;
            background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400);
            box-shadow:0 6px 14px rgba(190,128,0,.45),inset 0 1px 0 rgba(255,255,255,.85)}
        .nav-badge{display:inline-grid;place-items:center;min-width:19px;height:19px;padding:0 5px;border-radius:999px;
            font-size:11px;font-weight:800;color:#4a3500;background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400)}
        .note{border:1px solid rgba(255,255,255,.30);border-radius:16px;padding:11px 14px;margin-top:9px;
            background:linear-gradient(150deg,rgba(255,255,255,.20),rgba(255,255,255,.08))}
        .note.important{border-color:rgba(255,211,77,.85);
            background:linear-gradient(150deg,rgba(255,211,77,.30),rgba(255,188,17,.10) 55%,rgba(255,255,255,.08));
            box-shadow:0 12px 30px rgba(120,78,0,.28),var(--spec)}
        .note .note-meta{font-size:12px;color:var(--muted);margin-top:4px}
        .badge.important{background:linear-gradient(145deg,#FFE29A,#FFBC11 55%,#F5A400);color:#4a3500;border-color:rgba(255,255,255,.6)}
        .notif{border-top:1px solid var(--line-soft);padding:16px 4px;border-radius:14px}
        .notif.unread{background:linear-gradient(120deg,rgba(0,170,255,.20),rgba(124,93,250,.12) 60%,transparent)}
        .notif .dot{display:inline-block;width:9px;height:9px;border-radius:999px;margin-right:8px;
            background:linear-gradient(145deg,#FFE29A,#FFBC11);box-shadow:0 0 10px rgba(255,188,17,.9)}
        .checkline{display:flex;align-items:center;gap:8px;font-weight:600}
        .checkline input{width:auto}
        .empty{text-align:center;padding:44px 28px;border-style:dashed;border-color:rgba(255,255,255,.42)}
        .empty-icon{width:66px;height:66px;margin:0 auto 16px;border-radius:22px;display:grid;place-items:center;color:var(--yellow-soft);
            background:linear-gradient(150deg,rgba(255,255,255,.3),rgba(255,255,255,.1));
            border:1px solid var(--line);box-shadow:var(--shadow),var(--spec)}
        .empty-icon svg{width:30px;height:30px}
        .empty strong{display:block;font-size:18px;letter-spacing:-.02em;margin-bottom:6px}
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
        /* Kombinasi warna artistik: aurora ribbon + aksen multiwarna elegan */
        .aurora{position:fixed;inset:-22% -12% auto;height:62vh;z-index:0;pointer-events:none;opacity:.55;filter:blur(56px) saturate(150%);
            background:conic-gradient(from 210deg at 62% 38%,transparent 0deg,rgba(0,229,255,.5) 52deg,rgba(124,93,250,.46) 118deg,rgba(255,110,199,.42) 178deg,rgba(255,188,17,.4) 238deg,rgba(46,230,168,.42) 300deg,transparent 352deg);
            animation:auroraDrift 26s var(--ease) infinite alternate}
        @keyframes auroraDrift{from{transform:translate3d(-2.5%,-1.5%,0) rotate(-2deg) scale(1)}to{transform:translate3d(2.5%,2%,0) rotate(2.5deg) scale(1.07)}}
        header.glass-surface{border-image:linear-gradient(120deg,rgba(0,229,255,.85),rgba(124,93,250,.65),rgba(255,110,199,.6),rgba(255,188,17,.8)) 1}
        .eyebrow{background:linear-gradient(92deg,#FFD34D,#FF8A65 38%,#FF6EC7 68%,#5AC8FA);-webkit-background-clip:text;background-clip:text;color:transparent}
        .eyebrow::before{background:linear-gradient(90deg,#FFBC11,#FF6EC7,#7C5DFA,transparent)}
        .stat{position:relative;overflow:hidden}
        .stat::before{content:"";position:absolute;inset:0 0 auto;height:4px;
            background:linear-gradient(90deg,#00E5FF,#2EE6A8,#FFBC11,#FF8A65,#FF6EC7,#7C5DFA)}
        .grid .stat:nth-child(2)::before{background:linear-gradient(90deg,#FF6EC7,#7C5DFA,#00AAFF,#2EE6A8)}
        .grid .stat:nth-child(3)::before{background:linear-gradient(90deg,#FFBC11,#FF8A65,#FF6EC7,#7C5DFA)}
        .grid .stat:nth-child(4)::before{background:linear-gradient(90deg,#2EE6A8,#00E5FF,#00AAFF,#7C5DFA)}
        .grid .stat:nth-child(5)::before{background:linear-gradient(90deg,#7C5DFA,#FF6EC7,#FFBC11,#2EE6A8)}
        .trip-card{position:relative;overflow:hidden}
        .trip-photo{display:block;width:calc(100% + 44px);height:190px;object-fit:cover;margin:-22px -22px 18px;
            border-bottom:1px solid rgba(255,255,255,.4)}
        .trip-hero{position:relative;border-radius:var(--radius);overflow:hidden;margin:14px 0;border:1px solid var(--line);
            box-shadow:var(--shadow),var(--spec)}
        .trip-hero img{display:block;width:100%;height:280px;object-fit:cover}
        .trip-hero::after{content:"";position:absolute;inset:auto 0 0;height:46%;
            background:linear-gradient(180deg,transparent,rgba(4,30,48,.72))}
        .trip-hero .hero-caption{position:absolute;left:22px;bottom:16px;z-index:1;font-weight:800;font-size:21px;letter-spacing:-.02em;
            text-shadow:0 2px 18px rgba(0,16,34,.75)}
        .photo-preview{display:block;max-width:340px;width:100%;height:190px;object-fit:cover;border-radius:18px;
            border:1px solid var(--line);box-shadow:var(--shadow)}
        input[type="file"]{padding:11px 14px}
        input[type="file"]::file-selector-button{font-family:inherit;font-weight:700;font-size:13px;color:#4a3500;cursor:pointer;
            border:1px solid rgba(255,255,255,.6);border-radius:999px;padding:8px 16px;margin-right:12px;
            background:linear-gradient(145deg,#FFE29A,#FFBC11 52%,#F5A400)}
        /* Modal pratinjau invoice */
        dialog.invoice-preview{border:1px solid var(--line);border-radius:28px;padding:0;width:min(920px,94vw);
            max-height:92vh;background:linear-gradient(160deg,rgba(10,64,102,.92),rgba(4,30,48,.96));color:#fff;
            box-shadow:var(--shadow),var(--spec)}
        dialog.invoice-preview::backdrop{background:rgba(2,18,32,.66);backdrop-filter:blur(8px)}
        .invoice-preview-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 22px 12px}
        .invoice-preview-head strong{font-size:18px;letter-spacing:-.02em}
        .invoice-preview-frame{display:block;width:calc(100% - 28px);height:min(68vh,760px);margin:0 14px;border:0;
            border-radius:18px;background:#fff}
        .invoice-preview-actions{display:flex;gap:10px;flex-wrap:wrap;padding:14px 22px 20px}
        @media print{
            header,nav.mainnav,.no-print,.grain,.aurora{display:none!important}
            body{background:#fff;color:#12303f}
            body::before,body::after{display:none}
            main{max-width:100%;padding:0}
            main>*{animation:none}
            .card,.stat{background:#fff;border:1px solid #d9edf7;box-shadow:none;color:#12303f;backdrop-filter:none}
            .muted,.money{color:#5b7a8a}
            .money b,h1{color:#12303f;text-shadow:none}
            pre.report{background:#f7fcff;color:#12303f;box-shadow:none}
            .eyebrow{color:#0077CC}
        }
    </style>
</head>
<body>
<div class="aurora" aria-hidden="true"></div>
<div class="grain" aria-hidden="true"></div>
<header class="glass-surface">
    <div class="brand">
        <img class="brand-logo" src="{{ asset('images/logo-barokah.png') }}" alt="Barokah tour and travel">
        <span class="brand-text">Barokah Manifest<span class="dot">.</span><small>Barokah Tour Indonesia</small></span>
    </div>
    @auth
        @php
            \App\Models\AdminNotification::syncReminders();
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
        <a href="{{ route('invoice-settings.edit') }}" class="{{ request()->routeIs('invoice-settings.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="M9 8h6M9 12h6"/></svg>
            Pengaturan Invoice
        </a>
        <a href="{{ route('marketing.index') }}" class="{{ request()->routeIs('marketing.*') ? 'active' : '' }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m3.5 11 14-5.5v13L3.5 13Z"/><path d="M7 13.2V18a2 2 0 0 0 4 0v-3.4"/><path d="M20.5 9.5a4.4 4.4 0 0 1 0 5"/></svg>
            Digital Marketing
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
