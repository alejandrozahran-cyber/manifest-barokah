@extends('layouts.app')
@section('title', 'Login')
@section('content')
<style>
  /* Login ala referensi onboarding: panel maskot besar + form bersih,
     identitas Barokah biru Vivid Azure glass premium. */
  .login-shell{max-width:920px;margin:26px auto;display:grid;grid-template-columns:1.05fr .95fr;
    border-radius:34px;overflow:hidden;box-shadow:0 34px 80px rgba(0,16,34,.45);
    border:1px solid rgba(255,255,255,.45)}
  .login-hero{position:relative;overflow:hidden;padding:34px 34px 30px;min-height:560px;
    background:linear-gradient(165deg,#33BEFF 0%,#00AAFF 42%,#0077CC 78%,#005F99 100%)}
  .login-hero .cloud{position:absolute;background:rgba(255,255,255,.34);border-radius:999px;filter:blur(1px)}
  .login-hero .cloud::before,.login-hero .cloud::after{content:"";position:absolute;background:inherit;border-radius:50%}
  .login-hero .c1{width:210px;height:62px;top:44px;left:-46px}
  .login-hero .c1::before{width:92px;height:92px;top:-44px;left:34px}
  .login-hero .c1::after{width:64px;height:64px;top:-28px;right:22px}
  .login-hero .c2{width:250px;height:70px;top:96px;right:-74px;background:rgba(255,255,255,.26)}
  .login-hero .c2::before{width:104px;height:104px;top:-50px;left:44px}
  .login-hero .c2::after{width:70px;height:70px;top:-30px;right:30px}
  .login-hero .spark{position:absolute;color:#FFF3C4;font-size:22px;text-shadow:0 0 14px rgba(255,220,120,.95);
    animation:sparkle 2.6s ease-in-out infinite}
  @keyframes sparkle{0%,100%{opacity:.45;transform:scale(.82) rotate(0deg)}50%{opacity:1;transform:scale(1.14) rotate(18deg)}}
  .login-hero .hero-logo{position:relative;z-index:2;height:52px;width:auto;filter:drop-shadow(0 5px 12px rgba(0,30,60,.35))}
  .mascot-stage{position:relative;z-index:2;display:grid;place-items:center;margin-top:8px}
  .mascot-bob{animation:bob 3.4s ease-in-out infinite}
  @keyframes bob{0%,100%{transform:translateY(0)}50%{transform:translateY(-11px)}}
  #login-maskot{height:300px;width:auto;will-change:transform;
    transition:transform .28s cubic-bezier(.22,1,.36,1);
    filter:drop-shadow(0 22px 26px rgba(0,35,70,.38))}
  .mascot-shadow{width:180px;height:24px;margin-top:-8px;border-radius:50%;
    background:radial-gradient(ellipse,rgba(0,40,80,.42),transparent 68%);
    animation:shadowPulse 3.4s ease-in-out infinite}
  @keyframes shadowPulse{0%,100%{transform:scaleX(1);opacity:.85}50%{transform:scaleX(.82);opacity:.6}}
  .login-hero h2{position:relative;z-index:2;margin:16px 0 6px;color:#fff;font-size:31px;
    line-height:1.16;letter-spacing:-.03em;text-shadow:0 3px 18px rgba(0,40,80,.35)}
  .login-hero p{position:relative;z-index:2;margin:0;color:rgba(255,255,255,.9);font-size:14.5px;line-height:1.55}
  .login-form{padding:42px 40px;background:linear-gradient(165deg,rgba(255,255,255,.94),rgba(232,247,255,.9));
    color:#12303F;display:flex;flex-direction:column;justify-content:center}
  .login-form .eyebrow{color:#0077CC}
  .login-form h1{color:#0B2B40;text-shadow:none;margin:4px 0 6px}
  .login-form .muted{color:#5B7A8A}
  .login-form label{color:#23485E}
  .login-form input{color:#12303F;background:#fff;border:1.5px solid #CFEAF7;box-shadow:inset 0 1px 4px rgba(0,90,140,.07)}
  .login-form input:focus{border-color:#00AAFF;box-shadow:0 0 0 4px rgba(0,170,255,.18)}
  .login-form .btn{width:100%;justify-content:center;padding:15px;font-size:16px;border-radius:16px}
  @media (max-width:760px){
    .login-shell{grid-template-columns:1fr;margin:14px auto}
    .login-hero{min-height:0;padding:26px 24px 22px}
    #login-maskot{height:218px}
    .login-hero h2{font-size:25px}
    .login-form{padding:30px 24px}
  }
  @media (prefers-reduced-motion:reduce){
    .mascot-bob,.mascot-shadow,.login-hero .spark{animation:none!important}
    #login-maskot{transition:none!important}
  }
</style>

<div class="login-shell">
  <section class="login-hero" aria-label="Maskot Barokah">
    <div class="cloud c1"></div><div class="cloud c2"></div>
    <span class="spark" style="top:70px;left:46%">✦</span>
    <span class="spark" style="top:170px;left:12%;animation-delay:.7s">✦</span>
    <span class="spark" style="top:150px;right:14%;animation-delay:1.3s">✦</span>
    <img class="hero-logo" src="{{ asset('images/logo-barokah.png') }}" alt="Barokah tour and travel">
    <div class="mascot-stage">
      <div class="mascot-bob">
        <img id="login-maskot" src="{{ asset('images/maskot-barokah.png') }}" alt="Maskot Barokah">
      </div>
      <div class="mascot-shadow"></div>
    </div>
    <h2>Manifest, kursi, dan invoice dalam satu tempat.</h2>
    <p>Geser kursornya — maskot Barokah ngikutin pandanganmu. Masuk sebagai admin untuk mengelola peserta Barokah Tour Indonesia.</p>
  </section>

  <section class="login-form">
    <span class="eyebrow">Admin Barokah</span>
    <h1>Log in</h1>
    <p class="muted">Masuk untuk mengelola manifest peserta Barokah Tour Indonesia.</p>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="Email admin" required autofocus>
        <label for="password">Password</label>
        <input id="password" type="password" name="password" placeholder="Password" required>
        <div style="margin-top:22px">
            <button class="btn" type="submit">Masuk sebagai Admin</button>
        </div>
    </form>
    <p class="muted" style="margin-top:16px;font-size:12.5px">Ingat Liburan, Ingat Barokah Tour Indonesia! Barokah Tour? Barokallah!</p>
  </section>
</div>

<script>
  // Maskot bergerak + pandangannya mengikuti kursor (halus, terbatas).
  (function () {
    const maskot = document.getElementById('login-maskot');
    if (!maskot || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    let raf = null;
    function gerak(x, y) {
      const r = maskot.getBoundingClientRect();
      const cx = r.left + r.width / 2, cy = r.top + r.height * 0.34;
      const dx = Math.max(-1, Math.min(1, (x - cx) / (window.innerWidth / 2)));
      const dy = Math.max(-1, Math.min(1, (y - cy) / (window.innerHeight / 2)));
      maskot.style.transform =
        'translate(' + (dx * 16) + 'px,' + (dy * 9) + 'px) rotate(' + (dx * 6) + 'deg)';
    }
    window.addEventListener('mousemove', function (e) {
      if (raf) return;
      raf = requestAnimationFrame(function () { raf = null; gerak(e.clientX, e.clientY); });
    }, { passive: true });
    window.addEventListener('touchmove', function (e) {
      if (e.touches[0]) gerak(e.touches[0].clientX, e.touches[0].clientY);
    }, { passive: true });
    document.addEventListener('mouseleave', function () { maskot.style.transform = ''; });
  })();
</script>
@endsection
