@php
    $inv = [
        'company_name' => $setting->company_name,
        'brand_name' => $setting->brand_name,
        'address' => $setting->address,
        'mobile' => $setting->mobile,
        'telephone' => $setting->telephone,
        'email' => $setting->email,
        'website' => $setting->website,
        'bill_to' => $participant->trip->name.' ('.$participant->pax.' pax) an '.$participant->name,
        'invoice_no' => $participant->invoice_no ?: 'BELUM TERBIT',
        'invoice_date' => $participant->invoiceDate(),
        'description' => $participant->invoice_custom_description
            ?: $participant->trip->name.' ('.$participant->trip->departure_date->translatedFormat('d F Y').')',
        'due_date' => $participant->invoiceDueDate()
            ? \App\Models\Participant::tanggalSingkat($participant->invoiceDueDate()) : null,
        'notes' => $participant->invoice_custom_note,
        // Status eksplisit satu sumber (model): refund tidak boleh
        // tercetak LUNAS hanya karena balance() nol, gratis = Lunas.
        'status' => match ($participant->invoiceStatus()) {
            'Refund' => 'refund', 'Lunas' => 'lunas',
            'Jatuh Tempo' => 'overdue', default => 'belum',
        },
        'status_label' => $participant->invoiceStatus(),
        // Rekonsiliasi tercetak bila Paid bersih tidak menjembatani
        // Total -> Balance Due (refund / kelebihan bayar lama).
        'reconciliation_note' => $participant->isRefunded() && (int) $participant->refund_amount > 0
            ? 'Refund tercatat '.\App\Support\Rupiah::format((int) $participant->refund_amount)
                .'; Paid adalah uang bersih yang masih dipegang'
                .($participant->totalDue() - $participant->netPaid() > 0
                    ? ' dan sisa '.\App\Support\Rupiah::format($participant->totalDue() - $participant->netPaid())
                        .' tidak ditagih karena pendaftaran refund.' : '.')
            : ($participant->netPaid() > $participant->totalDue()
                ? 'Kelebihan bayar '.\App\Support\Rupiah::format($participant->netPaid() - $participant->totalDue())
                    .' — hubungi admin untuk pengembalian/perhitungannya.'
                : ((int) $participant->refund_amount > 0
                    ? 'Paid adalah uang bersih setelah refund tercatat '
                        .\App\Support\Rupiah::format((int) $participant->refund_amount).'.'
                    : null)),
        'qty' => $participant->pax,
        'rate' => $participant->pricePerPerson(),
        'total' => $participant->totalDue(),
        'paid' => $participant->netPaid(),
        'paid_date' => $participant->netPaid() > 0 ? $participant->lastPaymentDate() : null,
        'balance' => $participant->balance(),
        'bank_name' => $setting->bank_name,
        'bank_account_number' => $setting->bank_account_number,
        'bank_account_name' => $setting->bank_account_name,
        'terms' => array_merge($setting->termLines(), array_filter(array_map(
            'trim', preg_split('/\r\n|\r|\n/', (string) $participant->invoice_custom_terms) ?: []))),
        'signer_name' => $participant->invoiceSigner(),
        'signature_url' => $participant->invoiceSignatureUrl(),
        'issued_by' => $participant->invoice_issued_by,
        'draft' => ! $participant->invoice_no,
        'draft_label' => 'DRAFT — BELUM TERBIT',
    ];
