@extends('layouts.app')
@section('title', 'Daftar Trip')
@section('content')
@php use App\Support\Rupiah; @endphp

<div class="page-head flex flex-wrap items-end justify-between gap-4">
    <div class="page-head-text">
        <span class="eyebrow">Manifest Keberangkatan</span>
        <h1>Daftar Trip</h1>
        <p class="muted">Cari perjalanan untuk mengelola peserta, pembayaran, dan denah duduk.</p>
    </div>
    <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
</div>


<div class="trip-dashboard">
<div class="grid">
    <div class="stat"><div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($totalMoneyIn) }}</div></div>
    <div class="stat"><div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($totalOutstanding) }}</div></div>
    <div class="stat"><div class="label">Jumlah trip (semua)</div><div class="value">{{ $tripCount }}</div></div>
</div>

<form method="GET" action="{{ route('trips.index') }}" class="card ops-filter" aria-label="Cari dan saring trip">
    <div class="grid">
        <div><label for="trip-search">Cari trip atau tujuan</label><input id="trip-search" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="cth. Dufan atau Bandung"></div>
        <div><label for="trip-period">Keberangkatan</label><select id="trip-period" name="period">
            <option value="">Semua trip</option>
            <option value="upcoming" @selected($period === 'upcoming')>Hari ini &amp; mendatang</option>
            <option value="past" @selected($period === 'past')>Riwayat trip</option>
        </select></div>
    </div>
    <div class="row" style="margin-top:12px"><button class="btn" type="submit">Cari Trip</button>
        @if ($search !== '' || $period !== '')<a class="btn ghost" href="{{ route('trips.index') }}">Reset filter</a>@endif
        <span class="muted">{{ $trips->total() }} trip ditemukan</span>
    </div>
</form>

@forelse ($trips as $trip)
    <div class="card trip-card">
        @if ($trip->photoUrl())
            <img class="trip-photo" src="{{ $trip->photoUrl() }}" alt="Foto {{ $trip->name }}" loading="lazy" onerror="this.style.display='none'">
        @endif
        <div class="row between">
            <div>
                <strong style="font-size:17px">{{ $trip->name }}</strong>
                <div class="muted">{{ $trip->departure_date->translatedFormat('l, d F Y') }} • {{ Rupiah::format($trip->price_per_person) }}/orang</div>
            </div>
            <a class="btn small" href="{{ route('trips.show', $trip) }}">Buka Manifest</a>
        </div>
        <div class="money">
            <span>Peserta <b>{{ $trip->participants_count }} nama ({{ $trip->seatsTaken() }} org)</b></span>
            <span>Sisa kursi <b>{{ $trip->seatsLeft() }} dari {{ $trip->seat_quota }}</b></span>
            <span>Masuk <b>{{ Rupiah::format($trip->moneyIn()) }}</b></span>
            <span>Belum lunas <b>{{ Rupiah::format($trip->moneyOutstanding()) }}</b></span>
        </div>
        @php $seatPct = $trip->seat_quota > 0 ? min(100, (int) round($trip->seatsTaken() / $trip->seat_quota * 100)) : 0; @endphp
        <div class="seat-progress" role="progressbar" aria-label="Kursi terisi {{ $trip->name }}" aria-valuenow="{{ $seatPct }}" aria-valuemin="0" aria-valuemax="100">
            <div class="seat-progress-head"><span>Kursi terisi</span><span><b>{{ $trip->seatsTaken() }}/{{ $trip->seat_quota }}</b> · sisa {{ $trip->seatsLeft() }} · {{ $seatPct }}%</span></div>
            <div class="seat-track"><div class="seat-fill{{ $seatPct >= 85 ? ' nearly-full' : '' }}" style="--seat-pct:{{ $seatPct }}%"></div></div>
        </div>
    </div>
@empty
    <div class="card empty">
        <div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 16.5 5.6 7.8A2 2 0 0 1 7.6 6.2h8.8a2 2 0 0 1 2 1.6L20 16.5"/><path d="M3.5 16.5h17v2.2a1.3 1.3 0 0 1-1.3 1.3H4.8a1.3 1.3 0 0 1-1.3-1.3Z"/></svg></div>
        @if ($search !== '' || $period !== '')
            <strong>Trip tidak ditemukan</strong>
            <p class="muted">Coba kata kunci atau pilihan keberangkatan lain.</p>
            <a class="btn ghost" href="{{ route('trips.index') }}">Tampilkan semua trip</a>
        @else
            <strong>Belum ada trip</strong>
            <p class="muted">Buat trip pertama dari template di bawah, atau trip baru dari nol.</p>
            <a class="btn yellow" href="{{ route('trips.create') }}">Buat Trip Baru</a>
        @endif
    </div>
@endforelse
</div>
{{ $trips->links() }}
{{-- Daftar trip dirender Blade langsung. Island React via CDN
     jsdelivr dihapus: CSP script-src 'self' memblokirnya, dan
     tampilannya sama persis dengan Blade di atas. --}}
<details class="card ops-disclosure"><summary>Buat dari template</summary>
@foreach ($templates as $i => $template)
    <div class="card">
        <div class="row between">
            <div>
                <strong>{{ $template['name'] }}</strong>
                <div class="muted">{{ \Carbon\Carbon::parse($template['departure_date'])->translatedFormat('d F Y') }} • {{ Rupiah::format($template['price_per_person']) }}/orang • kuota diisi manual</div>
            </div>
            <a class="btn ghost small" href="{{ route('trips.create', ['template' => $i]) }}">Pakai Template</a>
        </div>
    </div>
@endforeach
</details>
@endsection
