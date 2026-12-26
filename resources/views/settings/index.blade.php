@extends('layouts.app')
@section('title', 'Settings')
@section('content')

<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Pengaturan</span>
        <h1>Settings</h1>
        <p class="muted">Menu yang jarang dibuka dikumpulkan di sini supaya navigasi utama tetap bersih.</p>
    </div>
</div>

<div class="menu-grid">
    @if (auth()->user()->isOperasional())
    <a class="menu-card" href="{{ route('reminders.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="7.5"/><path d="M12 9.5V13l2.5 1.5M9.5 2.8h5"/></svg></span>
        <span class="menu-text"><strong>Reminder H-5</strong><small>Pengingat keberangkatan peserta</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('backups.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5.5" rx="7.5" ry="2.8"/><path d="M4.5 5.5v13c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8v-13"/><path d="M4.5 12c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8"/></svg></span>
        <span class="menu-text"><strong>Cadangan Data</strong><small>Backup &amp; unduh data Manifest</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('audit-log.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3.5h7L19 8v12.5H7Z"/><path d="M14 3.5V8h5M10 12.5h6M10 16h6"/></svg></span>
        <span class="menu-text"><strong>Audit Log</strong><small>Riwayat aktivitas admin</small></span>
        <span class="menu-arrow">›</span>
    </a>
    @endif
    <a class="menu-card" href="{{ route('api-tokens.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2.8" width="10" height="18.4" rx="2.6"/><path d="M10.8 18.4h2.4"/></svg></span>
        <span class="menu-text"><strong>Sesi Perangkat</strong><small>Token aplikasi &amp; perangkat masuk</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card" href="{{ route('password.edit') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="4.5" y="10.5" width="15" height="9.5" rx="2.4"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7"/><circle cx="12" cy="15.2" r="1.4" fill="currentColor" stroke="none"/></svg></span>
        <span class="menu-text"><strong>Ganti Password</strong><small>Perbarui password akun ini</small></span>
        <span class="menu-arrow">›</span>
    </a>
</div>
@endsection
