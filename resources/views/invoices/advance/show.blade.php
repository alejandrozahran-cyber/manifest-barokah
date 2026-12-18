@php $inv = $invoice->sheetData($setting); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice {{ $invoice->invoice_no }} — {{ $invoice->client_name }}</title>
@include('invoices._sheet-style')
<style>
  *{box-sizing:border-box}
  body{margin:0;background:#e8e8e8;font-family:Arial,Helvetica,sans-serif;color:#111;font-size:15px}
  .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;background:#00AAFF;color:#fff;text-decoration:none}
  .btn.wa{background:#25D366;color:#06351a}.btn.yellow{background:#FFBC11;color:#4a3500}
  .btn.danger{background:#FFF1F4;color:#B4233F;border:1px solid #F3B8C6}
  .topactions{max-width:820px;margin:18px auto 0;padding:0 18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  .badge{display:inline-flex;align-items:center;gap:7px;padding:5px 13px;border-radius:999px;font-size:12.5px;font-weight:700;border:1px solid transparent}
  .badge.lunas{background:#E2F6EC;color:#06663A;border-color:#A9DFC2}
  .badge.belum,.badge.overdue{background:#FDE8ED;color:#A61E3C;border-color:#F3B8C6}
  .badge.scheduled{background:#E1F3FF;color:#00629E;border-color:#A8DCFA}
  .flash{max-width:820px;margin:14px auto 0;padding:12px 18px;background:#E2F6EC;border:1px solid #A9DFC2;color:#06663A;border-radius:12px;font-weight:600}
  @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;min-height:auto}
    .topactions,.flash{display:none}}
</style>
@include('partials.frontend-guard')
</head>
<body>
<div class="topactions">
  <span class="badge {{ $invoice->status() }}">{{ $invoice->statusLabel() }}</span>
  @if ($invoice->category)<span class="badge scheduled">{{ $invoice->category }}</span>@endif
  @if ($invoice->invoiceLink())
  <a class="btn wa" target="_blank" rel="noopener" href="{{ $invoice->invoiceLink() }}">Kirim Invoice via WA</a>
  @endif
  <button class="btn yellow" onclick="window.print()">Cetak / Simpan PDF</button>
  <a class="btn" href="{{ route('invoices.advance.edit', $invoice) }}">Edit Invoice</a>
  <a class="btn" href="{{ route('invoices.advance.index') }}">Invoice Advance</a>
  <a class="btn" href="{{ route('invoices.dashboard') }}">Invoice Peserta</a>
  <form method="POST" action="{{ route('invoices.advance.destroy', $invoice) }}" style="display:inline"
        data-confirm="Hapus Invoice Advance No. {{ $invoice->invoice_no }} untuk {{ $invoice->client_name }}?"
                  onsubmit="return confirm(this.dataset.confirm)">
    @csrf @method('DELETE')
    <button class="btn danger" type="submit">Hapus</button>
  </form>
</div>
@if (session('success'))<div class="flash">{{ session('success') }}</div>@endif
@include('invoices._sheet', ['inv' => $inv])
</body>
</html>
