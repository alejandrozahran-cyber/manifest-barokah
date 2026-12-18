@extends('layouts.app')
@section('title', 'Purchase Order '.$order->po_no)
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Keuangan • Advance • Purchase Orders</span>
<h1 style="margin-bottom:4px">{{ $order->vendor_name }}</h1>
<p class="muted" style="margin-top:0">{{ $order->po_no }} • {{ $order->order_date->translatedFormat('d F Y') }}</p>
<div class="card">
    <div class="row between"><strong>Status</strong><span class="badge {{ $order->status === 'received' ? 'lunas' : 'scheduled' }}">{{ $order->statusLabel() }}</span></div>
    @foreach ($order->items as $item)
    <div class="row between"><span>{{ $item->description }} — {{ $item->qtyValue() }} × {{ Rupiah::format($item->rate) }}</span><strong>{{ Rupiah::format($item->amount) }}</strong></div>
    @endforeach
    <hr>
    <div class="row between"><span>Subtotal</span><strong>{{ Rupiah::format($order->subtotal) }}</strong></div>
    @if ($order->discount_amount)<div class="row between"><span>Diskon</span><strong>−{{ Rupiah::format($order->discount_amount) }}</strong></div>@endif
    @if ($order->tax_amount)<div class="row between"><span>Pajak</span><strong>{{ Rupiah::format($order->tax_amount) }}</strong></div>@endif
    <div class="row between" style="font-size:20px"><span>Total</span><strong>{{ Rupiah::format($order->total) }}</strong></div>
    <div class="row between"><span>Sudah dibayar</span><strong>{{ Rupiah::format($order->paid()) }}</strong></div>
    <div class="row between"><span>Sisa</span><strong>{{ Rupiah::format($order->balanceDue()) }}</strong></div>
    @if ($order->notes)<p class="muted">Catatan: {{ $order->notes }}</p>@endif
    <div class="row no-print" style="margin-top:14px">
        <button class="btn yellow" onclick="window.print()">Cetak / Simpan PDF</button>
        <a class="btn ghost" href="{{ route('invoices.advance.purchase-orders.edit', $order) }}">Edit</a>
        @if ($order->poLink())<a class="btn wa" target="_blank" rel="noopener" href="{{ $order->poLink() }}">Kirim WA ke Vendor</a>@endif
        @unless ($order->status === 'received' && $order->converted_at)
            <form method="POST" action="{{ route('invoices.advance.purchase-orders.convert', $order) }}" style="display:inline" onsubmit="return confirm('Convert jadi purchase record?')">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow" type="submit">Convert Jadi Purchase Record</button></form>
        @endunless
    </div>
</div>
@endsection
