@extends('layouts.app')
@section('title', 'Receipts')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Keuangan • Advance • Receipts</span>
<h1 style="margin-bottom:4px">Kwitansi</h1>
<p class="muted" style="margin-top:0">Kwitansi pembayaran pelanggan. Terhubung ke invoice lanjutan, nominalnya langsung mengurangi sisa invoice.</p>
<div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
    <span class="badge lunas">{{ $summary['total_count'] }} kwitansi</span>
    <span class="muted">Total diterima <strong>{{ Rupiah::format($summary['total_amount']) }}</strong></span>
</div>

<form method="GET" class="card"><input type="hidden" name="q" value="{{ $search }}"><div class="grid">
    <div><label style="margin-top:0">Cari invoice belum lunas (nama / nomor)</label>
        <input name="invoice_q" value="{{ $invoiceSearch }}" placeholder="cth. PT Maju / 12345678901"></div>
</div><div class="row" style="margin-top:14px"><button class="btn ghost small" type="submit">Cari Invoice</button>
<span class="muted">Pilihan di bawah menampilkan 50 invoice belum lunas terbaru yang cocok.</span></div></form>

<form method="POST" action="{{ route('invoices.advance.receipts.store') }}" class="card" id="receipt-form" data-confirm-summary="Buat kwitansi pembayaran ini?">
    @csrf <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
    <strong>＋ Buat Kwitansi</strong>
    <div class="grid">
        <div><label>Invoice Lanjutan (opsional)</label>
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
        <div><label>WhatsApp</label><input name="client_whatsapp" type="tel" inputmode="tel" autocomplete="tel" pattern="(\+62|0062|62|0)[0-9\s\(\)\-]{7,18}" title="Format 08xxxxxxxxxx (9-15 digit), boleh +62, spasi, atau strip" maxlength="20" value="{{ old('client_whatsapp') }}"></div>
        <div><label>Nominal diterima (Rp) *</label><input name="amount" id="receipt-amount" type="number" min="1" step="1" required value="{{ old('amount') }}">
            <div class="muted" id="receipt-balance-hint"></div></div>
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
    <div class="row" style="margin-top:14px"><button class="btn yellow" type="submit" id="receipt-submit">Buat Kwitansi</button><span class="muted" id="receipt-hint">Isi nominal diterima dulu.</span></div>
</form>
<script>
(function () {
    var select = document.getElementById('receipt-invoice');
    var amount = document.getElementById('receipt-amount');
    var submit = document.getElementById('receipt-submit');
    var hint = document.getElementById('receipt-hint');
    var balanceHint = document.getElementById('receipt-balance-hint');
    var form = document.getElementById('receipt-form');
    var amountTyped = amount.value.trim() !== '';
    function balance() {
        var opt = select.options[select.selectedIndex];
        return opt && opt.dataset.amount ? parseInt(opt.dataset.amount, 10) : null;
    }
    function validate() {
        var raw = amount.value.trim().replace(/^rp\.?\s*/i, '');
        var m = /^(\d{1,3}(?:\.\d{3})+|\d+)(?:,0{1,2})?$/.exec(raw);
        var value = m ? parseInt(m[1].replace(/\./g, ''), 10) : 0;
        var sisa = balance();
        var client = form.querySelector('[name="client_name"]').value.trim();
        var date = form.querySelector('[name="receipt_date"]').value;
        var today = new Date(); today.setHours(23, 59, 59, 999);
        var problem = '';
        if (value <= 0) problem = 'Isi nominal diterima dulu (lebih dari Rp0).';
        else if (sisa !== null && value > sisa) problem = 'Nominal melebihi sisa invoice Rp' + sisa.toLocaleString('id-ID') + '.';
        else if (!select.value && !client) problem = 'Pilih invoice atau isi nama klien.';
        else if (date && new Date(date + 'T00:00:00') > today) problem = 'Tanggal kwitansi tidak boleh di masa depan.';
        submit.disabled = problem !== '';
        if (problem) submit.setAttribute('data-stay-disabled', '1');
        else submit.removeAttribute('data-stay-disabled');
        submit.title = problem;
        hint.textContent = problem;
        balanceHint.textContent = sisa !== null
            ? 'Sisa invoice terpilih: Rp' + sisa.toLocaleString('id-ID') + ' (nominal tidak boleh melebihi sisa).'
            : '';
        if (sisa !== null) amount.setAttribute('max', sisa); else amount.removeAttribute('max');
    }
    amount.addEventListener('input', function () { amountTyped = true; validate(); });
    select.addEventListener('change', function () {
        // Jangan menimpa nominal parsial yang sudah diketik user.
        var sisa = balance();
        if (sisa !== null && (!amountTyped || amount.value.trim() === '')) {
            amount.value = sisa;
        }
        validate();
    });
    form.addEventListener('input', validate);
    form.addEventListener('change', validate);
    // Invoice terpilih dari awal (prefill): isi nominal bila kosong.
    if (balance() !== null && amount.value.trim() === '') amount.value = balance();
    validate();
})();
</script>

<form method="GET" class="card"><input type="hidden" name="invoice_q" value="{{ $invoiceSearch }}"><div class="grid">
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
              data-confirm="Hapus kwitansi {{ $receipt->receipt_no }} sebesar {{ Rupiah::format($receipt->amount) }} dari {{ $receipt->client_name }}? Nominalnya dikembalikan ke sisa invoice terkait.">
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
