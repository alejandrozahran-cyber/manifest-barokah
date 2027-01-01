{{-- Lembar invoice format contoh asli Barokah. Dipakai halaman invoice,
     preview live saat edit Pengaturan Invoice, dan custom per invoice.
     $inv: company_name, brand_name, address, mobile, telephone, email,
     website, bill_to, invoice_no, invoice_date, description, qty, rate,
     total, paid, paid_date, balance, bank_name, bank_account_number,
     bank_account_name, terms (array), signer_name, signature_url, issued_by.
     Invoice Lanjutan menambah (opsional, kondisional): items[] multi-baris
     (description/qty/rate/amount), subtotal, discount_percent/amount,
     tax_percent/amount, category, due_date, notes —
     kunci tidak dikirim = tidak ditampilkan, invoice peserta tidak berubah.
     Atribut data-pv dipakai JS preview live; tidak mengubah tampilan cetak. --}}
@php
    $fmt = fn ($v) => number_format($v, 2, ',', '.');
    // Qty tampil koma desimal konsisten, tanpa nol ekor (1,50 -> 1,5).
    $fmtQty = function ($v) {
        if (! is_numeric(str_replace(',', '.', (string) $v))) return $v;
        $text = number_format((float) str_replace(',', '.', (string) $v), 2, ',', '.');
        return rtrim(rtrim($text, '0'), ',');
    };
    // Terms pajak hanya diganti bila barisnya memang pernyataan
    // harga/biaya "belum termasuk pajak", bukan semua baris.
    // Status pembayaran tercetak di lembar (bukan hanya badge toolbar):
    // kunci status dari Invoice Lanjutan menang, peserta diturunkan dari sisa.
    $statusKey = $inv['status'] ?? (((int) ($inv['total'] ?? 0) > 0 && (int) ($inv['balance'] ?? 0) <= 0) ? 'lunas' : 'belum');
    $statusLabel = $inv['status_label'] ?? match ($statusKey) {
        'lunas' => 'Lunas', 'overdue' => 'Jatuh Tempo', default => 'Belum Lunas',
    };
    $taxTermLine = fn ($line) => preg_match('/^\s*(harga|biaya|total|tarif)\b[^.]*belum termasuk pajak\.?\s*$/i', $line) === 1;
