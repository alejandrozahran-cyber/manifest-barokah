@extends('layouts.app')
@section('title', 'Login')
@section('content')
<div class="login-wrap"><div class="card">
    <span class="eyebrow">Admin Barokah</span>
    <h1>Login Admin</h1>
    <p class="muted">Masuk untuk mengelola manifest peserta Barokah Tour Indonesia.</p>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required>
        <div style="margin-top:18px">
            <button class="btn yellow block" type="submit">Masuk</button>
        </div>
    </form>
</div></div>
@endsection
