@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php use App\Support\Rupiah; @endphp

<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Barokah Tour Indonesia</span>
        <h1>Halo, {{ auth()->user()->name }}</h1>
        <p class="muted">Ringkasan operasional hari ini. Pilih menu di bawah untuk mulai kerja.</p>
    </div>
    <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
</div>

<div class="grid dash-stats">
    <div class="stat"><div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($totalMoneyIn) }}</div></div>
    <div class="stat"><div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($totalOutstanding) }}</div></div>
    <div class="stat"><div class="label">Jumlah trip</div><div class="value">{{ $tripCount }}</div></div>
    <div class="stat"><div class="label">Notifikasi baru</div><div class="value">{{ $unreadNotifications }}</div></div>
</div>

<h2>Menu Utama</h2>
<div class="menu-grid">
    <a class="menu-card" href="{{ route('trips.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 16.5 5.6 7.8A2 2 0 0 1 7.6 6.2h8.8a2 2 0 0 1 2 1.6L20 16.5"/><path d="M3.5 16.5h17v2.2a1.3 1.3 0 0 1-1.3 1.3H4.8a1.3 1.3 0 0 1-1.3-1.3Z"/><circle cx="7.4" cy="13.2" r="1.1" fill="currentColor" stroke="none"/><circle cx="16.6" cy="13.2" r="1.1" fill="currentColor" stroke="none"/></svg></span>
        <span class="menu-text"><strong>Daftar Trip</strong><small>Peserta, kursi &amp; pembayaran · {{ $tripCount }} trip</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('guidebooks.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></svg></span>
        <span class="menu-text"><strong>Buku Panduan</strong><small>Panduan peserta siap cetak · {{ $guidebookCount }} buku</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('packages.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v3M12 18v3M3 12h3M18 12h3"/><rect x="7" y="7" width="10" height="10" rx="3"/><circle cx="10" cy="11" r=".6" fill="currentColor"/><circle cx="14" cy="11" r=".6" fill="currentColor"/><path d="M10 14.5c.6.5 1.3.8 2 .8s1.4-.3 2-.8"/></svg></span>
        <span class="menu-text"><strong>Buat Paket · Elena</strong><small>Susun paket &amp; hitung harga · {{ $packageCount }} paket</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('keuangan.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg></span>
        <span class="menu-text"><strong>Keuangan</strong><small>Uang masuk &amp; belum lunas</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('invoices.dashboard') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3.5h12V21l-2-1.4-2 1.4-2-1.4L10 21l-2-1.4L6 21Z"/><path d="m9 12.5 2 2 4-4.5"/></svg></span>
        <span class="menu-text"><strong>Invoice</strong><small>Invoice peserta &amp; lanjutan</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('invoices.advance.estimates.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3.5h7L19 8v12.5H7Z"/><path d="M14 3.5V8h5M10 13h6M10 16.5h6"/></svg></span>
        <span class="menu-text"><strong>Penawaran</strong><small>Estimasi harga untuk calon peserta</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('notifications.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/></svg></span>
        <span class="menu-text"><strong>Notifikasi</strong><small>{{ $unreadNotifications > 0 ? $unreadNotifications.' belum dibaca' : 'Tidak ada yang baru' }}</small></span>
        @if ($unreadNotifications > 0)<span class="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('trash.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13M10 11v6M14 11v6"/></svg></span>
        <span class="menu-text"><strong>Sampah</strong><small>Pulihkan data yang terhapus</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('settings.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3.2"/><path d="M12 2.8v3M12 18.2v3M2.8 12h3M18.2 12h3M5.5 5.5l2.1 2.1M16.4 16.4l2.1 2.1M18.5 5.5l-2.1 2.1M7.6 16.4l-2.1 2.1"/></svg></span>
        <span class="menu-text"><strong>Settings</strong><small>Audit, cadangan, sesi, reminder, password</small></span>
        <span class="menu-arrow">›</span>
    </a>
</div>

@if ($upcomingTrips->isNotEmpty())
<h2>Keberangkatan Terdekat</h2>
@foreach ($upcomingTrips as $trip)
    <div class="card">
        <div class="row between">
            <div>
                <strong style="font-size:16.5px">{{ $trip->name }}</strong>
                <div class="muted">{{ $trip->departure_date->translatedFormat('l, d F Y') }} • {{ Rupiah::format($trip->price_per_person) }}/orang</div>
            </div>
            <a class="btn small ghost" href="{{ route('trips.show', $trip) }}">Buka Manifest</a>
        </div>
        @php $seatPct = $trip->seat_quota > 0 ? min(100, (int) round($trip->seatsTaken() / $trip->seat_quota * 100)) : 0; @endphp
        <div class="seat-progress" role="progressbar" aria-label="Kursi terisi {{ $trip->name }}" aria-valuenow="{{ $seatPct }}" aria-valuemin="0" aria-valuemax="100">
            <div class="seat-progress-head"><span>Kursi terisi</span><span><b>{{ $trip->seatsTaken() }}/{{ $trip->seat_quota }}</b> · sisa {{ $trip->seatsLeft() }} · {{ $seatPct }}%</span></div>
            <div class="seat-track"><div class="seat-fill{{ $seatPct >= 85 ? ' nearly-full' : '' }}" style="--seat-pct:{{ $seatPct }}%"></div></div>
        </div>
    </div>
@endforeach
@endif
@endsection
