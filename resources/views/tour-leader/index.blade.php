@extends('layouts.app')
@section('title','Trip Saya')
@section('content')
<span class="eyebrow">Tour Leader</span>
<h1>Trip Saya</h1>
<p class="muted">Trip yang ditugaskan ke kamu. Buka trip untuk sharelock live, tombol SOS, dan laporan biaya.</p>
@forelse ($trips as $trip)
<div class="card" style="margin:12px 0">
    <div class="row between">
        <div>
            <strong>{{ $trip->name }}</strong>
            <div class="muted">{{ $trip->destination }} • Berangkat {{ $trip->departure_date->translatedFormat('d F Y') }} • {{ $trip->participants_count }} peserta</div>
            @php $loc = $locations->get($trip->id); @endphp
            @if ($loc && $loc->sharing)
                <span class="badge lunas">Sharelock aktif</span>
                <span class="muted">terakhir {{ $loc->recorded_at?->diffForHumans() }}</span>
            @endif
        </div>
        <a class="btn" href="{{ route('tour-leader.show', $trip) }}">Buka Trip</a>
    </div>
</div>
@empty
<div class="card"><p class="muted">Belum ada trip yang ditugaskan. Minta Teh Syifa menugaskan trip ke akunmu di halaman Pantau Lapangan.</p></div>
@endforelse
@endsection
