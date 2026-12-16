@extends('layouts.app')
@section('title', 'Daftar Trip')
@section('content')
@php use App\Support\Rupiah; @endphp

<div class="row between">
    <div>
        <h1>Daftar Trip</h1>
        <p class="muted">Manifest peserta per keberangkatan.</p>
    </div>
    <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
</div>


@if (($contentDueToday ?? collect())->isNotEmpty() || ($contentOverdue ?? collect())->isNotEmpty())
<div class="card" style="border:2px solid var(--yellow)">
    <div class="row between">
        <strong>📣 Pengingat Posting Hari Ini</strong>
        <a class="btn small yellow" href="{{ route('marketing.index') }}">Pusat Konten</a>
    </div>
    <p class="muted">KPI konten bulan ini: {{ $contentKpi['posted'] }} terposting dari target {{ $contentKpi['target_min'] }}–{{ $contentKpi['target_max'] }}.</p>
    @foreach ($contentOverdue as $c)
        <div class="row between" style="padding:6px 0;border-top:1px solid var(--line)">
            <span><span class="badge overdue">Terlewat</span> <strong>{{ $c->title }}</strong> <span class="muted">{{ $c->platform }} • jadwal {{ $c->scheduled_at->translatedFormat('d M H:i') }}</span></span>
            <form method="POST" action="{{ route('marketing.contents.markPosted', $c) }}">@csrf<button class="btn small" type="submit">Tandai Terposting</button></form>
        </div>
    @endforeach
    @foreach ($contentDueToday as $c)
        <div class="row between" style="padding:6px 0;border-top:1px solid var(--line)">
            <span><span class="badge scheduled">Hari ini {{ $c->scheduled_at->format('H:i') }}</span> <strong>{{ $c->title }}</strong> <span class="muted">{{ $c->platform }}{{ $c->format ? ' • '.$c->format : '' }}</span></span>
            <form method="POST" action="{{ route('marketing.contents.markPosted', $c) }}">@csrf<button class="btn small" type="submit">Tandai Terposting</button></form>
        </div>
    @endforeach
</div>
@endif

<div class="grid">
    <div class="stat"><div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($totalMoneyIn) }}</div></div>
    <div class="stat"><div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($totalOutstanding) }}</div></div>
    <div class="stat"><div class="label">Jumlah trip</div><div class="value">{{ $trips->count() }}</div></div>
</div>

@forelse ($trips as $trip)
    <div class="card">
        <div class="row between">
            <div>
                <strong style="font-size:17px">{{ $trip->name }}</strong>
                <div class="muted">{{ $trip->departure_date->translatedFormat('l, d F Y') }} • {{ Rupiah::format($trip->price_per_person) }}/orang</div>
            </div>
            <a class="btn small" href="{{ route('trips.show', $trip) }}">Buka Manifest</a>
        </div>
        <div class="money">
            <span>Peserta <b>{{ $trip->participants->count() }} nama ({{ $trip->seatsTaken() }} org)</b></span>
            <span>Sisa kursi <b>{{ $trip->seatsLeft() }} dari {{ $trip->seat_quota }}</b></span>
            <span>Masuk <b>{{ Rupiah::format($trip->moneyIn()) }}</b></span>
            <span>Belum lunas <b>{{ Rupiah::format($trip->moneyOutstanding()) }}</b></span>
        </div>
    </div>
@empty
    <div class="card">
        <p><strong>Belum ada trip.</strong></p>
        <p class="muted">Buat trip pertama dari template di bawah, atau trip baru dari nol.</p>
    </div>
@endforelse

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
