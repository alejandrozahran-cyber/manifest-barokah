@extends('layouts.app')
@php
    $isEstimate = $kind === 'estimate';
    $title = $isEstimate ? 'Estimate / Penawaran' : 'Purchase Order';
    $party = $isEstimate ? 'client' : 'vendor';
    $partyLabel = $isEstimate ? 'Nama klien' : 'Nama vendor';
    $dateField = $isEstimate ? 'estimate_date' : 'order_date';
    $dueField = $isEstimate ? 'expiry_date' : 'expected_date';
    $dueLabel = $isEstimate ? 'Berlaku sampai' : 'Diharapkan tiba';
    $action = $doc
        ? route($isEstimate ? 'invoices.advance.estimates.update' : 'invoices.advance.purchase-orders.update', $doc)
        : route($isEstimate ? 'invoices.advance.estimates.store' : 'invoices.advance.purchase-orders.store');
    $oldItems = old('items', $doc ? $doc->items->map(fn ($i) => [
        'description' => $i->description, 'qty' => $i->qtyValue(), 'rate' => $i->rate,
        'inventory_item_id' => $i->inventory_item_id ?? null,
    ])->all() : [['description' => '', 'qty' => 1, 'rate' => 0, 'inventory_item_id' => null]]);
@endphp
@section('title', ($doc ? 'Edit ' : 'Buat ').$title)
@section('content')
<span class="eyebrow">Keuangan • Advance • {{ $isEstimate ? 'Estimates' : 'Purchase Orders' }}</span>
<h1 style="margin-bottom:4px">{{ $doc ? 'Edit' : 'Buat' }} {{ $title }}</h1>
<p class="muted" style="margin-top:0">Item bebas: total per item = jumlah × harga, lalu subtotal, diskon, pajak setelah diskon, dan total{{ $isEstimate ? '' : ', sisa = total − sudah dibayar' }}.</p>

