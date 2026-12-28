@extends('layouts.app')
@section('title','Daftar Tour Leader')
@section('content')
<span class="eyebrow">Tour Leader</span>
<h1>Daftar Tour Leader</h1>
<p class="muted">Buat akunmu sendiri pakai kode undangan dari kantor. Satu kode untuk satu orang, sekali pakai. Tanpa email: cukup nama, username, dan password pilihanmu sendiri. Trip akan muncul setelah kantor menugaskanmu.</p>
<div class="card">
<form method="POST" action="{{ route('tour-leader.register.store') }}">
    @csrf
    <label for="code">Kode undangan dari kantor</label>
    <input id="code" name="code" required maxlength="30" autocomplete="off"
           placeholder="cth. TL-AB12-CD34" autofocus>
    <label for="name">Nama</label>
    <input id="name" name="name" required maxlength="255" value="{{ old('name') }}"
           placeholder="cth. Asep" autocomplete="name">
    <label for="username">Username login (pilihanmu)</label>
    <input id="username" name="username" required maxlength="50" value="{{ old('username') }}"
           placeholder="cth. asep" autocomplete="username">
    <label for="whatsapp">Nomor WhatsApp (opsional)</label>
    <input id="whatsapp" name="whatsapp" maxlength="20" inputmode="tel"
           value="{{ old('whatsapp') }}" placeholder="cth. 081234567890" autocomplete="tel">
    <label for="password">Password (min. 8 karakter, pilihanmu)</label>
    <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
    <label for="password_confirmation">Ulangi password</label>
    <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
    <div style="margin-top:18px"><button class="btn yellow" type="submit">Buat Akun Saya</button></div>
</form>
<p class="muted" style="margin-top:14px">Sudah punya akun? <a href="{{ route('login') }}">Login</a></p>
</div>
@endsection
