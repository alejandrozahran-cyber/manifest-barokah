@extends('layouts.app')
@section('title', 'Aplikasi Android')
@section('content')
<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">My Team Barokah</span>
        <h1>Aplikasi Android</h1>
        <p class="muted">Unduh dan perbarui aplikasi resmi untuk staf Barokah.</p>
    </div>
    <a class="btn ghost" href="{{ route('settings.index') }}">Kembali ke Settings</a>
</div>

<div class="card" style="max-width:720px">
    @if ($release)
        <div class="row" style="justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <div>
                <h2>Versi {{ $release['version'] }}</h2>
                <p class="muted">Build {{ $release['version_code'] }} · {{ number_format($release['size'] / 1048576, 1, ',', '.') }} MB</p>
            </div>
            <span class="muted">File resmi &amp; terverifikasi</span>
        </div>
        <a class="btn" href="{{ route('staff-android.download') }}" style="min-height:48px;display:inline-flex;align-items:center;gap:8px">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
            Unduh aplikasi Android (.apk)
        </a>
        <details style="margin-top:14px">
            <summary class="muted" style="cursor:pointer">Informasi verifikasi untuk pengelola</summary>
            <p class="muted" style="overflow-wrap:anywhere">SHA-256 file: {{ $release['sha256'] }}<br>SHA-256 sertifikat: {{ $release['signer_sha256'] }}<br>Commit: {{ $release['commit'] }}</p>
        </details>
    @else
        <h2>Belum tersedia untuk staf</h2>
        <p class="muted" role="status">Pembaruan belum diterbitkan atau belum bisa diverifikasi. Tetap gunakan aplikasi lama atau website seperti biasa. Jangan mengunduh dari tautan tidak resmi.</p>
    @endif
</div>

<div class="card" style="max-width:720px;margin-top:16px">
    <h2>Cara pasang atau perbarui</h2>
    <ol style="padding-left:22px;line-height:1.75">
        <li>Buka halaman ini di HP Android, lalu login dengan akun staf sendiri.</li>
        <li>Jika pembaruan tersedia, tekan <strong>Unduh aplikasi Android (.apk)</strong>. Pastikan koneksi internet stabil.</li>
        <li>Buka file yang baru terunduh. Jika aplikasi lama sudah ada, pilih <strong>Perbarui</strong> (Update). Jangan hapus aplikasi lama.</li>
        <li>Jika Android meminta izin memasang dari browser, gunakan izin hanya untuk browser yang sedang dipakai. Bila muncul peringatan keamanan, aplikasi bentrok, atau harus menghapus aplikasi lama, berhenti dan hubungi pengelola. Jangan abaikan Play Protect.</li>
        <li>Buka aplikasi, login kembali jika diminta, dan pastikan versi di Settings sesuai. Cabut izin memasang dari browser setelah selesai.</li>
    </ol>
    <p><strong>Jangan uninstall atau hapus data aplikasi lama.</strong> Jika pemasangan gagal, gunakan versi lama atau website sementara, lalu beri tahu pengelola. Pembaruan ini khusus Android.</p>
</div>
@endsection
