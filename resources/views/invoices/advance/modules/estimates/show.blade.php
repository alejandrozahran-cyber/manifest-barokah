@extends('layouts.app')
@section('title', 'Estimate '.$estimate->estimate_no)
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Keuangan • Advance • Estimates</span>
<h1 style="margin-bottom:4px">{{ $estimate->client_name }}</h1>
<p class="muted" style="margin-top:0">{{ $estimate->estimate_no }} • {{ $estimate->estimate_date->translatedFormat('d F Y') }}@if ($estimate->expiry_date) • berlaku sampai {{ $estimate->expiry_date->translatedFormat('d F Y') }}@endif</p>
<div class="card">
    <div class="row between"><strong>Status</strong><span class="badge {{ $estimate->status === 'open' ? 'scheduled' : 'lunas' }}">{{ $estimate->statusLabel() }}</span></div>
    @foreach ($estimate->items as $item)
    <div class="row between"><span>{{ $item->description }} — {{ $item->qtyValue() }} × {{ Rupiah::format($item->rate) }}</span><strong>{{ Rupiah::format($item->amount) }}</strong></div>
    @endforeach
    <hr>
    <div class="row between"><span>Subtotal</span><strong>{{ Rupiah::format($estimate->subtotal) }}</strong></div>
    @if ($estimate->discount_amount)<div class="row between"><span>Diskon</span><strong>−{{ Rupiah::format($estimate->discount_amount) }}</strong></div>@endif
    @if ($estimate->tax_amount)<div class="row between"><span>Pajak</span><strong>{{ Rupiah::format($estimate->tax_amount) }}</strong></div>@endif
    <div class="row between" style="font-size:20px"><span>Total penawaran</span><strong>{{ Rupiah::format($estimate->total) }}</strong></div>
    @if ($estimate->notes)<p class="muted">Catatan: {{ $estimate->notes }}</p>@endif
    <div class="row no-print" style="margin-top:14px">
        <button class="btn yellow" onclick="window.print()">Cetak / Simpan PDF</button>
        @unless ($estimate->converted_invoice_id)<a class="btn ghost" href="{{ route('invoices.advance.estimates.edit', $estimate) }}">Edit</a>@endunless
        @if ($estimate->estimateLink())<a class="btn wa" target="_blank" rel="noopener" href="{{ $estimate->estimateLink() }}">Kirim WA</a>@endif
        @if ($estimate->converted_invoice_id)
            <a class="btn ghost" href="{{ route('invoices.advance.show', $estimate->converted_invoice_id) }}">Lihat Invoice Hasil Convert</a>
        @else
            <form method="POST" action="{{ route('invoices.advance.estimates.convert', $estimate) }}" style="display:inline" onsubmit="return confirm('Ubah estimate ini jadi invoice?')">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow" type="submit">Convert Jadi Invoice</button></form>
        @endif
    </div>
</div>
@endsection
