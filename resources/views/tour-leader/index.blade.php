@extends('layouts.app')
@section('title','Trip Saya')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Tour Leader</span>
<h1>Halo, {{ $user->name }}</h1>
<p class="muted">Buat laporan trip sendiri, bagikan lokasi langsung seperti WhatsApp,
dan kirim SOS bila darurat — semuanya tanpa menunggu penugasan admin.</p>
<div class="card" style="margin:12px 0">
    <div class="row between" style="gap:12px;flex-wrap:wrap">
        <div class="row" style="gap:12px;align-items:center">
            @if ($user->profilePhotoUrl())
                <img src="{{ $user->profilePhotoUrl() }}" alt="Foto {{ $user->name }}"
                     style="width:56px;height:56px;border-radius:50%;object-fit:cover">
            @else
                <span aria-hidden="true" style="width:56px;height:56px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#00AAFF;color:#fff;font-size:22px;font-weight:700">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            @endif
            <div>
                <strong>{{ $user->name }}</strong>
                <div class="muted">Tour Leader • {{ $user->username }} @if ($user->whatsapp) • WA {{ $user->whatsapp }}@endif</div>
            </div>
        </div>
        <a class="btn ghost" href="{{ route('tour-leader.profile') }}">Profil Saya</a>
    </div>
    <a class="btn" href="{{ route('tour-leader-reports.create') }}"
       style="display:block;text-align:center;padding:17px;font-size:18px;margin-top:16px">＋ Buat Laporan</a>
    <p class="muted" style="text-align:center;margin:8px 0 0">Tanggal berapa, trip apa — lalu catat pengeluaran + foto struk.</p>
</div>
<div class="card" style="margin:12px 0">
    <strong>Bagikan Lokasi Langsung</strong>
    @include('tour-leader._sharelock-toggle', [
        'shareId' => 'sharelock-saya',
        'startUrl' => route('tour-leader.location.own'),
        'stopUrl' => route('tour-leader.location.own.stop'),
        'extendUrl' => route('tour-leader.location.own.extend'),
        'shareActive' => $ownLocation && $ownLocation->isSharingActive(),
        'shareAgo' => $ownLocation?->recorded_at?->diffForHumans(),
        'shareExpiresAt' => $ownLocation?->sharing_until?->toIso8601String(),
        'shareRemainingLabel' => $ownLocation?->remainingLabel(),
        'shareSosActive' => $mySosActive ?? false,
        'reportOptions' => $reportOptions,
    ])
    <a class="btn ghost" href="{{ route('sharelock.index') }}" style="margin-top:8px">🗺️ Lihat Peta Tim</a>
</div>
<div class="card" style="margin:12px 0;border:2px solid #e11d48">
    <strong style="color:#e11d48">Darurat?</strong>
    <p class="muted">SOS dicatat untuk Owner, Admin, dan Marketing. Jika lokasi belum tersedia, tim melihat lokasi terakhir dengan peringatan. Pastikan SOS diterima; hubungi juga lewat telepon atau WhatsApp.
    SOS terpisah dari durasi berbagi lokasi.</p>
    <form method="POST" action="{{ route('tour-leader.sos.own') }}"
          onsubmit="return confirm('Kirim SOS darurat sekarang?')">
        @csrf
        <label for="sos-message">Keterangan (opsional)</label>
        <input id="sos-message" name="message" maxlength="255" placeholder="cth. bus mogok, peserta sakit">
        <button type="submit"
                style="margin-top:12px;width:100%;padding:16px;border:0;border-radius:16px;background:#e11d48;color:#fff;font-size:20px;font-weight:800;cursor:pointer;font-family:Poppins,sans-serif">
            🆘 Kirim SOS
        </button>
    </form>
</div>
<div class="card" style="margin:12px 0">
    <div class="row between">
        <strong>Laporan Saya</strong>
        <a class="btn ghost small" href="{{ route('tour-leader-reports.index') }}">Semua Laporan</a>
    </div>
    @forelse ($myReports as $report)
    <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25);gap:10px;flex-wrap:wrap">
        <div>
            <strong>{{ $report->trip_name }}</strong>
            <div class="muted">{{ $report->report_date->translatedFormat('d F Y') }}
                • {{ $report->expenses_count }} pengeluaran</div>
        </div>
        <div style="text-align:right">
            <strong>{{ Rupiah::format((int) $report->total) }}</strong>
            <div><a class="btn ghost small" href="{{ route('tour-leader-reports.show', $report) }}">Buka</a></div>
        </div>
    </div>
    @empty
    <p class="muted">Belum ada laporan. Tekan Buat Laporan di atas.</p>
    @endforelse
</div>
<details class="card" style="margin:12px 0">
    <summary style="cursor:pointer;font-weight:700">Trip penugasan lama ({{ $trips->count() }})</summary>
    <p class="muted">Penugasan admin tidak lagi syarat laporan/sharelock/SOS.
    Trip lama tetap bisa dibuka untuk peserta dan data lama.</p>
    @forelse ($trips as $trip)
    <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25);gap:10px;flex-wrap:wrap">
        <div>
            <strong>{{ $trip->name }}</strong>
            <div class="muted">{{ $trip->destination }} • Berangkat {{ $trip->departure_date->translatedFormat('d F Y') }} • {{ $trip->participants_count }} peserta</div>
        </div>
        <a class="btn ghost" href="{{ route('tour-leader.show', $trip) }}">Buka Trip</a>
    </div>
    @empty
    <p class="muted">Tidak ada trip penugasan lama. Itu tidak menghalangi laporanmu.</p>
    @endforelse
</details>
@endsection