<form method="POST" action="{{ $action }}" class="card" id="doc-form" data-confirm-summary="Simpan {{ $title }} ini?" data-confirm-total-selector="#sum-total">
    @csrf <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
    @if ($doc) @method('PUT') @endif
    <div class="grid">
        <div><label style="margin-top:0">{{ $partyLabel }} *</label>
            <input name="{{ $party }}_name" required maxlength="150"
                   value="{{ old($party.'_name', $doc?->{$party.'_name'}) }}"></div>
        <div><label style="margin-top:0">WhatsApp</label>
            <input name="{{ $party }}_whatsapp" type="tel" inputmode="tel" autocomplete="tel" pattern="(\+62|0062|62|0)[0-9\s\(\)\-]{7,18}" title="Format 08xxxxxxxxxx (9-15 digit), boleh +62, spasi, atau strip" maxlength="20" placeholder="08xxxxxxxxxx"
                   value="{{ old($party.'_whatsapp', $doc?->{$party.'_whatsapp'}) }}"></div>
        <div><label style="margin-top:0">Kategori / jenis</label>
            <input name="category" maxlength="100" list="kategori-list"
                   value="{{ old('category', $doc?->category) }}">
            <datalist id="kategori-list">
                @foreach (\App\Models\ManualInvoice::CATEGORIES as $cat)<option value="{{ $cat }}">@endforeach
            </datalist></div>
        <div><label style="margin-top:0">Tanggal</label>
            <input type="date" name="{{ $dateField }}"
                   value="{{ old($dateField, $doc?->{$dateField}?->toDateString() ?? now()->toDateString()) }}"></div>
        <div><label style="margin-top:0">{{ $dueLabel }}</label>
            <input type="date" name="{{ $dueField }}"
                   value="{{ old($dueField, $doc?->{$dueField}?->toDateString()) }}"></div>
        <div><label style="margin-top:0">Status</label>
            <select name="status">
                @if ($isEstimate)
                    <option value="open" @selected(old('status', $doc?->status ?? 'open') === 'open')>Open</option>
                    <option value="closed" @selected(old('status', $doc?->status) === 'closed')>Closed</option>
                @else
                    <option value="draft" @selected(old('status', $doc?->status ?? 'draft') === 'draft')>Draft</option>
                    <option value="sent" @selected(old('status', $doc?->status) === 'sent')>Sent</option>
                    <option value="received" @selected(old('status', $doc?->status) === 'received')>Received (Purchase Record)</option>
                @endif
            </select></div>
    </div>

    <h3 style="margin:20px 0 8px">Item</h3>
    <div id="items">
        @foreach ($oldItems as $i => $item)
        <div class="item-row grid" style="align-items:end;margin-bottom:10px">
            <div><label style="margin-top:0">Deskripsi *</label>
                <input name="items[{{ $i }}][description]" required maxlength="500" value="{{ $item['description'] ?? '' }}"></div>
            <div><label style="margin-top:0">Jumlah *</label>
                <input name="items[{{ $i }}][qty]" type="number" step="0.01" min="0.01" max="1000000" required class="qty" value="{{ $item['qty'] ?? 1 }}"></div>
            <div><label style="margin-top:0">Harga (Rp) *</label>
                <input name="items[{{ $i }}][rate]" type="number" min="0" max="999999999999" step="1" required class="rate" value="{{ $item['rate'] ?? 0 }}"></div>
            @unless ($isEstimate)
            <div><label style="margin-top:0">Stok Barang (opsional)</label>
                <select name="items[{{ $i }}][inventory_item_id]">
                    <option value="">— tidak terhubung —</option>
                    @foreach ($inventoryItems as $stock)
                        <option value="{{ $stock->id }}" @selected((string) ($item['inventory_item_id'] ?? '') === (string) $stock->id)>{{ $stock->name }} (stok {{ $stock->stockValue() }} {{ $stock->unit }})</option>
                    @endforeach
                </select></div>
            @endunless
            <div><label style="margin-top:0">Total</label>
                <input class="amount" readonly tabindex="-1" value="Rp0"></div>
            <div><button type="button" class="btn danger small remove-item">Hapus baris</button></div>
        </div>
        @endforeach
    </div>
    <button type="button" class="btn ghost small" id="add-item">＋ Tambah Item</button>

    <div class="grid" style="margin-top:18px">
        <div><label style="margin-top:0">Diskon %</label>
            <input name="discount_percent" type="number" step="0.01" min="0" max="100" id="discount-percent"
                   value="{{ old('discount_percent', $doc ? \App\Models\ManualInvoice::percentValue($doc->discount_percent) : null) }}"></div>
        <div><label style="margin-top:0">atau Diskon Rp</label>
            <input name="discount_amount" type="number" min="0" max="999999999999" step="1" id="discount-amount"
                   value="{{ old('discount_amount', $doc?->discount_amount) }}"></div>
        <div><label style="margin-top:0">Pajak %</label>
            <input name="tax_percent" type="number" step="0.01" min="0" max="100" id="tax-percent"
                   value="{{ old('tax_percent', $doc ? \App\Models\ManualInvoice::percentValue($doc->tax_percent) : null) }}"></div>
        <div><label style="margin-top:0">atau Pajak Rp</label>
            <input name="tax_amount" type="number" min="0" max="999999999999" step="1" id="tax-amount"
                   value="{{ old('tax_amount', $doc?->tax_amount) }}"></div>
        @unless ($isEstimate)
        <div><label style="margin-top:0">Sudah dibayar (Rp)</label>
            <input name="paid" type="number" min="0" max="999999999999" step="1" id="paid" value="{{ old('paid', $doc?->paid_amount ?? 0) }}"></div>
        <div><label style="margin-top:0">Tanggal bayar</label>
            <input type="date" max="{{ now()->toDateString() }}" name="paid_date" value="{{ old('paid_date', $doc?->paid_date?->toDateString()) }}"></div>
        @endunless
    </div>

    <div class="card" style="margin-top:18px;background:#F7FBFE">
        <div class="row between"><span>Subtotal</span><strong id="sum-subtotal">Rp0</strong></div>
        <div class="row between"><span>Diskon</span><strong id="sum-discount">−Rp0</strong></div>
        <div class="row between"><span>Pajak</span><strong id="sum-tax">Rp0</strong></div>
        <div class="row between" style="font-size:19px"><span>Total</span><strong id="sum-total">Rp0</strong></div>
        @unless ($isEstimate)
        <div class="row between"><span>Sisa (total − sudah dibayar)</span><strong id="sum-balance">Rp0</strong></div>
        @endunless
        <div id="doc-warning" role="alert" style="display:none;color:#B4233F;font-weight:700;margin-top:8px">Pratinjau belum valid (diskon melebihi subtotal / total melebihi batas / dibayar melebihi total / item belum lengkap / tanggal berlaku sebelum tanggal dokumen) — tombol simpan nonaktif.</div>
    </div>

    @if ($isEstimate)
    <div class="grid" style="margin-top:18px">
        <div><label style="margin-top:0">Profil penanda tangan</label>
            <select name="signer_id">
                @foreach ($signers as $signer)
                    <option value="{{ $signer->id }}"
                        @selected((string) old('signer_id', $doc?->signer_id ?? $signers->firstWhere('is_default', true)?->id) === (string) $signer->id)>
                        {{ $signer->name }}{{ $signer->is_default ? ' (default)' : '' }}
                    </option>
                @endforeach
            </select></div>
        <div><label style="margin-top:0">Atau nama penanda tangan manual</label>
            <input name="signer_name" maxlength="100"
                   value="{{ old('signer_name', $doc && ! $doc->signer_id ? $doc->signer_name : '') }}"
                   placeholder="Kosongkan bila pakai profil"></div>
    </div>
    <p class="muted">Penanda tangan ini ikut ke invoice saat estimate di-convert.</p>
    @else
    <p class="muted">Status Received berarti barang diterima: stok inventory terhubung bertambah.
    Mengedit PO received menyesuaikan stok sebesar selisihnya; mengubah status kembali ke
    Draft/Sent atau menghapus PO membalikkan stoknya.</p>
    @endif

    <label>Catatan</label>
    <textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $doc?->notes) }}</textarea>
    <div class="row" style="margin-top:16px">
        <button class="btn yellow" type="submit" id="doc-submit">{{ $doc ? 'Simpan Perubahan' : 'Buat '.$title }}</button>
        <a class="btn ghost" href="{{ route($isEstimate ? 'invoices.advance.estimates.index' : 'invoices.advance.purchase-orders.index') }}">Batal</a>
    </div>
