@extends('layouts.app')
@section('title', 'Akses Ditolak')
@section('content')
<div class="card empty" style="margin-top:26px">
    <div class="empty-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
    </div>
    <strong>Akses ditolak (403)</strong>
    <p class="muted">{{ ($exception ?? null)?->getMessage() ?: 'Akun ini tidak punya akses ke halaman tersebut.' }}
        Data tetap aman dan tidak ada yang berubah.</p>
    <div class="row" style="justify-content:center;margin-top:18px">
        @auth
            @if (auth()->user()->isMarketing())
                <a class="btn" href="{{ route('marketing.index') }}">Ke Pusat Konten</a>
            @elseif (auth()->user()->isOperasional())
                <a class="btn" href="{{ route('trips.index') }}">Ke Daftar Trip</a>
            @else
                <a class="btn" href="{{ route('password.edit') }}">Ke Ganti Password</a>
                <form method="POST" action="{{ route('logout') }}" style="display:inline">
                    @csrf
                    <button class="btn ghost" type="submit">Keluar / Login Ulang</button>
                </form>
            @endif
        @else
            <a class="btn" href="{{ route('login', [], false) }}">Login Admin</a>
        @endauth
    </div>
</div>
@endsection
