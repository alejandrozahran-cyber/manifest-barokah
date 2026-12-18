@extends('layouts.app')
@section('title', 'Estimates')
@section('content')
@php use App\Support\Rupiah; @endphp
<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Keuangan • Advance • Estimates</span>
        <h1 style="margin-bottom:4px">Estimates / Penawaran</h1>
        <p class="muted" style="margin-top:0">Penawaran harga ala InvoiceTemple. Status open bisa diubah jadi invoice satu klik.</p>
    </div>
    <a class="btn yellow" href="{{ route('invoices.advance.estimates.create') }}">＋ Buat Estimate</a>
</div>
<div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
    <span class="badge scheduled">Open {{ $summary['open_count'] }} estimate</span>
    <span class="badge lunas">Closed {{ $summary['closed_count'] }} estimate</span>
    <span class="muted">Nilai open <strong>{{ Rupiah::format($summary['open_amount']) }}</strong> • total semua {{ Rupiah::format($summary['total_amount']) }}</span>
</div>
<form method="GET" class="card"><div class="grid">
    <div><label style="margin-top:0">Cari klien / nomor / kategori</label><input name="q" value="{{ $search }}"></div>
    <div><label style="margin-top:0">Status</label><select name="status">
        <option value="">Semua</option>
        <option value="open" @selected($status === 'open')>Open</option>
        <option value="closed" @selected($status === 'closed')>Closed</option>
    </select></div>
</div><div class="row" style="margin-top:14px"><button class="btn small" type="submit">Tampilkan</button></div></form>
<div class="card">
@forelse ($estimates as $estimate)
    @php $expired = $estimate->status === 'open' && $estimate->expiry_date && $estimate->expiry_date->isPast(); @endphp
    <div class="participant"><div class="row between">
        <div>
            <a href="{{ route('invoices.advance.estimates.show', $estimate) }}" style="font-size:19px;font-weight:800;color:inherit;text-decoration:none">{{ $estimate->client_name }}</a>
            <span class="badge {{ $expired ? 'expired' : ($estimate->status === 'open' ? 'open' : 'closed') }}">{{ $expired ? 'Kedaluwarsa' : $estimate->statusLabel() }}</span>
            @if ($estimate->category)<span class="badge scheduled">{{ $estimate->category }}</span>@endif
            <div class="muted">{{ $estimate->estimate_no }} • {{ $estimate->estimate_date->translatedFormat('d F Y') }}@if ($estimate->expiry_date) • berlaku sampai {{ $estimate->expiry_date->translatedFormat('d F Y') }}@endif</div>
            <div class="muted">@foreach ($estimate->items as $item){{ $item->description }} ({{ str_replace('.', ',', rtrim(rtrim((string) $item->qtyValue(), '0'), '.')) }} × {{ Rupiah::format($item->rate) }})@if (! $loop->last) • @endif @endforeach</div>
        </div>
        <div style="text-align:right"><div class="muted">Total penawaran</div>
            <div style="font-size:22px;font-weight:800">{{ Rupiah::format($estimate->total) }}</div></div>
    </div>
    <div class="row" style="margin-top:10px">
        <a class="btn ghost small" href="{{ route('invoices.advance.estimates.show', $estimate) }}">Lihat / Cetak</a>
        @unless ($estimate->converted_invoice_id)<a class="btn ghost small" href="{{ route('invoices.advance.estimates.edit', $estimate) }}">Edit</a>@endunless
        @if ($estimate->estimateLink())<a class="btn wa small" target="_blank" rel="noopener" href="{{ $estimate->estimateLink() }}"
            @if ($expired || $estimate->status === 'closed') data-confirm-link="Estimate ini {{ $expired ? 'sudah kedaluwarsa' : 'statusnya Closed' }}. Tetap kirim ke klien via WA?" @endif>Kirim WA</a>@endif
        @if ($estimate->converted_invoice_id)
            <a class="btn ghost small" href="{{ route('invoices.advance.show', $estimate->converted_invoice_id) }}">Lihat Invoice Hasil Convert</a>
        @else
            @if ($expired || $estimate->status === 'closed')
            <span class="btn yellow small disabled" aria-disabled="true" title="{{ $expired ? 'Estimate kedaluwarsa — edit tanggal berlaku dulu sebelum convert' : 'Estimate Closed tidak bisa di-convert' }}">Convert Jadi Invoice</span>
            <span class="muted">{{ $expired ? 'Kedaluwarsa: edit tanggal berlaku dulu.' : 'Closed: tidak bisa convert.' }}</span>
            @else
            <form method="POST" action="{{ route('invoices.advance.estimates.convert', $estimate) }}" style="display:inline" data-confirm="Ubah estimate {{ $estimate->estimate_no }} untuk {{ $estimate->client_name }} (total {{ Rupiah::format($estimate->total) }}) jadi invoice?">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow small" type="submit">Convert Jadi Invoice</button></form>
            @endif
        @endif
        <form method="POST" action="{{ route('invoices.advance.estimates.destroy', $estimate) }}" style="display:inline" data-confirm="Hapus estimate {{ $estimate->estimate_no }} untuk {{ $estimate->client_name }} (total {{ Rupiah::format($estimate->total) }})? Estimate masuk Sampah.">
            @csrf @method('DELETE')<button class="btn danger small" type="submit">Hapus</button></form>
    </div></div>
@empty
    <div class="empty" style="padding:34px 20px"><strong>Belum ada estimate</strong>
    <p class="muted">Buat penawaran harga dulu, nanti satu klik jadi invoice.</p></div>
@endforelse
</div>

@if ($estimates->hasPages())
<div class="row between">
    @if ($estimates->previousPageUrl())<a class="btn ghost small" href="{{ $estimates->previousPageUrl() }}">← Sebelumnya</a>@else<span></span>@endif
    <span class="muted">Halaman {{ $estimates->currentPage() }} dari {{ $estimates->lastPage() }} • {{ $estimates->total() }} data</span>
    @if ($estimates->nextPageUrl())<a class="btn ghost small" href="{{ $estimates->nextPageUrl() }}">Berikutnya →</a>@else<span></span>@endif
</div>
@endif
@endsection