</form>
<p class="print-only">Form edit tidak dicetak. Simpan dulu, lalu cetak dari halaman detail {{ $title }}.</p>

<script>
(function () {
    var items = document.getElementById('items');
    var form = document.getElementById('doc-form');
    var previewValid = false;
    // Sama persis server: integer per-seratus round-half-up (BigInt),
    // amount=floor((qtyH*rate+50)/100), persen=floor((base*ph+5000)/10000).
    function hundredths(value) {
        var m = /^(\d+)(?:\.(\d{1,2}))?$/.exec(String(value == null ? '' : value).trim().replace(',', '.'));
        return m ? BigInt(m[1]) * 100n + BigInt((m[2] || '').padEnd(2, '0') || '0') : null;
    }
    function intMoney(value) {
        var text = String(value == null ? '' : value).trim()
            .replace(/^rp\.?\s*/i, '').replace(/\s+/g, '');
        if (text === '') return 0n;
        var m = /^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(0{1,2}))?$/.exec(text);
        return m ? BigInt(m[1].replace(/\./g, '')) : null;
    }
    function percentOf(base, raw) {
        var ph = hundredths(raw);
        return (ph === null || ph > 10000n || base < 0n) ? null : (base * ph + 5000n) / 10000n;
    }
    function rp(v) {
        var neg = v < 0n;
        return (neg ? '-Rp' : 'Rp') + (neg ? -v : v).toLocaleString('id-ID');
    }
    function el(id) { return document.getElementById(id); }
    function raw(id) { var e = el(id); return e ? e.value.trim() : ''; }
    var MAX_MONEY = 999999999999n;
    function recalc() {
        var invalid = false;
        var subtotal = 0n;
        if (items.querySelectorAll('.item-row').length > 100) invalid = true;
        var dateEl = form.querySelector('[name="{{ $dateField }}"]');
        var dueEl = form.querySelector('[name="{{ $dueField }}"]');
        if (dateEl && dueEl && dateEl.value && dueEl.value && dueEl.value < dateEl.value) invalid = true;
        var paidDateEl = form.querySelector('[name="paid_date"]');
        // Bandingkan ke atribut max dari server (tanggal WIB), bukan
        // toISOString() yang UTC — pagi WIB tanggal hari ini bisa
        // salah dianggap masa depan.
        if (paidDateEl && paidDateEl.value && paidDateEl.max && paidDateEl.value > paidDateEl.max) invalid = true;
        items.querySelectorAll('.item-row').forEach(function (row) {
            var desc = row.querySelector('input[name$="[description]"]');
            var qtyH = hundredths(row.querySelector('.qty').value);
            var rate = intMoney(row.querySelector('.rate').value);
            if (!desc || !desc.value.trim() || desc.value.length > 500 || qtyH === null
                || qtyH <= 0n || qtyH > 100000000n || rate === null || rate > MAX_MONEY) invalid = true;
            var amount = (qtyH !== null && rate !== null) ? (qtyH * rate + 50n) / 100n : 0n;
            if (amount > MAX_MONEY) invalid = true;
            subtotal += amount;
            if (subtotal > MAX_MONEY) invalid = true;
            row.querySelector('.amount').value = rp(amount);
        });
        var discount = raw('discount-percent') !== ''
            ? percentOf(subtotal, raw('discount-percent')) : intMoney(raw('discount-amount'));
        if (discount === null || discount > MAX_MONEY) { invalid = true; discount = discount || 0n; }
        if (raw('discount-percent') !== '') el('discount-amount').value = discount.toString();
        el('discount-amount').readOnly = raw('discount-percent') !== '';
        el('discount-amount').classList.toggle('auto-amount', raw('discount-percent') !== '');
        el('discount-amount').title = raw('discount-percent') !== '' ? 'Dihitung otomatis dari persen diskon' : '';
        var taxBase = subtotal - discount;
        var tax = raw('tax-percent') !== ''
            ? percentOf(taxBase, raw('tax-percent')) : intMoney(raw('tax-amount'));
        if (tax === null || tax > MAX_MONEY) { invalid = true; tax = tax || 0n; }
        if (raw('tax-percent') !== '') el('tax-amount').value = tax.toString();
        el('tax-amount').readOnly = raw('tax-percent') !== '';
        el('tax-amount').classList.toggle('auto-amount', raw('tax-percent') !== '');
        el('tax-amount').title = raw('tax-percent') !== '' ? 'Dihitung otomatis dari persen pajak' : '';
        var total = taxBase + tax;
        var paid = el('paid') ? intMoney(raw('paid')) : 0n;
        if (paid === null || paid > MAX_MONEY) { invalid = true; paid = paid || 0n; }
        if (discount > subtotal || total <= 0n || total > MAX_MONEY || paid > total) invalid = true;
        previewValid = !invalid;
        el('sum-subtotal').textContent = rp(subtotal);
        el('sum-discount').textContent = '−' + rp(discount);
        el('sum-tax').textContent = rp(tax);
        el('sum-total').textContent = rp(total);
        var balance = el('sum-balance');
        if (balance) balance.textContent = rp(total > paid ? total - paid : 0n);
        el('doc-warning').style.display = invalid ? 'block' : 'none';
        var submit = el('doc-submit');
        submit.disabled = invalid;
        if (invalid) submit.setAttribute('data-stay-disabled', '1');
        else submit.removeAttribute('data-stay-disabled');
        submit.title = invalid ? 'Perbaiki preview yang belum valid dulu' : '';
    }
    function reindex() {
        items.querySelectorAll('.item-row').forEach(function (row, i) {
            row.querySelectorAll('input, select').forEach(function (field) {
                if (field.name) field.name = field.name.replace(/items\[\d+\]/, 'items[' + i + ']');
            });
        });
    }
    form.addEventListener('input', recalc);
    form.addEventListener('change', recalc);
    form.addEventListener('submit', function (e) {
        recalc();
        if (!previewValid) {
            e.preventDefault();
            alert('Pratinjau belum valid — perbaiki diskon/total/pembayaran/item dulu sebelum disimpan.');
        }
    });
    var cloneCounter = 0;
    document.getElementById('add-item').addEventListener('click', function () {
        if (items.querySelectorAll('.item-row').length >= 100) {
            alert('Maksimal 100 item per dokumen.'); return;
        }
        var row = items.querySelector('.item-row').cloneNode(true);
        row.querySelectorAll('[id]').forEach(function (field) { field.removeAttribute('id'); });
        row.querySelectorAll('label[for]').forEach(function (label) { label.removeAttribute('for'); });
        row.querySelectorAll('input').forEach(function (field) {
            field.value = field.classList.contains('qty') ? 1 : (field.classList.contains('amount') ? 'Rp0' : '');
            field.removeAttribute('aria-invalid');
        });
        row.querySelectorAll('.field-error').forEach(function (e) { e.remove(); });
        row.querySelectorAll('select').forEach(function (field) { field.selectedIndex = 0; });
        row.querySelectorAll('input,select').forEach(function (field) {
            field.removeAttribute('aria-describedby');
            field.setCustomValidity('');
        });
        // Label baris clone terasosiasi ke field clone (id unik).
        cloneCounter++;
        row.querySelectorAll('div').forEach(function (cell, ci) {
            var label = cell.querySelector(':scope > label');
            var control = cell.querySelector(':scope > input,:scope > select');
            if (label && control) {
                control.id = 'doc-item-' + cloneCounter + '-' + ci;
                label.setAttribute('for', control.id);
            }
        });
        items.appendChild(row);
        reindex(); recalc();
    });
    items.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-item')
            && items.querySelectorAll('.item-row').length > 1) {
            e.target.closest('.item-row').remove();
            reindex(); recalc();
        }
    });
    recalc();
})();
</script>
@endsection
