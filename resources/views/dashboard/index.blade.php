@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
    use App\Support\Rupiah;
    // Kartu dashboard mengikuti menu user ini (MenuCatalog yang sama
    // dengan sidebar/dock + Settings), bukan daftar hardcoded:
    // menu utama pilihan user tampil dulu, sisanya di bawah.
    $dashUser = auth()->user();
    $dashItems = \App\Support\MenuCatalog::allowedFor($dashUser);
    $dashMainKeys = array_values(array_filter(
        \App\Support\MenuCatalog::mainKeysFor($dashUser),
        fn ($key) => $key !== 'dashboard' && isset($dashItems[$key])
    ));
    $dashMoreKeys = array_values(array_filter(
        \App\Support\MenuCatalog::moreKeysFor($dashUser),
        fn ($key) => $key !== 'dashboard' && isset($dashItems[$key])
    ));
    $dashDescriptions = [
        'trips' => 'Peserta, kursi & pembayaran · '.$tripCount.' trip',
        'guidebooks' => 'Panduan peserta siap cetak · '.$guidebookCount.' buku',
        'packages' => 'Susun paket & hitung harga · '.$packageCount.' paket',
        'keuangan' => 'Uang masuk & belum lunas',
        'notifications' => $unreadNotifications > 0 ? $unreadNotifications.' belum dibaca' : 'Tidak ada yang baru',
        'invoice' => 'Invoice peserta & lanjutan',
        'invoice-advance' => 'Invoice bebas untuk klien & vendor',
        'penawaran' => 'Estimasi harga untuk calon peserta',
        'trash' => 'Pulihkan data yang terhapus',
        'settings' => 'Audit, cadangan, sesi, reminder, password',
        'marketing' => 'Konten & jadwal posting',
        'ideas' => 'Kumpulan ide konten',
        'strategy' => 'Strategi mingguan',
        'report' => 'Laporan marketing',
    ];
    $dashLabels = ['packages' => 'Buat Paket · Elena', 'invoice' => 'Invoice'];
@endphp

<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Barokah Tour Indonesia</span>
        <h1>Halo, {{ auth()->user()->name }}</h1>
        {{-- Angka di bawah adalah total keseluruhan, bukan hanya hari ini. --}}
        <p class="muted">Ringkasan operasional keseluruhan (semua trip). Pilih menu di bawah untuk mulai kerja.</p>
    </div>
    <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
</div>

<div class="grid dash-stats">
    <div class="stat"><div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($totalMoneyIn) }}</div></div>
    <div class="stat"><div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($totalOutstanding) }}</div></div>
    <div class="stat"><div class="label">Jumlah trip (total)</div><div class="value">{{ $tripCount }}</div></div>
    <div class="stat"><div class="label">Notifikasi belum dibaca</div><div class="value">{{ $unreadNotifications }}</div></div>
</div>

<h2>Menu Utama</h2>
@if ($dashMainKeys === [] && $dashMoreKeys === [])
    <div class="card empty">
        <strong>Belum ada menu untuk akun ini</strong>
        <p class="muted">Menu belum diatur untuk role akunmu. Hubungi admin bila ini tidak seharusnya.</p>
    </div>
@else
    @if ($dashMainKeys !== [])
    <div class="menu-grid">
        @foreach ($dashMainKeys as $key)
            @php $item = $dashItems[$key]; @endphp
            <a class="menu-card" href="{{ route($item['route']) }}">
                <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                <span class="menu-text"><strong>{{ $dashLabels[$key] ?? $item['label'] }}</strong><small>{{ $dashDescriptions[$key] ?? $item['label'] }}</small></span>
                @if ($key === 'notifications' && $unreadNotifications > 0)<span class="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
                <span class="menu-arrow" aria-hidden="true">›</span>
            </a>
        @endforeach
    </div>
    @endif

    @if ($dashMoreKeys !== [])
    <h2>Menu Lainnya</h2>
    <div class="menu-grid">
        @foreach ($dashMoreKeys as $key)
            @php $item = $dashItems[$key]; @endphp
            <a class="menu-card" href="{{ route($item['route']) }}">
                <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                <span class="menu-text"><strong>{{ $dashLabels[$key] ?? $item['label'] }}</strong><small>{{ $dashDescriptions[$key] ?? $item['label'] }}</small></span>
                @if ($key === 'notifications' && $unreadNotifications > 0)<span class="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
                <span class="menu-arrow" aria-hidden="true">›</span>
            </a>
        @endforeach
    </div>
    @endif
    <p class="muted">Menu utama bisa diganti di <a href="{{ route('settings.index') }}">Settings</a> (maksimal 4 menu + Lainnya di HP; sidebar desktop menampilkan semua menu).</p>
@endif

<h2>Keberangkatan Terdekat</h2>
@forelse ($upcomingTrips as $trip)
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
@empty
    <div class="card empty">
        <strong>Belum ada keberangkatan terdekat</strong>
        <p class="muted">Tidak ada trip dengan tanggal keberangkatan mulai hari ini. Buat trip baru, atau lihat daftar trip yang sudah ada.</p>
        <p class="row" style="justify-content:center">
            <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
            <a class="btn ghost" href="{{ route('trips.index') }}">Daftar Trip</a>
        </p>
    </div>
@endforelse
@endsection
