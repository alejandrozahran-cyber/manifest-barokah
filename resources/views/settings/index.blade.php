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

@if (auth()->user()->hasValidRole())
<div class="menu-grid" style="margin-bottom:16px">
    <a class="menu-card flex items-center" href="{{ route('staff-android.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2.8" width="10" height="18.4" rx="2.6"/><path d="M12 6v7m-3-3 3 3 3-3M10 18.4h4"/></svg></span>
        <span class="menu-text"><strong>Download Aplikasi Android</strong><small>Unduh &amp; update resmi My Team Barokah</small></span>
        <span class="menu-arrow">›</span>
    </a>
</div>
@endif

<div class="card menu-editor">
    <h2>Menu Utama</h2>
    <p class="muted">Pilih maksimal {{ $maxMainMenu }} menu untuk dock bawah (HP) &amp; sidebar (desktop).
       Menu yang tidak dipilih otomatis masuk panel <strong>Lainnya</strong>. Pilihan ini hanya untuk akunmu.</p>
    <form method="POST" action="{{ route('settings.menu.update') }}" id="menu-editor-form">
        @csrf
        <div class="menu-editor-grid">
            @foreach ($menuItems as $key => $item)
            <label class="menu-editor-item {{ in_array($key, $mainMenuKeys, true) ? 'checked' : '' }}">
                <input type="checkbox" name="menu[]" value="{{ $key }}"
                       @checked(in_array($key, $mainMenuKeys, true))>
                <span class="nav-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg>
                </span>
                <span class="menu-editor-text"><strong>{{ $item['label'] }}</strong>
                    <small>{{ in_array($key, $mainMenuKeys, true) ? 'Di menu utama' : 'Di Lainnya' }}</small></span>
                <span class="menu-editor-check" aria-hidden="true">✓</span>
            </label>
            @endforeach
        </div>
        <p class="muted" id="menu-editor-count" aria-live="polite"></p>
        <div class="row" style="gap:10px;flex-wrap:wrap">
            <button class="btn" type="submit">Simpan Menu Utama</button>
        </div>
    </form>
    <form method="POST" action="{{ route('settings.menu.reset') }}" style="margin-top:10px">
        @csrf
        <button class="btn ghost" type="submit">Reset ke Bawaan</button>
    </form>
</div>
<script>
(function () {
    var form = document.getElementById('menu-editor-form');
    if (!form) return;
    var max = {{ $maxMainMenu }};
    var boxes = form.querySelectorAll('input[name="menu[]"]');
    var count = document.getElementById('menu-editor-count');
    function refresh() {
        var chosen = 0;
        boxes.forEach(function (box) {
            var item = box.closest('.menu-editor-item');
            item.classList.toggle('checked', box.checked);
            item.querySelector('small').textContent = box.checked ? 'Di menu utama' : 'Di Lainnya';
            if (box.checked) chosen++;
        });
        boxes.forEach(function (box) { box.disabled = !box.checked && chosen >= max; });
        count.textContent = chosen + ' dari maksimal ' + max + ' menu utama dipilih.'
            + (chosen >= max ? ' Lepas satu dulu kalau mau mengganti.' : '');
    }
    boxes.forEach(function (box) { box.addEventListener('change', refresh); });
    refresh();
})();
</script>

<div class="menu-grid">
    @if (auth()->user()->isOperasional())
    <a class="menu-card flex items-center" href="{{ route('reminders.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="7.5"/><path d="M12 9.5V13l2.5 1.5M9.5 2.8h5"/></svg></span>
        <span class="menu-text"><strong>Reminder H-5</strong><small>Pengingat keberangkatan peserta</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card flex items-center" href="{{ route('backups.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5.5" rx="7.5" ry="2.8"/><path d="M4.5 5.5v13c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8v-13"/><path d="M4.5 12c0 1.5 3.4 2.8 7.5 2.8s7.5-1.3 7.5-2.8"/></svg></span>
        <span class="menu-text"><strong>Cadangan Data</strong><small>Backup &amp; unduh data Manifest</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card flex items-center" href="{{ route('audit-log.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3.5h7L19 8v12.5H7Z"/><path d="M14 3.5V8h5M10 12.5h6M10 16h6"/></svg></span>
        <span class="menu-text"><strong>Audit Log</strong><small>Riwayat aktivitas admin</small></span>
        <span class="menu-arrow">›</span>
    </a>
    @endif
    <a class="menu-card flex items-center" href="{{ route('api-tokens.index') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2.8" width="10" height="18.4" rx="2.6"/><path d="M10.8 18.4h2.4"/></svg></span>
        <span class="menu-text"><strong>Sesi Perangkat</strong><small>Token aplikasi &amp; perangkat masuk</small></span>
        <span class="menu-arrow">›</span>
    </a>
    <a class="menu-card flex items-center" href="{{ route('password.edit') }}">
        <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="4.5" y="10.5" width="15" height="9.5" rx="2.4"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7"/><circle cx="12" cy="15.2" r="1.4" fill="currentColor" stroke="none"/></svg></span>
        <span class="menu-text"><strong>Ganti Password</strong><small>Perbarui password akun ini</small></span>
        <span class="menu-arrow">›</span>
    </a>
</div>
@endsection
