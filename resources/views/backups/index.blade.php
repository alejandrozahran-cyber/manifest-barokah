@extends('layouts.app')
@section('title','Backup Database')
@section('content')
<h1>Backup Database</h1>
<p class="muted">Backup otomatis terjadwal tiap Senin 02.00 (KPI backup mingguan, butuh cron <code>schedule:run</code> di server). Simpan salinan unduhan di tempat aman di luar server.</p>
<form method="POST" action="{{ route('backups.store') }}">@csrf<button class="btn yellow" type="submit">Buat Backup Sekarang</button></form>
<div class="card">
@forelse($backups as $b)
<div class="participant"><div class="row between"><div><strong>{{ $b['name'] }}</strong>
<div class="muted">{{ $b['modified'] }} • {{ number_format($b['size']/1024,1) }} KB</div></div>
<a class="btn ghost small" href="{{ route('backups.download',$b['name']) }}">Download</a></div></div>
@empty<p class="muted">Belum ada backup.</p>@endforelse
</div>
@endsection
