@extends('layouts.app')
@section('title','Reminder Belum Lunas')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Penagihan</span>
<h1>Reminder Belum Lunas H-5</h1>
<p class="muted">Peserta belum lunas untuk keberangkatan 5 hari ke depan (H-5 sampai H-0), urut dari yang paling dekat. Klik Tagih via WA satu per satu.</p>
<div class="card">
@forelse($items as $item)
<div class="participant"><div class="row between"><div>
<strong>{{ $item['participant']->name }}</strong> <span class="badge {{ $item['days']<=2 ? 'belum':'dp' }}">{{ $item['bucket'] }} ({{ $item['days'] }} hari lagi)</span>
<div class="muted">{{ $item['trip']->name }} • {{ $item['trip']->departure_date->translatedFormat('d F Y') }} • sisa {{ Rupiah::format($item['participant']->balance()) }}</div>
</div><a class="btn wa small" target="_blank" rel="noopener" href="{{ $item['participant']->billingLink($item['days']) }}">Tagih via WA</a></div></div>
@empty<div class="empty" style="padding:34px 20px">
<div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 9a6 6 0 1 0-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9"/><path d="m9.5 12 2 2 3.5-3.5"/></svg></div>
<strong>Semua aman</strong><p class="muted">Tidak ada peserta belum lunas dalam 5 hari ke depan.</p></div>@endforelse
</div>
@endsection
