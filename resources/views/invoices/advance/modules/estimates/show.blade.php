@extends(($nativePrint ?? false) ? 'layouts.native-financial-print' : 'layouts.app')
@section('title', 'Estimate '.$estimate->estimate_no)
@section('content')
@php
    use App\Support\Rupiah;
    $expired = $estimate->status === 'open' && $estimate->isExpired();
    $signerName = $estimate->signer_name ?: ($estimate->signerProfile?->name ?? $estimate->issued_by);
    $signatureUrl = ($nativePrint ?? false) ? $nativeSignatureUri : ($estimate->signer_name ? null : $estimate->signerProfile?->signatureUrl());
@endphp
<span class="eyebrow no-print">Keuangan • Advance • Estimates</span>
<h1 class="no-print" style="margin-bottom:4px">{{ $estimate->client_name }}</h1>
<p class="muted no-print" style="margin-top:0">{{ $estimate->estimate_no }} • {{ $estimate->estimate_date->translatedFormat('d F Y') }}@if ($estimate->expiry_date) • berlaku sampai {{ $estimate->expiry_date->translatedFormat('d F Y') }}@endif</p>
<div class="card">
    <div class="doc-kop">
        <div><img src="{{ $nativeLogoUri ?? asset('images/logo-barokah-invoice.jpg') }}" alt="Barokah Tour Indonesia" width="280" height="90" @unless ($nativePrint ?? false) onerror="this.style.display='none'" @endunless>
        <div class="muted">Barokah Tour Indonesia</div></div>
        <div class="doc-title">ESTIMATE<br><span class="muted" style="font-size:13px;letter-spacing:0">{{ $estimate->estimate_no }}</span></div>
    </div>
    @if ($expired)<div class="status-banner bad">KEDALUWARSA — penawaran ini sudah lewat tanggal berlaku ({{ $estimate->expiry_date->translatedFormat('d F Y') }}). Edit tanggal berlaku sebelum convert/kirim ulang.</div>
    @elseif ($estimate->status === 'closed')<div class="status-banner">CLOSED — estimate ini sudah ditutup dan tidak bisa di-convert jadi invoice.</div>
    @else<div class="status-banner ok">OPEN — penawaran masih berlaku{{ $estimate->expiry_date ? ' sampai '.$estimate->expiry_date->translatedFormat('d F Y') : '' }}.</div>@endif
    <div class="row between"><span>Kepada</span><strong>{{ $estimate->client_name }}</strong></div>
    @if ($estimate->client_whatsapp)<div class="row between"><span>WhatsApp klien</span><strong>{{ $estimate->client_whatsapp }}</strong></div>@endif
    <div class="row between"><span>Tanggal terbit</span><strong>{{ $estimate->estimate_date->translatedFormat('d F Y') }}</strong></div>
    @if ($estimate->expiry_date)<div class="row between"><span>Berlaku sampai</span><strong>{{ $estimate->expiry_date->translatedFormat('d F Y') }}</strong></div>@endif
    <div class="row between"><strong>Status</strong><span class="badge {{ $expired ? 'expired' : ($estimate->status === 'open' ? 'open' : 'closed') }}">{{ $expired ? 'Kedaluwarsa' : $estimate->statusLabel() }}</span></div>
    @foreach ($estimate->items as $item)
    <div class="row between"><span>{{ $item->description }} — {{ Rupiah::formatQty($item->qtyValue()) }} × {{ Rupiah::format($item->rate) }}</span><strong>{{ Rupiah::format($item->amount) }}</strong></div>
    @endforeach
    <hr>
    <div class="row between"><span>Subtotal</span><strong>{{ Rupiah::format($estimate->subtotal) }}</strong></div>
    @if ($estimate->discount_amount)<div class="row between"><span>Diskon</span><strong>−{{ Rupiah::format($estimate->discount_amount) }}</strong></div>@endif
    @if ($estimate->tax_amount)<div class="row between"><span>Pajak</span><strong>{{ Rupiah::format($estimate->tax_amount) }}</strong></div>@endif
    <div class="row between" style="font-size:20px"><span>Total penawaran</span><strong>{{ Rupiah::format($estimate->total) }}</strong></div>
    @if ($estimate->notes)<p class="muted">Catatan: {{ $estimate->notes }}</p>@endif
    <p class="muted">Syarat dan ketentuan: harga penawaran berlaku{{ $estimate->expiry_date ? ' sampai '.$estimate->expiry_date->translatedFormat('d F Y') : ' sesuai kesepakatan' }}; invoice diterbitkan setelah penawaran disetujui.</p>
    <div class="doc-sign">
        @if ($signatureUrl)<img src="{{ $signatureUrl }}" alt="Tanda tangan {{ $signerName }}" data-signature-img data-fallback-text="(gambar TTD gagal dimuat)" @unless ($nativePrint ?? false) onerror="window.__sigRetry&&window.__sigRetry(this)" @endunless>
        @else<div class="sign-space"></div>@endif
        @if ($nativeSignatureMissing ?? false)<p class="muted">Gambar tanda tangan belum tersedia.</p>@endif
        <div class="sign-name">{{ $signerName ?: 'Barokah Tour Indonesia' }}</div>
        @if ($estimate->issued_by)<div class="muted">Dibuat oleh: {{ $estimate->issued_by }}</div>@endif
    </div>
    @unless ($nativePrint ?? false)
    <div class="row no-print" style="margin-top:14px">
        <button class="btn yellow" onclick="window.print()"
            @if ($expired || $estimate->status === 'closed') data-confirm-link="Estimate ini {{ $expired ? 'sudah kedaluwarsa' : 'statusnya Closed' }} (label status tampil di cetakan). Tetap cetak / simpan PDF?" @endif>Cetak / Simpan PDF</button>
        @unless ($estimate->converted_invoice_id)<a class="btn ghost" href="{{ route('invoices.advance.estimates.edit', $estimate) }}">Edit</a>@endunless
        @if ($estimate->estimateLink())<a class="btn wa" target="_blank" rel="noopener" href="{{ $estimate->estimateLink() }}"
            @if ($expired || $estimate->status === 'closed') data-confirm-link="Estimate ini {{ $expired ? 'sudah kedaluwarsa' : 'statusnya Closed' }}. Tetap kirim ke klien via WA?" @endif>Kirim WA</a>@endif
        @if ($estimate->converted_invoice_id)
            <a class="btn ghost" href="{{ route('invoices.advance.show', $estimate->converted_invoice_id) }}">Lihat Invoice Hasil Convert</a>
        @else
            @if ($expired || $estimate->status === 'closed')
            <span class="btn yellow disabled" aria-disabled="true" title="{{ $expired ? 'Estimate kedaluwarsa — edit tanggal berlaku dulu' : 'Estimate Closed tidak bisa di-convert' }}">Convert Jadi Invoice</span>
            @else
            <form method="POST" action="{{ route('invoices.advance.estimates.convert', $estimate) }}" style="display:inline" data-confirm="Ubah estimate {{ $estimate->estimate_no }} untuk {{ $estimate->client_name }} (total {{ Rupiah::format($estimate->total) }}) jadi invoice?">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow" type="submit">Convert Jadi Invoice</button></form>
            @endif
        @endif
    </div>
    @endunless
</div>
@endsection
