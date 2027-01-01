@extends('layouts.app')
@section('title','Notifikasi Admin')
@section('content')
@php
    $labels = ['peserta_baru' => 'Peserta Baru', 'pembayaran' => 'Pembayaran Masuk', 'reminder_h5' => 'Reminder H-5', 'sos' => 'SOS Tour Leader', 'sharelock_started' => 'Bagikan Lokasi', 'backup_attention' => 'Cadangan Data'];
    $badges = ['peserta_baru' => 'lunas', 'pembayaran' => 'dp', 'reminder_h5' => 'belum', 'sos' => 'belum', 'backup_attention' => 'belum'];
@endphp
<span class="eyebrow">Admin</span>
<h1>Notifikasi</h1>
<p class="muted">Peserta baru, pembayaran masuk, dan reminder H-5 belum lunas muncul di sini (kotak notifikasi per-admin).
@if ($unreadCount > 0) Ada <strong>{{ $unreadCount }} belum dibaca</strong>. @else Semua sudah dibaca. @endif</p>

<div class="row" style="margin:14px 0">
    @if ($unreadCount > 0)
    <form method="POST" action="{{ route('notifications.readAll') }}">
        @csrf
        <button class="btn yellow small" type="submit">Tandai Semua Sudah Dibaca</button>
    </form>
    @endif
    <button class="btn ghost small" type="button" onclick="enableBrowserNotifications()">Aktifkan Notifikasi Browser</button>
    <a class="btn ghost small" href="{{ route('reminders.index') }}">Reminder H-5</a>
</div>
<p class="muted">Notifikasi muncul selama aplikasi/tab terbuka dan izin diberikan.</p>

<div class="card">
@forelse ($notifications as $n)
    @php
        // Trip/peserta tujuan sudah terhapus (soft-delete): relasi
        // kosong, link "Buka" akan 404 — tandai & nonaktifkan.
        $targetGone = ($n->trip_id && ! $n->trip) || ($n->participant_id && ! $n->participant);
    @endphp
    <div class="notif {{ $n->isUnread() ? 'unread' : '' }}">
        <div class="row between">
            <div>
                @if ($n->isUnread())<span class="dot" aria-label="Belum dibaca"></span>@endif
                <strong>{{ $n->title }}</strong>
                <span class="badge {{ $badges[$n->type] ?? 'dp' }}">{{ $labels[$n->type] ?? $n->type }}</span>
                @if ($targetGone)<span class="badge deleted">Trip/peserta sudah dihapus</span>@endif
                @if ($n->body)<div class="muted">{{ $n->body }}</div>@endif
                <div class="muted">{{ $n->created_at->translatedFormat('d F Y, H:i') }}{{ $n->read_at ? ' • Sudah dibaca '.$n->read_at->translatedFormat('d F Y, H:i') : '' }}</div>
            </div>
            <div class="row">
                @if ($targetGone)
                <span class="btn small ghost disabled" aria-disabled="true" title="Trip/peserta tujuan sudah dihapus — cek Sampah bila perlu dipulihkan">Sudah Dihapus</span>
                @else
                <a class="btn small" href="{{ route('notifications.open', $n) }}">Buka</a>
                @endif
                @if ($n->isUnread())
                <form method="POST" action="{{ route('notifications.read', $n) }}">
                    @csrf
                    <button class="btn ghost small" type="submit">Sudah Dibaca</button>
                </form>
                @endif
            </div>
        </div>
    </div>
@empty
    <div class="empty" style="padding:34px 20px">
        <div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/></svg></div>
        <strong>Belum ada notifikasi</strong>
        <p class="muted">Peserta baru, pembayaran masuk, dan reminder H-5 akan muncul di sini.</p>
    </div>
@endforelse
{{ $notifications->links() }}
</div>
@endsection