@endphp
<div class="sheet" data-invoice-sheet>
  @if (!empty($inv['draft']))
  <div class="draft-banner">{{ $inv['draft_label'] ?? 'DRAFT — BELUM TERBIT' }}. Jangan dikirim ke klien sebelum diterbitkan/disimpan.</div>
  <div class="draft-watermark" aria-hidden="true"><span>{{ $inv['draft_label'] ?? 'DRAFT' }}</span></div>
  @endif
  <div class="hero">
    <div class="hero-text">
      <div class="hero-eyebrow">Barokah Tour Indonesia</div>
      <h1>INVOICE</h1>
      <div class="hero-sub">Ingat Liburan, Ingat Barokah Tour Indonesia</div>
    </div>
    <div class="logo-card"><img class="logo" src="{{ $nativeLogoUri ?? asset('images/logo-barokah-invoice.jpg') }}" alt="Barokah Tour Indonesia" width="280" height="90" loading="eager" fetchpriority="high" decoding="async" @unless ($nativePrint ?? false) onerror="window.__sigRetry&&window.__sigRetry(this)" @endunless></div>
  </div>
  <div class="sheet-body">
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
  </div>
  <div class="billrow">
    <div class="billto"><b>Ditagihkan kepada</b><br><span data-pv="bill_to">{{ $inv['bill_to'] }}</span>@if (array_key_exists('category', $inv))<span data-pv-line="category" @if (empty($inv['category'])) style="display:none" @endif><br><span data-pv="category">{{ $inv['category'] ?? '' }}</span></span>@endif</div>
    <div class="invmeta">
      <div class="meta-row"><span class="meta-label">Nomor Invoice</span><span class="meta-value no" data-pv="invoice_no">{{ $inv['invoice_no'] }}</span></div>
      <div class="meta-row"><span class="meta-label">Tanggal Invoice</span><span class="meta-value" data-pv="invoice_date">{{ $inv['invoice_date'] }}</span></div>
      @if (array_key_exists('due_date', $inv))
      <div class="meta-row" data-pv-line="due_date" @if (empty($inv['due_date'])) style="display:none" @endif><span class="meta-label">Jatuh Tempo</span><span class="meta-value" data-pv="due_date">{{ $inv['due_date'] ?? '' }}</span></div>
      @endif
      <div class="meta-row"><span class="meta-label">Status</span><span class="meta-value"><span class="status-pill {{ $statusKey }}" data-pv-status>{{ strtoupper($statusLabel) }}</span></span></div>
    </div>
  </div>
  <table class="items">
    <thead><tr><th>Keterangan</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Total</th></tr></thead>
    <tbody data-pv-items>
    @if (!empty($inv['items']))
      @foreach ($inv['items'] as $item)
      <tr>
        <td>{{ $item['description'] }}</td>
        <td class="num">{{ $fmtQty($item['qty']) }}</td>
        <td class="num">{{ $fmt($item['rate']) }}</td>
        <td class="num">{{ $fmt($item['amount']) }}</td>
      </tr>
      @endforeach
    @else
    <tr>
      <td>{{ $inv['description'] }}</td>
      <td class="num">{{ $fmtQty($inv['qty']) }}</td>
      <td class="num">{{ $fmt($inv['rate']) }}</td>
      <td class="num">{{ $fmt($inv['total']) }}</td>
    </tr>
    @endif
    </tbody>
  </table>
  <div class="mid">
    <div class="pay">
      <b>Petunjuk Pembayaran</b>
      <div class="send">Transfer ke rekening</div>
      <span data-pv="bank_line">{{ trim(($inv['bank_name'] ?? '').' '.($inv['bank_account_number'] ?? '')) }}</span><br>
      <div class="pay-ref">Cantumkan No. Invoice <b>{{ $inv['invoice_no'] }}</b> pada berita transfer.</div>
      <span data-pv="bank_account_name" data-pv-prefix="a.n " @if (empty($inv['bank_account_name'])) style="display:none" @endif>a.n {{ $inv['bank_account_name'] ?? '' }}</span>
    </div>
    <table class="totals">
      <tr><td class="lbl">Subtotal</td><td><b>Rp <span data-pv="subtotal">{{ $fmt($inv['subtotal'] ?? $inv['total']) }}</span></b></td></tr>
      @if (array_key_exists('discount_amount', $inv))
      <tr data-pv-line="discount" @if (empty($inv['discount_amount'])) style="display:none" @endif><td data-pv="discount_label">Diskon{{ isset($inv['discount_percent']) && $inv['discount_percent'] !== null ? ' ('.$fmtQty($inv['discount_percent']).'%)' : '' }}</td><td>- Rp <span data-pv="discount">{{ $fmt($inv['discount_amount'] ?? 0) }}</span></td></tr>
      @endif
      @if (array_key_exists('tax_amount', $inv))
      <tr data-pv-line="tax" @if (empty($inv['tax_amount'])) style="display:none" @endif><td data-pv="tax_label">Pajak{{ isset($inv['tax_percent']) && $inv['tax_percent'] !== null ? ' ('.$fmtQty($inv['tax_percent']).'%)' : '' }}</td><td>Rp <span data-pv="tax">{{ $fmt($inv['tax_amount'] ?? 0) }}</span></td></tr>
      @endif
      <tr class="total-row"><td class="lbl">Total</td><td><b>Rp <span data-pv="total">{{ $fmt($inv['total']) }}</span></b></td></tr>
      <tr><td data-pv="paid_label">Sudah Dibayar{{ !empty($inv['paid_date']) ? ' ('.$inv['paid_date'].')' : '' }}</td><td>Rp <span data-pv="paid">{{ $fmt($inv['paid']) }}</span></td></tr>
      <tr class="balance-row"><td class="lbl balance">Sisa Tagihan</td><td class="balance">Rp <span data-pv="balance">{{ $fmt($inv['balance']) }}</span></td></tr>
      @if (!empty($inv['reconciliation_note']))
      <tr><td colspan="2" class="reconciliation-note">{{ $inv['reconciliation_note'] }}</td></tr>
      @endif
    </table>
  </div>
  <div class="terbilang"><span>Terbilang Total</span><em data-pv="terbilang"># {{ \App\Support\Rupiah::terbilang((int) $inv['total']) }} #</em></div>
  <div class="bottom">
    <div class="terms">
      @if (array_key_exists('notes', $inv))
      <div data-pv-line="notes" style="margin-bottom:14px{{ empty($inv['notes']) ? ';display:none' : '' }}"><b>Catatan</b><br><span data-pv="notes">{{ $inv['notes'] ?? '' }}</span></div>
      @endif
      <b>Syarat dan ketentuan</b><br>
      <span data-pv="terms">@foreach ($inv['terms'] as $line)@if ($taxTermLine($line))<span data-pv-tax-term data-original-line="{{ $line }}">{{ !empty($inv['tax_amount']) ? str_ireplace('belum termasuk pajak', 'sudah termasuk pajak (lihat baris Pajak di atas)', $line) : $line }}</span>@else{{ $line }}@endif<br>@endforeach</span>
    </div>
    <div class="sign">
      <img data-pv-img="signature" data-signature-img data-fallback-text="(gambar TTD gagal dimuat)" src="{{ $inv['signature_url'] ?? '' }}" alt="Tanda tangan {{ $inv['signer_name'] ?? '' }}"
           loading="eager" fetchpriority="high" decoding="async" @unless ($nativePrint ?? false) onerror="window.__sigRetry&&window.__sigRetry(this)" @endunless
           @if (empty($inv['signature_url'])) style="display:none" @endif>
      <div data-pv-empty="signature" @if (!empty($inv['signature_url'])) style="display:none" @else style="height:84px" @endif></div>
      @if ($nativeSignatureMissing ?? false)<p class="muted">Gambar tanda tangan belum tersedia.</p>@endif
      <div class="name" data-pv="signer_name">{{ $inv['signer_name'] ?? '' }}</div>
      <div data-pv="issued_by" data-pv-prefix="Dibuat oleh: " style="font-size:12.5px;color:#555;margin-top:4px;{{ empty($inv['issued_by']) ? 'display:none' : '' }}">Dibuat oleh: {{ $inv['issued_by'] ?? '' }}</div>
    </div>
  </div>
  <div class="sheet-footer"><span>Terima kasih atas kepercayaan Anda.</span><span>{{ $inv['brand_name'] ?? $inv['company_name'] }}</span></div>
  </div>
</div>
