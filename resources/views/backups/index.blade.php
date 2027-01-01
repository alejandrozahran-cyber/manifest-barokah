@extends('layouts.app')
@section('title','Cadangan Data')
@section('content')
<span class="eyebrow">Keamanan Data</span>
<h1>Cadangan Data</h1>
<p class="muted">Cadangan terjadwal setiap hari pukul 02.00. Periksa apakah cadangan lengkap dan cukup baru; jadwal tidak berarti selalu berhasil. Unduh dan simpan salinannya di tempat aman di luar server. <strong>Peringatan:</strong> file cadangan berisi data peserta, perlakukan seperti file rahasia. Hubungi pengelola aplikasi bila data perlu dipulihkan dari cadangan.</p>
<form method="POST" action="{{ route('backups.store') }}" data-confirm="Buat cadangan data sekarang? File cadangan berisi data peserta, simpan salinannya di tempat aman.">@csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow" type="submit">Buat Cadangan Sekarang</button></form>
@if (! $freshComplete)
<div class="card" role="status"><strong>⚠ Cadangan lengkap belum tersedia atau lebih dari 36 jam.</strong><p class="muted">Hubungi pengelola aplikasi. Jangan hapus foto atau data untuk menghilangkan peringatan.</p></div>
@endif
<div class="card">
@forelse($backups as $b)
<div class="participant"><div class="row between"><div><strong>{{ $b['name'] }}</strong>
<div class="muted">{{ $b['modified'] }} • {{ number_format($b['size']/1024,1) }} KB</div>
@if ($b['complete'] === false)
<span class="badge belum">Cadangan parsial{{ $b['missing_files_count'] ? ' • '.$b['missing_files_count'].' media hilang' : '' }}</span>
<div class="muted">Jangan gunakan untuk pemulihan biasa.</div>
@elseif ($b['complete'] === true)
<span class="badge lunas">Tercatat lengkap</span><div class="muted">Validasi pemulihan tetap diperlukan.</div>
@else
<span class="badge belum">Kelengkapan belum diketahui</span>
@endif
</div>
<a class="btn ghost small" href="{{ route('backups.download',$b['name']) }}">Unduh</a></div></div>
@empty<div class="empty" style="padding:34px 20px">
<div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5.5" rx="7.5" ry="2.8"/><path d="M4.5 5.5v13c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8v-13"/><path d="M4.5 12c0 1.6 3.4 2.8 7.5 2.8s7.5-1.2 7.5-2.8"/></svg></div>
<strong>Belum ada cadangan data</strong><p class="muted">Buat cadangan pertama dengan tombol di atas.</p></div>@endforelse
</div>
@endsection
