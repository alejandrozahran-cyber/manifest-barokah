@extends('layouts.app')
@section('title', 'Receipts')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Keuangan • Advance • Receipts</span>
<h1 style="margin-bottom:4px">Receipts / Kwitansi</h1>
<p class="muted" style="margin-top:0">Kwitansi pembayaran ala InvoiceTemple. Terhubung ke invoice Advance, nominalnya langsung mengurangi sisa invoice.</p>
<div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
    <span class="badge lunas">{{ $summary['total_count'] }} kwitansi</span>
    <span class="muted">Total diterima <strong>{{ Rupiah::format($summary['total_amount']) }}</strong></span>
</div>

<form method="GET" class="card"><div class="grid">
    <div><label style="margin-top:0">Cari invoice belum lunas (nama / nomor)</label>
        <input name="invoice_q" value="{{ $invoiceSearch }}" placeholder="cth. PT Maju / 12345678901"></div>
</div><div class="row" style="margin-top:14px"><button class="btn ghost small" type="submit">Cari Invoice</button>
<span class="muted">Pilihan di bawah menampilkan 50 invoice belum lunas terbaru yang cocok.</span></div></form>

<form method="POST" action="{{ route('invoices.advance.receipts.store') }}" class="card">
    @csrf <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
    <strong>＋ Buat Kwitansi</strong>
    <div class="grid">
        <div><label>Invoice Advance (opsional)</label>
            <select name="manual_invoice_id" id="receipt-invoice">
                <option value="">— kwitansi bebas —</option>
                @foreach ($invoices as $invoice)
                    <option value="{{ $invoice->id }}" data-amount="{{ $invoice->balanceDue() }}"
                        @selected($prefillInvoiceId === $invoice->id)>
                        {{ $invoice->client_name }} • No. {{ $invoice->invoice_no }} • sisa {{ Rupiah::format($invoice->balanceDue()) }}
                    </option>
                @endforeach
            </select></div>
        <div><label>Nama klien</label><input name="client_name" maxlength="150" value="{{ old('client_name') }}" placeholder="Wajib bila kwitansi bebas"></div>
        <div><label>WhatsApp</label><input name="client_whatsapp" type="tel" inputmode="tel" autocomplete="tel" pattern="\+?[0-9][0-9\s\(\)\.\-]{8,19}" title="Format 08xxxxxxxxxx (9-15 digit), boleh +62, spasi, atau strip" maxlength="20" value="{{ old('client_whatsapp') }}"></div>
        <div><label>Nominal diterima (Rp) *</label><input name="amount" id="receipt-amount" type="number" min="1" step="1" required value="{{ old('amount') }}"></div>
        <div><label>Metode</label>
            <select name="method">
                @foreach (\App\Models\Receipt::METHODS as $method)
                    <option value="{{ $method }}" @selected(old('method', 'Transfer') === $method)>{{ $method }}</option>
                @endforeach
            </select></div>
        <div><label>Tanggal</label><input name="receipt_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('receipt_date', now()->toDateString()) }}"></div>
    </div>
    <label>Catatan</label>
    <textarea name="notes" rows="2" maxlength="2000">{{ old('notes') }}</textarea>
    <div class="row" style="margin-top:14px"><button class="btn yellow" type="submit">Buat Kwitansi</button></div>
</form>
<script>
document.getElementById('receipt-invoice').addEventListener('change', function () {
    var opt = this.options[this.selectedIndex];
    if (opt && opt.dataset.amount) {
        document.getElementById('receipt-amount').value = opt.dataset.amount;
    }
});
</script>

<form method="GET" class="card"><div class="grid">
    <div><label style="margin-top:0">Cari klien / nomor / metode</label><input name="q" value="{{ $search }}"></div>
</div><div class="row" style="margin-top:14px"><button class="btn small" type="submit">Tampilkan</button></div></form>

<div class="card">
@forelse ($receipts as $receipt)
    <div class="participant"><div class="row between">
        <div>
            <a href="{{ route('invoices.advance.receipts.show', $receipt) }}" style="font-size:19px;font-weight:800;color:inherit;text-decoration:none">{{ $receipt->client_name }}</a>
            <span class="badge lunas">{{ $receipt->method }}</span>
            <div class="muted">{{ $receipt->receipt_no }} • {{ $receipt->receipt_date->translatedFormat('d F Y') }}
                @if ($receipt->manualInvoice)• Invoice No. {{ $receipt->manualInvoice->invoice_no }}@endif</div>
        </div>
        <div style="text-align:right"><div class="muted">Diterima</div>
            <div style="font-size:22px;font-weight:800">{{ Rupiah::format($receipt->amount) }}</div></div>
    </div>
    <div class="row" style="margin-top:10px">
        <a class="btn ghost small" href="{{ route('invoices.advance.receipts.show', $receipt) }}">Lihat / Cetak Kwitansi</a>
        @if ($receipt->receiptLink())<a class="btn wa small" target="_blank" rel="noopener" href="{{ $receipt->receiptLink() }}">Kirim WA</a>@endif
        <form method="POST" action="{{ route('invoices.advance.receipts.destroy', $receipt) }}" style="display:inline"
              onsubmit="return confirm('Hapus kwitansi ini? Nominalnya dikembalikan ke sisa invoice terkait.')">
            @csrf @method('DELETE')<button class="btn danger small" type="submit">Hapus</button></form>
    </div></div>
@empty
    <div class="empty" style="padding:34px 20px"><strong>Belum ada kwitansi</strong>
    <p class="muted">Buat kwitansi setiap pembayaran diterima.</p></div>
@endforelse
</div>

@if ($receipts->hasPages())
<div class="row between">
    @if ($receipts->previousPageUrl())<a class="btn ghost small" href="{{ $receipts->previousPageUrl() }}">← Sebelumnya</a>@else<span></span>@endif
    <span class="muted">Halaman {{ $receipts->currentPage() }} dari {{ $receipts->lastPage() }} • {{ $receipts->total() }} data</span>
    @if ($receipts->nextPageUrl())<a class="btn ghost small" href="{{ $receipts->nextPageUrl() }}">Berikutnya →</a>@else<span></span>@endif
</div>
@endif
@endsection
