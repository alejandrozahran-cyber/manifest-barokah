@extends('layouts.app')
@section('title', 'Daftar Trip')
@section('content')
@php use App\Support\Rupiah; @endphp

<div class="page-head flex flex-wrap items-end justify-between gap-4">
    <div class="page-head-text">
        <span class="eyebrow">Manifest Keberangkatan</span>
        <h1>Daftar Trip</h1>
        <p class="muted">Manifest peserta per keberangkatan. <b>Peserta</b> dan <b>Denah Duduk</b> ada di dalam tiap trip — klik <b>Buka Manifest</b> pada trip-nya, lalu tombol Denah Duduk di halaman trip.</p>
    </div>
    <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
</div>


<div id="react-trip-dashboard">
<div class="grid">
    <div class="stat"><div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($totalMoneyIn) }}</div></div>
    <div class="stat"><div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($totalOutstanding) }}</div></div>
    <div class="stat"><div class="label">Jumlah trip</div><div class="value">{{ $trips->total() }}</div></div>
</div>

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
        <strong>Belum ada trip</strong>
        <p class="muted">Buat trip pertama dari template di bawah, atau trip baru dari nol.</p>
        <a class="btn yellow" href="{{ route('trips.create') }}">Buat Trip Baru</a>
    </div>
@endforelse
</div>
{{ $trips->links() }}
@php
    $reactTripData = [
        'totalMoneyIn' => $totalMoneyIn,
        'totalOutstanding' => $totalOutstanding,
        'totalTrips' => $trips->total(),
        'trips' => $trips->map(fn ($trip) => [
            'id' => $trip->id,
            'name' => $trip->name,
            'date' => $trip->departure_date->translatedFormat('l, d F Y'),
            'price' => $trip->price_per_person,
            'url' => route('trips.show', $trip),
            'photo' => $trip->photoUrl(),
            'participants' => $trip->participants_count.' nama ('.$trip->seatsTaken().' org)',
            'seatsLeft' => $trip->seatsLeft(),
            'seatsTaken' => $trip->seatsTaken(),
            'quota' => $trip->seat_quota,
            'moneyIn' => $trip->moneyIn(),
            'outstanding' => $trip->moneyOutstanding(),
        ])->values(),
    ];
@endphp
<script type="application/json" id="react-trip-data">@json($reactTripData)</script>
<script defer src="https://cdn.jsdelivr.net/npm/react@18.3.1/umd/react.production.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/react-dom@18.3.1/umd/react-dom.production.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/htm@3.1.1/dist/htm.umd.js"></script>
<script defer src="{{ asset('js/react-manifest.js') }}?v=2"></script>

<h2>Buat dari template</h2>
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
@endsection
