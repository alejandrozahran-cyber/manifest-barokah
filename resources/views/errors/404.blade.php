@extends('layouts.app')
@section('title', 'Halaman Tidak Ditemukan')
@section('content')
<div class="card empty" style="margin-top:26px">
    <div class="empty-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8M8.5 11h5"/></svg>
    </div>
    <strong>Halaman tidak ditemukan (404)</strong>
    <p class="muted">Link ini mungkin sudah tidak berlaku — misalnya trip atau peserta
        yang dituju sudah dihapus (masuk Sampah) atau alamatnya berubah.
        Data lain tetap aman, silakan kembali lewat menu di atas.</p>
    <div class="row" style="justify-content:center;margin-top:18px">
        @auth
            {{-- Tombol mengikuti role: marketing tidak diarahkan ke
                 halaman operasional yang pasti menolaknya. --}}
            @if (auth()->user()->isMarketing())
                <a class="btn" href="{{ route('marketing.index') }}">Ke Pusat Konten</a>
                <a class="btn ghost" href="{{ route('marketing.ideas.index') }}">Ke Bank Ide</a>
                <a class="btn ghost" href="{{ route('marketing.report') }}">Ke Laporan Marketing</a>
            @elseif (auth()->user()->isOperasional())
                <a class="btn" href="{{ route('trips.index') }}">Ke Daftar Trip</a>
                <a class="btn ghost" href="{{ route('notifications.index') }}">Ke Notifikasi</a>
                <a class="btn ghost" href="{{ route('trash.index') }}">Cek Sampah</a>
            @else
                <a class="btn" href="{{ route('password.edit') }}">Ke Ganti Password</a>
            @endif
        @else
            {{-- URL relatif (path saja): tombol selalu menuju /login di
                 host yang sama dengan halaman ini, tidak bergantung pada
                 APP_URL/proxy yang bisa membuat URL absolut salah host
                 lalu 404 lagi. Route-nya GET /login bernama 'login'
                 (routes/web.php); tidak ada route /admin/login. --}}
            <a class="btn" href="{{ route('login', [], false) }}">Login Admin</a>
        @endauth
    </div>
</div>
@endsection
