@extends('layouts.app')
@section('title','Profil Saya')
@section('content')
<span class="eyebrow">Tour Leader</span>
<h1>Profil Saya</h1>
<p class="muted">Foto, nama, WhatsApp, email, dan pengalamanmu tampil di halaman Pantau Pak Rizal dan Teh Syifa.</p>

<div class="card" style="margin:12px 0">
    <div class="row" style="gap:14px;align-items:center">
        @if ($user->profilePhotoUrl())
            <img src="{{ $user->profilePhotoUrl() }}" alt="Foto {{ $user->name }}"
                 style="width:84px;height:84px;border-radius:50%;object-fit:cover">
        @else
            <span aria-hidden="true" style="width:84px;height:84px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#00AAFF;color:#fff;font-size:32px;font-weight:700">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
        @endif
        <div>
            <strong style="font-size:20px">{{ $user->name }}</strong>
            <div class="muted">Tour Leader • {{ $user->username }}</div>
            @if ($user->whatsapp)<div>WA: {{ $user->whatsapp }}</div>@endif
            @if ($user->displayEmail())<div>Email: {{ $user->displayEmail() }}</div>@endif
            @if ($user->experience)<div class="muted">{{ $user->experience }}</div>@endif
        </div>
    </div>
</div>

<div class="card" style="margin:12px 0">
    <strong>Ubah Profil</strong>
    @include('tour-leader._profile-form', [
        'profileUser' => $user,
        'action' => route('tour-leader.profile.update'),
    ])
</div>

<a class="btn ghost" href="{{ route('tour-leader.index') }}">Kembali ke Trip Saya</a>
@endsection
