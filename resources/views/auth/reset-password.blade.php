@extends('layouts.app')
@section('title','Reset Sandi')
@section('content')
<span class="eyebrow">Keamanan Akun</span>
<h1>Reset Sandi</h1>
<p class="muted">Buat password baru minimal 8 karakter. Setelah reset, semua perangkat wajib login ulang.</p>
<div class="card">
<form method="POST" action="{{ route('password.reset.store') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <label for="email">Email</label>
    <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email">
    <label for="password">Password baru (minimal 8 karakter)</label>
    <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
    <label for="password_confirmation">Ulangi password baru</label>
    <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
    <div style="margin-top:18px"><button class="btn yellow" type="submit">Reset Sandi</button></div>
</form>
<p class="muted" style="margin-top:14px"><a href="{{ route('password.request') }}">Minta tautan baru</a></p>
</div>
@endsection
