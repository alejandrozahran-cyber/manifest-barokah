@extends('layouts.app')
@section('title','Ganti Password')
@section('content')
<span class="eyebrow">Keamanan Akun</span>
<h1>Ganti Password</h1>
<p class="muted">Mengganti password akan mencabut semua token API aplikasi Flutter milik akun ini, jadi aplikasi perlu login ulang.</p>
<div class="card">
<form method="POST" action="{{ route('password.update') }}"
      data-confirm="Ganti password sekarang? Semua token API aplikasi Flutter akun ini dicabut dan aplikasi perlu login ulang.">
    @csrf @method('PUT')
    <label for="current_password">Password saat ini</label>
    <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
    <label for="password">Password baru (minimal 8 karakter)</label>
    <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
    <label for="password_confirmation">Ulangi password baru</label>
    <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
    <div style="margin-top:18px"><button class="btn yellow" type="submit">Ganti Password</button></div>
</form>
</div>
@endsection
