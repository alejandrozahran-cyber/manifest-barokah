@php
    use App\Support\Rupiah;
    $fmt = fn ($v) => number_format($v, 2, ',', '.');
    $billTo = $participant->trip->name.' ('.$participant->pax.' pax) an '.$participant->name;
    $desc = $participant->trip->name.' ('.$participant->trip->departure_date->translatedFormat('d F Y').')';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice {{ $participant->invoiceNumber() }} — {{ $setting->brand_name ?? $setting->company_name }}</title>
<style>
  *{box-sizing:border-box}
  body{margin:0;background:#e8e8e8;font-family:Arial,Helvetica,sans-serif;color:#111;font-size:15px}
  .sheet{background:#fff;max-width:820px;margin:18px auto;padding:42px 46px 30px;min-height:1060px;position:relative;box-shadow:0 2px 14px rgba(0,0,0,.15)}
  .green{color:#0a8a5f}
  h1{color:#0a8a5f;text-align:center;font-size:32px;margin:0 0 18px;letter-spacing:.5px}
  .top{display:flex;justify-content:space-between;gap:20px;align-items:flex-start}
  .company{font-size:14.5px;line-height:1.45;max-width:520px}
  .company b{color:#0a8a5f;font-size:17px}
  .logo{width:205px}
  hr.line{border:0;border-top:1.5px solid #0a8a5f;margin:20px 0 16px}
  .billrow{display:flex;justify-content:space-between;gap:20px}
  .billto b{color:#0a8a5f;font-size:16px}
  .invmeta{text-align:right;min-width:300px}
  .invmeta .no{color:#0a8a5f;font-weight:700;font-size:19px}
  .invmeta .nolabel{color:#0a8a5f;font-weight:700;font-size:16px;margin-right:64px}
  table.items{width:100%;border-collapse:collapse;margin:24px 0 8px}
  table.items th{background:#0a8a5f;color:#fff;text-align:left;padding:7px 9px;font-size:14.5px}
  table.items th.num,table.items td.num{text-align:right}
  table.items td{padding:10px 9px;vertical-align:top;border-bottom:1px solid #e3f2ec}
  .mid{display:flex;justify-content:space-between;gap:30px;margin-top:18px}
  .pay{font-size:14.5px;line-height:1.5}
  .pay b{color:#0a8a5f;font-size:16px}
  .pay .send{color:#666;margin-top:8px}
  table.totals{min-width:340px;border-collapse:collapse}
  table.totals td{padding:6px 0;text-align:right}
  table.totals td.lbl{font-weight:700;padding-right:70px}
  table.totals tr.rule td{border-top:1.5px solid #0a8a5f}
  table.totals .balance{color:#0a8a5f;font-weight:700}
  .bottom{display:flex;justify-content:space-between;gap:30px;margin-top:30px}
  .terms{font-size:14px;line-height:1.55}
  .terms b{color:#0a8a5f;font-size:16px}
  .sign{text-align:center;min-width:180px}
  .sign img{width:150px}
  .sign .name{font-weight:700;margin-top:2px}
  .page{position:absolute;right:46px;bottom:26px;font-size:13px}
  .actions{max-width:820px;margin:0 auto 26px;display:flex;gap:10px;flex-wrap:wrap}
  .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;background:#00AAFF;color:#fff;text-decoration:none}
  .btn.wa{background:#25D366;color:#06351a}.btn.yellow{background:#FFBC11;color:#4a3500}
  @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;min-height:auto}.actions{display:none}}
</style>
</head>
<body>
<div class="sheet">
  <h1>INVOICE</h1>
  <div class="top">
    <div class="company">
      <b>{{ $setting->company_name }}</b><br>
      @if ($setting->brand_name){{ $setting->brand_name }}<br>@endif
      {{ $setting->address }}<br>
      @if ($setting->mobile)Mobile: {{ $setting->mobile }}<br>@endif
      @if ($setting->telephone)Telephone: {{ $setting->telephone }}<br>@endif
      @if ($setting->email)Email: {{ $setting->email }}<br>@endif
      @if ($setting->website){{ $setting->website }}@endif
    </div>
    <img class="logo" src="{{ asset('images/logo-barokah-invoice.jpg') }}" alt="Barokah tour and travel">
  </div>
  <hr class="line">
  <div class="billrow">
    <div class="billto"><b>Bill To</b><br>{{ $billTo }}</div>
    <div class="invmeta">
      <span class="nolabel">Invoice No :</span><span class="no">{{ $participant->invoiceNumber() }}</span><br>
      Invoice Date :&nbsp;&nbsp;&nbsp;&nbsp;{{ $participant->invoiceDate() }}
    </div>
  </div>
  <table class="items">
    <tr><th>Description</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th></tr>
    <tr>
      <td>{{ $desc }}</td>
      <td class="num">{{ $participant->pax }}</td>
      <td class="num">{{ $fmt($participant->trip->price_per_person) }}</td>
      <td class="num">{{ $fmt($participant->totalDue()) }}</td>
    </tr>
  </table>
  <div class="mid">
    <div class="pay">
      <b>Payment Instructions</b>
      <div class="send">Send to bank</div>
      {{ trim(($setting->bank_name ?? '').' '.($setting->bank_account_number ?? '')) }}<br>
      @if ($setting->bank_account_name)a.n {{ $setting->bank_account_name }}@endif
    </div>
    <table class="totals">
      <tr><td class="lbl">Subtotal</td><td><b>Rp {{ $fmt($participant->totalDue()) }}</b></td></tr>
      <tr class="rule"><td class="lbl">Total</td><td><b>Rp {{ $fmt($participant->totalDue()) }}</b></td></tr>
      <tr><td>Paid{{ $participant->lastPaymentDate() ? ' ('.$participant->lastPaymentDate().')' : '' }}</td><td>Rp {{ $fmt($participant->totalPaid()) }}</td></tr>
      <tr><td class="lbl balance">Balance Due</td><td class="balance">Rp {{ $fmt($participant->balance()) }}</td></tr>
      <tr class="rule"><td colspan="2"></td></tr>
    </table>
  </div>
  <div class="bottom">
    <div class="terms">
      <b>Terms</b><br>
      @foreach ($setting->termLines() as $line)
        {{ $line }}<br>
      @endforeach
    </div>
    <div class="sign">
      @if ($participant->invoiceSignatureUrl())
        <img src="{{ $participant->invoiceSignatureUrl() }}" alt="Tanda tangan {{ $participant->invoiceSigner() }}">
      @else
        <div style="height:84px"></div>
      @endif
      <div class="name">{{ $participant->invoiceSigner() }}</div>
      @if ($participant->invoice_issued_by)
        <div style="font-size:12.5px;color:#555;margin-top:4px">Dibuat oleh: {{ $participant->invoice_issued_by }}</div>
      @endif
    </div>
  </div>
  <div class="page">Page 1 of 1</div>
</div>
<div class="actions">
  <a class="btn wa" target="_blank" rel="noopener" href="{{ $participant->invoiceLink() }}">Kirim Invoice via WA</a>
  <button class="btn yellow" onclick="window.print()">Cetak / Simpan PDF</button>
  <a class="btn" href="{{ route('trips.show', $participant->trip) }}">Kembali ke Manifest</a>
  <a class="btn" href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>
</div>
<div class="actions" style="display:block;background:#fff;border-radius:14px;padding:16px 18px;box-shadow:0 2px 10px rgba(0,0,0,.08)">
  @if (session('success'))<div style="background:#e2f6ec;border-radius:10px;padding:10px 14px;margin-bottom:12px">{{ session('success') }}</div>@endif
  <b>Custom invoice ini</b>
  <div style="color:#5b7a8a;font-size:13px;margin:4px 0 10px">
    Admin pembuat tercatat otomatis dari admin yang login saat invoice pertama diterbitkan.
    Ganti di sini bila admin lain yang membuat, dan pilih profil penanda tangan (nama + gambar TTD).
    Upload profil baru di <a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>.
  </div>
  <form method="POST" action="{{ route('participants.invoice.update', $participant) }}"
        style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
    @csrf @method('PUT')
    <label style="font-size:13px;font-weight:700">Dibuat oleh (admin)<br>
      <input name="invoice_issued_by" value="{{ $participant->invoice_issued_by }}"
             style="padding:9px 11px;border:1.5px solid #d9edf7;border-radius:10px;font-family:inherit">
    </label>
    <label style="font-size:13px;font-weight:700">Profil penanda tangan<br>
      <select name="invoice_signer_id" style="padding:9px 11px;border:1.5px solid #d9edf7;border-radius:10px;font-family:inherit">
        @foreach ($signers as $signer)
          <option value="{{ $signer->id }}" @selected($participant->invoice_signer_id === $signer->id)>
            {{ $signer->name }}{{ $signer->is_default ? ' (default)' : '' }}
          </option>
        @endforeach
      </select>
    </label>
    <label style="font-size:13px;font-weight:700">Atau nama manual<br>
      <input name="invoice_signer_name" value="{{ $participant->invoice_signer_id ? '' : $participant->invoice_signer_name }}"
             placeholder="Kosongkan bila pakai profil"
             style="padding:9px 11px;border:1.5px solid #d9edf7;border-radius:10px;font-family:inherit">
    </label>
    <button class="btn" type="submit">Simpan Custom Invoice</button>
  </form>
</div>
</body>
</html>
