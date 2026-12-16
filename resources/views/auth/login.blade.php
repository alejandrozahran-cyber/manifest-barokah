@extends('layouts.app')
@section('title', 'Login')
@section('content')
<style>
  /* ============================================================
     Login Barokah Manifest — sinematik premium.
     Bumi hologram PERAK (canvas 60fps): benua titik cahaya, rim
     fresnel, cincin orbit 3D, grillz berkilau, angka melayang,
     menyatu latar (screen blend). Maskot berfisika pegas mengikuti
     kursor. Berhasil: bumi menyebar + Berangkat. Salah: Terkunci
     + sound meme. Tanpa logo di dekat maskot, tanpa doodle.
     ============================================================ */
  .login-shell{position:relative;z-index:1;max-width:960px;margin:24px auto;display:grid;
    grid-template-columns:1.06fr .94fr;border-radius:36px;overflow:hidden;
    box-shadow:0 40px 90px rgba(0,10,28,.55),0 0 0 1px rgba(255,255,255,.35),
      inset 0 1px 0 rgba(255,255,255,.5)}
  .login-shell.shake{animation:loginShake .6s cubic-bezier(.36,.07,.19,.97)}
  @keyframes loginShake{10%,90%{transform:translateX(-2px)}20%,80%{transform:translateX(5px)}
    30%,50%,70%{transform:translateX(-9px)}40%,60%{transform:translateX(9px)}}

  .login-hero{position:relative;overflow:hidden;padding:30px 36px 34px;min-height:580px;
    background:
      radial-gradient(120% 90% at 50% -10%,rgba(140,225,255,.55),transparent 55%),
      radial-gradient(90% 70% at 85% 110%,rgba(0,60,120,.55),transparent 60%),
      linear-gradient(168deg,#1FB6FF 0%,#0096E8 34%,#0068B8 68%,#003E73 100%)}
  /* Cahaya mengikuti kursor + aurora lembut */
  .login-hero::before{content:"";position:absolute;inset:0;pointer-events:none;
    background:radial-gradient(420px circle at var(--mx,50%) var(--my,32%),
      rgba(255,255,255,.22),rgba(160,225,255,.08) 45%,transparent 70%)}
  .login-hero::after{content:"";position:absolute;inset:-40%;pointer-events:none;opacity:.5;
    background:
      radial-gradient(38% 30% at 22% 18%,rgba(94,234,212,.35),transparent 70%),
      radial-gradient(34% 28% at 82% 30%,rgba(167,139,250,.30),transparent 70%),
      radial-gradient(40% 32% at 60% 88%,rgba(255,188,17,.20),transparent 70%);
    animation:auroraDrift 16s ease-in-out infinite alternate}
  @keyframes auroraDrift{from{transform:translate3d(-2%,-1%,0) rotate(-2deg)}
    to{transform:translate3d(2%,2%,0) rotate(2deg)}}
  .login-hero .cloud{position:absolute;z-index:1;background:rgba(255,255,255,.30);
    border-radius:999px;filter:blur(2px);animation:cloudDrift 11s ease-in-out infinite alternate}
  .login-hero .cloud::before,.login-hero .cloud::after{content:"";position:absolute;
    background:inherit;border-radius:50%}
  .login-hero .c1{width:200px;height:56px;top:52px;left:-56px}
  .login-hero .c1::before{width:88px;height:88px;top:-42px;left:32px}
  .login-hero .c1::after{width:60px;height:60px;top:-26px;right:20px}
  .login-hero .c2{width:240px;height:64px;top:110px;right:-84px;background:rgba(255,255,255,.22);
    animation-duration:14s;animation-direction:alternate-reverse}
  .login-hero .c2::before{width:100px;height:100px;top:-48px;left:42px}
  .login-hero .c2::after{width:66px;height:66px;top:-28px;right:28px}
  @keyframes cloudDrift{from{transform:translateX(-10px)}to{transform:translateX(16px)}}

  /* Bumi hologram: satu canvas, di tengah belakang maskot sebagai halo */
  .hologram-globe{position:absolute;z-index:1;width:460px;height:460px;left:50%;top:-34px;
    margin-left:-230px;pointer-events:none;will-change:transform;mix-blend-mode:screen;
    -webkit-mask-image:radial-gradient(circle,#000 62%,transparent 74%);
    mask-image:radial-gradient(circle,#000 62%,transparent 74%)}
  .hologram-globe canvas{position:absolute;inset:0;width:100%;height:100%}
  /* grillz: kilau berlian 4 titik (blingPop) digambar di canvas;
     kelas ini menjaga taburan halusnya menyatu di permukaan globe */
  .hologram-globe .grillz{position:absolute;inset:9%;border-radius:50%;pointer-events:none;
    background-image:radial-gradient(circle,#fff 1.1px,transparent 2.4px),
      radial-gradient(circle,rgba(255,255,255,.9) 1.6px,transparent 3.4px);
    background-size:29px 29px,53px 53px;background-position:4px 8px,17px 3px;opacity:.35;
    -webkit-mask-image:radial-gradient(circle,#000 58%,transparent 70%);
    mask-image:radial-gradient(circle,#000 58%,transparent 70%);
    animation:blingPop 3.4s ease-in-out infinite}
  @keyframes blingPop{0%,100%{opacity:.22}50%{opacity:.42}}

  .login-hero .landscape{position:absolute;left:0;right:0;bottom:0;z-index:1;pointer-events:none}
  .login-hero .landscape svg{display:block;width:100%;height:112px}

  .mascot-stage{position:relative;z-index:2;display:grid;place-items:center;margin-top:2px}
  #login-maskot{height:308px;width:auto;will-change:transform;transform-origin:50% 88%;
    filter:drop-shadow(0 26px 28px rgba(0,28,60,.42))}
  .mascot-shadow{width:190px;height:24px;margin-top:-6px;border-radius:50%;will-change:transform,opacity;
    background:radial-gradient(ellipse,rgba(0,32,68,.5),transparent 68%)}
  .login-hero h2{position:relative;z-index:2;margin:18px 0 7px;color:#fff;font-size:32px;
    line-height:1.15;letter-spacing:-.03em;text-shadow:0 3px 20px rgba(0,36,76,.45)}
  .login-hero h2 .grad{background:linear-gradient(92deg,#FFF3C4,#FFBC11 55%,#FFE29A);
    -webkit-background-clip:text;background-clip:text;color:transparent}
  .login-hero p{position:relative;z-index:2;margin:0;color:rgba(255,255,255,.92);
    font-size:14.5px;line-height:1.6;max-width:42ch}

  .login-form{position:relative;padding:44px 42px;color:#12303F;display:flex;
    flex-direction:column;justify-content:center;
    background:linear-gradient(168deg,rgba(255,255,255,.97),rgba(230,246,255,.93))}
  .login-form .eyebrow{color:#0077CC}
  .login-form h1{color:#0B2B40;text-shadow:none;margin:4px 0 6px}
  .login-form .muted{color:#5B7A8A}
  .login-form label{color:#23485E}
  .login-form input{color:#12303F;background:#fff;border:1.5px solid #CFEAF7;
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
    transform:skewX(-18deg);animation:btnShine 3.6s ease-in-out infinite}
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
    filter:drop-shadow(0 20px 24px rgba(0,40,80,.42))}
  .login-overlay.journey .traveler{animation:berangkat 2.05s cubic-bezier(.45,.05,.25,1) forwards}
  @keyframes berangkat{
    0%{left:-18%;transform:translateY(26px) rotate(-7deg) scale(.94)}
    32%{transform:translateY(-64px) rotate(4deg) scale(1.02)}
    58%{transform:translateY(-30px) rotate(-2deg) scale(1.05)}
    82%{transform:translateY(-52px) rotate(2deg) scale(1.08)}
    100%{left:72%;transform:translateY(-14px) rotate(0) scale(1.1)}}
  .login-overlay .trail{position:absolute;z-index:2;color:#fff;pointer-events:none;
    text-shadow:0 0 10px #fff,0 0 22px rgba(255,243,196,.95);opacity:0}
  .login-overlay.journey .trail{animation:trailPop 1.15s ease-out forwards}
  @keyframes trailPop{0%{opacity:0;transform:scale(.4) rotate(0)}
    30%{opacity:1}100%{opacity:0;transform:scale(1.5) translateY(-34px) rotate(50deg)}}
  .login-overlay h2{position:relative;z-index:4;margin:6px 0 0;font-size:clamp(32px,5.4vw,48px);
    letter-spacing:-.03em;text-shadow:0 4px 26px rgba(0,50,100,.5)}
  .login-overlay.journey h2{animation:titleReveal 1s cubic-bezier(.22,1,.36,1) .25s both}
  .login-overlay p{position:relative;z-index:4;margin:8px 0 0;font-weight:600;color:rgba(255,255,255,.95)}
  .login-overlay.journey p{animation:titleReveal 1s cubic-bezier(.22,1,.36,1) .45s both}
  @keyframes titleReveal{from{opacity:0;transform:translateY(22px);filter:blur(8px)}
    to{opacity:1;transform:none;filter:blur(0)}}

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
    stroke-linecap:round;stroke-linejoin:round;filter:drop-shadow(0 0 12px rgba(215,228,242,.95))}
  .login-overlay.locked h2{animation:glitchIn .55s steps(2,end) both}
  @keyframes glitchIn{0%{opacity:0;transform:translate(-6px,4px);text-shadow:3px 0 #FF5C7A,-3px 0 #4DD8FF}
    40%{opacity:1;transform:translate(5px,-3px);text-shadow:-3px 0 #FF5C7A,3px 0 #4DD8FF}
    70%{transform:translate(-2px,1px);text-shadow:2px 0 #FF5C7A,-2px 0 #4DD8FF}
    100%{opacity:1;transform:none;text-shadow:0 4px 26px rgba(0,50,100,.5)}}

  @media (max-width:760px){
    .login-shell{grid-template-columns:1fr;margin:14px auto}
    .login-hero{min-height:0;padding:24px 24px 26px}
    #login-maskot{height:224px}
    .hologram-globe{width:350px;height:350px;margin-left:-175px;top:-26px}
    .login-hero h2{font-size:26px}
    .login-form{padding:30px 24px}
  }
  @media (prefers-reduced-motion:reduce){
    .login-hero::after,.login-hero .cloud,.hologram-globe .grillz,
    .login-form .btn::after,.login-shell.shake,.login-overlay.locked .lock-badge,
    .login-overlay.locked .lock-ring,.login-overlay.locked h2{animation:none!important}
    .login-overlay.journey .traveler,.login-overlay.journey .scene,
    .login-overlay.journey h2,.login-overlay.journey p{animation-duration:.01s!important}
  }
</style>

<div class="login-shell" id="login-shell">
  <section class="login-hero" id="login-hero" aria-label="Maskot Barokah">
    <div class="cloud c1"></div><div class="cloud c2"></div>
    {{-- Bumi hologram PERAK di tengah belakang maskot (halo): benua titik
         cahaya, orbit 3D, grillz berkilau, angka melayang, menyatu latar --}}
    <div class="hologram-globe" id="hologram-globe" aria-hidden="true">
      <canvas id="hologram-canvas"></canvas>
      <div class="grillz"></div>
    </div>
    <div class="landscape" aria-hidden="true">
      <svg viewBox="0 0 520 118" preserveAspectRatio="none">
        <path d="M0 118 96 44l52 44 66-72 74 66 58-40 74 48 100-34v62Z" fill="rgba(3,48,86,.38)"/>
        <path d="M0 104c44-16 88-16 132 0s88 16 132 0 88-16 132 0 84 15 124 2v12H0Z" fill="rgba(255,255,255,.30)"/>
        <path d="M0 114c44-13 88-13 132 0s88 13 132 0 88-13 132 0 84 12 124 1v3H0Z" fill="rgba(255,255,255,.48)"/>
      </svg>
    </div>
    <div class="mascot-stage">
      <img id="login-maskot" src="{{ asset('images/maskot-barokah.png') }}" alt="Maskot Barokah">
      <div class="mascot-shadow" id="mascot-shadow"></div>
    </div>
    <h2>Manifest, kursi, dan invoice <span class="grad">dalam satu tempat.</span></h2>
    <p>Geser kursornya — maskot dan bumi hologram peraknya ngikutin kamu. Masuk sebagai admin untuk mengelola peserta Barokah Tour Indonesia.</p>
  </section>

  <section class="login-form">
    <span class="eyebrow">Admin Barokah</span>
    <h1>Log in</h1>
    <p class="muted">Masuk untuk mengelola manifest peserta Barokah Tour Indonesia.</p>
    <form id="login-form" method="POST" action="{{ route('login') }}">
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
      <img class="traveler" src="{{ asset('images/maskot-barokah.png') }}" alt="">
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
  var maskot = document.getElementById('login-maskot');
  var bayangan = document.getElementById('mascot-shadow');
  var globeEl = document.getElementById('hologram-globe');
  var shell = document.getElementById('login-shell');
  var form = document.getElementById('login-form');
  var errorBox = document.getElementById('login-error');
  var overlay = document.getElementById('login-overlay');

  /* ---------- Keadaan pegas bersama (maskot + globe + cahaya) ---------- */
  var target = { x: 0, y: 0 }, pos = { x: 0, y: 0 }, vel = { x: 0, y: 0 };
  var sebarMulai = 0;              // login berhasil: bumi menyebar
  var terkunciMulai = 0;           // login salah: globe bergetar memerah halus

  if (!reduced) {
    function arahkan(cx, cy) {
      target.x = Math.max(-1, Math.min(1, (cx / window.innerWidth - .5) * 2));
      target.y = Math.max(-1, Math.min(1, (cy / window.innerHeight - .5) * 2));
      if (hero) {
        var r = hero.getBoundingClientRect();
        hero.style.setProperty('--mx', ((cx - r.left) / r.width * 100) + '%');
        hero.style.setProperty('--my', ((cy - r.top) / r.height * 100) + '%');
      }
    }
    window.addEventListener('mousemove', function (e) { arahkan(e.clientX, e.clientY); }, { passive: true });
    window.addEventListener('touchmove', function (e) {
      if (e.touches[0]) arahkan(e.touches[0].clientX, e.touches[0].clientY);
    }, { passive: true });
  }

  /* ================================================================
     bumiPerak — mesin canvas 60fps.
     Benua titik cahaya perak (proyeksi bola sungguhan), rim fresnel,
     garis lintang/bujur, 2 cincin orbit 3D + satelit berekor cahaya,
     grillz berkilau (bintik + bintang berlian), angka melayang,
     bintang jatuh sesekali. Login berhasil: semua titik meledak
     menyebar sinematik dengan jejak cahaya + gelombang kejut.
     ================================================================ */
  (function bumiPerak() {
    var cv = document.getElementById('hologram-canvas');
    if (!cv || !cv.getContext) return;
    var ctx = cv.getContext('2d');
    var S = 920, C = S / 2, R = 318;                 // ruang gambar internal
    var dpr = Math.min(2, window.devicePixelRatio || 1);
    cv.width = S * dpr / 2; cv.height = S * dpr / 2; // canvas tampil 460px
    ctx.scale(cv.width / S, cv.height / S);

    var benua = [
      [[-168,66],[-140,70],[-125,72],[-110,68],[-95,70],[-85,66],[-80,62],[-65,50],[-70,42],[-75,35],[-80,26],[-90,20],[-97,16],[-105,20],[-114,29],[-122,37],[-124,46],[-132,56],[-152,60]],
      [[-77,7],[-62,10],[-50,0],[-35,-8],[-39,-15],[-48,-26],[-58,-35],[-65,-41],[-70,-52],[-74,-50],[-73,-37],[-70,-20],[-75,-15],[-80,-5]],
      [[-6,35],[10,37],[20,32],[32,31],[35,24],[40,15],[48,11],[51,10],[40,-5],[39,-18],[35,-26],[25,-34],[18,-33],[13,-18],[9,-1],[9,4],[-8,5],[-16,15],[-10,30]],
      [[-9,43],[-2,49],[5,53],[10,57],[18,56],[24,60],[30,70],[45,68],[50,60],[40,50],[30,46],[22,40],[12,44],[3,43],[-9,37]],
      [[30,70],[60,70],[90,75],[120,73],[150,70],[178,66],[162,60],[142,52],[135,35],[122,30],[108,15],[100,6],[98,16],[92,22],[80,13],[72,20],[60,25],[48,30],[40,42],[30,50]],
      [[95,5],[105,-6],[115,-8],[125,-9],[135,-4],[146,-7],[140,-2],[125,1],[110,1],[100,2]],
      [[113,-22],[122,-17],[132,-11],[142,-11],[146,-19],[150,-30],[147,-38],[140,-38],[130,-32],[118,-35],[114,-28]]
    ];
    function diDalam(lon, lat, poly) {
      var dalam = false;
      for (var i = 0, j = poly.length - 1; i < poly.length; j = i++) {
        var xi = poly[i][0], yi = poly[i][1], xj = poly[j][0], yj = poly[j][1];
        if ((yi > lat) !== (yj > lat) && lon < (xj - xi) * (lat - yi) / (yj - yi) + xi) dalam = !dalam;
      }
      return dalam;
    }
    var biji = 20261216;
    function acak() { biji = (biji * 1103515245 + 12345) % 2147483648; return biji / 2147483648; }

    // Titik benua: padat, tiap titik punya fase kedip + kecepatan ledak.
    var titik = [];
    for (var lat = -58; lat <= 78; lat += 2.55) {
      for (var lon = -180; lon < 180; lon += 2.55) {
        var jLon = lon + (acak() - .5) * 1.7, jLat = lat + (acak() - .5) * 1.7;
        for (var b = 0; b < benua.length; b++) {
          if (diDalam(jLon, jLat, benua[b])) {
            titik.push({ lon: jLon, lat: jLat, s: 1.7 + acak() * 2.6,
              f: acak() * 6.283, v: .55 + acak() * 1.05,
              emas: acak() < .045, px: 0, py: 0 });
            break;
          }
        }
      }
    }
    // Grillz: bintik + bintang berlian di sekeliling globe.
    var grillz = [];
    for (var i = 0; i < 210; i++) {
      var ga = acak() * 6.283, gd = .52 + Math.pow(acak(), .7) * .85;
      grillz.push({ a: ga, d: gd, s: .8 + acak() * 2.3, f: acak() * 6.283,
        bintang: acak() < .16, putar: acak() * 3.14 });
    }
    var angkaTeks = ['2026','17','31','05.00','345','50','3','100','24','07','12','88','360','9','45','2027','H-5','DP'];
    var label = angkaTeks.map(function (t) {
      return { t: t, a: acak() * 6.283, d: .8 + acak() * .5, f: acak() * 6.283, s: 15 + acak() * 13 };
    });
    var meteor = null, meteorBerikut = 2600;

    var TILT = -0.21; // kemiringan sumbu bumi (rad)
    function proyek(lon, lat, putar) {
      var la = lat * Math.PI / 180, lo = (lon + putar) * Math.PI / 180;
      var x = Math.cos(la) * Math.sin(lo), y = Math.sin(la), z = Math.cos(la) * Math.cos(lo);
      var y2 = y * Math.cos(TILT) - z * Math.sin(TILT);
      var z2 = y * Math.sin(TILT) + z * Math.cos(TILT);
      return { x: C + R * x, y: C - R * y2, z: z2 };
    }
    function bintangBerlian(x, y, s, alfa, putarB) {
      ctx.save(); ctx.translate(x, y); ctx.rotate(putarB);
      ctx.beginPath();
      ctx.moveTo(0, -s); ctx.quadraticCurveTo(0, 0, s, 0);
      ctx.quadraticCurveTo(0, 0, 0, s); ctx.quadraticCurveTo(0, 0, -s, 0);
      ctx.quadraticCurveTo(0, 0, 0, -s);
      ctx.fillStyle = 'rgba(255,255,255,' + alfa + ')';
      ctx.shadowColor = 'rgba(235,244,252,.98)'; ctx.shadowBlur = 14;
      ctx.fill(); ctx.restore();
    }

    var mulai = performance.now(), frameTerakhir = mulai;
    function gambar(now) {
      var dt = Math.min(50, now - frameTerakhir); frameTerakhir = now;
      var t = (now - mulai) / 1000;
      // Fisika pegas kursor: kaku cukup, redaman lembut -> natural.
      var k = 0.011 * dt, redam = Math.pow(0.86, dt / 16.7);
      vel.x = (vel.x + (target.x - pos.x) * k) * redam;
      vel.y = (vel.y + (target.y - pos.y) * k) * redam;
      pos.x += vel.x; pos.y += vel.y;

      var sebar = sebarMulai ? Math.min(1, (now - sebarMulai) / 950) : 0;
      var sebarE = 1 - Math.pow(1 - sebar, 3);            // easeOutCubic
      var kunci = terkunciMulai ? Math.max(0, 1 - (now - terkunciMulai) / 900) : 0;
      var getarX = kunci ? Math.sin(now / 28) * 7 * kunci : 0;

      // Maskot: ikut kursor + melayang idle + napas/squash halus.
      if (maskot && !reduced) {
        var layang = Math.sin(t * 1.85) * 10;
        var squash = 1 + Math.sin(t * 1.85 + .6) * .012;
        var miring = pos.x * 7 + vel.x * 260;
        maskot.style.transform =
          'translate(' + (pos.x * 20) + 'px,' + (pos.y * 11 + layang) + 'px)' +
          ' rotate(' + miring + 'deg) scale(' + (2 - squash) * .5 + .5 + ',' + squash + ')';
        if (bayangan) {
          var skala = 1 - (layang + 10) / 90;
          bayangan.style.transform = 'translateX(' + (pos.x * 14) + 'px) scaleX(' + skala + ')';
          bayangan.style.opacity = .55 + (1 - skala) * 1.6;
        }
      }
      if (globeEl && !reduced) {
        globeEl.style.transform = 'translate(' + (pos.x * -26 + getarX) + 'px,' +
          (pos.y * -16) + 'px) rotate(' + (pos.x * 4) + 'deg)';
      }

      ctx.clearRect(0, 0, S, S);
      ctx.globalCompositeOperation = 'lighter';
      var putar = 112 + (reduced ? 0 : t * 6.2) + pos.x * 14;
      var pudar = 1 - sebarE;

      // Aura perak menyatu latar + denyut napas
      var aura = R * (1.32 + Math.sin(t * 1.4) * .035);
      var g = ctx.createRadialGradient(C, C, 30, C, C, aura);
      g.addColorStop(0, 'rgba(238,245,252,' + (.24 * pudar) + ')');
      g.addColorStop(.55, 'rgba(208,224,240,' + (.12 * pudar) + ')');
      g.addColorStop(1, 'rgba(208,224,240,0)');
      ctx.fillStyle = g; ctx.fillRect(0, 0, S, S);

      // Badan bola: gradasi kaca + rim fresnel terang di tepi
      var bola = ctx.createRadialGradient(C - R * .38, C - R * .42, R * .1, C, C, R);
      bola.addColorStop(0, 'rgba(245,250,254,' + (.20 * pudar) + ')');
      bola.addColorStop(.55, 'rgba(200,218,236,' + (.07 * pudar) + ')');
      bola.addColorStop(.88, 'rgba(160,190,220,' + (.05 * pudar) + ')');
      bola.addColorStop(1, 'rgba(225,238,250,' + (.16 * pudar) + ')');
      ctx.beginPath(); ctx.arc(C, C, R, 0, 6.283); ctx.fillStyle = bola; ctx.fill();
      ctx.beginPath(); ctx.arc(C, C, R, 0, 6.283);
      ctx.strokeStyle = 'rgba(236,244,252,' + (.75 * pudar) + ')';
      ctx.lineWidth = 2; ctx.shadowColor = 'rgba(220,234,248,.9)'; ctx.shadowBlur = 22;
      ctx.stroke(); ctx.shadowBlur = 0;
      // Sapuan specular bergerak
      var sapu = (t * .07) % 1.6 - .3;
      var sg = ctx.createLinearGradient(C - R + sapu * 2 * R, C - R, C - R + (sapu + .34) * 2 * R, C + R);
      sg.addColorStop(0, 'rgba(255,255,255,0)');
      sg.addColorStop(.5, 'rgba(255,255,255,' + (.10 * pudar) + ')');
      sg.addColorStop(1, 'rgba(255,255,255,0)');
      ctx.save(); ctx.beginPath(); ctx.arc(C, C, R, 0, 6.283); ctx.clip();
      ctx.fillStyle = sg; ctx.fillRect(C - R, C - R, 2 * R, 2 * R); ctx.restore();

      // Garis lintang/bujur
      ctx.lineWidth = 1.15;
      [-60,-40,-20,0,20,40,60].forEach(function (la) {
        ctx.beginPath(); var jalan = false;
        for (var lo = -180; lo <= 180; lo += 3) {
          var p = proyek(lo, la, putar);
          if (p.z > -0.06) { jalan ? ctx.lineTo(p.x, p.y) : ctx.moveTo(p.x, p.y); jalan = true; }
          else jalan = false;
        }
        ctx.strokeStyle = 'rgba(224,235,247,' + ((la === 0 ? .42 : .26) * pudar) + ')'; ctx.stroke();
      });
      for (var bj = 0; bj < 12; bj++) {
        ctx.beginPath(); var jalan2 = false;
        for (var la2 = -84; la2 <= 84; la2 += 3) {
          var p2 = proyek(bj * 30, la2, putar);
          if (p2.z > -0.06) { jalan2 ? ctx.lineTo(p2.x, p2.y) : ctx.moveTo(p2.x, p2.y); jalan2 = true; }
          else jalan2 = false;
        }
        ctx.strokeStyle = 'rgba(224,235,247,' + (.19 * pudar) + ')'; ctx.stroke();
      }

      // Benua titik cahaya perak (+ sedikit emas) — meledak menyebar
      for (var ti = 0; ti < titik.length; ti++) {
        var d = titik[ti], p3 = proyek(d.lon, d.lat, putar);
        if (p3.z < -0.14 && !sebar) continue;
        var kedip = .6 + .4 * Math.sin(t * 2.4 * d.v + d.f);
        var dx = p3.x - C, dy = p3.y - C, jauh = Math.sqrt(dx * dx + dy * dy) || 1;
        var dorong = sebarE * sebarE * (190 + 430 * (jauh / R)) * d.v;
        var x = p3.x + dx / jauh * dorong;
        var y = p3.y + dy / jauh * dorong - sebarE * sebarE * 70 * d.v
              + (sebar ? sebar * sebar * 46 * d.v : 0);   // gravitasi halus
        var dalam = Math.max(0, p3.z);
        var alfa = (0.16 + 0.84 * dalam) * kedip * (1 - sebarE * .88);
        if (alfa <= .01) continue;
        var ukuran = d.s * (0.62 + 0.62 * dalam) * (1 + sebarE * 1.1);
        if (sebar && d.px) {  // jejak cahaya saat menyebar
          ctx.beginPath(); ctx.moveTo(d.px, d.py); ctx.lineTo(x, y);
          ctx.strokeStyle = 'rgba(238,245,252,' + (alfa * .55) + ')';
          ctx.lineWidth = ukuran * .8; ctx.stroke();
        }
        d.px = x; d.py = y;
        ctx.beginPath(); ctx.arc(x, y, ukuran, 0, 6.283);
        ctx.fillStyle = d.emas
          ? 'rgba(255,224,150,' + alfa + ')'
          : 'rgba(240,247,253,' + alfa + ')';
        ctx.shadowColor = d.emas ? 'rgba(255,210,110,.95)' : 'rgba(222,235,248,.95)';
        ctx.shadowBlur = 10; ctx.fill(); ctx.shadowBlur = 0;
      }
      // Gelombang kejut saat menyebar
      if (sebar && sebar < 1) {
        [0, .18, .36].forEach(function (geser) {
          var w = Math.max(0, sebar - geser) / (1 - geser);
          if (w <= 0) return;
          ctx.beginPath(); ctx.arc(C, C, R * (0.55 + w * 1.15), 0, 6.283);
          ctx.strokeStyle = 'rgba(240,247,253,' + (.5 * (1 - w)) + ')';
          ctx.lineWidth = 3 - w * 2; ctx.shadowColor = 'rgba(230,240,250,.9)';
          ctx.shadowBlur = 18; ctx.stroke(); ctx.shadowBlur = 0;
        });
      }

      // Dua cincin orbit 3D + satelit berekor
      [[1.24, .34, -0.32, .085, 1], [1.38, .26, 0.24, -.055, -1]].forEach(function (o) {
        var rr = R * o[0], miringO = o[2];
        ctx.beginPath();
        for (var s2 = 0; s2 <= 72; s2++) {
          var a2 = s2 / 72 * 6.283;
          var ox = Math.cos(a2) * rr, oy = Math.sin(a2) * rr * o[1];
          var rx = C + ox * Math.cos(miringO) - oy * Math.sin(miringO);
          var ry = C + ox * Math.sin(miringO) + oy * Math.cos(miringO);
          s2 ? ctx.lineTo(rx, ry) : ctx.moveTo(rx, ry);
        }
        ctx.strokeStyle = 'rgba(228,238,249,' + (.4 * pudar) + ')';
        ctx.lineWidth = 1.4; ctx.stroke();
        var sa = t * o[3] * 6.283 * o[4] + o[2] * 4;
        for (var ekor = 14; ekor >= 0; ekor--) {
          var ea = sa - ekor * .035 * o[4];
          var ex = Math.cos(ea) * rr, ey = Math.sin(ea) * rr * o[1];
          var px = C + ex * Math.cos(miringO) - ey * Math.sin(miringO);
          var py = C + ex * Math.sin(miringO) + ey * Math.cos(miringO);
          ctx.beginPath();
          ctx.arc(px, py, ekor === 0 ? 6 : 3.6 * (1 - ekor / 16), 0, 6.283);
          ctx.fillStyle = 'rgba(245,250,254,' + ((1 - ekor / 15) * .9 * pudar) + ')';
          ctx.shadowColor = 'rgba(230,240,250,.98)'; ctx.shadowBlur = ekor === 0 ? 24 : 10;
          ctx.fill(); ctx.shadowBlur = 0;
        }
      });

      // Grillz berkilau: bintik + bintang berlian berkelip
      for (var gi = 0; gi < grillz.length; gi++) {
        var gd2 = grillz[gi];
        var ga2 = gd2.a + t * .045;
        var jarak = R * gd2.d * (1 + sebarE * 1.7);
        var gx = C + Math.cos(ga2) * jarak, gy = C + Math.sin(ga2) * jarak * .94;
        var kilau = Math.pow(.5 + .5 * Math.sin(t * 2.6 + gd2.f), 3);
        var galfa = (.18 + .82 * kilau) * (1 - sebarE * .75);
        if (gd2.bintang) bintangBerlian(gx, gy, 5 + gd2.s * 4.2 * (.6 + kilau), galfa, gd2.putar + t * .5);
        else {
          ctx.beginPath(); ctx.arc(gx, gy, gd2.s * (.7 + kilau * .7), 0, 6.283);
          ctx.fillStyle = 'rgba(255,255,255,' + galfa + ')';
          ctx.shadowColor = 'rgba(235,244,252,.98)'; ctx.shadowBlur = 11;
          ctx.fill(); ctx.shadowBlur = 0;
        }
      }
      // Angka/data kecil melayang, memudar di belakang globe
      ctx.textAlign = 'center';
      label.forEach(function (d) {
        var a3 = d.a + t * .04, jarak2 = R * d.d * (1 + sebarE * 1.45);
        var x3 = C + Math.cos(a3) * jarak2;
        var y3 = C + Math.sin(a3) * jarak2 * .92 + Math.sin(t * .9 + d.f) * 8;
        ctx.font = '600 ' + d.s + 'px Poppins, sans-serif';
        ctx.fillStyle = 'rgba(232,241,250,' + (.52 * pudar) + ')';
        ctx.fillText(d.t, x3, y3);
      });
      // Bintang jatuh sesekali
      if (!reduced && !sebar) {
        if (!meteor && now > meteorBerikut) {
          meteor = { x: C + (acak() - .2) * R * 1.5, y: C - R * (0.7 + acak() * .5), lahir: now };
          meteorBerikut = now + 3400 + acak() * 4200;
        }
        if (meteor) {
          var umur = (now - meteor.lahir) / 850;
          if (umur >= 1) meteor = null;
          else {
            var mx = meteor.x - umur * 330, my = meteor.y + umur * 190;
            var mg = ctx.createLinearGradient(mx, my, mx + 120, my - 68);
            mg.addColorStop(0, 'rgba(255,255,255,' + (.95 * (1 - umur)) + ')');
            mg.addColorStop(1, 'rgba(255,255,255,0)');
            ctx.beginPath(); ctx.moveTo(mx, my); ctx.lineTo(mx + 120, my - 68);
            ctx.strokeStyle = mg; ctx.lineWidth = 3; ctx.lineCap = 'round';
            ctx.shadowColor = 'rgba(240,248,255,.95)'; ctx.shadowBlur = 16;
            ctx.stroke(); ctx.shadowBlur = 0;
          }
        }
      }
      ctx.globalCompositeOperation = 'source-over';
      if (reduced) { if (sebar && sebar < 1) requestAnimationFrame(gambar); return; }
      if (document.hidden) { setTimeout(function () { requestAnimationFrame(gambar); }, 350); return; }
      requestAnimationFrame(gambar);
    }
    requestAnimationFrame(gambar);
  })();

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

  function tampilTerkunci(pesan) {
    bunyiMemeTerkunci();
    terkunciMulai = performance.now();
    shell.classList.remove('shake'); void shell.offsetWidth; shell.classList.add('shake');
    document.getElementById('overlay-scene').style.display = 'none';
    document.getElementById('lock-stage').style.display = 'grid';
    document.getElementById('overlay-title').textContent = 'Terkunci!';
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
    for (var i = 0; i < 26; i++) {
      var s = document.createElement('span');
      s.className = 'trail'; s.textContent = '✦';
      s.style.left = (6 + i * 3.1) + '%';
      s.style.bottom = (90 + Math.sin(i / 25 * Math.PI) * 130 + (i % 3) * 16) + 'px';
      s.style.fontSize = (13 + (i % 4) * 6) + 'px';
      s.style.animationDelay = (i * .062) + 's';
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
        if (gagal) {
          btn.disabled = false; btn.textContent = 'Masuk sebagai Admin';
          tampilTerkunci('Username atau password salah, coba lagi ya.');
          return;
        }
        bunyiBerangkat();
        sebarMulai = performance.now();   // bumi menyebar sinematik dulu
        document.getElementById('overlay-title').textContent = 'Berangkat!';
        document.getElementById('overlay-text').textContent = 'Login berhasil, menuju dashboard…';
        setTimeout(function () {
          taburJejak();
          overlay.className = 'login-overlay show journey';
          overlay.setAttribute('aria-hidden', 'false');
        }, reduced ? 60 : 820);
        setTimeout(function () { window.location.href = res.url; }, reduced ? 240 : 2750);
      }).catch(function () {
        btn.disabled = false; btn.textContent = 'Masuk sebagai Admin';
        form.submit();
      });
    });
  }
})();
</script>
@endsection
