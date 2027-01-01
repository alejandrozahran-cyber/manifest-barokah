@php $inv = $invoice->sheetData($setting); @endphp
@if ($nativePrint ?? false)
    @php $inv['signature_url'] = $nativeSignatureUri; @endphp
    @include('invoices.native-print', ['inv' => $inv])
@else
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#DDF2FF">
<link rel="stylesheet" href="{{ asset('css/tailwind-utilities.css') }}?v=2">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
<title>Invoice {{ $invoice->invoice_no }} — {{ $invoice->client_name }}</title>
@include('invoices._sheet-style')
<style>
  *{box-sizing:border-box}
  body{margin:0;background:radial-gradient(820px 460px at 92% -12%,rgba(0,170,255,.22),transparent 60%),linear-gradient(165deg,#F7FCFF,#E8F6FF 48%,#DDF1FE);font-family:'Poppins',Arial,Helvetica,sans-serif;color:#12303F;font-size:15px;overflow-x:hidden}
  .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;background:#00629E;color:#fff;text-decoration:none}
  .btn.wa{background:#25D366;color:#06351a}.btn.yellow{background:#FFBC11;color:#4a3500}
  .btn.danger{background:#FFF1F4;color:#B4233F;border:1px solid #F3B8C6}
  .topactions{max-width:820px;margin:18px auto 0;padding:0 18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  .badge{display:inline-flex;align-items:center;gap:7px;padding:5px 13px;border-radius:999px;font-size:12.5px;font-weight:700;border:1px solid transparent}
  .badge.lunas{background:#E2F6EC;color:#06663A;border-color:#A9DFC2}
  .badge.belum,.badge.overdue{background:#FDE8ED;color:#A61E3C;border-color:#F3B8C6}
  .badge.scheduled{background:#E1F3FF;color:#00629E;border-color:#A8DCFA}
  .flash{max-width:820px;margin:14px auto 0;padding:12px 18px;background:#E2F6EC;border:1px solid #A9DFC2;color:#06663A;border-radius:12px;font-weight:600}
  .mainnav-standalone{max-width:820px;margin:14px auto 0;padding:7px;width:calc(100% - 36px);
    display:flex;gap:6px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;scrollbar-width:thin;
    background:rgba(255,255,255,.88);border:1px solid rgba(11,60,90,.14);border-radius:26px;
    box-shadow:0 10px 26px rgba(11,60,90,.10);font-family:'Poppins',Arial,sans-serif}
  .mainnav-standalone a{display:inline-flex;align-items:center;flex:0 0 auto;min-height:44px;
    padding:10px 16px;border-radius:999px;color:#33566B;text-decoration:none;font-weight:600;font-size:13.5px;white-space:nowrap}
  .mainnav-standalone a:hover{background:#EAF7FF;color:#0077CC}
  @media print{.mainnav-standalone{display:none}}
  @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;min-height:auto}
    .topactions,.flash{display:none}}
</style>
@include('partials.frontend-guard')
</head>
<body class="invoice-standalone">
@include('invoices._shell-bar', ['shellMax' => '820px'])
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
</nav>
<div class="topactions no-print">
  <span class="badge {{ $invoice->status() }}">{{ $invoice->statusLabel() }}</span>
  @if ($invoice->category)<span class="badge scheduled">{{ $invoice->category }}</span>@endif
  @if ($invoice->invoiceLink())
  <a class="btn wa" target="_blank" rel="noopener" href="{{ $invoice->invoiceLink() }}">Kirim Invoice via WA</a>
  @endif
  <button class="btn yellow" onclick="window.print()">Cetak / Simpan PDF</button>
  <a class="btn" href="{{ route('invoices.advance.edit', $invoice) }}">Edit Invoice</a>
  <a class="btn" href="{{ route('invoices.advance.index') }}">Invoice Lanjutan</a>
  <a class="btn" href="{{ route('invoices.dashboard') }}">Invoice Peserta</a>
  <form method="POST" action="{{ route('invoices.advance.destroy', $invoice) }}" style="display:inline"
        data-confirm="Hapus Invoice Lanjutan No. {{ $invoice->invoice_no }} untuk {{ $invoice->client_name }}? Total {{ \App\Support\Rupiah::format($invoice->total) }}, sudah dibayar {{ \App\Support\Rupiah::format($invoice->paid()) }}, sisa {{ \App\Support\Rupiah::format($invoice->balanceDue()) }}. Invoice masuk Sampah.">
    @csrf @method('DELETE')
    <button class="btn danger" type="submit">Hapus</button>
  </form>
</div>
@if (session('success'))<div class="flash no-print" role="status">{{ session('success') }}</div>@endif
@include('invoices._sheet', ['inv' => $inv])
@include('tour-leader._sharelock-global')
</body>
</html>
@endif
