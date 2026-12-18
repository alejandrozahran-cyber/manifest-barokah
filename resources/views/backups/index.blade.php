@extends('layouts.app')
@section('title','Backup Database')
@section('content')
<span class="eyebrow">Keamanan Data</span>
<h1>Backup Database</h1>
<p class="muted">Backup otomatis terjadwal tiap Senin 02.00 (KPI backup mingguan, butuh cron <code>schedule:run</code> di server). Simpan salinan unduhan di tempat aman di luar server. <strong>Peringatan:</strong> backup baru terenkripsi (AES-256-GCM, kunci turunan APP_KEY server) dan berisi data peserta — tetap perlakukan seperti file rahasia; restore lewat <code>php artisan backup:restore</code> di aplikasi dengan APP_KEY yang sama. Setiap backup baru disertai checksum SHA-256 untuk memastikan file tidak rusak/diubah.</p>
<form method="POST" action="{{ route('backups.store') }}" data-confirm="Buat backup database sekarang? File backup terenkripsi dan berisi data peserta — simpan salinannya di tempat aman.">@csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow" type="submit">Buat Backup Sekarang</button></form>
<div class="card">
@forelse($backups as $b)
<div class="participant"><div class="row between"><div><strong>{{ $b['name'] }}</strong>
<div class="muted">{{ $b['modified'] }} • {{ number_format($b['size']/1024,1) }} KB @if (!empty($b['sha256'])) • SHA-256: {{ substr($b['sha256'],0,16) }}… @endif</div></div>
<a class="btn ghost small" href="{{ route('backups.download',$b['name']) }}">Download</a></div></div>
@empty<div class="empty" style="padding:34px 20px">
<div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5.5" rx="7.5" ry="2.8"/><path d="M4.5 5.5v13c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8v-13"/><path d="M4.5 12c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8"/></svg></div>
<strong>Belum ada backup</strong><p class="muted">Buat backup pertama dengan tombol di atas.</p></div>@endforelse
</div>
@endsection
