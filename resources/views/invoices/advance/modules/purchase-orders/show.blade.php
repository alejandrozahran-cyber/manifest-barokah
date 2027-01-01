@extends(($nativePrint ?? false) ? 'layouts.native-financial-print' : 'layouts.app')
@section('title', 'Purchase Order '.$order->po_no)
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow no-print">Keuangan • Advance • Purchase Orders</span>
<h1 class="no-print" style="margin-bottom:4px">{{ $order->vendor_name }}</h1>
<p class="muted no-print" style="margin-top:0">{{ $order->po_no }} • {{ $order->order_date->translatedFormat('d F Y') }}</p>
<div class="card">
    <div class="doc-kop">
        <div><img src="{{ $nativeLogoUri ?? asset('images/logo-barokah-invoice.jpg') }}" alt="Barokah Tour Indonesia" width="280" height="90" @unless ($nativePrint ?? false) onerror="this.style.display='none'" @endunless>
        <div class="muted">Barokah Tour Indonesia</div></div>
        <div class="doc-title">PURCHASE ORDER<br><span class="muted" style="font-size:13px;letter-spacing:0">{{ $order->po_no }}</span></div>
    </div>
    @if ($order->status === 'draft')<div class="status-banner">DRAFT — purchase order ini belum final. Ubah status ke Sent sebelum dikirim resmi ke vendor.</div>
    @elseif ($order->status === 'received')<div class="status-banner ok">RECEIVED — barang sudah diterima (purchase record), stok inventory terhubung sudah bertambah.</div>
    @else<div class="status-banner ok">SENT — purchase order sudah dikirim ke vendor, menunggu barang diterima.</div>@endif
    <div class="row between"><span>Kepada vendor</span><strong>{{ $order->vendor_name }}</strong></div>
    @if ($order->vendor_whatsapp)<div class="row between"><span>WhatsApp vendor</span><strong>{{ $order->vendor_whatsapp }}</strong></div>@endif
    <div class="row between"><span>Tanggal terbit</span><strong>{{ $order->order_date->translatedFormat('d F Y') }}</strong></div>
    @if ($order->expected_date)<div class="row between"><span>Diharapkan tiba</span><strong>{{ $order->expected_date->translatedFormat('d F Y') }}</strong></div>@endif
    <div class="row between"><strong>Status</strong><span class="badge {{ $order->status === 'received' ? 'received' : ($order->status === 'sent' ? 'sent' : 'draft') }}">{{ $order->statusLabel() }}</span></div>
    @foreach ($order->items as $item)
    <div class="row between"><span>{{ $item->description }} — {{ Rupiah::formatQty($item->qtyValue()) }} × {{ Rupiah::format($item->rate) }}</span><strong>{{ Rupiah::format($item->amount) }}</strong></div>
    @endforeach
    <hr>
    <div class="row between"><span>Subtotal</span><strong>{{ Rupiah::format($order->subtotal) }}</strong></div>
    @if ($order->discount_amount)<div class="row between"><span>Diskon</span><strong>−{{ Rupiah::format($order->discount_amount) }}</strong></div>@endif
    @if ($order->tax_amount)<div class="row between"><span>Pajak</span><strong>{{ Rupiah::format($order->tax_amount) }}</strong></div>@endif
    <div class="row between" style="font-size:20px"><span>Total</span><strong>{{ Rupiah::format($order->total) }}</strong></div>
    <div class="row between"><span>Sudah dibayar</span><strong>{{ Rupiah::format($order->paid()) }}</strong></div>
    <div class="row between"><span>Sisa</span><strong>{{ Rupiah::format($order->balanceDue()) }}</strong></div>
    @if ($order->notes)<p class="muted">Catatan: {{ $order->notes }}</p>@endif
    <p class="muted">Syarat dan ketentuan: pembayaran sesuai sisa di atas{{ $order->expected_date ? '; barang diharapkan tiba '.$order->expected_date->translatedFormat('d F Y') : '' }}.</p>
    <div class="doc-sign">
        <div class="sign-space"></div>
        <div class="sign-name">{{ $order->issued_by ?: 'Barokah Tour Indonesia' }}</div>
        @if ($order->issued_by)<div class="muted">Dibuat oleh: {{ $order->issued_by }}</div>@endif
    </div>
    @unless ($nativePrint ?? false)
    <div class="row no-print" style="margin-top:14px">
        <button class="btn yellow" onclick="window.print()"
            @if ($order->status === 'draft') data-confirm-link="Purchase order ini masih DRAFT (label DRAFT tampil di cetakan). Tetap cetak / simpan PDF?" @endif>Cetak / Simpan PDF</button>
        <a class="btn ghost" href="{{ route('invoices.advance.purchase-orders.edit', $order) }}">Edit</a>
        @if ($order->poLink())<a class="btn wa" target="_blank" rel="noopener" href="{{ $order->poLink() }}"
            @if ($order->status === 'draft') data-confirm-link="Purchase order ini masih DRAFT (belum final). Tetap kirim ke vendor via WA?" @endif>Kirim WA ke Vendor</a>@endif
        @unless ($order->status === 'received' && $order->converted_at)
            <form method="POST" action="{{ route('invoices.advance.purchase-orders.convert', $order) }}" style="display:inline" data-confirm="Convert PO {{ $order->po_no }} ke {{ $order->vendor_name }} (total {{ Rupiah::format($order->total) }}, sisa {{ Rupiah::format($order->balanceDue()) }}) jadi purchase record? Stok inventory terhubung akan bertambah.">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow" type="submit">Convert Jadi Purchase Record</button></form>
        @endunless
    </div>
    @endunless
</div>
@endsection
