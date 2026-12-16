@extends('layouts.app')
@section('title','Reminder Belum Lunas')
@section('content')
@php use App\Support\Rupiah; @endphp
<h1>Reminder Belum Lunas H-7 &amp; H-3</h1>
<p class="muted">Peserta belum lunas untuk keberangkatan 7 hari ke depan, urut dari yang paling dekat. Klik Tagih via WA satu per satu.</p>
<div class="card">
@forelse($items as $item)
<div class="participant"><div class="row between"><div>
<strong>{{ $item['participant']->name }}</strong> <span class="badge {{ $item['bucket']==='H-3' ? 'belum':'dp' }}">{{ $item['bucket'] }} ({{ $item['days'] }} hari lagi)</span>
<div class="muted">{{ $item['trip']->name }} • {{ $item['trip']->departure_date->translatedFormat('d F Y') }} • sisa {{ Rupiah::format($item['participant']->balance()) }}</div>
</div><a class="btn wa small" target="_blank" rel="noopener" href="{{ $item['participant']->billingLink() }}">Tagih via WA</a></div></div>
@empty<p class="muted">Tidak ada peserta belum lunas dalam 7 hari ke depan. Aman.</p>@endforelse
</div>
@endsection
