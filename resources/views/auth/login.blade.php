@extends('layouts.app')
@section('title', 'Login')
@section('content')
<style>
  /* ============================================================
     Login Barokah Manifest — premium ringan (HP RAM 4GB lancar).
     Latar gradasi art bersih, maskot berfisika pegas mengikuti
     kursor. Berhasil: Berangkat. Salah: Terkunci + sound meme.
     Tanpa logo di dekat maskot, tanpa doodle, tanpa bumi hologram.
     ============================================================ */
  .login-shell{position:relative;z-index:1;max-width:960px;margin:24px auto;display:grid;
    grid-template-columns:1.06fr .94fr;border-radius:36px;overflow:hidden;
    box-shadow:0 24px 60px rgba(11,60,90,.16),0 0 0 1px rgba(11,60,90,.10),
      inset 0 1px 0 rgba(255,255,255,.9)}
  .login-shell.shake{animation:loginShake .6s cubic-bezier(.36,.07,.19,.97)}
  @keyframes loginShake{10%,90%{transform:translateX(-2px)}20%,80%{transform:translateX(5px)}
    30%,50%,70%{transform:translateX(-9px)}40%,60%{transform:translateX(9px)}}

  .login-hero{position:relative;overflow:hidden;padding:30px 36px 34px;min-height:580px;
    background:
      radial-gradient(120% 90% at 50% -10%,rgba(255,255,255,.9),transparent 55%),
      radial-gradient(90% 70% at 85% 110%,rgba(0,170,255,.16),transparent 60%),
      linear-gradient(168deg,#F4FBFF 0%,#E3F4FE 46%,#CFECFD 100%)}
  /* Cahaya mengikuti kursor + aurora lembut */
  .login-hero::before{content:"";position:absolute;inset:0;pointer-events:none;
    background:radial-gradient(420px circle at var(--mx,50%) var(--my,32%),
      rgba(255,255,255,.75),rgba(0,170,255,.10) 45%,transparent 70%)}
  .login-hero::after{content:"";position:absolute;inset:-40%;pointer-events:none;opacity:.5;
    background:
      radial-gradient(38% 30% at 22% 18%,rgba(94,234,212,.20),transparent 70%),
      radial-gradient(34% 28% at 82% 30%,rgba(0,170,255,.14),transparent 70%),
      radial-gradient(40% 32% at 60% 88%,rgba(255,188,17,.16),transparent 70%);
    }
  @keyframes auroraDrift{from{transform:translate3d(-2%,-1%,0) rotate(-2deg)}
    to{transform:translate3d(2%,2%,0) rotate(2deg)}}
  .login-hero .cloud{position:absolute;z-index:1;background:rgba(255,255,255,.85);
    border-radius:999px}
  .login-hero .cloud::before,.login-hero .cloud::after{content:"";position:absolute;
    background:inherit;border-radius:50%}
  .login-hero .c1{width:200px;height:56px;top:52px;left:-56px}
  .login-hero .c1::before{width:88px;height:88px;top:-42px;left:32px}
  .login-hero .c1::after{width:60px;height:60px;top:-26px;right:20px}
  .login-hero .c2{width:240px;height:64px;top:110px;right:-84px;background:rgba(255,255,255,.65);
}
  .login-hero .c2::before{width:100px;height:100px;top:-48px;left:42px}
  .login-hero .c2::after{width:66px;height:66px;top:-28px;right:28px}
  @keyframes cloudDrift{from{transform:translateX(-10px)}to{transform:translateX(16px)}}

  .login-hero .landscape{position:absolute;left:0;right:0;bottom:0;z-index:1;pointer-events:none}
  .login-hero .landscape svg{display:block;width:100%;height:112px}

  .mascot-stage{position:relative;z-index:2;display:grid;place-items:center;margin-top:2px}
  #login-maskot{height:308px;width:auto;will-change:transform;transform-origin:50% 88%;
    }
  .mascot-shadow{width:190px;height:24px;margin-top:-6px;border-radius:50%;will-change:transform,opacity;
    background:radial-gradient(ellipse,rgba(11,60,90,.28),transparent 68%)}
  .login-hero h2{position:relative;z-index:2;margin:18px 0 7px;color:#0B2B40;font-size:32px;
    line-height:1.15;letter-spacing:-.03em}
  .login-hero h2 .grad{background:linear-gradient(92deg,#0077CC,#00AAFF 60%,#E07B00);
    -webkit-background-clip:text;background-clip:text;color:transparent}
  .login-hero p{position:relative;z-index:2;margin:0;color:#33566B;
    font-size:14.5px;line-height:1.6;max-width:42ch}

  .login-form{position:relative;padding:44px 42px;color:#12303F;display:flex;
    flex-direction:column;justify-content:center;
    background:linear-gradient(168deg,rgba(255,255,255,.97),rgba(230,246,255,.93))}
  .login-form .eyebrow{color:#0077CC}
  .login-form h1{color:#0B2B40;text-shadow:none;margin:4px 0 6px}
  .login-form .muted{color:#5B7A8A}
  .login-form label{color:#23485E}
  .login-form input{color:#12303F;background:#fff;border:1.5px solid #D7E6EE;
    box-shadow:inset 0 1px 4px rgba(0,90,140,.07);transition:border-color .2s,box-shadow .2s,transform .2s}
  .login-form input:focus{border-color:#00AAFF;box-shadow:0 0 0 4px rgba(0,170,255,.18),0 8px 22px rgba(0,140,220,.14);
    transform:translateY(-1px);outline:none}
  .login-form .btn{position:relative;overflow:hidden;width:100%;justify-content:center;
    padding:15px;font-size:16px;border-radius:16px;
    box-shadow:0 14px 30px rgba(0,140,230,.38),inset 0 1px 0 rgba(255,255,255,.55);
    transition:transform .18s cubic-bezier(.22,1,.36,1),box-shadow .18s}
  .login-form .btn:hover{transform:translateY(-2px);box-shadow:0 20px 38px rgba(0,140,230,.45),inset 0 1px 0 rgba(255,255,255,.55)}
  .login-form .btn:active{transform:translateY(0) scale(.985)}
  .login-form .btn::after{content:"";position:absolute;top:0;bottom:0;width:55%;left:-70%;
    background:linear-gradient(100deg,transparent,rgba(255,255,255,.55),transparent);
    transform:skewX(-18deg)}
  @keyframes btnShine{0%,55%{left:-70%}85%,100%{left:130%}}
  .login-form .btn:disabled{opacity:.75;transform:none}
  .login-error{display:none;margin-top:16px;padding:12px 15px;border-radius:14px;font-weight:600;
    font-size:13.5px;color:#8A1F33;background:rgba(255,122,144,.18);border:1px solid rgba(230,70,100,.45)}
  .login-error.show{display:block;animation:errIn .35s cubic-bezier(.22,1,.36,1)}
  @keyframes errIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:none}}

  /* ===== Overlay sinematik: Berangkat / Terkunci ===== */
  .login-overlay{position:fixed;inset:0;z-index:90;display:none;place-items:center;overflow:hidden;
    color:#fff;text-align:center}
  .login-overlay.show{display:grid}
  .login-overlay .flash{position:absolute;inset:0;background:#fff;opacity:0;pointer-events:none;z-index:5}
  .login-overlay.journey{background:linear-gradient(180deg,#8FE0FF 0%,#33BEFF 36%,#00AAFF 60%,#0068B8 100%)}
  .login-overlay.journey .flash{animation:flashOut 2.3s ease-out forwards}
  @keyframes flashOut{0%{opacity:.5}18%{opacity:.16}45%,100%{opacity:0}}
  .login-overlay .scene{position:relative;width:min(860px,94vw);height:380px;
    transform-origin:50% 70%}
  .login-overlay.journey .scene{animation:cameraZoom 2.3s cubic-bezier(.22,1,.36,1) forwards}
  @keyframes cameraZoom{from{transform:scale(.92) translateY(14px)}to{transform:scale(1.06) translateY(0)}}
  .login-overlay .sun{position:absolute;top:6px;right:11%;width:92px;height:92px;border-radius:50%;
    background:radial-gradient(circle,#FFF8D6,#FFD34D 55%,rgba(255,188,17,0) 72%)}
  .login-overlay.journey .sun{animation:sunPulse 2.3s ease-out forwards}
  @keyframes sunPulse{0%{box-shadow:0 0 40px 8px rgba(255,211,77,.35)}
    45%{box-shadow:0 0 110px 42px rgba(255,211,77,.75)}100%{box-shadow:0 0 80px 28px rgba(255,211,77,.55)}}
  .login-overlay .layer{position:absolute;left:-6%;width:112%;bottom:52px;pointer-events:none}
  .login-overlay.journey .layer-back{animation:parallaxSlow 2.3s cubic-bezier(.22,1,.36,1) forwards}
  .login-overlay.journey .layer-front{animation:parallaxFast 2.3s cubic-bezier(.22,1,.36,1) forwards}
  @keyframes parallaxSlow{from{transform:translateX(26px)}to{transform:translateX(-14px)}}
  @keyframes parallaxFast{from{transform:translateX(52px)}to{transform:translateX(-30px)}}
  .login-overlay .sea{position:absolute;left:0;right:0;bottom:0;height:66px;
    background:repeating-linear-gradient(178deg,rgba(255,255,255,.4) 0 3px,transparent 3px 16px),
      linear-gradient(180deg,#1FC2F2,#006FB8)}
  .login-overlay.journey .sea{animation:seaMove 1.1s linear infinite}
  @keyframes seaMove{from{background-position:0 0,0 0}to{background-position:0 16px,0 0}}
  .login-overlay .traveler{position:absolute;bottom:46px;left:-18%;height:205px;width:auto;z-index:3;
    }
  .login-overlay.journey .traveler{animation:berangkat 2.05s cubic-bezier(.45,.05,.25,1) forwards}
  @keyframes berangkat{
    0%{left:-18%;transform:translateY(26px) rotate(-7deg) scale(.94)}
    32%{transform:translateY(-64px) rotate(4deg) scale(1.02)}
    58%{transform:translateY(-30px) rotate(-2deg) scale(1.05)}
    82%{transform:translateY(-52px) rotate(2deg) scale(1.08)}
    100%{left:72%;transform:translateY(-14px) rotate(0) scale(1.1)}}
  .login-overlay .trail{position:absolute;z-index:2;color:#fff;pointer-events:none;
    opacity:0}
  .login-overlay.journey .trail{animation:trailPop 1.15s ease-out forwards}
  @keyframes trailPop{0%{opacity:0;transform:scale(.4) rotate(0)}
    30%{opacity:1}100%{opacity:0;transform:scale(1.5) translateY(-34px) rotate(50deg)}}
  .login-overlay h2{position:relative;z-index:4;margin:6px 0 0;font-size:clamp(32px,5.4vw,48px);
    letter-spacing:-.03em;text-shadow:0 4px 26px rgba(0,50,100,.5)}
  .login-overlay.journey h2{animation:titleReveal 1s cubic-bezier(.22,1,.36,1) .25s both}
  .login-overlay p{position:relative;z-index:4;margin:8px 0 0;font-weight:600;color:rgba(255,255,255,.95)}
  .login-overlay.journey p{animation:titleReveal 1s cubic-bezier(.22,1,.36,1) .45s both}
  @keyframes titleReveal{from{opacity:0;transform:translateY(22px)}to{opacity:1;transform:none}}

  .login-overlay.locked{background:
    radial-gradient(70% 60% at 50% 42%,rgba(230,70,100,.22),transparent 65%),
    radial-gradient(90% 80% at 50% 50%,#0B4266,#03182A 78%)}
  .lock-stage{position:relative;width:210px;height:210px;margin:0 auto 10px;display:grid;place-items:center}
  .lock-ring{position:absolute;inset:0;border-radius:50%;
    border:1.5px dashed rgba(222,233,245,.55)}
  .login-overlay.locked .lock-ring{animation:ringSpin 7s linear infinite}
  .lock-ring.r2{inset:16px;border-style:solid;border-color:rgba(222,233,245,.28);
    animation-direction:reverse!important;animation-duration:11s!important}
  @keyframes ringSpin{to{transform:rotate(360deg)}}
  .lock-badge{width:128px;height:128px;border-radius:38px;display:grid;place-items:center;position:relative;
    background:linear-gradient(150deg,rgba(255,255,255,.26),rgba(255,255,255,.07));
    border:1px solid rgba(222,233,245,.7);
    box-shadow:0 0 54px rgba(205,220,238,.5),inset 0 1px 0 rgba(255,255,255,.65)}
  .login-overlay.locked .lock-badge{animation:lockShake .65s cubic-bezier(.36,.07,.19,.97) 2,lockGlow 1.3s ease-in-out infinite}
  @keyframes lockShake{10%,90%{transform:rotate(-3deg)}20%,80%{transform:rotate(4deg)}
    30%,50%,70%{transform:rotate(-7deg)}40%,60%{transform:rotate(7deg)}}
  @keyframes lockGlow{0%,100%{box-shadow:0 0 34px rgba(205,220,238,.35),inset 0 1px 0 rgba(255,255,255,.65)}
    50%{box-shadow:0 0 74px rgba(255,140,160,.55),inset 0 1px 0 rgba(255,255,255,.65)}}
  .lock-badge svg{width:66px;height:66px;fill:none;stroke:#EAF2FA;stroke-width:2.4;
    stroke-linecap:round;stroke-linejoin:round;}
  .login-overlay.locked h2{animation:glitchIn .55s steps(2,end) both}
  @keyframes glitchIn{0%{opacity:0;transform:translate(-6px,4px);text-shadow:3px 0 #FF5C7A,-3px 0 #4DD8FF}
    40%{opacity:1;transform:translate(5px,-3px);text-shadow:-3px 0 #FF5C7A,3px 0 #4DD8FF}
    70%{transform:translate(-2px,1px);text-shadow:2px 0 #FF5C7A,-2px 0 #4DD8FF}
    100%{opacity:1;transform:none;text-shadow:0 4px 26px rgba(0,50,100,.5)}}

  @media (max-width:760px){
    .login-shell{grid-template-columns:1fr;margin:14px auto}
    .login-hero{min-height:0;padding:24px 24px 26px}
    #login-maskot{height:224px}
    .login-hero h2{font-size:26px}
    .login-form{padding:30px 24px}
  }
  @media (prefers-reduced-motion:reduce){
    .login-hero::after,.login-hero .cloud,
    .login-form .btn::after,.login-shell.shake,.login-overlay.locked .lock-badge,
    .login-overlay.locked .lock-ring,.login-overlay.locked h2{animation:none!important}
    .login-overlay.journey .traveler,.login-overlay.journey .scene,
    .login-overlay.journey h2,.login-overlay.journey p{animation-duration:.01s!important}
  }

  /* Redesign opsi E login: frosted glass vivid azure, aksen pink Elena,
     mode gelap nyaman lembur. Fungsi/animasi login tidak berubah. */
  .login-shell{border-radius:34px;border:1px solid rgba(255,255,255,.75);
    box-shadow:0 26px 64px rgba(0,90,150,.20),inset 0 1px 0 rgba(255,255,255,.95)}
  .login-hero{background:
      radial-gradient(90% 70% at 88% 108%,rgba(244,166,193,.34),transparent 62%),
      radial-gradient(120% 90% at 50% -10%,rgba(255,255,255,.92),transparent 55%),
      linear-gradient(168deg,#EAF7FF 0%,#CDEFFF 48%,#A8E0FF 100%)}
  .login-form{background:linear-gradient(168deg,rgba(255,255,255,.78),rgba(232,247,255,.58));
    backdrop-filter:blur(16px) saturate(170%);-webkit-backdrop-filter:blur(16px) saturate(170%)}
  .login-logo{height:40px;width:auto;max-width:170px;object-fit:contain;margin-bottom:14px}
  .login-form input{border-radius:999px;padding:14px 20px}
  .login-form .btn{border-radius:999px}
  html[data-theme="dark"] .login-shell{border-color:rgba(140,205,245,.28);
    box-shadow:0 26px 64px rgba(0,0,0,.45),inset 0 1px 0 rgba(255,255,255,.10)}
  html[data-theme="dark"] .login-hero{background:
      radial-gradient(90% 70% at 88% 108%,rgba(217,108,155,.22),transparent 62%),
      radial-gradient(120% 90% at 50% -10%,rgba(0,170,255,.28),transparent 55%),
      linear-gradient(168deg,#0C324E 0%,#0A2A42 55%,#071E30 100%)}
  html[data-theme="dark"] .login-hero h2{color:#F2F9FD}
  html[data-theme="dark"] .login-hero p{color:#A9C4D4}
  html[data-theme="dark"] .login-hero .cloud{background:rgba(140,205,245,.16)}
  html[data-theme="dark"] .login-form{background:linear-gradient(168deg,rgba(16,50,72,.78),rgba(10,34,52,.62));color:#E6F2F9}
  html[data-theme="dark"] .login-form h1{color:#F2F9FD}
  html[data-theme="dark"] .login-form .muted{color:#A9C4D4}
  html[data-theme="dark"] .login-form label{color:#C7DFEC}
  html[data-theme="dark"] .login-form input{color:#E6F2F9;background:rgba(8,28,42,.92);border-color:rgba(140,205,245,.28)}
  html[data-theme="dark"] .login-form input:focus{background:rgba(10,36,54,.96)}
  @media (max-width:760px){.login-form{backdrop-filter:blur(12px) saturate(160%);-webkit-backdrop-filter:blur(12px) saturate(160%)}}

  /* REDESIGN TOTAL v2 login: kartu kaca premium di atas azure+pink */
  .login-shell{border-radius:40px;max-width:980px;margin:34px auto;
    border:1px solid rgba(255,255,255,.9);
    box-shadow:0 34px 80px rgba(0,92,155,.24),inset 0 1px 0 #fff}
  .login-hero{background:
      radial-gradient(340px 340px at 92% 96%,rgba(246,168,200,.62),transparent 68%),
      radial-gradient(120% 90% at 50% -10%,rgba(255,255,255,.95),transparent 55%),
      linear-gradient(168deg,#DFF4FF 0%,#AEE3FF 52%,#7FD0FF 100%)}
  .login-hero h2{font-size:34px;font-weight:600}
  .login-form{background:linear-gradient(168deg,rgba(255,255,255,.82),rgba(240,250,255,.60));
    backdrop-filter:blur(18px) saturate(175%);-webkit-backdrop-filter:blur(18px) saturate(175%)}
  .login-form h1{font-size:42px;font-weight:600}
  .login-form input{background:rgba(255,255,255,.9);border:1px solid rgba(0,105,170,.16);padding:15px 22px}
  .login-form .btn{background:#0B2233;box-shadow:0 16px 34px rgba(6,32,50,.32)}
  .login-form .btn:hover{background:#12344E}
  html[data-theme="dark"] .login-hero{background:
      radial-gradient(340px 340px at 92% 96%,rgba(217,108,155,.36),transparent 68%),
      linear-gradient(168deg,#2A5878 0%,#1E4767 60%,#173A57 100%)}
  html[data-theme="dark"] .login-form{background:linear-gradient(168deg,rgba(64,104,132,.72),rgba(38,72,98,.60))}
  html[data-theme="dark"] .login-form input{background:rgba(16,44,66,.72);border-color:rgba(190,228,250,.30)}

  /* LOGIN EAGLE v8 — latar biru referensi, maskot Eagle besar,
     HANYA mata yang bergerak mengikuti mouse/sentuhan + berkedip.
     Badan maskot diam. Jaket #00AAFF, bulu putih bersih. */
  body:has(.login-shell){
    background:
      radial-gradient(900px 560px at 18% 8%,rgba(255,255,255,.34),transparent 62%),
      radial-gradient(760px 620px at 92% 96%,rgba(0,170,255,.42),transparent 64%),
      linear-gradient(155deg,#8DB4F2 0%,#6E9CEB 46%,#4E7FDC 100%);
    background-attachment:fixed}
  body:has(.login-shell) header{
    background:linear-gradient(155deg,rgba(255,255,255,.30),rgba(255,255,255,.14));
    border-color:rgba(255,255,255,.48);color:#fff;
    box-shadow:0 20px 48px rgba(20,55,130,.24),inset 0 1px 0 rgba(255,255,255,.5)}
  body:has(.login-shell) header .brand-text{color:#fff}
  body:has(.login-shell) header .brand-text small{color:rgba(255,255,255,.82)}
  .login-shell{max-width:1020px;margin:28px auto;border-radius:42px;
    border:1px solid rgba(255,255,255,.58);
    background:linear-gradient(160deg,rgba(255,255,255,.20),rgba(255,255,255,.06));
    box-shadow:0 38px 90px rgba(18,52,125,.36),inset 0 1px 0 rgba(255,255,255,.65);
    backdrop-filter:blur(14px) saturate(150%);-webkit-backdrop-filter:blur(14px) saturate(150%)}
  .login-hero{display:flex;flex-direction:column;min-height:640px;
    padding:38px 40px 0;background:transparent}
  .login-hero .cloud,.login-hero .landscape,.mascot-shadow{display:none!important}
  .login-hero::before{background:radial-gradient(460px circle at var(--mx,50%) var(--my,34%),
      rgba(255,255,255,.38),rgba(255,255,255,.08) 46%,transparent 72%)}
  .login-hero::after{opacity:.55;background:
      radial-gradient(38% 30% at 18% 14%,rgba(255,255,255,.34),transparent 70%),
      radial-gradient(42% 34% at 88% 88%,rgba(0,170,255,.34),transparent 72%)}
  .login-hero h2{order:1;margin:0;color:#fff;font-size:36px;font-weight:650;
    text-shadow:0 4px 28px rgba(18,52,125,.34)}
  .login-hero h2 .grad{background:linear-gradient(92deg,#FFE29A,#FFBC11 58%,#fff);
    -webkit-background-clip:text;background-clip:text;color:transparent}
  .login-hero p{order:2;margin-top:10px;color:rgba(255,255,255,.90);font-weight:550}
  .mascot-stage{order:3;margin-top:auto;display:grid;place-items:end center}
  .eagle-stage{position:relative;width:min(470px,108%);aspect-ratio:510/460;
    margin:14px auto -2px;line-height:0}
  #login-maskot{width:100%;height:auto;display:block;border-radius:40px 40px 0 0;
    -webkit-mask-image:radial-gradient(118% 112% at 50% 42%,#000 76%,transparent 99%);
    mask-image:radial-gradient(118% 112% at 50% 42%,#000 76%,transparent 99%)}
  /* Mata lapisan terpisah di atas foto: pupil mengikuti pointer,
     kelopak putih menutup saat berkedip. Posisi dari foto Eagle. */
  .eagle-eye{position:absolute;width:11.4%;aspect-ratio:.92;overflow:hidden;
    transform:translate(-50%,-50%);border-radius:50%;pointer-events:none;
    background:radial-gradient(circle at 42% 36%,#fff 0 58%,#E9F1F2 100%);
    box-shadow:inset 0 3px 7px rgba(30,45,55,.28),inset 0 -2px 4px rgba(30,45,55,.12)}
  .eagle-eye--left{left:39.2%;top:41.1%}
  .eagle-eye--right{left:64.5%;top:41.3%}
  .eagle-pupil{position:absolute;left:50%;top:50%;width:80%;aspect-ratio:1;
    border-radius:50%;
    background:radial-gradient(circle at 38% 34%,#7A5138 0 10%,#2A1A12 30%,#070707 68%);
    transform:translate(calc(-50% + var(--eye-x,0%)),calc(-50% + var(--eye-y,0%)));
    will-change:transform}
  .eagle-pupil::before{content:"";position:absolute;left:20%;top:15%;width:27%;height:27%;
    border-radius:50%;background:rgba(255,255,255,.96)}
  .eagle-pupil::after{content:"";position:absolute;right:17%;bottom:18%;width:11%;height:11%;
    border-radius:50%;background:rgba(255,255,255,.75)}
  .eagle-lid{position:absolute;inset:-7% -9%;border-radius:50%;
    background:radial-gradient(ellipse at 50% 34%,#FFFFFF 0 52%,#EDF3F3 78%,#DCE8E8 100%);
    box-shadow:inset 0 -7px 10px rgba(90,110,118,.20),inset 0 4px 7px rgba(255,255,255,.95);
    transform:scaleY(0);transform-origin:50% 0;transition:transform .085s ease-in}
  .eagle-lid::after{content:"";position:absolute;left:12%;right:12%;bottom:20%;height:22%;
    border-bottom:4px solid rgba(35,45,52,.78);border-radius:50%}
  /* Kedip: mata menyipit jadi garis di atas tambalan bulu putih,
     pupil foto asli tidak bocor. */
  .eagle-fur{position:absolute;width:14.5%;aspect-ratio:1;pointer-events:none;
    transform:translate(-50%,-50%);border-radius:50%;
    background:radial-gradient(circle,#FFFFFF 0 46%,rgba(255,255,255,.92) 62%,rgba(255,255,255,0) 78%);
    opacity:0;transition:opacity .05s ease-in}
  .eagle-fur--left{left:39.2%;top:41.1%}
  .eagle-fur--right{left:64.5%;top:41.3%}
  .eagle-eye{transition:transform .085s ease-in}
  .eagle-stage.blinking .eagle-fur{opacity:1}
  .eagle-stage.blinking .eagle-eye{transform:translate(-50%,-50%) scaleY(.10)}
  .eagle-lid{display:none}
  .login-form{margin:18px;border-radius:34px;color:#12303F;
    background:linear-gradient(168deg,rgba(255,255,255,.94),rgba(238,248,255,.86));
    border:1px solid rgba(255,255,255,.92);
    box-shadow:0 26px 58px rgba(18,52,125,.28),inset 0 1px 0 #fff}
  .login-form .btn{background:linear-gradient(145deg,#00AAFF,#0077CC);
    box-shadow:0 16px 34px rgba(0,119,204,.42),inset 0 1px 0 rgba(255,255,255,.55)}
  .login-form .btn:hover{background:linear-gradient(145deg,#22B8FF,#0086D6)}
  html[data-theme="dark"] body:has(.login-shell){
    background:radial-gradient(900px 560px at 18% 8%,rgba(0,170,255,.26),transparent 62%),
      linear-gradient(155deg,#315E83 0%,#244E74 52%,#173A57 100%)}
  html[data-theme="dark"] .login-hero{background:transparent}
  html[data-theme="dark"] .login-form{
    background:linear-gradient(168deg,rgba(38,72,98,.92),rgba(24,54,78,.88));
    border-color:rgba(190,228,250,.38);color:#E6F2F9}
  @media (max-width:760px){
    .login-shell{margin:16px auto;border-radius:34px}
    .login-hero{min-height:0;padding:28px 24px 0}
    .login-hero h2{font-size:27px}
    .eagle-stage{width:min(350px,96vw)}
    .login-form{margin:12px;padding:30px 24px;border-radius:28px}
  }
  @media (prefers-reduced-motion:reduce){
    .eagle-pupil,.eagle-lid{transition:none!important}
  }

  /* LOGIN EAGLE v9 — laut biru premium + tata letak Oobi:
     maskot Eagle BESAR di tengah bawah hero, form kaca rapi,
     ombak & gelembung laut, mata live + kedip tetap. */
  body:has(.login-shell){
    background:
      radial-gradient(720px 460px at 86% -6%,rgba(255,236,170,.55),transparent 62%),
      radial-gradient(900px 560px at 14% 4%,rgba(255,255,255,.42),transparent 62%),
      linear-gradient(180deg,#BFE6FF 0%,#6FC4F7 30%,#1E9BE0 58%,#0077CC 82%,#005B9E 100%);
    background-attachment:fixed}
  .login-shell{max-width:1080px;margin:26px auto;border-radius:44px;overflow:hidden;
    grid-template-columns:1.12fr .88fr;
    background:linear-gradient(165deg,rgba(255,255,255,.24),rgba(255,255,255,.07) 55%,rgba(0,90,160,.16));
    box-shadow:0 42px 96px rgba(0,62,115,.42),inset 0 1px 0 rgba(255,255,255,.7)}
  .login-sea{position:absolute;inset:0;z-index:0;overflow:hidden;pointer-events:none;border-radius:inherit}
  .login-sea .rays{position:absolute;inset:-20% -10% auto;height:78%;opacity:.5;
    background:repeating-linear-gradient(102deg,transparent 0 90px,rgba(255,255,255,.13) 90px 128px,transparent 128px 220px);
    -webkit-mask-image:linear-gradient(180deg,#000,transparent 92%);
    mask-image:linear-gradient(180deg,#000,transparent 92%)}
  .login-sea .wave{position:absolute;left:0;bottom:-6px;width:200%;height:170px;opacity:.6;
    animation:seaSlide 16s linear infinite}
  .login-sea .wave.w2{bottom:-40px;height:210px;opacity:.8;animation-duration:26s;animation-direction:reverse}
  @keyframes seaSlide{from{transform:translateX(0)}to{transform:translateX(-50%)}}
  .login-sea .bubble{position:absolute;bottom:-30px;border-radius:50%;
    background:radial-gradient(circle at 32% 30%,rgba(255,255,255,.95),rgba(255,255,255,.22) 55%,rgba(255,255,255,.05));
    border:1px solid rgba(255,255,255,.55);animation:bubbleUp linear infinite}
  @keyframes bubbleUp{0%{transform:translateY(0) translateX(0);opacity:0}
    12%{opacity:.9}88%{opacity:.75}100%{transform:translateY(-560px) translateX(18px);opacity:0}}
  .login-sea .bubble:nth-child(4){left:6%;width:14px;height:14px;animation-duration:11s}
  .login-sea .bubble:nth-child(5){left:14%;width:8px;height:8px;animation-duration:8s;animation-delay:-3s}
  .login-sea .bubble:nth-child(6){left:30%;width:18px;height:18px;animation-duration:13s;animation-delay:-6s}
  .login-sea .bubble:nth-child(7){left:46%;width:9px;height:9px;animation-duration:9s;animation-delay:-2s}
  .login-sea .bubble:nth-child(8){left:58%;width:13px;height:13px;animation-duration:12s;animation-delay:-7s}
  .login-sea .bubble:nth-child(9){left:72%;width:7px;height:7px;animation-duration:7.5s;animation-delay:-4s}
  .login-sea .bubble:nth-child(10){left:86%;width:16px;height:16px;animation-duration:14s;animation-delay:-9s}
  .login-sea .bubble:nth-child(11){left:94%;width:10px;height:10px;animation-duration:10s;animation-delay:-1s}
  .login-hero,.login-form{position:relative;z-index:2}
  .login-hero{min-height:680px;padding:46px 46px 0;text-align:center;align-items:center}
  .login-hero h2{font-size:38px;max-width:19ch}
  .login-hero p{max-width:44ch;margin-left:auto;margin-right:auto}
  .mascot-stage{width:100%}
  .eagle-stage{width:min(580px,122%);margin:18px auto -14px;overflow:hidden;
    border-radius:999px 999px 0 0/460px 460px 0 0;
    box-shadow:0 26px 44px rgba(0,62,115,.35),inset 0 0 0 1px rgba(255,255,255,.45)}
  .eagle-stage::after{content:"";position:absolute;inset:0;z-index:1;pointer-events:none;
    border-radius:inherit;
    background:linear-gradient(180deg,rgba(255,255,255,.14),transparent 32%,transparent 72%,rgba(0,90,160,.38));
    box-shadow:inset 0 -34px 44px rgba(0,90,160,.34),inset 0 2px 0 rgba(255,255,255,.5)}
  .eagle-eye,.eagle-fur{z-index:2}
  #login-maskot{border-radius:0;
    -webkit-mask-image:linear-gradient(180deg,#000 84%,transparent 99.5%);
    mask-image:linear-gradient(180deg,#000 84%,transparent 99.5%)}
  .login-form{align-self:center;margin:22px;padding:42px 40px;border-radius:36px;
    background:linear-gradient(168deg,rgba(255,255,255,.88),rgba(232,247,255,.72));
    backdrop-filter:blur(22px) saturate(180%);-webkit-backdrop-filter:blur(22px) saturate(180%)}
  .login-form h1{font-size:40px;margin:6px 0 8px}
  .login-form label{display:block;margin:20px 0 8px;font-weight:600;font-size:13.5px}
  .login-form input{width:100%;padding:16px 22px;font-size:15.5px}
  html[data-theme="dark"] body:has(.login-shell){
    background:radial-gradient(720px 460px at 86% -6%,rgba(255,211,77,.20),transparent 62%),
      linear-gradient(180deg,#2A5878 0%,#1B4A73 42%,#0E3A63 74%,#082C4E 100%)}
  @media (max-width:860px){
    .login-shell{grid-template-columns:1fr;margin:16px auto;border-radius:36px}
    .login-hero{min-height:0;padding:32px 24px 0}
    .login-hero h2{font-size:29px}
    .eagle-stage{width:min(420px,108%)}
    .login-form{margin:14px;padding:32px 26px;border-radius:30px}
    .login-form h1{font-size:34px}
  }
  @media (prefers-reduced-motion:reduce){
    .login-sea .wave,.login-sea .bubble{animation:none!important}
  }

  /* LOGIN EAGLE v10 — kamera Eagle jepret: flash + suara foto
     realistis saat maskot/kamera diklik & saat login berhasil.
     Suara hanya setelah interaksi user; reduced-motion tanpa flash. */
  .eagle-stage{cursor:pointer;-webkit-tap-highlight-color:transparent}
  .eagle-stage:focus-visible{outline:3px solid #FFBC11;outline-offset:4px}
  .eagle-camera-flash{position:absolute;left:52%;top:90%;z-index:6;width:46%;aspect-ratio:1;
    transform:translate(-50%,-50%) scale(.25);border-radius:50%;pointer-events:none;opacity:0;
    background:radial-gradient(circle,#fff 0 12%,rgba(255,246,200,.95) 26%,rgba(170,225,255,.55) 48%,transparent 72%);
    filter:blur(2px);mix-blend-mode:screen}
  .eagle-camera-flash::before,.eagle-camera-flash::after{content:"";position:absolute;inset:8%;
    background:conic-gradient(from 0deg,transparent 0 10deg,rgba(255,255,255,.95) 14deg 18deg,transparent 22deg 80deg,rgba(255,255,255,.9) 84deg 88deg,transparent 92deg 170deg,rgba(255,255,255,.95) 174deg 178deg,transparent 182deg 260deg,rgba(255,255,255,.9) 264deg 268deg,transparent 272deg 350deg,rgba(255,255,255,.95) 354deg 358deg,transparent 360deg);
    border-radius:50%;-webkit-mask-image:radial-gradient(circle,#000 0 18%,transparent 68%);
    mask-image:radial-gradient(circle,#000 0 18%,transparent 68%)}
  .eagle-camera-flash::after{transform:rotate(45deg) scale(.72)}
  .login-camera-flash{position:fixed;inset:0;z-index:95;pointer-events:none;opacity:0;
    background:radial-gradient(720px 520px at 38% 72%,rgba(255,255,255,.98),rgba(210,240,255,.72) 42%,rgba(255,255,255,.18) 72%,transparent)}
  .camera-shot .eagle-camera-flash{animation:eagleFlash .52s cubic-bezier(.16,1,.3,1) both}
  .login-camera-flash.camera-shot{animation:loginFlash .58s ease-out both}
  .camera-shot #login-maskot{animation:eagleJepret .52s cubic-bezier(.22,1,.36,1) both}
  @keyframes eagleFlash{0%{opacity:0;transform:translate(-50%,-50%) scale(.25) rotate(0deg)}
    12%{opacity:1;transform:translate(-50%,-50%) scale(1.15) rotate(6deg)}
    38%{opacity:.72;transform:translate(-50%,-50%) scale(1.55) rotate(12deg)}
    100%{opacity:0;transform:translate(-50%,-50%) scale(2.05) rotate(18deg)}}
  @keyframes loginFlash{0%{opacity:0}10%{opacity:.92}34%{opacity:.38}100%{opacity:0}}
  @keyframes eagleJepret{0%,100%{transform:scale(1)}18%{transform:scale(1.018)}42%{transform:scale(.996)}}
  @media (prefers-reduced-motion:reduce){
    .camera-shot .eagle-camera-flash,.login-camera-flash.camera-shot,
    .camera-shot #login-maskot{animation:none!important}
  }
</style>

<div class="login-shell" id="login-shell">
  <div class="login-sea" aria-hidden="true">
    <span class="rays"></span>
    <svg class="wave" viewBox="0 0 1200 120" preserveAspectRatio="none"><path d="M0 64c100-34 200-34 300 0s200 34 300 0 200-34 300 0 200 34 300 0v56H0Z" fill="rgba(255,255,255,.35)"/></svg>
    <svg class="wave w2" viewBox="0 0 1200 120" preserveAspectRatio="none"><path d="M0 70c100-30 200-30 300 0s200 30 300 0 200-30 300 0 200 30 300 0v50H0Z" fill="rgba(0,90,160,.38)"/></svg>
    <span class="bubble"></span><span class="bubble"></span><span class="bubble"></span><span class="bubble"></span>
    <span class="bubble"></span><span class="bubble"></span><span class="bubble"></span><span class="bubble"></span>
  </div>
  <section class="login-hero" id="login-hero" aria-label="Maskot Barokah">
    <div class="cloud c1"></div><div class="cloud c2"></div>
    <div class="landscape" aria-hidden="true">
      <svg viewBox="0 0 520 118" preserveAspectRatio="none">
        <path d="M0 118 96 44l52 44 66-72 74 66 58-40 74 48 100-34v62Z" fill="rgba(0,119,204,.16)"/>
        <path d="M0 104c44-16 88-16 132 0s88 16 132 0 88-16 132 0 84 15 124 2v12H0Z" fill="rgba(255,255,255,.55)"/>
        <path d="M0 114c44-13 88-13 132 0s88 13 132 0 88-13 132 0 84 12 124 1v3H0Z" fill="rgba(255,255,255,.80)"/>
      </svg>
    </div>
    <div class="mascot-stage">
      <div class="eagle-stage" id="eagle-stage" role="button" tabindex="0" title="Klik Eagle — kameranya jepret!" aria-label="Klik maskot Eagle untuk memotret dengan kameranya">
        <img id="login-maskot" src="{{ asset('images/eagle-login.svg') }}" alt="Maskot Eagle Barokah berjaket biru, bulu putih bersih" width="510" height="460" loading="eager" decoding="async" onerror="this.style.display='none'">
        <span class="eagle-fur eagle-fur--left" aria-hidden="true"></span>
        <span class="eagle-fur eagle-fur--right" aria-hidden="true"></span>
        <span class="eagle-eye eagle-eye--left" aria-hidden="true"><span class="eagle-pupil"></span><span class="eagle-lid"></span></span>
        <span class="eagle-eye eagle-eye--right" aria-hidden="true"><span class="eagle-pupil"></span><span class="eagle-lid"></span></span>
        <span class="eagle-camera-flash" aria-hidden="true"></span>
      </div>
    </div>
    <h2>Manifest, kursi, dan invoice <span class="grad">dalam satu tempat.</span></h2>
    <p>Geser kursornya — mata Eagle ngikutin kamu. Klik Eagle-nya, kameranya jepret! Masuk sebagai admin untuk mengelola peserta Barokah Tour Indonesia.</p>
  </section>

  <section class="login-form">
    <img class="login-logo" src="{{ asset('images/logo-barokah.png') }}" alt="Barokah tour and travel" width="744" height="194" loading="eager" decoding="async" onerror="this.style.display='none'">
    <span class="eyebrow">Admin Barokah</span>
    <h1>Log in</h1>
    <p class="muted">Masuk untuk mengelola manifest peserta Barokah Tour Indonesia.</p>
    {{-- Action relatif: POST selalu ke /login host yang sama. --}}
    <form id="login-form" method="POST" action="{{ route('login', [], false) }}">
        @csrf
        <label for="username">Username</label>
        <input id="username" type="text" name="username" value="{{ old('username') }}" placeholder="Username admin" autocomplete="username" required autofocus>
        <label for="password">Password</label>
        <input id="password" type="password" name="password" placeholder="Password" required>
        <div class="login-error" id="login-error" role="alert"></div>
        <div style="margin-top:22px">
            <button class="btn" id="login-submit" type="submit">Masuk sebagai Admin</button>
        </div>
    </form>
    <p class="muted" style="margin-top:16px;font-size:12.5px">Ingat Liburan, Ingat Barokah Tour Indonesia! Barokah Tour? Barokallah!</p>
  </section>
</div>

<div class="login-camera-flash" id="login-camera-flash" aria-hidden="true"></div>

{{-- Overlay animasi: berangkat (berhasil) / terkunci (salah) --}}
<div class="login-overlay" id="login-overlay" aria-hidden="true">
  <div class="flash"></div>
  <div>
    <div class="scene" id="overlay-scene">
      <div class="sun"></div>
      <svg class="layer layer-back" viewBox="0 0 760 200" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 200 130 74l70 64 104-112 108 100 80-58 268 132Z" fill="rgba(6,90,150,.42)"/>
      </svg>
      <svg class="layer layer-front" viewBox="0 0 760 190" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 190 150 58l74 70 108-118 112 104 84-62 232 138Z" fill="rgba(3,58,96,.55)"/>
        <path d="M306 38l26-28 28 30-16 12-12-8-12 8Z" fill="rgba(255,255,255,.92)"/>
      </svg>
      <div class="sea"></div>
      <img class="traveler" src="{{ asset('images/maskot-barokah.png') }}" alt="" onerror="this.style.display='none'">
    </div>
    <div class="lock-stage" id="lock-stage" style="display:none">
      <div class="lock-ring"></div><div class="lock-ring r2"></div>
      <div class="lock-badge" id="lock-badge">
        <svg viewBox="0 0 24 24"><rect x="5" y="10.5" width="14" height="9.5" rx="2.5"/><path d="M8 10.5V8a4 4 0 0 1 7.8-1.2"/><circle cx="12" cy="15" r="1.6" fill="#EAF2FA" stroke="none"/><path d="M12 16.4v1.6"/></svg>
      </div>
    </div>
    <h2 id="overlay-title">Berangkat!</h2>
    <p id="overlay-text">Login berhasil, menuju dashboard…</p>
  </div>
</div>

<script>
(function () {
  'use strict';
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var hero = document.getElementById('login-hero');
  var shell = document.getElementById('login-shell');
  var form = document.getElementById('login-form');
  var errorBox = document.getElementById('login-error');
  var overlay = document.getElementById('login-overlay');
  var dashboardUrl = @json(route('trips.index', [], false));

  /* ---------- Mata Eagle LIVE mengikuti pointer + berkedip ----------
     Badan maskot diam; hanya pupil yang bergerak. Mouse ke mana,
     mata mengarah ke sana secara real-time dan halus (lerp rAF).
     Di HP mengikuti sentuhan dan posisi ketik di form. */
  var eagle = document.getElementById('eagle-stage');
  var mataTarget = { x: 0, y: 0 }, mataKini = { x: 0, y: 0 }, mataRaf = null;
  function gambarMata() {
    mataKini.x += (mataTarget.x - mataKini.x) * .22;
    mataKini.y += (mataTarget.y - mataKini.y) * .22;
    if (eagle) {
      eagle.style.setProperty('--eye-x', mataKini.x.toFixed(2) + '%');
      eagle.style.setProperty('--eye-y', mataKini.y.toFixed(2) + '%');
    }
    if (Math.abs(mataTarget.x - mataKini.x) > .05 ||
        Math.abs(mataTarget.y - mataKini.y) > .05) {
      mataRaf = requestAnimationFrame(gambarMata);
    } else { mataRaf = null; }
  }
  function arahMata(cx, cy) {
    if (!eagle) return;
    var r = eagle.getBoundingClientRect();
    var dx = (cx - (r.left + r.width / 2)) / Math.max(r.width * .85, 1);
    var dy = (cy - (r.top + r.height * .41)) / Math.max(r.height * .85, 1);
    mataTarget.x = Math.max(-1, Math.min(1, dx)) * 20;
    mataTarget.y = Math.max(-1, Math.min(1, dy)) * 16;
    if (!mataRaf) mataRaf = requestAnimationFrame(gambarMata);
  }
  if (!reduced) {
    function arahkan(cx, cy) {
      arahMata(cx, cy);
      if (hero) {
        var r = hero.getBoundingClientRect();
        hero.style.setProperty('--mx', ((cx - r.left) / r.width * 100) + '%');
        hero.style.setProperty('--my', ((cy - r.top) / r.height * 100) + '%');
      }
    }
    window.addEventListener('pointermove', function (e) { arahkan(e.clientX, e.clientY); }, { passive: true });
    window.addEventListener('pointerdown', function (e) { arahkan(e.clientX, e.clientY); }, { passive: true });
    window.addEventListener('touchstart', function (e) {
      if (e.touches[0]) arahkan(e.touches[0].clientX, e.touches[0].clientY);
    }, { passive: true });
    window.addEventListener('touchmove', function (e) {
      if (e.touches[0]) arahkan(e.touches[0].clientX, e.touches[0].clientY);
    }, { passive: true });
    // Posisi ketik: mata melirik ke titik kursor di kolom yang aktif,
    // bergerak mengikuti panjang ketikan (termasuk titik password).
    function lirikKetik(input) {
      var r = input.getBoundingClientRect();
      var isi = input.value ? input.value.length : 0;
      var x = r.left + 22 + Math.min(isi * 8.5, Math.max(r.width - 44, 0));
      arahMata(x, r.top + r.height / 2);
    }
    ['username', 'password'].forEach(function (id) {
      var input = document.getElementById(id);
      if (!input || !eagle) return;
      ['focus', 'input', 'keyup', 'click'].forEach(function (ev) {
        input.addEventListener(ev, function () { lirikKetik(input); });
      });
      input.addEventListener('blur', function () {
        mataTarget.x = 0; mataTarget.y = 0;
        if (!mataRaf) mataRaf = requestAnimationFrame(gambarMata);
      });
    });
    // Berkedip alami tiap 2,6–5,2 detik, kadang dua kali.
    (function berkedip() {
      setTimeout(function () {
        if (eagle && !document.hidden) {
          eagle.classList.add('blinking');
          setTimeout(function () { eagle.classList.remove('blinking'); }, 145);
          if (Math.random() < .22) {
            setTimeout(function () {
              eagle.classList.add('blinking');
              setTimeout(function () { eagle.classList.remove('blinking'); }, 145);
            }, 330);
          }
        }
        berkedip();
      }, 2600 + Math.random() * 2600);
    })();
  }

  /* ---------- Sound lokal WebAudio (tanpa file berhak cipta) ---------- */
  var audioCtx = null;
  function ctxAudio() {
    audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
    if (audioCtx.state === 'suspended') audioCtx.resume();
    return audioCtx;
  }
  // Trombon meme "wah wah wah waaah": harmonik + vibrato + bend turun.
  function bunyiMemeTerkunci() {
    try {
      var ac = ctxAudio(), t = ac.currentTime + .02;
      [[392, .22], [370, .22], [349, .22], [311, .52]].forEach(function (nada, i) {
        var mulaiN = t + i * .235, dur = nada[1];
        var gain = ac.createGain(), filter = ac.createBiquadFilter();
        filter.type = 'lowpass'; filter.Q.value = 2.2;
        filter.frequency.setValueAtTime(1150, mulaiN);
        filter.frequency.exponentialRampToValueAtTime(620, mulaiN + dur);
        gain.gain.setValueAtTime(0, mulaiN);
        gain.gain.linearRampToValueAtTime(.17, mulaiN + .045);
        gain.gain.setValueAtTime(.17, mulaiN + dur - .07);
        gain.gain.exponentialRampToValueAtTime(.001, mulaiN + dur);
        filter.connect(gain); gain.connect(ac.destination);
        [1, 2, 3].forEach(function (h) {
          var osc = ac.createOscillator(), hg = ac.createGain();
          osc.type = h === 1 ? 'sawtooth' : 'triangle';
          osc.frequency.setValueAtTime(nada[0] * h, mulaiN);
          osc.frequency.exponentialRampToValueAtTime(nada[0] * h * .8, mulaiN + dur);
          var vib = ac.createOscillator(), vibG = ac.createGain();
          vib.frequency.value = 5.6; vibG.gain.value = nada[0] * h * .012;
          vib.connect(vibG); vibG.connect(osc.frequency);
          hg.gain.value = h === 1 ? 1 : .32 / h;
          osc.connect(hg); hg.connect(filter);
          osc.start(mulaiN); osc.stop(mulaiN + dur + .03);
          vib.start(mulaiN); vib.stop(mulaiN + dur + .03);
        });
      });
    } catch (e) { /* audio diblokir: animasi tetap jalan */ }
  }
  // Berangkat: whoosh lembut + arpeggio naik berkilau.
  function bunyiBerangkat() {
    try {
      var ac = ctxAudio(), t = ac.currentTime + .02;
      var noise = ac.createBuffer(1, ac.sampleRate * .8, ac.sampleRate);
      var data = noise.getChannelData(0);
      for (var i = 0; i < data.length; i++) data[i] = (Math.random() * 2 - 1) * (1 - i / data.length);
      var src = ac.createBufferSource(); src.buffer = noise;
      var bp = ac.createBiquadFilter(); bp.type = 'bandpass'; bp.Q.value = 1.1;
      bp.frequency.setValueAtTime(420, t);
      bp.frequency.exponentialRampToValueAtTime(2600, t + .65);
      var ng = ac.createGain();
      ng.gain.setValueAtTime(0, t);
      ng.gain.linearRampToValueAtTime(.11, t + .3);
      ng.gain.exponentialRampToValueAtTime(.001, t + .8);
      src.connect(bp); bp.connect(ng); ng.connect(ac.destination); src.start(t);
      [523.25, 659.25, 783.99, 1046.5, 1318.5].forEach(function (freq, i) {
        var osc = ac.createOscillator(), gain = ac.createGain();
        osc.type = 'triangle'; osc.frequency.value = freq;
        var m = t + .12 + i * .12;
        gain.gain.setValueAtTime(0, m);
        gain.gain.linearRampToValueAtTime(.13, m + .03);
        gain.gain.exponentialRampToValueAtTime(.001, m + .42);
        osc.connect(gain); gain.connect(ac.destination);
        osc.start(m); osc.stop(m + .45);
      });
    } catch (e) {}
  }

  /* ---------- Kamera Eagle: flash + suara foto realistis ----------
     Jepret saat maskot/kamera diklik dan saat login berhasil.
     Suara HANYA setelah interaksi user (klik/ketik/submit),
     flash dimatikan untuk prefers-reduced-motion. */
  var userSudahInteraksi = false;
  ['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) {
    window.addEventListener(ev, function () { userSudahInteraksi = true; },
      { passive: true, once: true });
  });
  // Shutter kamera realistis: klik cermin + clack shutter + thunk
  // mekanik, disintesis WebAudio (tanpa file berhak cipta).
  function bunyiKamera() {
    if (!userSudahInteraksi) return;
    try {
      var ac = ctxAudio(), t = ac.currentTime + .01;
      function letupan(mulai, dur, freq, vol, q) {
        var len = Math.max(1, Math.floor(ac.sampleRate * dur));
        var buf = ac.createBuffer(1, len, ac.sampleRate);
        var d = buf.getChannelData(0);
        for (var i = 0; i < len; i++) {
          d[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / len, 1.6);
        }
        var src = ac.createBufferSource(); src.buffer = buf;
        var bp = ac.createBiquadFilter(); bp.type = 'bandpass';
        bp.frequency.value = freq; bp.Q.value = q;
        var hp = ac.createBiquadFilter(); hp.type = 'highpass';
        hp.frequency.value = 900;
        var g = ac.createGain();
        g.gain.setValueAtTime(vol, mulai);
        g.gain.exponentialRampToValueAtTime(.001, mulai + dur);
        src.connect(bp); bp.connect(hp); hp.connect(g);
        g.connect(ac.destination); src.start(mulai);
      }
      letupan(t, .045, 3400, .55, .8);        // klik cermin naik
      letupan(t + .075, .07, 2100, .8, .7);   // clack shutter utama
      letupan(t + .155, .05, 1500, .38, .9);  // shutter menutup
      // Thunk mekanik badan kamera.
      var osc = ac.createOscillator(), og = ac.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(210, t + .075);
      osc.frequency.exponentialRampToValueAtTime(82, t + .19);
      og.gain.setValueAtTime(0, t + .075);
      og.gain.linearRampToValueAtTime(.22, t + .085);
      og.gain.exponentialRampToValueAtTime(.001, t + .22);
      osc.connect(og); og.connect(ac.destination);
      osc.start(t + .075); osc.stop(t + .24);
    } catch (e) { /* audio diblokir: flash tetap jalan */ }
  }
  var jepretTerakhir = 0;
  function jepretKamera() {
    var kini = Date.now();
    if (kini - jepretTerakhir < 650) return;
    jepretTerakhir = kini;
    bunyiKamera();
    if (reduced || !eagle) return;
    var flash = document.getElementById('login-camera-flash');
    eagle.classList.remove('camera-shot'); void eagle.offsetWidth;
    eagle.classList.add('camera-shot');
    if (flash) {
      flash.classList.remove('camera-shot'); void flash.offsetWidth;
      flash.classList.add('camera-shot');
    }
    setTimeout(function () {
      eagle.classList.remove('camera-shot');
      if (flash) flash.classList.remove('camera-shot');
    }, 620);
  }
  if (eagle) {
    eagle.addEventListener('click', function () {
      userSudahInteraksi = true;
      jepretKamera();
    });
    eagle.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        userSudahInteraksi = true;
        jepretKamera();
      }
    });
  }

  function tampilTerkunci(pesan, judul) {
    if (!judul) bunyiMemeTerkunci();
    shell.classList.remove('shake'); void shell.offsetWidth; shell.classList.add('shake');
    document.getElementById('overlay-scene').style.display = 'none';
    document.getElementById('lock-stage').style.display = 'grid';
    document.getElementById('overlay-title').textContent = judul || 'Terkunci!';
    document.getElementById('overlay-text').textContent = pesan || 'Username atau password salah, coba lagi ya.';
    overlay.className = 'login-overlay show locked';
    overlay.setAttribute('aria-hidden', 'false');
    setTimeout(function () {
      overlay.className = 'login-overlay';
      overlay.setAttribute('aria-hidden', 'true');
      document.getElementById('overlay-scene').style.display = '';
      document.getElementById('lock-stage').style.display = 'none';
      errorBox.textContent = pesan || 'Username atau password salah.';
      errorBox.classList.add('show');
      var pw = document.getElementById('password');
      pw.value = ''; pw.focus();
    }, reduced ? 600 : 1900);
  }

  function taburJejak() {
    var scene = document.getElementById('overlay-scene');
    if (!scene || reduced) return;
    for (var i = 0; i < 8; i++) {
      var s = document.createElement('span');
      s.className = 'trail'; s.textContent = '✦';
      s.style.left = (8 + i * 10) + '%';
      s.style.bottom = (90 + Math.sin(i / 7 * Math.PI) * 130 + (i % 3) * 16) + 'px';
      s.style.fontSize = (13 + (i % 4) * 6) + 'px';
      s.style.animationDelay = (i * .16) + 's';
      scene.appendChild(s);
    }
  }

  // Login via fetch supaya animasi bisa jalan dulu; tanpa JS form biasa.
  if (form && window.fetch) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = document.getElementById('login-submit');
      btn.disabled = true; btn.textContent = 'Memproses…';
      errorBox.classList.remove('show');
      fetch(form.action, {
        method: 'POST', body: new FormData(form), credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (res) {
        var url = new URL(res.url);
        var gagal = url.pathname.endsWith('/login');
        // Login DITERIMA tetapi halaman tujuan (intended, mis. trip
        // yang sudah dihapus) 404: fetch mengikuti redirect ke sana.
        // Itu bukan login gagal — antar ke dashboard, jangan tampilkan
        // "Login gagal (404)" padahal sesi sudah masuk.
        var tujuanHilang = res.status === 404 && !gagal;
        if ((!res.ok || gagal) && !tujuanHilang) {
          btn.disabled = false; btn.textContent = 'Masuk sebagai Admin';
          // Bedakan penyebab: jangan semua disamarkan "password salah".
          if (res.status === 419) {
            tampilTerkunci('Sesi kedaluwarsa (CSRF). Muat ulang halaman ini lalu login lagi.', 'Sesi Kedaluwarsa');
          } else if (res.status === 429) {
            tampilTerkunci('Terlalu banyak percobaan login. Tunggu sebentar, lalu coba lagi.', 'Terlalu Banyak Percobaan');
          } else if (res.status >= 500) {
            tampilTerkunci('Server sedang bermasalah (' + res.status + '). Coba lagi sebentar lagi; ini bukan salah password.', 'Server Bermasalah');
          } else if (res.status === 404) {
            // POST /login sendiri 404 (route/deploy bermasalah),
            // bukan password salah.
            tampilTerkunci('Halaman login tidak ditemukan (404). Muat ulang halaman ini; bila tetap muncul, hubungi admin.', 'Login Tidak Ditemukan');
          } else if (gagal) {
            // Ambil pesan error asli dari halaman login (mis. rate limit).
            if ((res.headers.get('content-type') || '').indexOf('application/json') >= 0) {
              res.clone().json().then(function (data) {
                tampilTerkunci(data.message || 'Username atau password salah, coba lagi ya.');
              }).catch(function () {
                tampilTerkunci('Username atau password salah, coba lagi ya.');
              });
              return;
            }
            res.clone().text().then(function (html) {
              var doc = new DOMParser().parseFromString(html, 'text/html');
              var box = doc.querySelector('.errors');
              var pesan = box ? box.textContent.replace(/\s+/g, ' ').trim() : '';
              tampilTerkunci(pesan || 'Username atau password salah, coba lagi ya.');
            }).catch(function () {
              tampilTerkunci('Username atau password salah, coba lagi ya.');
            });
          } else {
            tampilTerkunci('Login gagal (' + res.status + '). Coba lagi.', 'Login Gagal');
          }
          return;
        }
        userSudahInteraksi = true;
        jepretKamera();
        setTimeout(bunyiBerangkat, reduced ? 0 : 260);
        document.getElementById('overlay-title').textContent = 'Berangkat!';
        document.getElementById('overlay-text').textContent = tujuanHilang
          ? 'Login berhasil, halaman tujuan sudah tidak ada — menuju dashboard…'
          : 'Login berhasil, menuju dashboard…';
        setTimeout(function () {
          taburJejak();
          overlay.className = 'login-overlay show journey';
          overlay.setAttribute('aria-hidden', 'false');
        }, reduced ? 60 : 80);
        setTimeout(function () {
          window.location.href = tujuanHilang ? dashboardUrl : res.url;
        }, reduced ? 240 : 2250);
      }).catch(function () {
        btn.disabled = false; btn.textContent = 'Masuk sebagai Admin';
        form.submit();
      });
    });
  }
})();
</script>
@endsection
