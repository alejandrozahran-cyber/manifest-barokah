@php
    $isEdit = $invoice !== null;
    $itemsInput = old('items', $isEdit
        ? $invoice->items->map(fn ($i) => ['description' => $i->description, 'qty' => $i->qtyValue(), 'rate' => $i->rate])->all()
        : [['description' => '', 'qty' => 1, 'rate' => '']]);
    if (empty($itemsInput)) $itemsInput = [['description' => '', 'qty' => 1, 'rate' => '']];
    $signerId = old('signer_id', $isEdit ? $invoice->signer_id : $defaultSigner?->id);
    $manualSigner = old('signer_name', $isEdit && ! $invoice->signer_id ? $invoice->signer_name : '');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#DDF2FF">
<link rel="stylesheet" href="{{ asset('css/tailwind-utilities.css') }}?v=2">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
<title>{{ $isEdit ? 'Edit' : 'Buat' }} Invoice Lanjutan — Barokah Tour Indonesia</title>
@include('invoices._sheet-style')
<style>
  *{box-sizing:border-box}
  body{margin:0;background:radial-gradient(820px 460px at 92% -12%,rgba(0,170,255,.22),transparent 60%),linear-gradient(165deg,#F7FCFF,#E8F6FF 48%,#DDF1FE);font-family:'Poppins',Arial,Helvetica,sans-serif;color:#12303F;font-size:15px;overflow-x:hidden}
  .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;background:#00629E;color:#fff;text-decoration:none}
  .btn.wa{background:#25D366;color:#06351a}.btn.yellow{background:#FFBC11;color:#4a3500}
  .btn.ghost{background:#fff;color:#0077CC;border:1.5px solid #9fdcff}
  .btn.danger{background:#FFF1F4;color:#B4233F;border:1px solid #F3B8C6;padding:8px 12px}
  .btn.small{padding:8px 14px;font-size:13px}
  .editwrap{max-width:1420px;margin:0 auto;padding:18px;display:grid;grid-template-columns:minmax(360px,520px) minmax(0,1fr);gap:22px;align-items:start}
  .editwrap>*{min-width:0}
  .editwrap .sheet{margin:0;max-width:none}
  .editpanel{background:#fff;border-radius:14px;padding:18px;box-shadow:0 2px 10px rgba(0,0,0,.08);min-width:0}
  .editpanel label{display:block;font-size:13px;font-weight:700;margin-top:12px;min-width:0}
  .editpanel input,.editpanel select,.editpanel textarea{width:100%;min-width:0;margin-top:5px;padding:9px 11px;border:1.5px solid #d9edf7;border-radius:10px;font-family:inherit;font-size:14.5px}
  .editpanel .grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}
  .editpanel .grid2>*{min-width:0}
  .editpanel .hint{color:#5b7a8a;font-size:13px;margin:4px 0}
  .errors{background:#FDE8ED;border:1px solid #F3B8C6;color:#8C1D34;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-weight:600}
  .item-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr) minmax(0,1fr) 44px;gap:8px;align-items:end;margin-top:10px;border:1px solid #d9edf7;border-radius:12px;padding:12px}
  .item-row label:first-child{grid-column:1/-1}
  .preview-field-error{display:block;color:#B4233F;font-size:12px;font-weight:600;margin-top:4px;line-height:1.4}
  .editpanel [data-preview-invalid]{border-color:#B4233F;outline-color:#B4233F}
  .preview-error-summary{margin:10px 0 14px;padding:12px;border:1px solid #f2c9d2;background:#fff4f6;border-radius:10px;color:#92213b;font-size:13px;line-height:1.5}
  .preview-error-summary button{margin-top:6px;min-height:44px}
  .preview-caption{color:#496579;font-size:13px;margin-bottom:8px}
  html[data-theme="dark"] body.invoice-standalone .preview-caption{color:#C0D7E5}
  html[data-theme="dark"] body.invoice-standalone .preview-error-summary{
    background:#48263A;color:#FFE2EA;border-color:#B96B87
  }
  html[data-theme="dark"] body.invoice-standalone .preview-error-summary .btn.ghost{
    background:#68354C;color:#FFFFFF;border-color:#CA8299
  }
  html[data-theme="dark"] body.invoice-standalone .preview-field-error,
  html[data-theme="dark"] body.invoice-standalone .paid-warning{color:#FFB9C9}
  html[data-theme="dark"] body.invoice-standalone .editpanel [data-preview-invalid]{
    border-color:#F283A1;outline-color:#F283A1
  }
  .item-row>*{min-width:0}
  .item-row label{margin-top:0}
  .item-amount{font-weight:800;text-align:right;padding:10px 2px;font-variant-numeric:tabular-nums}
  .totals-box{margin-top:16px;background:#f2fbff;border:1.5px solid #d9edf7;border-radius:12px;padding:12px 16px;font-variant-numeric:tabular-nums}
  .totals-box .line{display:flex;justify-content:space-between;padding:3px 0}
  .totals-box .grand{font-weight:800;font-size:17px}
  .paid-warning{display:none;color:#B4233F;font-weight:700;margin-top:8px}
  .topactions{max-width:1420px;margin:18px auto 0;padding:0 18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  .mainnav-standalone{max-width:1420px;margin:14px auto 0;padding:7px;width:calc(100% - 36px);
    display:flex;gap:6px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;scrollbar-width:thin;
    background:rgba(255,255,255,.88);border:1px solid rgba(11,60,90,.14);border-radius:26px;
    box-shadow:0 10px 26px rgba(11,60,90,.10)}
  .mainnav-standalone a{display:inline-flex;align-items:center;flex:0 0 auto;min-height:44px;
    padding:10px 16px;border-radius:999px;color:#33566B;text-decoration:none;font-weight:600;font-size:13.5px;white-space:nowrap}
  .mainnav-standalone a:hover{background:#EAF7FF;color:#0077CC}
  .mainnav-standalone a.active{color:#fff;font-weight:700;background:linear-gradient(145deg,#0077CC,#00629E)}
  @media print{.mainnav-standalone{display:none}}
  .topactions h1{font-size:24px;margin:0 12px 0 0;color:#0B2B40}
  @media (max-width:980px){.editwrap{grid-template-columns:minmax(0,1fr)}}
  /* ~500px: semua field bertumpuk lega, tidak ada overflow horizontal.
     Item: deskripsi selebar penuh, qty+rate sebaris, amount+hapus sebaris. */
  @media (max-width:640px){
    .topactions,.editwrap{padding-left:12px;padding-right:12px}
    .topactions h1{flex:1 1 100%}
    .editpanel{padding:16px 14px}
    .editpanel .grid2{grid-template-columns:minmax(0,1fr)}
    .item-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px;
      border:1px solid #d9edf7;border-radius:12px;padding:12px}
    .item-row label:first-child{grid-column:1/-1}
    .item-amount{text-align:left;padding:10px 0}
    .item-row .btn.danger{justify-self:end;min-width:44px}
    .totals-box .line{gap:12px}
    .totals-box .line span:last-child{text-align:right;overflow-wrap:anywhere}
  }
  @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;min-height:auto}
    .topactions,.editpanel{display:none}.editwrap{display:block;padding:0;max-width:none}}
</style>
@include('partials.frontend-guard')
<style>
  .invoice-editor { --editor-line:#D5E2EB; --editor-muted:#496579; --editor-surface:#fff; --editor-soft:#F2F8FC; --editor-accent:#005A8C; }
  .invoice-editor .editor-intro {margin:14px 0 20px;line-height:1.6;color:var(--editor-muted);font-size:13px}
  .invoice-editor .editor-step-nav {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;padding:6px;background:var(--editor-soft);border:1px solid var(--editor-line);border-radius:12px;margin:16px 0}
  .invoice-editor .editor-step-nav a {display:flex;align-items:center;gap:8px;min-height:44px;padding:6px 8px;border-radius:8px;color:inherit;font-size:12px;font-weight:600;text-decoration:none}
  .invoice-editor .editor-step-nav a[aria-current="step"], .invoice-editor .editor-step-nav a:hover {background:var(--editor-surface);color:var(--editor-accent);box-shadow:0 1px 3px #0001}
  .invoice-editor .step-number {display:inline-grid;place-items:center;border:1px solid var(--editor-line);width:26px;height:26px;flex:none;border-radius:8px;font-size:12px;color:var(--editor-accent);background:var(--editor-soft)}
  .invoice-editor .editor-section {border-top:1px solid var(--editor-line);padding:24px 0 20px;scroll-margin-top:20px;min-width:0}
  .invoice-editor .section-heading {display:flex;align-items:center;gap:10px;margin:0;font-size:17px;font-weight:700;letter-spacing:-.025em}
  .invoice-editor .section-description {font-size:13px;line-height:1.5;margin:6px 0 14px;color:var(--editor-muted)}
  .invoice-editor .editor-section :where(input,select,textarea) {min-height:44px;scroll-margin-block:20px 110px}
  .invoice-editor :where(input,select,textarea,button,a):focus-visible {outline:3px solid #00aaff;outline-offset:3px}
  .invoice-editor .editor-savebar {position:sticky;bottom:0;z-index:4;background:var(--editor-surface);border:1px solid var(--editor-line);border-radius:12px;box-shadow:0 -4px 18px #0b2b4012;padding:10px;display:grid;gap:8px;margin-top:12px;align-items:center}
  .invoice-editor .save-summary {display:flex;justify-content:space-between;gap:8px;color:var(--editor-muted);font-size:12px;align-items:baseline;flex-wrap:wrap}
  .invoice-editor .save-summary strong {font-size:15px;color:inherit;overflow-wrap:anywhere}
  .invoice-editor .save-summary .save-amount {color:var(--editor-accent)}
  .invoice-editor .editor-savebar .btn {width:100%;min-height:44px;margin:0;text-align:center}
  .invoice-editor .editor-savebar .btn:disabled {cursor:not-allowed;opacity:.6}
  .invoice-editor .editor-preview-links {display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:14px 0}
  .invoice-editor .editor-preview-links a,.invoice-editor .editor-preview-links button {min-height:44px;display:inline-flex;align-items:center}
  .invoice-editor .preview-caption {padding:12px 14px;background:var(--editor-surface);border:1px solid var(--editor-line);border-radius:12px;line-height:1.5;color:var(--editor-muted)}
  .invoice-editor .preview-caption strong {display:block;color:var(--editor-accent);font-size:14px}
  html[data-theme="dark"] body.invoice-editor {--editor-line:#456274;--editor-muted:#c8deeb;--editor-surface:#172c3c;--editor-soft:#203a4e;--editor-accent:#BDE9FF}
  html[data-theme="dark"] .invoice-editor .editpanel :where(input,select,textarea){color-scheme:dark}
  html[data-theme="dark"] .invoice-editor .editor-savebar {box-shadow:0 -4px 18px #0005}
  .invoice-editor .editor-savebar [hidden] {display:none!important}
  @media(max-width:640px){
    .invoice-editor .topactions {gap:8px}
    .invoice-editor .topactions h1 {font-size:22px}
    .invoice-editor .editwrap {padding:12px 0;gap:16px}
    .invoice-editor .editor-section {padding:22px 0 18px}
    .invoice-editor .editor-savebar {bottom:0;padding:10px 10px max(10px,env(safe-area-inset-bottom));margin-bottom:8px}
    .invoice-editor .editor-step-nav {position:sticky;top:0;z-index:5;grid-template-columns:repeat(2,minmax(0,1fr));box-shadow:0 4px 12px #0001}
    .invoice-editor .editor-section {scroll-margin-top:120px}
    .invoice-editor .editor-section :where(input,select,textarea){scroll-margin-block-start:120px}
  }
  @media(max-height:450px){ .invoice-editor .editor-savebar,.invoice-editor .editor-step-nav {position:static} }
  @media print{.invoice-editor .editor-step-nav,.invoice-editor .editor-savebar,.invoice-editor .preview-caption{display:none!important}}
</style>
<style>#print-blocked-msg{display:none}@media print{body.print-blocked .sheet,body.print-blocked .hint{display:none!important}body.print-blocked #print-blocked-msg{display:block!important;font-family:Arial,sans-serif;padding:24px}}</style>
</head>
<body class="invoice-standalone invoice-editor print-blocked">
@include('invoices._shell-bar', ['shellMax' => '1420px'])
<nav class="mainnav-standalone no-print" aria-label="Navigasi utama">
  <a href="{{ route('trips.index') }}">Daftar Trip</a>
  <a href="{{ route('reminders.index') }}">Reminder H-5</a>
  <a href="{{ route('notifications.index') }}">Notifikasi</a>
  <a href="{{ route('invoices.dashboard') }}">Invoice Peserta</a>
  <a class="active" aria-current="page" href="{{ route('invoices.advance.index') }}">Invoice Lanjutan</a>
  <a href="{{ route('invoices.advance.estimates.index') }}">Penawaran</a>
  <a href="{{ route('invoices.advance.purchase-orders.index') }}">Pesanan Vendor</a>
  <a href="{{ route('invoices.advance.inventory.index') }}">Stok Barang</a>
  <a href="{{ route('invoices.advance.receipts.index') }}">Kwitansi</a>
  <a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>
  <a href="{{ route('trash.index') }}">Sampah</a>
</nav>
<div class="topactions no-print">
  <h1>{{ $isEdit ? 'Edit Invoice Lanjutan' : 'Buat Invoice' }}</h1>
  <a class="btn ghost" href="{{ route('invoices.advance.index') }}">← Invoice Lanjutan</a>
  <a class="btn ghost" href="{{ route('invoices.dashboard') }}">Invoice Peserta</a>
</div>
<div id="print-blocked-msg">Periksa kolom yang ditandai sebelum mencetak invoice.</div>
<div class="editwrap">
  <aside class="editpanel">
    @if ($errors->any())
      <div class="errors" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    <div class="editor-intro">
      {{ $isEdit ? 'Ubah data invoice, lalu tinjau dan simpan perubahan.' : 'Buat invoice untuk sewa bus, open trip, event, atau jasa lainnya.' }}
      Kolom bertanda * wajib diisi. Nomor invoice dibuat otomatis.
    </div>
    <nav class="editor-step-nav" aria-label="Bagian pengisian invoice">
      <a href="#invoice-client" aria-current="step"><span class="step-number" aria-hidden="true">1</span>Data klien</a>
      <a href="#invoice-items"><span class="step-number" aria-hidden="true">2</span>Item</a>
      <a href="#invoice-payment"><span class="step-number" aria-hidden="true">3</span>Pembayaran</a>
      <a href="#invoice-review"><span class="step-number" aria-hidden="true">4</span>Tinjau</a>
    </nav>
    <noscript><p class="hint">Pratinjau dan ringkasan otomatis memerlukan JavaScript. Anda tetap dapat mengisi dan menyimpan formulir; jumlah akhir dihitung server.</p></noscript>
    <form method="POST" action="{{ $isEdit ? route('invoices.advance.update', $invoice) : route('invoices.advance.store') }}" id="manual-invoice-form" data-confirm-summary="{{ $isEdit ? 'Simpan perubahan Invoice Lanjutan ini?' : 'Simpan Invoice Lanjutan baru ini?' }}" data-confirm-total-selector="[data-sum='total']">
      @csrf <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
      <div id="preview-errors" class="preview-error-summary" role="status" aria-live="polite" hidden>
        <strong>Lengkapi isian terlebih dahulu</strong>
        <div id="preview-error-text"></div>
        <button class="btn ghost small" type="button" id="preview-first-error">Buka kolom yang perlu diperbaiki</button>
      </div>
      @if ($isEdit) @method('PUT')
      <input type="hidden" name="expected_paid" value="{{ $invoice->paid_amount }}">
      @endif

      <section id="invoice-client" class="editor-section" aria-labelledby="heading-client">
        <h2 id="heading-client" class="section-heading"><span class="step-number" aria-hidden="true">1</span> Data klien</h2>
        <p class="section-description">Siapa penerima invoice dan kapan tagihan jatuh tempo?</p>
      <label>Nama klien / perusahaan *
        <input name="client_name" value="{{ old('client_name', $invoice?->client_name) }}" required maxlength="150" placeholder="cth. PT Maju Bersama / Bu Ani">
      </label>
      <div class="grid2">
        <div><label>WhatsApp klien (opsional)
          <input name="client_whatsapp" type="tel" inputmode="tel" autocomplete="tel" pattern="(\+62|0062|62|0)[0-9\s\(\)\-]{7,18}" title="Format 08xxxxxxxxxx (9-15 digit), boleh +62, spasi, atau strip" value="{{ old('client_whatsapp', $invoice?->client_whatsapp) }}" maxlength="20" placeholder="08xxxxxxxxxx">
        </label></div>
        <div><label>Kategori / jenis layanan
          <input name="category" value="{{ old('category', $invoice?->category) }}" maxlength="100" list="category-suggestions" placeholder="cth. Sewa Bus">
          <datalist id="category-suggestions">
            @foreach (\App\Models\ManualInvoice::CATEGORIES as $cat)<option value="{{ $cat }}"></option>@endforeach
          </datalist>
        </label></div>
      </div>
      <div class="grid2">
        <div><label>Tanggal invoice
          <input type="date" name="invoice_date" value="{{ old('invoice_date', $invoice?->invoice_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}">
        </label></div>
        <div><label>Jatuh tempo (opsional)
          <input type="date" name="due_date" value="{{ old('due_date', $invoice?->due_date?->format('Y-m-d')) }}">
        </label></div>
      </div>

      </section>
      <section id="invoice-items" class="editor-section" aria-labelledby="heading-items">
        <h2 id="heading-items" class="section-heading"><span class="step-number" aria-hidden="true">2</span> Item invoice *</h2>
      <div class="hint">Keterangan bebas, jumlah × harga = total. Tambah baris sebanyak yang dibutuhkan.</div>
      <div id="items">
        @foreach ($itemsInput as $i => $item)
        <div class="item-row">
          <label>Deskripsi<input name="items[{{ $i }}][description]" data-field="description" value="{{ $item['description'] ?? '' }}" required maxlength="500" placeholder="cth. Sewa bus pariwisata 2 hari"></label>
          <label>Jumlah<input name="items[{{ $i }}][qty]" data-field="qty" type="number" step="0.01" min="0.01" max="1000000" value="{{ $item['qty'] ?? 1 }}" required></label>
          <label>Harga (Rp)<input name="items[{{ $i }}][rate]" data-field="rate" type="number" step="1" min="0" max="999999999999" value="{{ $item['rate'] ?? '' }}" required placeholder="0"></label>
          <div class="item-amount" data-amount>Rp0</div>
          <button class="btn danger" type="button" data-remove title="Hapus baris" aria-label="Hapus baris item" style="min-width:44px;min-height:44px">×</button>
        </div>
        @endforeach
      </div>
      <button class="btn ghost small" type="button" id="add-item" style="margin-top:12px">＋ Tambah Item</button>

      </section>
      <section id="invoice-payment" class="editor-section" aria-labelledby="heading-payment">
        <h2 id="heading-payment" class="section-heading"><span class="step-number" aria-hidden="true">3</span> Pembayaran</h2>
        <p class="section-description">Atur diskon, pajak, dan pembayaran yang sudah diterima. Isi Rp0 jika belum dibayar.</p>
      <div class="hint" style="margin-top:14px">Diskon dihitung dari subtotal, pajak dari (subtotal − diskon). Isi persen <em>atau</em> nominal — bila persen diisi, nominalnya dihitung otomatis.</div>
      <div class="grid2">
        <div><label>Diskon (%)<input type="number" name="discount_percent" step="0.01" min="0" max="100" value="{{ old('discount_percent', $invoice?->discountPercent()) }}" placeholder="cth. 10"></label></div>
        <div><label>Diskon (Rp)<input type="number" name="discount_amount" step="1" min="0" max="999999999999" value="{{ old('discount_amount', $invoice?->discount_amount ?? 0) }}"></label></div>
        <div><label>Pajak (%)<input type="number" name="tax_percent" step="0.01" min="0" max="100" value="{{ old('tax_percent', $invoice?->taxPercent()) }}" placeholder="cth. 11"></label></div>
        <div><label>Pajak (Rp)<input type="number" name="tax_amount" step="1" min="0" max="999999999999" value="{{ old('tax_amount', $invoice?->tax_amount ?? 0) }}"></label></div>
      </div>

      <div class="grid2">
        <div><label>Sudah dibayar total (Rp)
          <input type="number" name="paid" min="{{ $receiptsTotal ?? 0 }}" max="999999999999" step="1" value="{{ old('paid', $invoice?->paid_amount ?? 0) }}">
        </label>
        @if (($receiptsTotal ?? 0) > 0)<div class="hint">Termasuk kwitansi aktif {{ \App\Support\Rupiah::format($receiptsTotal) }}; tidak bisa kurang dari itu. Hapus kwitansi dulu bila pembayaran batal.</div>@endif
        </div>
        <div><label>Tanggal bayar (opsional)
          <input type="date" max="{{ now()->toDateString() }}" name="paid_date" value="{{ old('paid_date', $invoice?->paid_date?->format('Y-m-d')) }}">
        </label></div>
      </div>

      </section>
      <section id="invoice-review" class="editor-section" aria-labelledby="heading-review">
        <h2 id="heading-review" class="section-heading"><span class="step-number" aria-hidden="true">4</span> Tinjau sebelum simpan</h2>
        <p class="section-description">Cocokkan nilai tagihan dan penanda tangan. Invoice resmi tersedia setelah disimpan.</p>
      <div class="totals-box">
        <div class="line"><span>Subtotal</span><span data-sum="subtotal">Rp0</span></div>
        <div class="line" data-sum-line="discount" style="display:none"><span data-sum="discount_label">Diskon</span><span data-sum="discount">-Rp0</span></div>
        <div class="line" data-sum-line="tax" style="display:none"><span data-sum="tax_label">Pajak</span><span data-sum="tax">Rp0</span></div>
        <div class="line grand"><span>Total</span><span data-sum="total">Rp0</span></div>
        <div class="line"><span>Sudah dibayar</span><span data-sum="paid">Rp0</span></div>
        <div class="line grand"><span>Sisa tagihan</span><span data-sum="balance">Rp0</span></div>
        <div class="paid-warning" id="discount-warning">Diskon melebihi subtotal — kurangi dulu sebelum disimpan.</div>
        <div class="paid-warning" id="paid-warning">Jumlah dibayar melebihi total invoice — kurangi dulu sebelum disimpan.</div>
        <div class="paid-warning" id="total-warning">Total invoice Rp0 tidak bisa disimpan — isi harga item atau kurangi diskon.</div>
        <div class="paid-warning" id="preview-warning">Isian belum valid (keterangan/jumlah/harga/persen) — perbaiki dulu, tombol simpan &amp; cetak nonaktif.</div>
      </div>

      <label>Catatan (opsional, tampil di invoice)
        <textarea name="notes" rows="3" maxlength="2000" placeholder="cth. Harga sudah termasuk BBM, tol, dan parkir.">{{ old('notes', $invoice?->notes) }}</textarea>
      </label>
      <div class="grid2">
        <div><label>Dibuat oleh (admin)
          <input name="issued_by" value="{{ old('issued_by', $invoice?->issued_by ?? auth()->user()?->name) }}" maxlength="100">
        </label></div>
        <div><label>Profil penanda tangan
          <select name="signer_id">
            @foreach ($signers as $signer)
              <option value="{{ $signer->id }}" data-name="{{ $signer->name }}"
                      data-signature="{{ $signer->signatureUrl() ?? '' }}"
                      @selected((string) $signerId === (string) $signer->id)>
                {{ $signer->name }}{{ $signer->is_default ? ' (default)' : '' }}
              </option>
            @endforeach
          </select>
        </label></div>
      </div>
      <label>Atau nama penanda tangan manual
        <input name="signer_name" value="{{ $manualSigner }}" maxlength="100" placeholder="Kosongkan bila pakai profil">
      </label>
      <div class="hint">Upload profil penanda tangan baru di <a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>.</div>

      <div class="editor-preview-links">
        <a class="btn ghost" href="#invoice-preview">Lihat pratinjau</a>
        <button class="btn ghost" type="button" id="print-btn" onclick="window.print()" data-confirm-link="Pratinjau ini belum disimpan (ada watermark). Simpan invoice dulu sebelum dikirim ke klien. Tetap cetak / simpan PDF?">Cetak draft</button>
      </div>
      </section>
      <div class="editor-savebar">
        <div class="save-summary" id="save-summary" hidden>
          <span>Total <strong class="save-amount" id="sticky-total">—</strong></span>
          <span>Sisa <strong id="sticky-balance">—</strong></span>
        </div>
        <button class="btn ghost small" type="button" id="sticky-error" hidden>Buka kolom yang perlu diperbaiki</button>
        <button class="btn" type="submit" id="submit-btn">{{ $isEdit ? 'Simpan Perubahan Invoice' : 'Simpan Invoice' }}</button>
      </div>
    </form>
  </aside>
  <div id="invoice-preview" tabindex="-1">
    <div class="hint preview-caption"><strong>Pratinjau Invoice (langsung) · Belum disimpan</strong> Tampilan ini mengikuti isian jika JavaScript aktif. Simpan terlebih dahulu untuk memperoleh dokumen resmi tanpa watermark.</div>
    @php $inv = array_merge($inv, ['draft' => true, 'draft_label' => $isEdit ? 'PRATINJAU — PERUBAHAN BELUM DISIMPAN' : 'DRAFT — BELUM DISIMPAN']); @endphp
    @include('invoices._sheet', ['inv' => $inv])
  </div>
</div>
<script>
(function () {
  var form = document.getElementById('manual-invoice-form');
  var sheet = document.querySelector('[data-invoice-sheet]');
  if (!form || !sheet) return;
  var itemsBox = document.getElementById('items');
  var bulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];

  function pv(name) { return sheet.querySelector('[data-pv="' + name + '"]'); }
  function line(name) { return sheet.querySelector('[data-pv-line="' + name + '"]'); }
  function setText(name, value) {
    var el = pv(name);
    if (el) {
      el.textContent = (el.dataset.pvPrefix || '') + value;
      if (el.dataset.pvPrefix) el.style.display = value.trim() ? '' : 'none';
    }
    var ln = line(name); if (ln) ln.style.display = value.trim() ? '' : 'none';
  }
  // Matematika preview PERSIS server (ManualInvoiceItem::amountFor +
  // ManualInvoices::percentOf): integer per-seratus, round-half-up,
  // tanpa float — BigInt supaya tidak selisih Rp1.
  // amount = floor((qtyHundredths*rate + 50)/100)
  // persen = floor((base*percentHundredths + 5000)/10000)
  function hundredths(value) {
    var text = String(value == null ? '' : value).trim().replace(',', '.');
    var m = /^(\d+)(?:\.(\d{1,2}))?$/.exec(text);
    if (!m) return null;
    return BigInt(m[1]) * 100n + BigInt((m[2] || '').padEnd(2, '0') || '0');
  }
  function intMoney(value) {
    // Format Indonesia: titik ribuan, koma desimal ",00" dibuang.
    // Teks input tidak ditulis ulang saat mengetik (guard), jadi
    // preview harus membaca "345.000,00" sebagai 345000.
    var text = String(value == null ? '' : value).trim()
      .replace(/^rp\.?\s*/i, '');
    if (text === '') return 0n;
    var m = /^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(0{1,2}))?$/.exec(text);
    return m ? BigInt(m[1].replace(/\./g, '')) : null;
  }
  function percentOf(base, percentRaw) {
    var ph = hundredths(percentRaw);
    if (ph === null || ph > 10000n || base < 0n) return null;
    return (base * ph + 5000n) / 10000n;
  }
  function fmt(v) {
    var neg = v < 0n; var abs = neg ? -v : v;
    return (neg ? '-' : '') + abs.toLocaleString('id-ID') + ',00';
  }
  function rp(v) {
    var neg = v < 0n; var abs = neg ? -v : v;
    return (neg ? '-Rp' : 'Rp') + abs.toLocaleString('id-ID');
  }
  function tanggalSingkat(value) {
    if (!value) return '';
    var p = value.split('-');
    if (p.length !== 3) return value;
    return p[2] + '-' + bulan[parseInt(p[1], 10) - 1] + '-' + p[0];
  }

  // Terbilang sama persis Rupiah::terbilang server (BigInt).
  function spell(n) {
    var units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
    if (n < 12n) return units[Number(n)];
    if (n < 20n) return spell(n - 10n) + ' belas';
    if (n < 100n) return (spell(n / 10n) + ' puluh ' + spell(n % 10n)).trim();
    if (n < 200n) return ('seratus ' + spell(n - 100n)).trim();
    if (n < 1000n) return (spell(n / 100n) + ' ratus ' + spell(n % 100n)).trim();
    if (n < 2000n) return ('seribu ' + spell(n - 1000n)).trim();
    var scales = [[1000000000000n, 'triliun'], [1000000000n, 'miliar'], [1000000n, 'juta'], [1000n, 'ribu']];
    for (var i = 0; i < scales.length; i++) {
      if (n >= scales[i][0]) return (spell(n / scales[i][0]) + ' ' + scales[i][1] + ' ' + spell(n % scales[i][0])).trim();
    }
    return '';
  }
  function terbilang(v) {
    if (v === 0n) return 'Nol Rupiah';
    var words = spell(v < 0n ? -v : v);
    return (v < 0n ? 'Minus ' : '') + words.charAt(0).toUpperCase() + words.slice(1) + ' Rupiah';
  }
  function field(name) { return form.querySelector('[name="' + name + '"]'); }
  var previewValid = false;

  function reindex() {
    itemsBox.querySelectorAll('.item-row').forEach(function (row, i) {
      row.querySelectorAll('input[data-field]').forEach(function (input) {
        input.name = 'items[' + i + '][' + input.dataset.field + ']';
      });
    });
  }

  function setSignature(url) {
    var img = sheet.querySelector('[data-pv-img="signature"]');
    var empty = sheet.querySelector('[data-pv-empty="signature"]');
    if (img) { delete img.dataset.sigRetried; if (url) img.src = url; img.style.display = url ? '' : 'none'; }
    if (empty) { empty.style.display = url ? 'none' : ''; empty.style.height = '84px'; }
  }

  var MAX_MONEY = 999999999999n;
  function fmtQty(raw) {
    var h = hundredths(raw);
    if (h === null) return String(raw).trim().replace('.', ',');
    var whole = h / 100n, frac = h % 100n;
    if (frac === 0n) return whole.toString();
    return whole.toString() + ',' + frac.toString().padStart(2, '0').replace(/0$/, '');
  }
  function fmtPercent(raw) { return fmtQty(raw); }
  var previewErrors = [];
  var previewErrorId = 0;
  function clearPreviewErrors() {
    form.querySelectorAll('[data-preview-invalid]').forEach(function (input) {
      var id = input.dataset.previewInvalid;
      var described = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (v) { return v && v !== id; });
      if (described.length) input.setAttribute('aria-describedby', described.join(' '));
      else input.removeAttribute('aria-describedby');
      if (input.dataset.previewOldAria === 'true') input.setAttribute('aria-invalid', 'true');
      else input.removeAttribute('aria-invalid');
      delete input.dataset.previewInvalid;
      delete input.dataset.previewOldAria;
    });
    form.querySelectorAll('.preview-field-error').forEach(function (el) { el.remove(); });
    previewErrors = [];
  }
  function markPreviewError(input, message) {
    if (!input || input.dataset.previewInvalid) return;
    var id = 'pv-error-' + (++previewErrorId);
    var el = document.createElement('span');
    el.id = id; el.className = 'preview-field-error'; el.textContent = message;
    input.insertAdjacentElement('afterend', el);
    input.dataset.previewInvalid = id;
    input.dataset.previewOldAria = input.getAttribute('aria-invalid') || '';
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), id].filter(Boolean).join(' '));
    previewErrors.push({input: input, message: message});
  }
  function focusPreviewError() {
    if (!previewErrors.length) return;
    var input = previewErrors[0].input;
    input.focus({preventScroll: true});
    input.scrollIntoView({block: 'center'});
  }
  document.getElementById('preview-first-error').addEventListener('click', focusPreviewError);
  document.getElementById('sticky-error').addEventListener('click', focusPreviewError);
  var stepLinks = document.querySelectorAll('.editor-step-nav a');
  function activeStep(id) {
    stepLinks.forEach(function (link) {
      if (link.getAttribute('href') === '#' + id) link.setAttribute('aria-current', 'step');
      else link.removeAttribute('aria-current');
    });
  }
  stepLinks.forEach(function (link) {
    link.addEventListener('click', function () { activeStep(link.hash.substring(1)); });
  });
  if ('IntersectionObserver' in window) {
    var sections = Array.from(form.querySelectorAll('.editor-section'));
    var sectionObserver = new IntersectionObserver(function () {
      var nav = document.querySelector('.editor-step-nav');
      var top = nav ? Math.max(nav.getBoundingClientRect().bottom, 0) : 0;
      var active = sections[0];
      sections.forEach(function (section) {
        if (section.getBoundingClientRect().top <= top + 28) active = section;
      });
      if (active) activeStep(active.id);
    }, {rootMargin: '-18% 0px -70% 0px', threshold: 0});
    sections.forEach(function (section) {sectionObserver.observe(section);});
  }
  form.addEventListener('focusin', function (e) {
    var section = e.target.closest('.editor-section');
    if (section) activeStep(section.id);
  });
  function recalc() {
    reindex();
    clearPreviewErrors();
    var invalid = false;
    function fail(input, message) { invalid = true; markPreviewError(input, message); }
    if (!field('client_name').value.trim()) fail(field('client_name'), 'Isi nama klien atau perusahaan.');
    var wa = field('client_whatsapp').value.trim();
    if (wa && !/^(\+62|0062|62|0)[0-9\s()\-]{7,18}$/.test(wa)) fail(field('client_whatsapp'), 'Nomor WhatsApp belum sesuai format 08… atau +62….');
    if (itemsBox.querySelectorAll('.item-row').length > 100) fail(itemsBox.querySelector('[data-field="description"]'), 'Maksimal 100 item per invoice.');
    var invDate = field('invoice_date').value, dueDate = field('due_date').value;
    if (invDate && dueDate && dueDate < invDate) fail(field('due_date'), 'Jatuh tempo tidak boleh sebelum tanggal invoice.');
    var paidDateEl = field('paid_date');
    // Bandingkan ke atribut max dari server (tanggal WIB), bukan
    // toISOString() yang UTC — pagi WIB tanggal lokal sudah maju
    // duluan dan tanggal hari ini jadi salah dianggap masa depan.
    if (paidDateEl.value && paidDateEl.max && paidDateEl.value > paidDateEl.max) fail(paidDateEl, 'Tanggal bayar tidak boleh di masa depan.');
    var subtotal = 0n;
    var tbody = sheet.querySelector('[data-pv-items]');
    if (tbody) tbody.innerHTML = '';
    itemsBox.querySelectorAll('.item-row').forEach(function (row) {
      var desc = row.querySelector('[data-field="description"]').value;
      var qtyRaw = row.querySelector('[data-field="qty"]').value;
      var qtyH = hundredths(qtyRaw);
      var rate = intMoney(row.querySelector('[data-field="rate"]').value);
      if (!desc.trim() || desc.length > 500) fail(row.querySelector('[data-field="description"]'), 'Isi keterangan item (maksimal 500 karakter).');
      if (qtyH === null || qtyH <= 0n || qtyH > 100000000n) fail(row.querySelector('[data-field="qty"]'), 'Jumlah harus lebih dari nol, maksimal 2 angka desimal.');
      if (rate === null || rate > MAX_MONEY) fail(row.querySelector('[data-field="rate"]'), 'Isi harga rupiah bulat yang valid.');
      var amount = (qtyH !== null && rate !== null) ? (qtyH * rate + 50n) / 100n : 0n;
      if (amount > MAX_MONEY) fail(row.querySelector('[data-field="rate"]'), 'Total item terlalu besar.');
      subtotal += amount;
      if (subtotal > MAX_MONEY) fail(row.querySelector('[data-field="rate"]'), 'Subtotal terlalu besar.');
      row.querySelector('[data-amount]').textContent = rp(amount);
      if (tbody) {
        var tr = document.createElement('tr');
        [desc, fmtQty(qtyRaw), fmt(rate || 0n), fmt(amount)].forEach(function (text, i) {
          var td = document.createElement('td');
          if (i > 0) td.className = 'num';
          td.textContent = text;
          tr.appendChild(td);
        });
        tbody.appendChild(tr);
      }
    });
    // discount dari subtotal, tax dari (subtotal - discount).
    var discountPercentRaw = field('discount_percent').value.trim();
    var taxPercentRaw = field('tax_percent').value.trim();
    var discount = discountPercentRaw !== ''
      ? percentOf(subtotal, discountPercentRaw)
      : intMoney(field('discount_amount').value);
    if (discount === null || discount > MAX_MONEY) { fail(field(discountPercentRaw !== '' ? 'discount_percent' : 'discount_amount'), 'Isi diskon yang valid (persen 0–100).'); discount = discount || 0n; }
    if (discountPercentRaw !== '') field('discount_amount').value = discount.toString();
    field('discount_amount').readOnly = discountPercentRaw !== '';
    field('discount_amount').classList.toggle('auto-amount', discountPercentRaw !== '');
    field('discount_amount').title = discountPercentRaw !== '' ? 'Dihitung otomatis dari persen diskon' : '';
    var taxBase = subtotal - discount;
    var tax = taxPercentRaw !== ''
      ? percentOf(taxBase, taxPercentRaw)
      : intMoney(field('tax_amount').value);
    if (tax === null || tax > MAX_MONEY) { fail(field(taxPercentRaw !== '' ? 'tax_percent' : 'tax_amount'), 'Isi pajak yang valid (persen 0–100).'); tax = tax || 0n; }
    if (taxPercentRaw !== '') field('tax_amount').value = tax.toString();
    field('tax_amount').readOnly = taxPercentRaw !== '';
    field('tax_amount').classList.toggle('auto-amount', taxPercentRaw !== '');
    field('tax_amount').title = taxPercentRaw !== '' ? 'Dihitung otomatis dari persen pajak' : '';
    var total = taxBase + tax;
    var paid = intMoney(field('paid').value);
    if (paid === null || paid > MAX_MONEY) { fail(field('paid'), 'Isi nominal dibayar dalam rupiah bulat.'); paid = paid || 0n; }
    if (total > MAX_MONEY) fail(field('tax_amount'), 'Total invoice melebihi batas nominal.');
    var balance = total > paid ? total - paid : 0n;
    if (discount > subtotal) fail(field(discountPercentRaw !== '' ? 'discount_percent' : 'discount_amount'), 'Diskon tidak boleh melebihi subtotal.');
    if (total <= 0n) fail(itemsBox.querySelector('[data-field="rate"]'), 'Total invoice harus lebih dari Rp0.');
    if (paid > total) fail(field('paid'), 'Jumlah dibayar tidak boleh melebihi total invoice.');
    previewValid = !invalid;
    document.getElementById('preview-errors').hidden = !invalid;
    document.getElementById('preview-error-text').textContent = previewErrors.length
      ? previewErrors.length + ' kolom perlu diperiksa. ' + previewErrors[0].message
      : 'Periksa input yang ditandai.';

    setText('bill_to', field('client_name').value);
    setText('category', field('category').value);
    setText('invoice_date', tanggalSingkat(field('invoice_date').value));
    setText('due_date', tanggalSingkat(field('due_date').value));
    setText('subtotal', fmt(subtotal));
    setText('discount', fmt(discount));
    setText('discount_label', 'Diskon' + (discountPercentRaw !== '' ? ' (' + fmtPercent(discountPercentRaw) + '%)' : ''));
    if (line('discount')) line('discount').style.display = discount > 0n ? '' : 'none';
    setText('tax', fmt(tax));
    setText('tax_label', 'Pajak' + (taxPercentRaw !== '' ? ' (' + fmtPercent(taxPercentRaw) + '%)' : ''));
    if (line('tax')) line('tax').style.display = tax > 0n ? '' : 'none';
    // Terms "belum termasuk pajak" menyesuaikan pajak yang masuk.
    var taxTerm = sheet.querySelector('[data-pv-tax-term]');
    if (taxTerm) {
      var originalLine = taxTerm.dataset.originalLine || taxTerm.textContent;
      var isPriceLine = /^\s*(harga|biaya|total|tarif)\b[^.]*belum termasuk pajak\.?\s*$/i.test(originalLine);
      taxTerm.textContent = (tax > 0n && isPriceLine)
        ? originalLine.replace(/belum termasuk pajak/i, 'sudah termasuk pajak (lihat baris Pajak di atas)')
        : originalLine;
    }
    setText('total', fmt(total));
    setText('terbilang', '# ' + terbilang(total) + ' #');
    var pill = sheet.querySelector('[data-pv-status]');
    if (pill) {
      var due = field('due_date').value;
      var today = new Date(); today.setHours(0, 0, 0, 0);
      var key = (total > 0n && balance <= 0n) ? 'lunas'
        : (due && balance > 0n && new Date(due + 'T00:00:00') < today) ? 'overdue' : 'belum';
      pill.className = 'status-pill ' + key;
      pill.textContent = key === 'lunas' ? 'LUNAS' : key === 'overdue' ? 'JATUH TEMPO' : 'BELUM LUNAS';
    }
    setText('paid', fmt(paid));
    setText('balance', fmt(balance));
    var paidDate = field('paid_date').value;
    setText('paid_label', 'Sudah dibayar' + (paid > 0n && paidDate ? ' (' + tanggalSingkat(paidDate) + ')' : ''));
    var notes = pv('notes');
    if (notes) notes.style.whiteSpace = 'pre-line';
    setText('notes', form.querySelector('[name="notes"]').value);
    setText('issued_by', field('issued_by').value);

    var signerSelect = field('signer_id');
    var manual = field('signer_name');
    if (manual && manual.value.trim()) {
      setText('signer_name', manual.value);
      setSignature('');
    } else if (signerSelect && signerSelect.options[signerSelect.selectedIndex]) {
      var opt = signerSelect.options[signerSelect.selectedIndex];
      setText('signer_name', opt.dataset.name || '');
      setSignature(opt.dataset.signature || '');
    }

    form.querySelector('[data-sum="subtotal"]').textContent = rp(subtotal);
    form.querySelector('[data-sum-line="discount"]').style.display = discount > 0n ? '' : 'none';
    form.querySelector('[data-sum="discount_label"]').textContent =
      'Diskon' + (discountPercentRaw !== '' ? ' (' + fmtPercent(discountPercentRaw) + '%)' : '');
    form.querySelector('[data-sum="discount"]').textContent = '-' + rp(discount);
    form.querySelector('[data-sum-line="tax"]').style.display = tax > 0n ? '' : 'none';
    form.querySelector('[data-sum="tax_label"]').textContent =
      'Pajak' + (taxPercentRaw !== '' ? ' (' + fmtPercent(taxPercentRaw) + '%)' : '');
    form.querySelector('[data-sum="tax"]').textContent = rp(tax);
    form.querySelector('[data-sum="total"]').textContent = rp(total);
    document.getElementById('discount-warning').style.display = discount > subtotal ? 'block' : 'none';
    form.querySelector('[data-sum="paid"]').textContent = rp(paid);
    form.querySelector('[data-sum="balance"]').textContent = rp(balance);
    document.getElementById('save-summary').hidden = false;
    document.getElementById('sticky-total').textContent = rp(total);
    document.getElementById('sticky-balance').textContent = rp(balance);
    document.getElementById('sticky-error').hidden = !invalid;
    document.getElementById('paid-warning').style.display = paid > total ? 'block' : 'none';
    document.getElementById('total-warning').style.display = total <= 0n ? 'block' : 'none';
    document.getElementById('preview-warning').style.display =
      (invalid && discount <= subtotal && total > 0n && paid <= total) ? 'block' : 'none';
    // Preview invalid: tidak bisa disimpan maupun dicetak/dikirim.
    ['submit-btn', 'print-btn'].forEach(function (id) {
      var btn = document.getElementById(id);
      if (!btn) return;
      btn.disabled = invalid;
      if (invalid) btn.setAttribute('data-stay-disabled', '1');
      else btn.removeAttribute('data-stay-disabled');
      btn.title = invalid ? 'Perbaiki isian yang belum valid dulu' : '';
    });
    document.body.classList.toggle('print-blocked', invalid);
  }

  form.addEventListener('input', recalc);
  form.addEventListener('change', recalc);

  document.getElementById('add-item').addEventListener('click', function () {
    if (itemsBox.querySelectorAll('.item-row').length >= 100) {
      alert('Maksimal 100 item per invoice.'); return;
    }
    var row = itemsBox.querySelector('.item-row').cloneNode(true);
    row.querySelectorAll('[id]').forEach(function (el) { el.removeAttribute('id'); });
    row.querySelectorAll('label[for]').forEach(function (el) { el.removeAttribute('for'); });
    row.querySelectorAll('.field-error').forEach(function (el) { el.remove(); });
    row.querySelectorAll('input').forEach(function (el) {
      el.removeAttribute('aria-invalid');
      el.removeAttribute('aria-describedby');
      el.setCustomValidity('');
    });
    row.querySelector('[data-field="description"]').value = '';
    row.querySelector('[data-field="qty"]').value = 1;
    row.querySelector('[data-field="rate"]').value = '';
    itemsBox.appendChild(row);
    recalc();
    row.querySelector('[data-field="description"]').focus();
  });

  itemsBox.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-remove]');
    if (!btn) return;
    var rows = itemsBox.querySelectorAll('.item-row');
    if (rows.length <= 1) {
      var row = rows[0];
      row.querySelector('[data-field="description"]').value = '';
      row.querySelector('[data-field="qty"]').value = 1;
      row.querySelector('[data-field="rate"]').value = '';
    } else {
      btn.closest('.item-row').remove();
    }
    recalc();
  });

  form.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.isComposing && e.target.tagName === 'INPUT' && e.target.type !== 'submit') {
      e.preventDefault();
    }
  });
  form.addEventListener('submit', function (e) {
    recalc();
    if (!previewValid) {
      e.preventDefault();
      alert('Pratinjau invoice belum valid — perbaiki diskon/total/pembayaran/item dulu sebelum disimpan.');
    }
  });
  window.addEventListener('beforeprint', function () { recalc(); });
  recalc();
})();
</script>
@include('tour-leader._sharelock-global')
</body>
</html>
