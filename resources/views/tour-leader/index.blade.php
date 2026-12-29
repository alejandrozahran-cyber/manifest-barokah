@extends('layouts.app')
@section('title','Trip Saya')
@section('content')
<span class="eyebrow">Tour Leader</span>
<h1>Trip Saya</h1>
<p class="muted">Nyalakan sharelock dari sini, lihat siapa saja yang sedang sharelock, lalu buka trip untuk SOS dan laporan biaya.</p>
<div class="card" style="margin:12px 0">
    <div class="row between">
        <div class="row" style="gap:12px;align-items:center">
            @if ($user->profilePhotoUrl())
                <img src="{{ $user->profilePhotoUrl() }}" alt="Foto {{ $user->name }}"
                     style="width:56px;height:56px;border-radius:50%;object-fit:cover">
            @else
                <span aria-hidden="true" style="width:56px;height:56px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#00AAFF;color:#fff;font-size:22px;font-weight:700">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            @endif
            <div>
                <strong>{{ $user->name }}</strong>
                <div class="muted">Tour Leader @if ($user->whatsapp) • WA {{ $user->whatsapp }}@endif</div>
            </div>
        </div>
        <a class="btn ghost" href="{{ route('tour-leader.profile') }}">Profil Saya</a>
    </div>
</div>
<div class="card" style="margin:12px 0">
    <strong>Sharelock Saya</strong>
    @include('tour-leader._sharelock-toggle', [
        'shareId' => 'sharelock-saya',
        'startUrl' => route('tour-leader.location.own'),
        'stopUrl' => route('tour-leader.location.own.stop'),
        'shareActive' => $ownLocation && $ownLocation->isSharingActive(),
        'shareAgo' => $ownLocation?->recorded_at?->diffForHumans(),
        'shareSosActive' => $mySosActive ?? false,
    ])
</div>
<div class="card" style="margin:12px 0">
    <strong>Siapa yang Sharelock?</strong>
    <p class="muted">Semua akun Manifest yang login bisa melihat daftar dan petanya.</p>
    @include('tour-leader._status-list', ['statuses' => $statuses])
    <a class="btn" href="{{ route('sharelock.index') }}" style="margin-top:10px">🗺️ Lihat Peta Sharelock</a>
</div>
@forelse ($trips as $trip)
<div class="card" style="margin:12px 0">
    <div class="row between">
        <div>
            <strong>{{ $trip->name }}</strong>
            <div class="muted">{{ $trip->destination }} • Berangkat {{ $trip->departure_date->translatedFormat('d F Y') }} • {{ $trip->participants_count }} peserta</div>
            @php $loc = $locations->get($trip->id); @endphp
            @if ($loc && $loc->isSharingActive())
                <span class="badge lunas">Sharelock nyala</span>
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