@endphp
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
<title>Invoice {{ $participant->invoice_no ?: 'Belum Terbit' }} — {{ $setting->brand_name ?? $setting->company_name }}</title>
@include('invoices._sheet-style')
<style>
  *{box-sizing:border-box}
  body{margin:0;background:radial-gradient(820px 460px at 92% -12%,rgba(0,170,255,.22),transparent 60%),linear-gradient(165deg,#F7FCFF,#E8F6FF 48%,#DDF1FE);font-family:'Poppins',Arial,Helvetica,sans-serif;color:#12303F;font-size:15px;overflow-x:hidden}
  .actions{max-width:820px;margin:0 auto 26px;display:flex;gap:10px;flex-wrap:wrap}
  .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;background:#00629E;color:#fff;text-decoration:none}
  .btn.wa{background:#25D366;color:#06351a}.btn.yellow{background:#FFBC11;color:#4a3500}
  /* Edit custom invoice: form kiri, preview invoice LIVE kanan. */
  .editwrap{max-width:1380px;margin:0 auto;padding:18px;display:grid;grid-template-columns:minmax(300px,400px) minmax(0,1fr);gap:22px;align-items:start}
  .editwrap .sheet{margin:0;max-width:none}
  .editpanel{position:sticky;top:18px;background:#fff;border-radius:14px;padding:18px;box-shadow:0 2px 10px rgba(0,0,0,.08)}
  .editpanel label{display:block;font-size:13px;font-weight:700;margin-top:12px}
  .editpanel input,.editpanel select{width:100%;margin-top:5px;padding:9px 11px;border:1.5px solid #d9edf7;border-radius:10px;font-family:inherit}
  .editpanel .btn{width:100%;margin-top:16px;text-align:center}
  .topactions{max-width:1380px;margin:18px auto 0;padding:0 18px;display:flex;gap:10px;flex-wrap:wrap}
  @media (max-width:900px){.editwrap{grid-template-columns:minmax(0,1fr);padding:12px}.editpanel{position:static;min-width:0}.topactions{padding:0 12px}}
  @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;min-height:auto}
    .actions,.topactions,.editpanel{display:none}.editwrap{display:block;padding:0;max-width:none}}
  .mainnav-standalone{max-width:1380px;margin:14px auto 0;padding:7px;width:calc(100% - 36px);
    display:flex;gap:6px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;scrollbar-width:thin;
    background:rgba(255,255,255,.88);border:1px solid rgba(11,60,90,.14);border-radius:26px;
    box-shadow:0 10px 26px rgba(11,60,90,.10);font-family:'Poppins',Arial,sans-serif}
  .mainnav-standalone a{display:inline-flex;align-items:center;flex:0 0 auto;min-height:44px;
    padding:10px 16px;border-radius:999px;color:#33566B;text-decoration:none;font-weight:600;font-size:13.5px;white-space:nowrap}
  .mainnav-standalone a:hover{background:#EAF7FF;color:#0077CC}
  @media print{.mainnav-standalone{display:none}}
  body.embed{background:transparent}
  body.embed .mainnav-standalone{display:none}
  body.embed .sheet{margin:0;max-width:none;box-shadow:none}
  body.embed .actions,body.embed .topactions,body.embed .editpanel{display:none}
  body.embed .editwrap{display:block;padding:0;max-width:none}
</style>
@include('partials.frontend-guard')
</head>
<body class="invoice-standalone {{ ($embed ?? false) ? 'embed' : '' }}">
@unless ($embed ?? false)
@include('invoices._shell-bar', ['shellMax' => '1380px'])
<nav class="mainnav-standalone no-print" aria-label="Navigasi utama">
  <a href="{{ route('trips.index') }}">Daftar Trip</a>
  <a href="{{ route('reminders.index') }}">Reminder H-5</a>
  <a href="{{ route('notifications.index') }}">Notifikasi</a>
  <a class="active" aria-current="page" href="{{ route('invoices.dashboard') }}">Invoice Peserta</a>
  <a href="{{ route('invoices.advance.index') }}">Invoice Lanjutan</a>
  <a href="{{ route('invoices.advance.estimates.index') }}">Penawaran</a>
  <a href="{{ route('invoices.advance.purchase-orders.index') }}">Pesanan Vendor</a>
  <a href="{{ route('invoices.advance.inventory.index') }}">Stok Barang</a>
  <a href="{{ route('invoices.advance.receipts.index') }}">Kwitansi</a>
  <a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>
</nav>
<div class="topactions no-print">
  @if (! $participant->invoice_no)
  <form method="POST" action="{{ route('participants.invoice.issue', $participant) }}" style="display:inline"
        data-confirm="Terbitkan invoice untuk {{ $participant->name }}? Nomor invoice dibuat dan invoice siap dikirim ke peserta.">
    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><button class="btn yellow" type="submit">Terbitkan Invoice</button>
  </form>
  @endif
  <a class="btn wa" target="_blank" rel="noopener" href="{{ $participant->invoiceLink() }}"
     @unless ($participant->invoice_no) data-confirm-link="Invoice ini BELUM TERBIT (masih draft tanpa nomor). Tetap kirim ke peserta via WA?" @endunless>Kirim Invoice via WA</a>
  <button class="btn yellow" onclick="window.print()"
     @unless ($participant->invoice_no) data-confirm-link="Invoice ini BELUM TERBIT (masih draft, ada watermark). Tetap cetak / simpan PDF?" @endunless>Cetak / Simpan PDF</button>
  <a class="btn" href="{{ route('trips.show', $participant->trip) }}">Kembali ke Manifest</a>
  <a class="btn" href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>
</div>
@endunless
<div class="editwrap">
  @unless ($embed ?? false)
  <aside class="editpanel">
    @if (session('success'))<div class="flash no-print" role="status" style="background:#e2f6ec;border-radius:10px;padding:10px 14px;margin-bottom:12px">{{ session('success') }}</div>@endif
    <b>Edit / Sesuaikan invoice ini</b>
    <div style="color:#5b7a8a;font-size:13px;margin:4px 0 4px">
      Pratinjau invoice berubah langsung mengikuti editan, sebelum disimpan (di layar lebar di samping form, di layar sempit di bawah form).
      Admin pembuat tercatat otomatis dari admin yang login saat invoice pertama
      diterbitkan; ganti di sini bila admin lain yang membuat, dan pilih profil
      penanda tangan (nama + gambar TTD).
      Upload profil baru di <a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>.
    </div>
    <form method="POST" action="{{ route('participants.invoice.update', $participant) }}">
      @csrf @method('PUT')<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
      <label>Dibuat oleh (admin)
        <input name="invoice_issued_by" value="{{ old('invoice_issued_by', $participant->invoice_issued_by) }}">
      </label>
      <label>Profil penanda tangan
        <select name="invoice_signer_id">
          @foreach ($signers as $signer)
            <option value="{{ $signer->id }}" data-name="{{ $signer->name }}"
                    data-signature="{{ $signer->signatureUrl() ?? '' }}"
                    @selected((string) old('invoice_signer_id', $participant->invoice_signer_id) === (string) $signer->id)>
              {{ $signer->name }}{{ $signer->is_default ? ' (default)' : '' }}
            </option>
          @endforeach
        </select>
      </label>
      <label>Atau nama manual
        <input name="invoice_signer_name" value="{{ old('invoice_signer_name', $participant->invoice_signer_id ? '' : $participant->invoice_signer_name) }}"
               placeholder="Kosongkan bila pakai profil">
      </label>
      <button class="btn" type="submit">Simpan Invoice Khusus</button>
    </form>
  </aside>
  @endunless
  <div>
    @include('invoices._sheet', ['inv' => $inv])
  </div>
</div>
@unless ($embed ?? false)
@include('invoices._live-preview-js')
@endunless
@include('tour-leader._sharelock-global')
</body>
</html>
@endif
