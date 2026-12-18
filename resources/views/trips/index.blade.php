@extends('layouts.app')
@section('title', 'Daftar Trip')
@section('content')
@php use App\Support\Rupiah; @endphp

<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Manifest Keberangkatan</span>
        <h1>Daftar Trip</h1>
        <p class="muted">Manifest peserta per keberangkatan. <b>Peserta</b> dan <b>Denah Duduk</b> ada di dalam tiap trip — klik <b>Buka Manifest</b> pada trip-nya, lalu tombol Denah Duduk di halaman trip.</p>
    </div>
    <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
</div>


@if (($contentDueToday ?? collect())->isNotEmpty() || ($contentOverdue ?? collect())->isNotEmpty())
<div class="card highlight">
    <div class="row between">
        <span class="card-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m3.5 11 14-5.5v13L3.5 13Z"/><path d="M7 13.2V18a2 2 0 0 0 4 0v-3.4"/></svg>Pengingat Posting Hari Ini</span>
        <a class="btn small yellow" href="{{ route('marketing.index') }}">Pusat Konten</a>
    </div>
    <p class="muted">KPI konten bulan ini: {{ $contentKpi['posted'] }} terposting dari target {{ $contentKpi['target_min'] }}–{{ $contentKpi['target_max'] }}.</p>
    @foreach ($contentOverdue as $c)
        <div class="row between list-row">
            <span><span class="badge overdue">Terlewat</span> <strong>{{ $c->title }}</strong> <span class="muted">{{ $c->platform }} • jadwal {{ $c->scheduled_at->translatedFormat('d M H:i') }}</span></span>
            <form method="POST" action="{{ route('marketing.contents.markPosted', $c) }}">@csrf<button class="btn small" type="submit">Tandai Terposting</button></form>
        </div>
    @endforeach
    @foreach ($contentDueToday as $c)
        <div class="row between list-row">
            <span><span class="badge scheduled">Hari ini {{ $c->scheduled_at->format('H:i') }}</span> <strong>{{ $c->title }}</strong> <span class="muted">{{ $c->platform }}{{ $c->format ? ' • '.$c->format : '' }}</span></span>
            <form method="POST" action="{{ route('marketing.contents.markPosted', $c) }}">@csrf<button class="btn small" type="submit">Tandai Terposting</button></form>
        </div>
    @endforeach
</div>
@endif

<div class="grid">
    <div class="stat"><div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($totalMoneyIn) }}</div></div>
    <div class="stat"><div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($totalOutstanding) }}</div></div>
    <div class="stat"><div class="label">Jumlah trip</div><div class="value">{{ $trips->total() }}</div></div>
</div>

@forelse ($trips as $trip)
    <div class="card trip-card">
        @if ($trip->photoUrl())
            <img class="trip-photo" src="{{ $trip->photoUrl() }}" alt="Foto {{ $trip->name }}" loading="lazy">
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
    </div>
@empty
    <div class="card empty">
        <div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 16.5 5.6 7.8A2 2 0 0 1 7.6 6.2h8.8a2 2 0 0 1 2 1.6L20 16.5"/><path d="M3.5 16.5h17v2.2a1.3 1.3 0 0 1-1.3 1.3H4.8a1.3 1.3 0 0 1-1.3-1.3Z"/></svg></div>
        <strong>Belum ada trip</strong>
        <p class="muted">Buat trip pertama dari template di bawah, atau trip baru dari nol.</p>
        <a class="btn yellow" href="{{ route('trips.create') }}">Buat Trip Baru</a>
    </div>
@endforelse
{{ $trips->links() }}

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
