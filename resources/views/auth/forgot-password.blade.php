@extends('layouts.app')
@section('title','Lupa Sandi')
@section('content')
<span class="eyebrow">Keamanan Akun</span>
<h1>Lupa Sandi</h1>
<p class="muted">Masukkan email yang terdaftar di akunmu. Kami kirim tautan reset sandi yang berlaku 60 menit dan hanya bisa dipakai sekali.</p>
<div class="card">
<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <label for="email">Email</label>
    <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" autofocus>
    <div style="margin-top:18px"><button class="btn yellow" type="submit">Kirim Tautan Reset</button></div>
</form>
<p class="muted" style="margin-top:14px"><a href="{{ route('login') }}">Kembali ke login</a></p>
</div>
@endsection
