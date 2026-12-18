@extends('layouts.app')
@section('title', 'Purchase Orders')
@section('content')
@php use App\Support\Rupiah; @endphp
<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Keuangan • Advance • Purchase Orders</span>
        <h1 style="margin-bottom:4px">Purchase Orders</h1>
        <p class="muted" style="margin-top:0">Pesanan ke vendor ala InvoiceTemple. Convert jadi purchase record saat barang diterima, stok inventory ikut bertambah.</p>
    </div>
    <a class="btn yellow" href="{{ route('invoices.advance.purchase-orders.create') }}">＋ Buat Purchase Order</a>
</div>
<div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
    <span class="badge scheduled">Open {{ $summary['open_count'] }} PO</span>
    <span class="badge lunas">Received {{ $summary['received_count'] }} PO</span>
    <span class="muted">Total {{ Rupiah::format($summary['total_amount']) }} • sisa belum dibayar <strong>{{ Rupiah::format($summary['outstanding']) }}</strong></span>
</div>
<form method="GET" class="card"><div class="grid">
    <div><label style="margin-top:0">Cari vendor / nomor / kategori</label><input name="q" value="{{ $search }}"></div>
    <div><label style="margin-top:0">Status</label><select name="status">
        <option value="">Semua</option>
        <option value="draft" @selected($status === 'draft')>Draft</option>
        <option value="sent" @selected($status === 'sent')>Sent</option>
        <option value="received" @selected($status === 'received')>Received</option>
    </select></div>
</div><div class="row" style="margin-top:14px"><button class="btn small" type="submit">Tampilkan</button></div></form>
<div class="card">
@forelse ($orders as $order)
    <div class="participant"><div class="row between">
        <div>
            <a href="{{ route('invoices.advance.purchase-orders.show', $order) }}" style="font-size:19px;font-weight:800;color:inherit;text-decoration:none">{{ $order->vendor_name }}</a>
            <span class="badge {{ $order->status === 'received' ? 'lunas' : ($order->status === 'sent' ? 'scheduled' : 'draft') }}">{{ $order->statusLabel() }}</span>
            <div class="muted">{{ $order->po_no }} • {{ $order->order_date->translatedFormat('d F Y') }}@if ($order->expected_date) • diharapkan {{ $order->expected_date->translatedFormat('d F Y') }}@endif</div>
            <div class="muted">@foreach ($order->items as $item){{ $item->description }} ({{ str_replace('.', ',', rtrim(rtrim((string) $item->qtyValue(), '0'), '.')) }} × {{ Rupiah::format($item->rate) }})@if (! $loop->last) • @endif @endforeach</div>
        </div>
        <div style="text-align:right"><div class="muted">Sudah bayar {{ Rupiah::format($order->paid()) }}</div>
            <div style="font-size:22px;font-weight:800">{{ Rupiah::format($order->total) }}</div>
            <strong style="color:{{ $order->balanceDue() > 0 ? '#9A6B00' : '#0A9D74' }}">{{ $order->balanceDue() > 0 ? 'Sisa '.Rupiah::format($order->balanceDue()) : 'LUNAS' }}</strong></div>
    </div>
    <div class="row" style="margin-top:10px">
        <a class="btn ghost small" href="{{ route('invoices.advance.purchase-orders.show', $order) }}">Lihat / Cetak</a>
        <a class="btn ghost small" href="{{ route('invoices.advance.purchase-orders.edit', $order) }}">Edit</a>
        @if ($order->poLink())<a class="btn wa small" target="_blank" rel="noopener" href="{{ $order->poLink() }}"
            @if ($order->status === 'draft') data-confirm-link="Purchase order ini masih DRAFT (belum final). Tetap kirim ke vendor via WA?" @endif>Kirim WA ke Vendor</a>@endif
        @unless ($order->status === 'received' && $order->converted_at)
            <form method="POST" action="{{ route('invoices.advance.purchase-orders.convert', $order) }}" style="display:inline" data-confirm="Convert PO {{ $order->po_no }} ke {{ $order->vendor_name }} (total {{ Rupiah::format($order->total) }}, sisa {{ Rupiah::format($order->balanceDue()) }}) jadi purchase record? Stok inventory terhubung akan bertambah.">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow small" type="submit">Convert Jadi Purchase Record</button></form>
        @endunless
        <form method="POST" action="{{ route('invoices.advance.purchase-orders.destroy', $order) }}" style="display:inline" data-confirm="Hapus PO {{ $order->po_no }} ke {{ $order->vendor_name }} (total {{ Rupiah::format($order->total) }})? PO masuk Sampah{{ $order->status === 'received' ? ' dan stok terhubung dibalikkan' : '' }}.">
            @csrf @method('DELETE')<button class="btn danger small" type="submit">Hapus</button></form>
    </div></div>
@empty
    <div class="empty" style="padding:34px 20px"><strong>Belum ada purchase order</strong>
    <p class="muted">Buat pesanan ke vendor, convert saat barang diterima.</p></div>
@endforelse
</div>

@if ($orders->hasPages())
<div class="row between">
    @if ($orders->previousPageUrl())<a class="btn ghost small" href="{{ $orders->previousPageUrl() }}">← Sebelumnya</a>@else<span></span>@endif
    <span class="muted">Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }} • {{ $orders->total() }} data</span>
    @if ($orders->nextPageUrl())<a class="btn ghost small" href="{{ $orders->nextPageUrl() }}">Berikutnya →</a>@else<span></span>@endif
</div>
@endif
@endsection
