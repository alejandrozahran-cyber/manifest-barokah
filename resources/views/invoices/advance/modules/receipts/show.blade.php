@extends(($nativePrint ?? false) ? 'layouts.native-financial-print' : 'layouts.app')
@section('title', 'Kwitansi '.$receipt->receipt_no)
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow no-print">Keuangan • Advance • Receipts</span>
<h1 class="no-print" style="margin-bottom:4px">Kwitansi Pembayaran</h1>
<p class="muted no-print" style="margin-top:0">{{ $receipt->receipt_no }} • Barokah Tour Indonesia</p>
<div class="card" style="max-width:720px">
    <div class="doc-kop">
        <div><img src="{{ $nativeLogoUri ?? asset('images/logo-barokah-invoice.jpg') }}" alt="Barokah Tour Indonesia" width="280" height="90" @unless ($nativePrint ?? false) onerror="this.style.display='none'" @endunless>
        <div class="muted">Barokah Tour Indonesia</div></div>
        <div class="doc-title">KWITANSI<br><span class="muted" style="font-size:13px;letter-spacing:0">{{ $receipt->receipt_no }}</span></div>
    </div>
    <div class="row between"><span>Tanggal</span><strong>{{ $receipt->receipt_date->translatedFormat('d F Y') }}</strong></div>
    <div class="row between"><span>Diterima dari</span><strong>{{ $receipt->client_name }}</strong></div>
    <div class="row between" style="font-size:22px"><span>Jumlah diterima</span><strong>{{ Rupiah::format($receipt->amount) }}</strong></div>
    <div class="row between"><span>Metode</span><strong>{{ $receipt->method }}</strong></div>
    @if ($receipt->manualInvoice)
        <div class="row between"><span>Untuk Invoice No</span><strong>{{ $receipt->manualInvoice->invoice_no }}</strong></div>
        <div class="row between"><span>Total invoice</span><strong>{{ Rupiah::format($receipt->manualInvoice->total) }}</strong></div>
        <div class="row between"><span>Sisa pelunasan</span><strong>{{ Rupiah::format($receipt->manualInvoice->balanceDue()) }}</strong></div>
        <div class="row between"><span>Status invoice</span><span class="badge {{ $receipt->manualInvoice->status() }}">{{ $receipt->manualInvoice->statusLabel() }}</span></div>
    @endif
    @if ($receipt->notes)<p class="muted">Catatan: {{ $receipt->notes }}</p>@endif
    @if ($receipt->issued_by)<p class="muted">Diterima oleh: {{ $receipt->issued_by }}</p>@endif
    <p class="muted">Syarat dan ketentuan: kwitansi ini bukti pembayaran sebesar nominal di atas{{ $receipt->manualInvoice ? ' untuk Invoice No. '.$receipt->manualInvoice->invoice_no : '' }}.</p>
    <div class="doc-sign">
        <div class="sign-space"></div>
        <div class="sign-name">{{ $receipt->issued_by ?: 'Barokah Tour Indonesia' }}</div>
        <div class="muted">Penerima pembayaran</div>
    </div>
    @unless ($nativePrint ?? false)
    <div class="row no-print" style="margin-top:16px">
        <button class="btn yellow" onclick="window.print()">Cetak / Simpan PDF</button>
        @if ($receipt->receiptLink())<a class="btn wa" target="_blank" rel="noopener" href="{{ $receipt->receiptLink() }}">Kirim WA</a>@endif
        @if ($receipt->manualInvoice)
            <a class="btn ghost" href="{{ route('invoices.advance.show', $receipt->manual_invoice_id) }}">Lihat Invoice</a>
        @endif
    </div>
    @endunless
</div>
@endsection
