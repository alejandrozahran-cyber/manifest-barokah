{{-- Lembar invoice format contoh asli Barokah. Dipakai halaman invoice,
     preview live saat edit Pengaturan Invoice, dan custom per invoice.
     $inv: company_name, brand_name, address, mobile, telephone, email,
     website, bill_to, invoice_no, invoice_date, description, qty, rate,
     total, paid, paid_date, balance, bank_name, bank_account_number,
     bank_account_name, terms (array), signer_name, signature_url, issued_by.
     Atribut data-pv dipakai JS preview live; tidak mengubah tampilan cetak. --}}
@php $fmt = fn ($v) => number_format($v, 2, ',', '.'); @endphp
<div class="sheet" data-invoice-sheet>
  <h1>INVOICE</h1>
  <div class="top">
    <div class="company">
      <b data-pv="company_name">{{ $inv['company_name'] }}</b><br>
      <span data-pv-line="brand_name" @if (empty($inv['brand_name'])) style="display:none" @endif><span data-pv="brand_name">{{ $inv['brand_name'] ?? '' }}</span><br></span>
      <span data-pv="address">{{ $inv['address'] }}</span><br>
      <span data-pv-line="mobile" @if (empty($inv['mobile'])) style="display:none" @endif>Mobile: <span data-pv="mobile">{{ $inv['mobile'] ?? '' }}</span><br></span>
      <span data-pv-line="telephone" @if (empty($inv['telephone'])) style="display:none" @endif>Telephone: <span data-pv="telephone">{{ $inv['telephone'] ?? '' }}</span><br></span>
      <span data-pv-line="email" @if (empty($inv['email'])) style="display:none" @endif>Email: <span data-pv="email">{{ $inv['email'] ?? '' }}</span><br></span>
      <span data-pv-line="website" @if (empty($inv['website'])) style="display:none" @endif><span data-pv="website">{{ $inv['website'] ?? '' }}</span></span>
    </div>
    <img class="logo" src="{{ asset('images/logo-barokah-invoice.jpg') }}" alt="Barokah tour and travel">
  </div>
  <hr class="line">
  <div class="billrow">
    <div class="billto"><b>Bill To</b><br>{{ $inv['bill_to'] }}</div>
    <div class="invmeta">
      <span class="nolabel">Invoice No :</span><span class="no">{{ $inv['invoice_no'] }}</span><br>
      Invoice Date :&nbsp;&nbsp;&nbsp;&nbsp;{{ $inv['invoice_date'] }}
    </div>
  </div>
  <table class="items">
    <tr><th>Description</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th></tr>
    <tr>
      <td>{{ $inv['description'] }}</td>
      <td class="num">{{ $inv['qty'] }}</td>
      <td class="num">{{ $fmt($inv['rate']) }}</td>
      <td class="num">{{ $fmt($inv['total']) }}</td>
    </tr>
  </table>
  <div class="mid">
    <div class="pay">
      <b>Payment Instructions</b>
      <div class="send">Send to bank</div>
      <span data-pv="bank_line">{{ trim(($inv['bank_name'] ?? '').' '.($inv['bank_account_number'] ?? '')) }}</span><br>
      <span data-pv="bank_account_name" data-pv-prefix="a.n " @if (empty($inv['bank_account_name'])) style="display:none" @endif>a.n {{ $inv['bank_account_name'] ?? '' }}</span>
    </div>
    <table class="totals">
      <tr><td class="lbl">Subtotal</td><td><b>Rp {{ $fmt($inv['total']) }}</b></td></tr>
      <tr class="rule"><td class="lbl">Total</td><td><b>Rp {{ $fmt($inv['total']) }}</b></td></tr>
      <tr><td>Paid{{ !empty($inv['paid_date']) ? ' ('.$inv['paid_date'].')' : '' }}</td><td>Rp {{ $fmt($inv['paid']) }}</td></tr>
      <tr><td class="lbl balance">Balance Due</td><td class="balance">Rp {{ $fmt($inv['balance']) }}</td></tr>
      <tr class="rule"><td colspan="2"></td></tr>
    </table>
  </div>
  <div class="bottom">
    <div class="terms">
      <b>Terms</b><br>
      <span data-pv="terms">@foreach ($inv['terms'] as $line){{ $line }}<br>@endforeach</span>
    </div>
    <div class="sign">
      <img data-pv-img="signature" src="{{ $inv['signature_url'] ?? '' }}" alt="Tanda tangan {{ $inv['signer_name'] ?? '' }}"
           @if (empty($inv['signature_url'])) style="display:none" @endif>
      <div data-pv-empty="signature" @if (!empty($inv['signature_url'])) style="display:none" @else style="height:84px" @endif></div>
      <div class="name" data-pv="signer_name">{{ $inv['signer_name'] ?? '' }}</div>
      <div data-pv="issued_by" data-pv-prefix="Dibuat oleh: " style="font-size:12.5px;color:#555;margin-top:4px;{{ empty($inv['issued_by']) ? 'display:none' : '' }}">Dibuat oleh: {{ $inv['issued_by'] ?? '' }}</div>
    </div>
  </div>
  <div class="page">Page 1 of 1</div>
</div>
